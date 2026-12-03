<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\CheckOutException;
use App\Repositories\InvoiceRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ReservationRepository;
use App\Repositories\RoomRepository;

/**
 * CheckOutService
 * =========================================================
 * Ends an active stay, computes the final bill, generates
 * an invoice, and frees the room.
 *
 * Audited since Phase 26: after the transaction commits, a
 * reservation.checkout audit row is written (best-effort,
 * outside the transaction).
 * =========================================================
 */
final class CheckOutService
{
    private Database $db;
    private ReservationRepository $reservations;
    private RoomRepository $rooms;
    private InvoiceRepository $invoices;
    private AuditService $audit;
    private PaymentRepository $payments;

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?RoomRepository $rooms = null,
        ?InvoiceRepository $invoices = null,
        ?AuditService $audit = null,
        ?PaymentRepository $payments = null
    ) {
        $this->db           = Database::instance();
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
        $this->rooms        = $rooms        ?? new RoomRepository($this->db);
        $this->invoices     = $invoices     ?? new InvoiceRepository($this->db);
        $this->audit        = $audit        ?? new AuditService(null, $this->db);
        $this->payments     = $payments     ?? new PaymentRepository($this->db);
    }

    /**
     * @return array{ok:bool,reason?:string,message?:string,reservation?:array<string,mixed>,room?:array<string,mixed>,invoice?:array<string,mixed>}
     */
    public function checkOut(int $reservationId, int $actorUserId): array
    {
        try {
            $result = $this->db->transaction(function (Database $db) use ($reservationId, $actorUserId): array {
                // --- 1. Lock reservation ---
                $reservation = $this->lockReservation($reservationId);
                if ($reservation === null) {
                    throw new CheckOutException('not_found', $reservationId);
                }

                $status = (string) $reservation['status'];
                if ($status === 'checked_out') {
                    throw new CheckOutException('already_checked_out', $reservationId);
                }
                if ($status === 'cancelled') {
                    throw new CheckOutException('cancelled', $reservationId);
                }
                if ($status === 'no_show') {
                    throw new CheckOutException('no_show', $reservationId);
                }
                if ($status !== 'checked_in') {
                    throw new CheckOutException('not_checked_in', $reservationId);
                }

                $roomId = (int) $reservation['room_id'];

                $this->lockRoom($roomId);

                // --- 3. Compute final pricing from snapshots ---
                $roomRate       = (float) $reservation['room_rate'];
                $nights         = (int)   $reservation['nights'];
                $discount       = (float) $reservation['discount_amount'];
                $taxPercent     = (float) $reservation['tax_percent'];
                $servicePercent = (float) $reservation['service_percent'];

                $servicesTotal = $this->sumServicesForReservation($reservationId);
                $paidAmount    = $this->sumPaidForReservation($reservationId);

                $pricing = ReservationService::computePricing(
                    roomRate: $roomRate,
                    nights: $nights,
                    discount: $discount,
                    taxPercent: $taxPercent,
                    servicePercent: $servicePercent,
                    servicesTotal: $servicesTotal
                );

                $totalAmount   = $pricing['total_amount'];
                $balanceAmount = round($totalAmount - $paidAmount, 2);

                // --- 4. Create invoice ---
                $existingInvoice = $this->invoices->findByReservationId($reservationId);

                if ($existingInvoice !== null) {
                    $invoiceNo = (string) $existingInvoice['invoice_no'];
                    $invoiceId = (int) $existingInvoice['id'];
                    $this->invoices->update($invoiceId, [
                        'subtotal'        => $pricing['subtotal'],
                        'discount_amount' => $discount,
                        'tax_amount'      => $pricing['tax_amount'],
                        'service_amount'  => $pricing['service_amount'],
                        'total_amount'    => $totalAmount,
                        'paid_amount'     => $paidAmount,
                        'balance_amount'  => $balanceAmount,
                        'issued_at'       => date('Y-m-d H:i:s'),
                        'issued_by'       => $actorUserId,
                    ]);
                } else {
                    $invoiceNo = $this->invoices->generateInvoiceNo();
                    $invoiceId = $this->invoices->insert([
                        'invoice_no'      => $invoiceNo,
                        'reservation_id'  => $reservationId,
                        'subtotal'        => $pricing['subtotal'],
                        'discount_amount' => $discount,
                        'tax_amount'      => $pricing['tax_amount'],
                        'service_amount'  => $pricing['service_amount'],
                        'total_amount'    => $totalAmount,
                        'paid_amount'     => $paidAmount,
                        'balance_amount'  => $balanceAmount,
                        'issued_at'       => date('Y-m-d H:i:s'),
                        'issued_by'       => $actorUserId,
                    ]);
                }

                if ($invoiceId <= 0) {
                    throw new CheckOutException('invoice_failed', $reservationId);
                }

                $now = date('Y-m-d H:i:s');
                $this->reservations->update($reservationId, [
                    'status'              => 'checked_out',
                    'actual_check_out_at' => $now,
                    'checked_out_by'      => $actorUserId,
                    'subtotal'            => $pricing['subtotal'],
                    'tax_amount'          => $pricing['tax_amount'],
                    'service_amount'      => $pricing['service_amount'],
                    'total_amount'        => $totalAmount,
                    'paid_amount'         => $paidAmount,
                    'balance_amount'      => $balanceAmount,
                ]);

                $this->rooms->update($roomId, [
                    'status'              => 'available',
                    'housekeeping_status' => 'dirty',
                ]);

                $this->requestHousekeepingCleaning($roomId, $actorUserId);

                $updatedReservation = $this->reservations->findByIdWithMeta($reservationId);
                $updatedRoom        = $this->rooms->findByIdWithRelations($roomId);
                $invoice            = $this->invoices->findByIdWithMeta($invoiceId);

                return [
                    'ok'          => true,
                    'reservation' => $updatedReservation ?? [],
                    'room'        => $updatedRoom ?? [],
                    'invoice'     => $invoice ?? [],
                ];
            });

            if (!empty($result['ok'])) {
                $resNo   = (string) ($result['reservation']['reservation_no'] ?? '');
                $invNo   = (string) ($result['invoice']['invoice_no'] ?? '');
                $balance = (float) ($result['invoice']['balance_amount'] ?? 0);
                $desc    = "Checked out {$resNo} (invoice {$invNo})";
                if ($balance > 0.01) {
                    $desc .= ' — outstanding ' . number_format($balance, 2) . ' ETB';
                }
                $this->audit->log(
                    $actorUserId,
                    'reservations',
                    'reservation.checkout',
                    $reservationId,
                    $desc
                );
            }

            return $result;
        } catch (CheckOutException $e) {
            return ['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'reason' => 'exception', 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{ok:bool, reason:?string, message:?string}
     */
    public function canCheckOut(int $reservationId): array
    {
        $reservation = $this->reservations->findById($reservationId);
        if ($reservation === null) {
            return ['ok' => false, 'reason' => 'not_found', 'message' => null];
        }

        $status = (string) $reservation['status'];
        return match ($status) {
            'checked_in'  => ['ok' => true,  'reason' => null, 'message' => null],
            'checked_out' => ['ok' => false, 'reason' => 'already_checked_out', 'message' => null],
            'cancelled'   => ['ok' => false, 'reason' => 'cancelled', 'message' => null],
            'no_show'     => ['ok' => false, 'reason' => 'no_show', 'message' => null],
            default       => ['ok' => false, 'reason' => 'not_checked_in', 'message' => null],
        };
    }

    private function lockReservation(int $reservationId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
            [$reservationId]
        );
    }

    private function lockRoom(int $roomId): void
    {
        $row = $this->db->fetchOne(
            'SELECT id FROM rooms WHERE id = ? FOR UPDATE',
            [$roomId]
        );
        if ($row === null) {
            throw new \RuntimeException("Cannot lock room {$roomId}: not found.");
        }
    }

    private function sumServicesForReservation(int $reservationId): float
    {
        return (float) $this->db->fetchValue(
            'SELECT COALESCE(SUM(amount), 0)
               FROM reservation_services
              WHERE reservation_id = ?',
            [$reservationId],
            0.0
        );
    }

    private function sumPaidForReservation(int $reservationId): float
    {
        return $this->payments->sumPaidByReservation($reservationId);
    }

    private function requestHousekeepingCleaning(int $roomId, int $actorUserId): void
    {
        try {
            (new HousekeepingService())->requestCleaning(
                $roomId,
                $actorUserId,
                null,
                'checkout'
            );
        } catch (\Throwable $e) {
            @file_put_contents(
                LOG_PATH . '/php-errors.log',
                '[' . date('Y-m-d H:i:s') . '] HK task creation after checkout failed: '
                    . $e->getMessage() . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        }
    }
}
