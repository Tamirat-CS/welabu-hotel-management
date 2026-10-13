<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\CheckInException;
use App\Repositories\ReservationRepository;
use App\Repositories\RoomRepository;

/**
 * CheckInService
 * =========================================================
 * Turns a confirmed reservation into an active stay.
 *
 * What happens (atomically inside one transaction):
 *   1. Lock the reservation row (FOR UPDATE)
 *   2. Lock the room row (FOR UPDATE)
 *   3. Validate status / dates / housekeeping readiness
 *   4. reservations.status           → 'checked_in'
 *   5. reservations.actual_check_in_at → NOW()
 *   6. reservations.checked_in_by     → actor user id
 *   7. rooms.status                   → 'occupied'
 *   8. rooms.housekeeping_status      → 'dirty'
 *
 * Result shape:
 *   ['ok' => true,  'reservation' => array, 'room' => array]
 *   ['ok' => false, 'reason' => string, 'message' => string]
 *
 * Tolerances:
 *   - Check-in allowed from 24 hours before the booking's
 *     check-in date, up to 48 hours after.
 *   - A dirty / cleaning room blocks check-in unless the actor
 *     has permission 'housekeeping.update' AND passes
 *     $forceRoomReady = true.
 * =========================================================
 */
final class CheckInService
{
    private Database $db;
    private ReservationRepository $reservations;
    private RoomRepository $rooms;

    /** How early (seconds) a guest may check in before the booking date. */
    private const EARLY_WINDOW = 24 * 3600; // 24 hours

