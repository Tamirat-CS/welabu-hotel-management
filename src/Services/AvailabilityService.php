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
 * Read-only. Does NOT take locks on its own — the caller
 * (ReservationService) is responsible for row-locking the room
 * before calling isRoomAvailable() when a write is imminent.
 *
 * Public methods:
 *   - findAvailableRooms()         full rows + rate + nights + total
 *   - findAvailableRoomIds()       just the ids (light)
 *   - isRoomAvailable()            single room check
 *   - checkOverlapsBatch()         map of room_id => has overlap
 *   - suggestAlternativeRooms()    fallback list for a specific room
 *   - summary()                    counts for a date range
 *   - calculateNights()            date math
 *   - isValidRange()               date sanity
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

        if (!empty($filters['room_type_id'])) {
            $sql .= ' AND r.room_type_id = ?';
            $params[] = (int) $filters['room_type_id'];
        }

        if (!empty($filters['floor_id'])) {
            $sql .= ' AND r.floor_id = ?';
            $params[] = (int) $filters['floor_id'];
        }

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

        if (!empty($filters['exclude_reservation_id'])) {
            $sql .= ' AND res.id <> ?';
            $params[] = (int) $filters['exclude_reservation_id'];
        }

        $sql .= ')';

        if (!empty($filters['include_room_id'])) {
            $sql = '(' . $sql . ') OR r.id = ' . (int) $filters['include_room_id'];
            $sql = "SELECT * FROM ($sql) AS avail ORDER BY room_number ASC";
        } else {
            $sql .= ' ORDER BY CAST(r.room_number AS UNSIGNED), r.room_number ASC';
        }

        $rows = $this->db->fetchAll($sql, $params);

        foreach ($rows as &$row) {
            $row['nights']      = $nights;
            $row['total_price'] = round((float) $row['base_price'] * $nights, 2);
        }
        unset($row);

        return $rows;
    }

    /**
     * Same filters as findAvailableRooms() but returns only the ids.
     * Lighter for the reservation form's room dropdown annotation.
     *
     * @param array<string,mixed> $filters
     * @return array<int,int>
     */
    public function findAvailableRoomIds(
        string $checkIn,
        string $checkOut,
        int $adults = 1,
        int $children = 0,
        array $filters = []
    ): array {
        if (!$this->isValidRange($checkIn, $checkOut)) {
            return [];
        }

        $params = [];

        $sql = "
            SELECT r.id
            FROM rooms r
            JOIN room_types rt ON rt.id = r.room_type_id
            WHERE r.is_active = 1
              AND r.status NOT IN ('maintenance', 'out_of_service')
              AND rt.capacity_adults   >= ?
              AND rt.capacity_children >= ?
        ";

        $params[] = $adults;
        $params[] = $children;

        if (!empty($filters['room_type_id'])) {
            $sql .= ' AND r.room_type_id = ?';
            $params[] = (int) $filters['room_type_id'];
        }

        if (!empty($filters['floor_id'])) {
            $sql .= ' AND r.floor_id = ?';
            $params[] = (int) $filters['floor_id'];
        }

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

        if (!empty($filters['exclude_reservation_id'])) {
            $sql .= ' AND res.id <> ?';
            $params[] = (int) $filters['exclude_reservation_id'];
        }

        $sql .= ') ORDER BY r.id ASC';

        $rows = $this->db->fetchAll($sql, $params);

        return array_map(static fn (array $r): int => (int) $r['id'], $rows);
    }

    /**
     * Map of room_id => has_overlap for the given date range.
     * Returns true when the room IS blocked by an overlapping reservation.
     * Useful for annotating dropdowns.
     *
     * @param array<int,int> $roomIds  optional — if empty, checks all rooms
     * @return array<int,bool>
     */
    public function checkOverlapsBatch(
        string $checkIn,
        string $checkOut,
        array $roomIds = [],
        ?int $excludeReservationId = null
    ): array {
        if (!$this->isValidRange($checkIn, $checkOut)) {
            return [];
        }

        $blocking = ReservationRepository::BLOCKING_STATUSES;
        $placeholders = implode(',', array_fill(0, count($blocking), '?'));

        $params = array_merge(
            $blocking,
            [$checkOut, $checkIn]
        );

        $sql = "
            SELECT res.room_id
              FROM reservations res
             WHERE res.status IN ($placeholders)
               AND res.check_in_date  < ?
               AND res.check_out_date > ?
        ";

        if (!empty($roomIds)) {
            $idPlaceholders = implode(',', array_fill(0, count($roomIds), '?'));
            $sql .= " AND res.room_id IN ($idPlaceholders)";
            $params = array_merge($params, array_map('intval', $roomIds));
        }

        if ($excludeReservationId !== null && $excludeReservationId > 0) {
            $sql .= ' AND res.id <> ?';
            $params[] = $excludeReservationId;
        }

        $rows = $this->db->fetchAll($sql, $params);

        $blocked = [];
        foreach ($rows as $row) {
            $blocked[(int) $row['room_id']] = true;
        }

        // If caller passed a list, fill in false for non-blocked rooms
        if (!empty($roomIds)) {
            $out = [];
            foreach ($roomIds as $rid) {
                $rid = (int) $rid;
                $out[$rid] = $blocked[$rid] ?? false;
            }
            return $out;
        }

        return $blocked;
    }

    /**
     * Is a specific room available for the given date range?
     *
     * Reads are non-locking by default. If $assumeLocked is true,
     * the caller asserts it already holds a FOR UPDATE lock on the
     * room row (from inside a transaction) — we skip additional
     * checks that would be redundant.
     */
    public function isRoomAvailable(
        int $roomId,
        string $checkIn,
        string $checkOut,
        ?int $excludeReservationId = null,
        bool $assumeLocked = false
    ): bool {
        if (!$this->isValidRange($checkIn, $checkOut)) {
            return false;
        }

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

        // hasOverlap already handles blocking statuses and excludes
        return !$this->reservations->hasOverlap(
            $roomId,
            $checkIn,
            $checkOut,
            $excludeReservationId
        );
    }

    /**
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

        $candidates = $this->findAvailableRooms($checkIn, $checkOut, $adults, $children);

        $candidates = array_values(array_filter(
            $candidates,
            static fn (array $c): bool => (int) $c['id'] !== $requestedRoomId
        ));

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
