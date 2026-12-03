<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\RefundException;
use App\Repositories\InvoiceRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ReservationRepository;

/**
 * RefundService
 * =========================================================
 * Issues a refund against a previously-recorded payment.
 *
 * Records refunds as a NEW payments row:
 *   - status = 'refunded'
 *   - amount = original amount (positive)
 *   - reference = original payment_no
 *   - notes = reason
 *   - received_by = actor (who authorized the refund)
 *
 * The original row is left untouched (status stays 'paid')
 * so the full history remains visible.
 *
 * `sumPaidByReservation()` subtracts refunded rows, so the
 * invoice/reservation money fields automatically reflect the
 * refund once they are recalculated here.
 *
 * Audited since Phase 26: after the refund transaction commits,
 * a payment.refund audit row is written (best-effort, outside
 * the money transaction).
 * =========================================================
 */
final class RefundService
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
     * @return array{
     *   ok: bool,
     *   reason?: string,
     *   message?: string,
     *   refund?: array<string,mixed>,
     *   invoice?: array<string,mixed>,
     *   reservation?: array<string,mixed>
     * }
     */
    public function refund(int $paymentId, string $reason, int $actorUserId): array
    {
        try {
            $result = $this->db->transaction(function (Database $db) use ($paymentId, $reason, $actorUserId): array {

                // --- 1. Lock the original payment ---
                $original = $db->fetchOne(
                    'SELECT * FROM payments WHERE id = ? FOR UPDATE',
                    [$paymentId]
                );
                if ($original === null) {
                    throw new RefundException('not_found', $paymentId);
                }

                // --- 2. Validate state ---
                $status = (string) $original['status'];
                if ($status !== 'paid') {
                    throw new RefundException('already_refunded', $paymentId);
                }

                // The original payment row keeps status='paid' forever (audit trail),
                // so a second refund on the same payment is caught by checking
                // whether a 'refunded' row already references this payment_no.
                $existingRefund = $db->fetchValue(
                    "SELECT id FROM payments
                      WHERE reference = ?
                        AND status = 'refunded'
                      LIMIT 1",
                    [(string) $original['payment_no']],
                    null
                );
                if ($existingRefund !== null) {
                    throw new RefundException('already_refunded', $paymentId);
                }

                $reason = trim($reason);
                if ($reason === '') {
                    throw new RefundException('invalid_reason', $paymentId);
                }

                $reservationId = (int) $original['reservation_id'];

                // --- 3. Lock the reservation (and invoice if one exists) ---
                $reservation = $db->fetchOne(
                    'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
                    [$reservationId]
                );
                if ($reservation === null) {
                    throw new RefundException('reservation_not_found', $paymentId);
                }

                $invoice   = $this->invoices->findByReservationId($reservationId);
                $invoiceId = $invoice !== null ? (int) $invoice['id'] : null;
                if ($invoiceId !== null) {
                    $db->fetchOne('SELECT id FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
                }

                // --- 4. Insert the refund row ---
                $refundNo = $this->payments->generatePaymentNo();
                $refundId = $this->payments->insert([
                    'payment_no'     => $refundNo,
                    'reservation_id' => $reservationId,
                    'amount'         => (float) $original['amount'],
                    'method_id'      => (int) $original['method_id'],
                    'reference'      => (string) $original['payment_no'],
                    'status'         => 'refunded',
                    'paid_at'        => date('Y-m-d H:i:s'),
                    'received_by'    => $actorUserId,
                    'notes'          => $reason,
                ]);

                if ($refundId <= 0) {
                    throw new RefundException('insert_failed', $paymentId);
                }

                // --- 5. Recalc invoice & reservation money (uses net sum) ---
                $newPaid    = round($this->payments->sumPaidByReservation($reservationId), 2);
                $totalDue   = $invoice !== null
                    ? round((float) $invoice['total_amount'], 2)
                    : round((float) $reservation['total_amount'], 2);
                $newBalance = round(max(0.0, $totalDue - $newPaid), 2);

                if ($invoiceId !== null) {
                    $this->invoices->update($invoiceId, [
                        'paid_amount'    => $newPaid,
                        'balance_amount' => $newBalance,
                    ]);
                }

                // --- 6. Recalc reservation money ---
                $this->reservations->update($reservationId, [
                    'paid_amount'    => $newPaid,
                    'balance_amount' => $newBalance,
                ]);

                // --- 7. Return fresh state ---
                return [
                    'ok'          => true,
                    'refund'      => $this->payments->findByIdWithMeta($refundId) ?? [],
                    'invoice'     => $invoiceId !== null
                        ? ($this->invoices->findByIdWithMeta($invoiceId) ?? [])
                        : [],
                    'reservation' => $this->reservations->findByIdWithMeta($reservationId) ?? [],
                ];
            });

            // Audit OUTSIDE the transaction so audit failure can't roll back money
            if (!empty($result['ok'])) {
                $refundId   = (int) ($result['refund']['id'] ?? 0);
                $refundNo   = (string) ($result['refund']['payment_no'] ?? '');
                $originalNo = (string) ($result['refund']['reference'] ?? '');
                $amt        = (float) ($result['refund']['amount'] ?? 0);
                $this->audit->log(
                    $actorUserId,
                    'payments',
                    'payment.refund',
                    $refundId > 0 ? $refundId : null,
                    "Refunded payment {$originalNo} → {$refundNo}: " . number_format($amt, 2) . ' ETB'
                );
            }

            return $result;

        } catch (RefundException $e) {
            return ['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'reason' => 'exception', 'message' => $e->getMessage()];
        }
    }
}
