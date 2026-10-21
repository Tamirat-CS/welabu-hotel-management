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
 * All work happens in one transaction:
 *   1. Lock the reservation row (FOR UPDATE)
 *   2. Lock the room row (FOR UPDATE)
 *   3. Validate status / dates / housekeeping readiness
 *   4. reservations.status           → 'checked_in'
 *   5. reservations.actual_check_in_at → NOW()
 *   6. reservations.checked_in_by     → actor user id
 *   7. rooms.status                   → 'occupied'
 *   8. rooms.housekeeping_status      → 'dirty'
 *
 * Audited since Phase 26: after the transaction commits, a
 * reservation.checkin audit row is written (best-effort,
 * outside the transaction).
 * =========================================================
 */
final class CheckInService
{
    private Database $db;
    private ReservationRepository $reservations;
    private RoomRepository $rooms;
    private AuditService $audit;

    private const EARLY_WINDOW = 24 * 3600;
    private const LATE_WINDOW  = 48 * 3600;

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?RoomRepository $rooms = null,
        ?AuditService $audit = null
    ) {
        $this->db           = Database::instance();
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
        $this->rooms        = $rooms        ?? new RoomRepository($this->db);
        $this->audit        = $audit        ?? new AuditService(null, $this->db);
    }

    /**
     * @return array{ok:bool,reason?:string,message?:string,reservation?:array<string,mixed>,room?:array<string,mixed>}
     */
    public function checkIn(int $reservationId, int $actorUserId, bool $forceRoomReady = false): array
    {
        try {
            $result = $this->db->transaction(function (Database $db) use ($reservationId, $actorUserId, $forceRoomReady): array {
                $reservation = $this->lockReservation($reservationId);
                if ($reservation === null) {
                    throw new CheckInException('not_found', $reservationId);
                }

                $status = (string) $reservation['status'];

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

                $this->lockRoom($roomId);
                $room = $this->rooms->findByIdWithRelations($roomId);
                if ($room === null) {
                    throw new CheckInException('room_not_found', $reservationId);
                }

                $this->assertDateTolerance((string) $reservation['check_in_date'], $reservationId);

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

                $now = date('Y-m-d H:i:s');
                $this->reservations->update($reservationId, [
                    'status'             => 'checked_in',
                    'actual_check_in_at' => $now,
                    'checked_in_by'      => $actorUserId,
                ]);

                $this->rooms->update($roomId, [
                    'status'              => 'occupied',
                    'housekeeping_status' => 'dirty',
                ]);

                $updatedReservation = $this->reservations->findByIdWithMeta($reservationId);
                $updatedRoom        = $this->rooms->findByIdWithRelations($roomId);

                return [
                    'ok'          => true,
                    'reservation' => $updatedReservation ?? [],
                    'room'        => $updatedRoom ?? [],
                ];
            });

            if (!empty($result['ok'])) {
                $resNo  = (string) ($result['reservation']['reservation_no'] ?? '');
                $roomNo = (string) ($result['room']['room_number'] ?? '');
                $this->audit->log(
                    $actorUserId,
                    'reservations',
                    'reservation.checkin',
                    $reservationId,
                    "Checked in {$resNo} to room {$roomNo}"
                );
            }

            return $result;
        } catch (CheckInException $e) {
            return ['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'reason' => 'exception', 'message' => $e->getMessage()];
        }
    }

    /**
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

    private function assertDateTolerance(string $checkInDate, int $reservationId): void
    {
        $checkInTs = strtotime($checkInDate . ' 14:00:00');
        if ($checkInTs === false) {
            return;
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
