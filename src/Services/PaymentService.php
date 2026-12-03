<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\PaymentException;
use App\Repositories\InvoiceRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ReservationRepository;

/**
 * PaymentService
 * =========================================================
 * Records a payment against a reservation, then recalculates
 * the invoice and reservation money fields.
 *
 * All work happens in one transaction:
 *   1. Lock reservation (FOR UPDATE)
 *   2. Lock invoice     (FOR UPDATE)
 *   3. Validate amount (> 0, does not exceed balance)
 *   4. Insert payment row (PAY-YYYY-NNNN)
 *   5. Recompute invoice.paid_amount / balance_amount
 *   6. Recompute reservation.paid_amount / balance_amount
 *
 * Audited since Phase 26: after the payment transaction commits,
 * a payment.create audit row is written (best-effort, outside
 * the money transaction so audit failure can't roll back money).
 *
 * Result:
 *   ['ok' => true,  'payment' => array, 'invoice' => array, 'reservation' => array]
 *   ['ok' => false, 'reason' => string, 'message' => string]
 * =========================================================
 */
final class PaymentService
{
    private Database $db;
    private PaymentRepository $payments;
    private InvoiceRepository $invoices;
    private ReservationRepository $reservations;
    private AuditService $audit;

    public function __construct(
        ?PaymentRepository $payments = null,
        ?InvoiceRepository $invoices = null,
        ?ReservationRepository $reservations = null,
        ?AuditService $audit = null
    ) {
        $this->db           = Database::instance();
        $this->payments     = $payments     ?? new PaymentRepository($this->db);
        $this->invoices     = $invoices     ?? new InvoiceRepository($this->db);
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
        $this->audit        = $audit        ?? new AuditService(null, $this->db);
    }

    /**
     * Record a payment against an invoice's reservation.
     *
     * @param array{
     *   amount: float|string,
     *   method_id: int,
     *   reference?: ?string,
     *   paid_at?: ?string,
     *   notes?: ?string
     * } $input
     *
     * @return array{
     *   ok: bool, reason?: string, message?: string,
     *   payment?: array<string,mixed>,
     *   invoice?: array<string,mixed>,
     *   reservation?: array<string,mixed>
     * }
     */
    public function recordForInvoice(int $invoiceId, array $input, int $actorUserId): array
    {
        return $this->dispatchPayment(function (Database $db) use ($invoiceId, $input, $actorUserId): array {
            $invoice = $db->fetchOne(
                'SELECT * FROM invoices WHERE id = ? FOR UPDATE',
                [$invoiceId]
            );
            if ($invoice === null) {
                throw new PaymentException('invoice_not_found');
            }

            $reservation = $db->fetchOne(
                'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
                [(int) $invoice['reservation_id']]
            );
            if ($reservation === null) {
                throw new PaymentException('reservation_not_found');
            }

            return $this->recordLocked($db, $reservation, $invoice, $input, $actorUserId);
        }, $actorUserId);
    }

    /**
     * Record an advance/deposit or pre-checkout payment directly against a reservation
     * (and update its invoice as well if one already exists).
     *
     * @param array<string,mixed> $input
     * @return array{
     *   ok: bool, reason?: string, message?: string,
     *   payment?: array<string,mixed>,
     *   invoice?: array<string,mixed>,
     *   reservation?: array<string,mixed>
     * }
     */
    public function recordForReservation(int $reservationId, array $input, int $actorUserId): array
    {
        return $this->dispatchPayment(function (Database $db) use ($reservationId, $input, $actorUserId): array {
            $reservation = $db->fetchOne(
                'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
                [$reservationId]
            );
            if ($reservation === null) {
                throw new PaymentException('reservation_not_found');
            }

            if (in_array((string) $reservation['status'], ['cancelled', 'no_show'], true)) {
                throw new PaymentException('invalid_status');
            }

            $invoice = $db->fetchOne(
                'SELECT * FROM invoices WHERE reservation_id = ? FOR UPDATE',
                [$reservationId]
            );

            return $this->recordLocked($db, $reservation, $invoice, $input, $actorUserId);
        }, $actorUserId);
    }

