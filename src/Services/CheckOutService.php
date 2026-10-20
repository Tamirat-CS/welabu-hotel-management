<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\CheckOutException;
use App\Repositories\InvoiceRepository;
use App\Repositories\ReservationRepository;
use App\Repositories\RoomRepository;

/**
 * CheckOutService
 * =========================================================
 * Ends an active stay, computes the final bill, generates
 * an invoice, and frees the room.
 *
 * All work happens in one transaction:
 *   1. Lock reservation (FOR UPDATE)
 *   2. Lock room (FOR UPDATE)
 *   3. Validate state (must be 'checked_in')
 *   4. Compute final pricing from stored snapshots:
 *        - reservation.room_rate, nights
 *        - reservation.tax_percent, service_percent, discount_amount
 *        - SUM(reservation_services.amount)
 *        - SUM(payments.amount WHERE status IN paid/partially_paid)
 *   5. Insert invoice (INV-YYYY-NNNN)
 *   6. Update reservation: status=checked_out, actual_check_out_at,
 *      checked_out_by, and money fields
 *   7. Update room: status=available, housekeeping_status=dirty
 *   8. Auto-create a pending cleaning task (Phase 22)
 *
 * Result:
 *   ['ok' => true,  'reservation' => array, 'room' => array, 'invoice' => array]
 *   ['ok' => false, 'reason' => string, 'message' => string]
 * =========================================================
 */
final class CheckOutService
{
    private Database $db;
    private ReservationRepository $reservations;
    private RoomRepository $rooms;
    private InvoiceRepository $invoices;

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?RoomRepository $rooms = null,
        ?InvoiceRepository $invoices = null
    ) {
        $this->db           = Database::instance();
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
        $this->rooms        = $rooms        ?? new RoomRepository($this->db);
        $this->invoices     = $invoices     ?? new InvoiceRepository($this->db);
    }

    /**
     * Perform a check-out.
     *
     * @return array{
     *   ok: bool,
     *   reason?: string,
     *   message?: string,
     *   reservation?: array<string,mixed>,
     *   room?: array<string,mixed>,
     *   invoice?: array<string,mixed>
     * }
     */
    public function checkOut(int $reservationId, int $actorUserId): array
    {
        try {
            return $this->db->transaction(function (Database $db) use ($reservationId, $actorUserId): array {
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

                // --- 2. Lock room ---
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

                // --- 5. Update reservation ---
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

                // --- 6. Free the room ---
                $this->rooms->update($roomId, [
                    'status'              => 'available',
                    'housekeeping_status' => 'dirty',
                ]);

                // --- 7. Auto-create a cleaning task (Phase 22) ---
                $this->requestHousekeepingCleaning($roomId, $actorUserId);

                // --- 8. Return fresh state ---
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
        } catch (CheckOutException $e) {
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
     * Preflight check: can this reservation be checked out?
     *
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

    // =================================================================
    // Internals
    // =================================================================

    /**
     * @return array<string,mixed>|null
     */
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
        return (float) $this->db->fetchValue(
            "SELECT COALESCE(SUM(amount), 0)
               FROM payments
              WHERE reservation_id = ?
                AND status IN ('paid', 'partially_paid')",
            [$reservationId],
            0.0
        );
    }

    /**
     * Phase 22 — auto-create a cleaning task after checkout.
     *
     * Best-effort: a housekeeping failure must never fail the checkout.
     * The room is already marked dirty above, which is the state that
     * matters operationally; the task row is audit.
     */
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
