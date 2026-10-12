<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\ReservationRepository;

/**
 * AvailabilityService
 * =========================================================
 * Answers: "Which rooms are available for these dates?"
 *
 * Read-only. No writes. Safe to call from anywhere.
 *
 * Availability rules:
 *   - Room must be active (is_active = 1)
 *   - Room must NOT be in 'maintenance' or 'out_of_service'
 *   - Room type must accommodate the requested adults + children
 *   - Room must have NO overlapping reservation with a blocking status
 *     (pending, confirmed, checked_in)
 *
 * Note: 'reserved' and 'occupied' room STATUSES on the rooms table
 * do NOT by themselves block availability — the reservations table
 * is the source of truth. A room marked 'occupied' from an old
 * reservation may still be free for future dates.
 * =========================================================
 */
final class AvailabilityService
{
    private Database $db;
    private ReservationRepository $reservations;

    public function __construct(?ReservationRepository $reservations = null)
    {
        $this->db           = Database::instance();
        $this->reservations = $reservations ?? new ReservationRepository($this->db);
    }

    // =================================================================
    // Public API
    // =================================================================

    /**
     * Find all rooms available for the given date range and guest count.
     *
     * Optional filters:
     *   'room_type_id'  — restrict to one room type
     *   'floor_id'      — restrict to one floor
     *   'include_room_id' — consider this room available even if it has
     *                        an overlapping reservation (used when editing
     *                        an existing reservation and re-checking)
     *   'exclude_reservation_id' — ignore a specific reservation when
     *                              checking overlaps (the one being edited)
     *
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function findAvailableRooms(
        string $checkIn,
        string $checkOut,
        int $adults = 1,
        int $children = 0,
        array $filters = []
    ): array {
        if (!$this->isValidRange($checkIn, $checkOut)) {
            return [];
        }

        $nights = $this->calculateNights($checkIn, $checkOut);
        if ($nights < 1) {
            return [];
        }

        $params = [];

        // --- Base query ---
        $sql = "
            SELECT
                r.id,
                r.room_number,
                r.floor_id,
                r.room_type_id,
                r.status,
                r.housekeeping_status,
                f.floor_number,
                f.name        AS floor_name,
                rt.code       AS room_type_code,
                rt.name       AS room_type_name,
                rt.base_price AS base_price,
                rt.capacity_adults,
                rt.capacity_children
            FROM rooms r
            JOIN floors     f  ON f.id  = r.floor_id
            JOIN room_types rt ON rt.id = r.room_type_id
            WHERE r.is_active = 1
              AND r.status NOT IN ('maintenance', 'out_of_service')
              AND rt.capacity_adults   >= ?
              AND rt.capacity_children >= ?
        ";

        $params[] = $adults;
        $params[] = $children;

        // --- Optional filters ---
        if (!empty($filters['room_type_id'])) {
            $sql .= ' AND r.room_type_id = ?';
            $params[] = (int) $filters['room_type_id'];
        }

        if (!empty($filters['floor_id'])) {
            $sql .= ' AND r.floor_id = ?';
            $params[] = (int) $filters['floor_id'];
        }

        // --- Exclude rooms with overlapping blocking reservations ---
        $blocking = ReservationRepository::BLOCKING_STATUSES;
        $placeholders = implode(',', array_fill(0, count($blocking), '?'));

        $sql .= "
              AND NOT EXISTS (
                  SELECT 1
                    FROM reservations res
                   WHERE res.room_id = r.id
                     AND res.status IN ($placeholders)
                     AND res.check_in_date  < ?
                     AND res.check_out_date > ?
        ";

        $params = array_merge($params, $blocking, [$checkOut, $checkIn]);

        // Allow a specific reservation to be ignored (for edits)
        if (!empty($filters['exclude_reservation_id'])) {
            $sql .= ' AND res.id <> ?';
            $params[] = (int) $filters['exclude_reservation_id'];
        }

        $sql .= ')';

        // --- Keep currently-selected room visible even if blocked (update flow) ---
        if (!empty($filters['include_room_id'])) {
            $sql = '(' . $sql . ') OR r.id = ' . (int) $filters['include_room_id'];
            $sql = "SELECT * FROM ($sql) AS avail ORDER BY room_number ASC";
        } else {
            $sql .= ' ORDER BY CAST(r.room_number AS UNSIGNED), r.room_number ASC';
        }

        $rows = $this->db->fetchAll($sql, $params);

        // --- Attach rate + nights to each row ---
        foreach ($rows as &$row) {
            $row['nights']      = $nights;
            $row['total_price'] = round((float) $row['base_price'] * $nights, 2);
        }
        unset($row);

        return $rows;
    }

    /**
     * Is a specific room available for the given date range?
     */
    public function isRoomAvailable(
        int $roomId,
        string $checkIn,
        string $checkOut,
        ?int $excludeReservationId = null
    ): bool {
        if (!$this->isValidRange($checkIn, $checkOut)) {
            return false;
        }

        // Room must exist and be in a bookable state
        $room = $this->db->fetchOne(
            "SELECT id, status, is_active
               FROM rooms
              WHERE id = ?
              LIMIT 1",
            [$roomId]
        );

        if ($room === null) {
            return false;
        }

        if ((int) $room['is_active'] !== 1) {
            return false;
        }

        $status = (string) $room['status'];
        if ($status === 'maintenance' || $status === 'out_of_service') {
            return false;
        }

        // No overlapping blocking reservation
        return !$this->reservations->hasOverlap(
            $roomId,
            $checkIn,
            $checkOut,
            $excludeReservationId
        );
    }

