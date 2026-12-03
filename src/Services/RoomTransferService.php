<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\RoomTransferException;
use App\Repositories\InvoiceRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ReservationRepository;
use App\Repositories\ReservationServiceRepository;
use App\Repositories\RoomRepository;
use App\Repositories\RoomTransferRepository;

/**
 * RoomTransferService
 * =========================================================
 * Move a checked-in guest from their current room to a
 * different room mid-stay.
 *
 * Transaction steps:
 *   1. Lock reservation, validate status = 'checked_in'
 *   2. Lock old room + new room (FOR UPDATE)
 *   3. Validate new room: active, available, clean, different
 *   4. Overlap check on new room
 *   5. Update old room → available/dirty
 *     5b. Auto-create a cleaning task for the old room (Phase 22)
 *   6. Update new room → occupied
 *   7. Update reservation room + rate
 *   8. Recompute money via ReservationService::computePricing()
 *   9. Update invoice money if exists
 *  10. Insert audit row into room_transfers
 *
 * Audited since Phase 26: after the transfer transaction commits,
 * a transfer.create audit row is written (best-effort, outside
 * the money transaction).
 * =========================================================
 */
final class RoomTransferService
{
    private Database $db;
    private ReservationRepository $reservations;
    private RoomRepository $rooms;
    private InvoiceRepository $invoices;
    private PaymentRepository $payments;
    private ReservationServiceRepository $lines;
    private RoomTransferRepository $transfers;
    private AuditService $audit;

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?RoomRepository $rooms = null,
        ?InvoiceRepository $invoices = null,
        ?PaymentRepository $payments = null,
        ?ReservationServiceRepository $lines = null,
        ?RoomTransferRepository $transfers = null,
        ?AuditService $audit = null
    ) {
        $this->db           = Database::instance();
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
        $this->rooms        = $rooms        ?? new RoomRepository($this->db);
        $this->invoices     = $invoices     ?? new InvoiceRepository($this->db);
        $this->payments     = $payments     ?? new PaymentRepository($this->db);
        $this->lines        = $lines        ?? new ReservationServiceRepository($this->db);
        $this->transfers    = $transfers    ?? new RoomTransferRepository($this->db);
        $this->audit        = $audit        ?? new AuditService(null, $this->db);
    }

    /**
     * @return array{
     *   ok:bool, reason?:string, message?:string,
     *   reservation?:array<string,mixed>,
     *   old_room?:array<string,mixed>,
     *   new_room?:array<string,mixed>,
     *   transfer?:array<string,mixed>,
     *   price_delta?:float
     * }
     */
    public function transfer(
        int $reservationId,
        int $newRoomId,
        string $reason,
        int $actorUserId
    ): array {
        try {
            $result = $this->db->transaction(function (Database $db) use (
                $reservationId, $newRoomId, $reason, $actorUserId
            ): array {

                // --- 1. Lock reservation ---
                $reservation = $db->fetchOne(
                    'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
                    [$reservationId]
                );
                if ($reservation === null) {
                    throw new RoomTransferException('not_found', $reservationId);
                }
                if ((string) $reservation['status'] !== 'checked_in') {
                    throw new RoomTransferException('invalid_status', $reservationId);
                }

                $oldRoomId = (int) $reservation['room_id'];
                $checkIn   = (string) $reservation['check_in_date'];
                $checkOut  = (string) $reservation['check_out_date'];
                $nights    = (int) $reservation['nights'];

                // --- 2. Validate inputs ---
                if ($newRoomId === $oldRoomId) {
                    throw new RoomTransferException('same_room', $reservationId);
                }
                $reason = trim($reason);
                if ($reason === '') {
                    throw new RoomTransferException('invalid_reason', $reservationId);
                }

                // --- 3. Lock old + new rooms ---
                $oldRoom = $db->fetchOne(
                    'SELECT * FROM rooms WHERE id = ? FOR UPDATE',
                    [$oldRoomId]
                );
                if ($oldRoom === null) {
                    throw new RoomTransferException('room_not_found', $reservationId);
                }

                $newRoom = $db->fetchOne(
                    'SELECT * FROM rooms WHERE id = ? FOR UPDATE',
                    [$newRoomId]
                );
                if ($newRoom === null) {
                    throw new RoomTransferException('room_not_found', $reservationId);
                }
                if ((int) $newRoom['is_active'] !== 1) {
                    throw new RoomTransferException('room_not_available', $reservationId);
                }
                if ((string) $newRoom['status'] !== 'available') {
                    throw new RoomTransferException('room_not_available', $reservationId);
                }
                if (!in_array((string) $newRoom['housekeeping_status'], ['clean', 'inspected'], true)) {
                    throw new RoomTransferException('room_dirty', $reservationId);
                }

                // --- 4. Overlap check ---
                if ($this->reservations->hasOverlap($newRoomId, $checkIn, $checkOut, $reservationId)) {
                    throw new RoomTransferException('overlap', $reservationId);
                }

                // --- 5. New rate ---
                $newRoomTypeId = (int) $newRoom['room_type_id'];
                $newRate       = (float) $db->fetchValue(
                    'SELECT base_price FROM room_types WHERE id = ?',
                    [$newRoomTypeId],
                    0.0
                );
                if ($newRate <= 0) {
                    $newRate = (float) $reservation['room_rate'];
                }
                $fromRate = (float) $reservation['room_rate'];

                // --- 6. Update old room ---
                $this->rooms->update($oldRoomId, [
                    'status'              => 'available',
                    'housekeeping_status' => 'dirty',
                ]);

                // --- 6b. Auto-create a cleaning task for the old room (Phase 22) ---
                $this->requestHousekeepingCleaning($oldRoomId, $actorUserId);

                // --- 7. Update new room ---
                $this->rooms->update($newRoomId, [
                    'status' => 'occupied',
                ]);

                // --- 8. Update reservation ---
                $this->reservations->update($reservationId, [
                    'room_id'      => $newRoomId,
                    'room_type_id' => $newRoomTypeId,
                    'room_rate'    => $newRate,
                ]);

                // --- 9. Recompute money ---
                $discount       = (float) $reservation['discount_amount'];
                $taxPercent     = (float) $reservation['tax_percent'];
                $servicePercent = (float) $reservation['service_percent'];

                $servicesTotal = $this->lines->sumByReservation($reservationId);
                $paidAmount    = $this->payments->sumPaidByReservation($reservationId);

                $pricing = ReservationService::computePricing(
                    roomRate:       $newRate,
                    nights:         $nights,
                    discount:       $discount,
                    taxPercent:     $taxPercent,
                    servicePercent: $servicePercent,
                    servicesTotal:  $servicesTotal
                );

                $totalAmount   = $pricing['total_amount'];
                $balanceAmount = round($totalAmount - $paidAmount, 2);

                $this->reservations->update($reservationId, [
                    'subtotal'       => $pricing['subtotal'],
                    'tax_amount'     => $pricing['tax_amount'],
                    'service_amount' => $pricing['service_amount'],
                    'total_amount'   => $totalAmount,
                    'paid_amount'    => $paidAmount,
                    'balance_amount' => $balanceAmount,
                ]);

                // --- 10. Update invoice if exists ---
                $invoice = $this->invoices->findByReservationId($reservationId);
                if ($invoice !== null) {
                    $this->invoices->update((int) $invoice['id'], [
                        'subtotal'       => $pricing['subtotal'],
                        'tax_amount'     => $pricing['tax_amount'],
                        'service_amount' => $pricing['service_amount'],
                        'total_amount'   => $totalAmount,
                        'paid_amount'    => $paidAmount,
                        'balance_amount' => $balanceAmount,
                    ]);
                }

                // --- 11. Insert audit row ---
                $priceDelta = round(($newRate - $fromRate) * $nights, 2);

                $transferId = $this->transfers->insert([
                    'reservation_id' => $reservationId,
                    'from_room_id'   => $oldRoomId,
                    'to_room_id'     => $newRoomId,
                    'from_rate'      => $fromRate,
                    'to_rate'        => $newRate,
                    'price_delta'    => $priceDelta,
                    'reason'         => $reason,
                    'transferred_by' => $actorUserId,
                    'transferred_at' => date('Y-m-d H:i:s'),
                ]);

                if ($transferId <= 0) {
                    throw new RoomTransferException('insert_failed', $reservationId);
                }

                return [
                    'ok'          => true,
                    'reservation' => $this->reservations->findByIdWithMeta($reservationId) ?? [],
                    'old_room'    => $this->rooms->findByIdWithRelations($oldRoomId) ?? [],
                    'new_room'    => $this->rooms->findByIdWithRelations($newRoomId) ?? [],
                    'transfer'    => $this->transfers->findById($transferId) ?? [],
                    'price_delta' => $priceDelta,
                ];
            });

            // Audit OUTSIDE the transaction so audit failure can't roll back the transfer
            if (!empty($result['ok'])) {
                $transferId = (int) ($result['transfer']['id'] ?? 0);
                $oldNo      = (string) ($result['old_room']['room_number'] ?? '?');
                $newNo      = (string) ($result['new_room']['room_number'] ?? '?');
                $delta      = (float) ($result['price_delta'] ?? 0);
                $deltaStr   = ($delta >= 0 ? '+' : '') . number_format($delta, 2);
                $this->audit->log(
                    $actorUserId,
                    'reservations',
                    'transfer.create',
                    $transferId > 0 ? $transferId : null,
                    "Transferred reservation #{$reservationId}: room {$oldNo} → {$newNo} (delta {$deltaStr})"
                );
            }

            return $result;

        } catch (RoomTransferException $e) {
            return ['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'reason' => 'exception', 'message' => $e->getMessage()];
        }
    }

    /**
     * List transfer candidates for a reservation:
     * active + available + clean rooms, excluding current room,
     * with no overlapping reservations for the stay dates.
     *
     * @return array<int,array<string,mixed>>
     */
    public function availableRoomsFor(int $reservationId): array
    {
        $reservation = $this->reservations->findById($reservationId);
        if ($reservation === null) {
            return [];
        }

        $currentRoomId = (int) $reservation['room_id'];
        $checkIn       = (string) $reservation['check_in_date'];
        $checkOut      = (string) $reservation['check_out_date'];

        $rooms = $this->db->fetchAll(
            "SELECT r.id, r.room_number, r.room_type_id,
                    rt.name AS room_type_name,
                    rt.base_price,
                    r.status, r.housekeeping_status
               FROM rooms r
               JOIN room_types rt ON rt.id = r.room_type_id
              WHERE r.is_active = 1
                AND r.status = 'available'
                AND r.housekeeping_status IN ('clean', 'inspected')
                AND r.id <> ?
              ORDER BY CAST(r.room_number AS UNSIGNED), r.room_number ASC",
            [$currentRoomId]
        );

        $available = [];
        foreach ($rooms as $row) {
            if (!$this->reservations->hasOverlap((int) $row['id'], $checkIn, $checkOut, $reservationId)) {
                $available[] = $row;
            }
        }
        return $available;
    }

    // =================================================================
    // Phase 22 — housekeeping hook
    // =================================================================

    /**
     * Auto-create a cleaning task for the vacated room.
     *
     * Best-effort: a housekeeping failure must never fail the transfer.
     */
    private function requestHousekeepingCleaning(int $roomId, int $actorUserId): void
    {
        try {
            (new HousekeepingService())->requestCleaning(
                $roomId,
                $actorUserId,
                null,
                'transfer'
            );
        } catch (\Throwable $e) {
            @file_put_contents(
                LOG_PATH . '/php-errors.log',
                '[' . date('Y-m-d H:i:s') . '] HK task creation after transfer failed: '
                    . $e->getMessage() . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        }
    }
}