    /**
     * Execute a payment callback in a transaction and write the audit log after commit.
     *
     * @param callable(Database):array<string,mixed> $callback
     * @return array<string,mixed>
     */
    private function dispatchPayment(callable $callback, int $actorUserId): array
    {
        try {
            $result = $this->db->transaction($callback);

            // Audit OUTSIDE the transaction so audit failure can't roll back money
            if (!empty($result['ok'])) {
                $paymentId = (int) ($result['payment']['id'] ?? 0);
                $paymentNo = (string) ($result['payment']['payment_no'] ?? '');
                $amt       = (float) ($result['payment']['amount'] ?? 0);
                $this->audit->log(
                    $actorUserId,
                    'payments',
                    'payment.create',
                    $paymentId > 0 ? $paymentId : null,
                    "Recorded payment {$paymentNo}: " . number_format($amt, 2) . ' ETB'
                );
            }

            return $result;

        } catch (PaymentException $e) {
            return [
                'ok'      => false,
                'reason'  => $e->reason,
                'message' => $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok'      => false,
                'reason'  => 'exception',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Shared locked validation, insert, and money recalculation.
     *
     * @param array<string,mixed>      $reservation
     * @param array<string,mixed>|null $invoice
     * @param array<string,mixed>      $input
     * @return array<string,mixed>
     */
    private function recordLocked(
        Database $db,
        array $reservation,
        ?array $invoice,
        array $input,
        int $actorUserId
    ): array {
        $reservationId = (int) $reservation['id'];

        $amount = round((float) ($input['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new PaymentException('invalid_amount');
        }

        $currentBalance = $invoice !== null
            ? round((float) $invoice['balance_amount'], 2)
            : round((float) $reservation['balance_amount'], 2);

        if ($amount > $currentBalance + 0.001) {
            throw new PaymentException('exceeds_balance');
        }

        $methodId = (int) ($input['method_id'] ?? 0);
        if ($methodId <= 0) {
            throw new PaymentException('invalid_method');
        }
        $methodOk = (int) $db->fetchValue(
            'SELECT COUNT(*) FROM payment_methods WHERE id = ? AND is_active = 1',
            [$methodId],
            0
        );
        if ($methodOk === 0) {
            throw new PaymentException('invalid_method');
        }

        $paymentNo = $this->payments->generatePaymentNo();
        $paidAt    = !empty($input['paid_at'])
            ? (string) $input['paid_at']
            : date('Y-m-d H:i:s');

        $paymentId = $this->payments->insert([
            'payment_no'     => $paymentNo,
            'reservation_id' => $reservationId,
            'amount'         => $amount,
            'method_id'      => $methodId,
            'reference'      => $input['reference'] ?? null,
            'status'         => 'paid',
            'paid_at'        => $paidAt,
            'received_by'    => $actorUserId,
            'notes'          => $input['notes'] ?? null,
        ]);

        if ($paymentId <= 0) {
            throw new PaymentException('insert_failed');
        }

        $newPaid    = round($this->payments->sumPaidByReservation($reservationId), 2);
        $totalDue   = $invoice !== null
            ? round((float) $invoice['total_amount'], 2)
            : round((float) $reservation['total_amount'], 2);
        $newBalance = round(max(0.0, $totalDue - $newPaid), 2);

        if ($invoice !== null) {
            $this->invoices->update((int) $invoice['id'], [
                'paid_amount'    => $newPaid,
                'balance_amount' => $newBalance,
            ]);
        }

        $this->reservations->update($reservationId, [
            'paid_amount'    => $newPaid,
            'balance_amount' => $newBalance,
        ]);

        return [
            'ok'          => true,
            'payment'     => $this->payments->findByIdWithMeta($paymentId) ?? [],
            'invoice'     => $invoice !== null
                ? ($this->invoices->findByIdWithMeta((int) $invoice['id']) ?? [])
                : [],
            'reservation' => $this->reservations->findByIdWithMeta($reservationId) ?? [],
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listForReservation(int $reservationId): array
    {
        return $this->payments->findByReservationId($reservationId);
    }
}