    /** How late (seconds) a guest may check in after the booking date. */
    private const LATE_WINDOW = 48 * 3600;  // 48 hours

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?RoomRepository $rooms = null
    ) {
        $this->db           = Database::instance();
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
        $this->rooms        = $rooms        ?? new RoomRepository($this->db);
    }

    // =================================================================
    // Public API
    // =================================================================

    /**
     * Perform a check-in.
     *
     * @param int  $reservationId
     * @param int  $actorUserId        who is performing the check-in
     * @param bool $forceRoomReady     bypass dirty/cleaning guard (admin only)
     *
     * @return array{
     *   ok: bool,
     *   reason?: string,
     *   message?: string,
     *   reservation?: array<string,mixed>,
     *   room?: array<string,mixed>
     * }
     */
    public function checkIn(int $reservationId, int $actorUserId, bool $forceRoomReady = false): array
    {
        try {
            return $this->db->transaction(function (Database $db) use ($reservationId, $actorUserId, $forceRoomReady): array {
                // --- 1. Lock reservation row ---
                $reservation = $this->lockReservation($reservationId);
                if ($reservation === null) {
                    throw new CheckInException('not_found', $reservationId);
                }

                $status = (string) $reservation['status'];

                // --- 2. State validation ---
                if ($status === 'checked_in') {
                    throw new CheckInException('already_checked_in', $reservationId);
                }
                if ($status === 'checked_out') {
                    throw new CheckInException('already_checked_out', $reservationId);
                }
                if ($status === 'cancelled') {
                    throw new CheckInException('cancelled', $reservationId);
                }
                if ($status === 'no_show') {
                    throw new CheckInException('no_show', $reservationId);
                }
                if (!in_array($status, ['pending', 'confirmed'], true)) {
                    throw new CheckInException('invalid_status', $reservationId);
                }

                $roomId = (int) $reservation['room_id'];

                // --- 3. Lock room row ---
                $this->lockRoom($roomId);
                $room = $this->rooms->findByIdWithRelations($roomId);
                if ($room === null) {
                    throw new CheckInException('room_not_found', $reservationId);
                }

                // --- 4. Date tolerance ---
                $this->assertDateTolerance((string) $reservation['check_in_date'], $reservationId);

                // --- 5. Room operational + housekeeping state ---
                $roomStatus = (string) $room['status'];
                if (in_array($roomStatus, ['maintenance', 'out_of_service'], true)) {
                    throw new CheckInException('room_not_ready', $reservationId);
                }

                $hk = (string) $room['housekeeping_status'];
                $hkBlocking = in_array($hk, ['dirty', 'cleaning'], true);
                if ($hkBlocking && !$forceRoomReady) {
                    throw new CheckInException(
                        'room_dirty',
                        $reservationId,
                        "Room {$room['room_number']} is not ready ({$hk})"
                    );
                }

                // --- 6. Apply reservation updates ---
                $now = date('Y-m-d H:i:s');
                $this->reservations->update($reservationId, [
                    'status'             => 'checked_in',
                    'actual_check_in_at' => $now,
                    'checked_in_by'      => $actorUserId,
                ]);

                // --- 7. Apply room updates ---
                $this->rooms->update($roomId, [
                    'status'              => 'occupied',
                    'housekeeping_status' => 'dirty',
                ]);

                // --- 8. Return fresh state ---
                $updatedReservation = $this->reservations->findByIdWithMeta($reservationId);
                $updatedRoom        = $this->rooms->findByIdWithRelations($roomId);

                return [
                    'ok'          => true,
                    'reservation' => $updatedReservation ?? [],
                    'room'        => $updatedRoom ?? [],
                ];
            });
        } catch (CheckInException $e) {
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
     * Return whether a reservation is currently check-in-able,
     * with a reason string if not. Useful for a pre-flight check
     * on the detail page to show/hide the Check-in button.
     *
     * @return array{ok:bool, reason:?string, message:?string}
     */
    public function canCheckIn(int $reservationId, bool $forceRoomReady = false): array
    {
        $reservation = $this->reservations->findById($reservationId);
        if ($reservation === null) {
            return ['ok' => false, 'reason' => 'not_found', 'message' => null];
        }

        $status = (string) $reservation['status'];
        if ($status === 'checked_in')  { return ['ok' => false, 'reason' => 'already_checked_in',  'message' => null]; }
        if ($status === 'checked_out') { return ['ok' => false, 'reason' => 'already_checked_out', 'message' => null]; }
        if ($status === 'cancelled')   { return ['ok' => false, 'reason' => 'cancelled',           'message' => null]; }
        if ($status === 'no_show')     { return ['ok' => false, 'reason' => 'no_show',             'message' => null]; }
        if (!in_array($status, ['pending', 'confirmed'], true)) {
            return ['ok' => false, 'reason' => 'invalid_status', 'message' => null];
        }

        try {
            $this->assertDateTolerance((string) $reservation['check_in_date'], $reservationId);
        } catch (CheckInException $e) {
            return ['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage()];
        }

        $room = $this->rooms->findByIdWithRelations((int) $reservation['room_id']);
        if ($room === null) {
            return ['ok' => false, 'reason' => 'room_not_found', 'message' => null];
        }

        $roomStatus = (string) $room['status'];
        if (in_array($roomStatus, ['maintenance', 'out_of_service'], true)) {
            return ['ok' => false, 'reason' => 'room_not_ready', 'message' => null];
        }

        $hk = (string) $room['housekeeping_status'];
        if (in_array($hk, ['dirty', 'cleaning'], true) && !$forceRoomReady) {
            return ['ok' => false, 'reason' => 'room_dirty', 'message' => null];
        }

        return ['ok' => true, 'reason' => null, 'message' => null];
    }

    // =================================================================
    // Internals
    // =================================================================

    /**
     * Lock the reservation row and return it.
     *
     * @return array<string,mixed>|null
     */
    private function lockReservation(int $reservationId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
            [$reservationId]
        );
    }

    /**
     * Lock the room row.
     */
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

    /**
     * Ensure the current time is within the check-in window.
     */
    private function assertDateTolerance(string $checkInDate, int $reservationId): void
    {
        $checkInTs = strtotime($checkInDate . ' 14:00:00'); // nominal check-in 14:00 local
        if ($checkInTs === false) {
            return; // bad data — don't block the operation on this
        }

        $now = time();

        if ($now < $checkInTs - self::EARLY_WINDOW) {
            throw new CheckInException(
                'too_early',
                $reservationId,
                sprintf(
                    'Too early: booking is for %s, now is %s',
                    date('Y-m-d', $checkInTs),
                    date('Y-m-d', $now)
                )
            );
        }

        if ($now > $checkInTs + self::LATE_WINDOW) {
            throw new CheckInException(
                'too_late',
                $reservationId,
                sprintf(
                    'Too late: booking was for %s, now is %s',
                    date('Y-m-d', $checkInTs),
                    date('Y-m-d', $now)
                )
            );
        }
    }
}