    /**
     * Suggest alternative rooms when the requested room isn't available.
     * Strategy: same room type first (ordered by room number), then other
     * room types ordered by price proximity to the requested one.
     *
     * @return array<int,array<string,mixed>>
     */
    public function suggestAlternativeRooms(
        int $requestedRoomId,
        string $checkIn,
        string $checkOut,
        int $adults = 1,
        int $children = 0,
        int $limit = 5
    ): array {
        $requested = $this->db->fetchOne(
            'SELECT id, room_type_id, floor_id, room_number
               FROM rooms
              WHERE id = ?
              LIMIT 1',
            [$requestedRoomId]
        );
        if ($requested === null) {
            return [];
        }

        // Get all available rooms with the same capacity requirements
        $candidates = $this->findAvailableRooms($checkIn, $checkOut, $adults, $children);

        // Exclude the requested room itself
        $candidates = array_values(array_filter(
            $candidates,
            static fn (array $c): bool => (int) $c['id'] !== $requestedRoomId
        ));

        // Sort: same room type first, then same floor, then by room number
        usort($candidates, static function (array $a, array $b) use ($requested): int {
            $aSameType  = ((int) $a['room_type_id'] === (int) $requested['room_type_id']) ? 0 : 1;
            $bSameType  = ((int) $b['room_type_id'] === (int) $requested['room_type_id']) ? 0 : 1;
            if ($aSameType !== $bSameType) {
                return $aSameType <=> $bSameType;
            }
            $aSameFloor = ((int) $a['floor_id'] === (int) $requested['floor_id']) ? 0 : 1;
            $bSameFloor = ((int) $b['floor_id'] === (int) $requested['floor_id']) ? 0 : 1;
            if ($aSameFloor !== $bSameFloor) {
                return $aSameFloor <=> $bSameFloor;
            }
            return strcmp((string) $a['room_number'], (string) $b['room_number']);
        });

        return array_slice($candidates, 0, $limit);
    }

    /**
     * Short summary for a set of dates: how many rooms are available,
     * how many are blocked, and occupancy ratio.
     *
     * @return array{total:int, available:int, blocked:int, occupancy_pct:float}
     */
    public function summary(string $checkIn, string $checkOut): array
    {
        if (!$this->isValidRange($checkIn, $checkOut)) {
            return ['total' => 0, 'available' => 0, 'blocked' => 0, 'occupancy_pct' => 0.0];
        }

        $total = (int) $this->db->fetchValue(
            "SELECT COUNT(*)
               FROM rooms
              WHERE is_active = 1
                AND status NOT IN ('maintenance', 'out_of_service')",
            [],
            0
        );

        $available = count($this->findAvailableRooms($checkIn, $checkOut, 1, 0));
        $blocked   = max(0, $total - $available);

        return [
            'total'         => $total,
            'available'     => $available,
            'blocked'       => $blocked,
            'occupancy_pct' => $total > 0 ? round((($total - $available) / $total) * 100, 1) : 0.0,
        ];
    }

    // =================================================================
    // Helpers
    // =================================================================

    public function calculateNights(string $checkIn, string $checkOut): int
    {
        $in  = strtotime($checkIn);
        $out = strtotime($checkOut);
        if ($in === false || $out === false) {
            return 0;
        }
        $diff = (int) floor(($out - $in) / 86400);
        return max(0, $diff);
    }

    public function isValidRange(string $checkIn, string $checkOut): bool
    {
        $in  = strtotime($checkIn);
        $out = strtotime($checkOut);
        if ($in === false || $out === false) {
            return false;
        }
        return $out > $in;
    }
}
