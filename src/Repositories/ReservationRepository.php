<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * ReservationRepository
 * =========================================================
 * Data access for the `reservations` table.
 *
 * Includes:
 *   - Per-year reservation number sequence (RES-YYYY-NNNN)
 *   - Row-level locking for double-booking prevention
 *   - Overlap detection (half-open intervals)
 *   - Joined lookups (guest + room + room_type + creator)
 *   - Filtered list / search with pagination
 *   - Status counts and today's arrivals/departures
 *
 * Overlap math (half-open intervals):
 *   Two intervals [a_in, a_out) and [b_in, b_out) overlap iff:
 *       a_in < b_out  AND  b_in < a_out
 *   This allows same-day turnover.
 *
 * Concurrency:
 *   lockRoom() must be called inside a transaction before the
 *   overlap check to serialize concurrent bookings on the same room.
 * =========================================================
 */
final class ReservationRepository extends Repository
{
    protected string $table = 'reservations';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'reservation_no',
        'guest_id',
        'room_id',
        'room_type_id',
        'check_in_date',
        'check_out_date',
        'adults',
        'children',
        'nights',
        'room_rate',
        'discount_amount',
        'tax_percent',
        'service_percent',
        'subtotal',
        'tax_amount',
        'service_amount',
        'total_amount',
        'paid_amount',
        'balance_amount',
        'status',
        'booking_source',
        'notes',
        'actual_check_in_at',
        'actual_check_out_at',
        'checked_in_by',
        'checked_out_by',
        'created_by',
    ];

    protected bool $timestamps = true;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'created_at DESC';

    public const STATUSES = [
        'pending',
        'confirmed',
        'checked_in',
        'checked_out',
        'cancelled',
        'no_show',
    ];

    /** Statuses that still "hold" a room (block other bookings). */
    public const BLOCKING_STATUSES = [
        'pending',
        'confirmed',
        'checked_in',
    ];

    public const SOURCES = [
        'walk_in',
        'phone',
        'email',
        'website',
        'travel_agency',
        'online_platform',
        'other',
    ];

    // -----------------------------------------------------------------
    // Row-level locking (double-booking prevention)
    // -----------------------------------------------------------------

    /**
     * Acquire an exclusive row-level lock on a room.
     *
     * MUST be called inside an open transaction. After this returns,
     * no other transaction can insert a reservation for this room
     * until the caller commits or rolls back.
     *
     * Throws if the room does not exist.
     */
    public function lockRoom(int $roomId): void
    {
        $row = $this->db->fetchOne(
            'SELECT id FROM rooms WHERE id = ? FOR UPDATE',
            [$roomId]
        );

        if ($row === null) {
            throw new \RuntimeException("Cannot lock room {$roomId}: not found.");
        }
    }

    // -----------------------------------------------------------------
    // Reservation number sequence
    // -----------------------------------------------------------------

    /**
     * Generate the next reservation number for the current year.
     * Must be called inside a transaction.
     */
    public function generateReservationNo(): string
    {
        $prefix = 'RES-' . date('Y') . '-';

        $lastNumber = $this->db->fetchValue(
            'SELECT reservation_no
               FROM reservations
              WHERE reservation_no LIKE ?
              ORDER BY reservation_no DESC
              LIMIT 1
              FOR UPDATE',
            [$prefix . '%'],
            null
        );

        $nextSeq = 1;
        if (is_string($lastNumber) && $lastNumber !== '') {
            $parts   = explode('-', $lastNumber);
            $lastSeq = (int) end($parts);
            $nextSeq = $lastSeq + 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    // -----------------------------------------------------------------
    // Overlap / availability checks
    // -----------------------------------------------------------------

    /**
     * Return all reservations for a room that overlap with the proposed range.
     *
     * @return array<int,array<string,mixed>>
     */
    public function findOverlapping(
        int $roomId,
        string $checkIn,
        string $checkOut,
        ?int $excludeReservationId = null
    ): array {
        $placeholders = implode(',', array_fill(0, count(self::BLOCKING_STATUSES), '?'));

        $sql = "SELECT id, reservation_no, guest_id, room_id,
                       check_in_date, check_out_date, status
                  FROM reservations
                 WHERE room_id = ?
                   AND status IN ($placeholders)
                   AND check_in_date  < ?
                   AND check_out_date > ?";

        $params = array_merge(
            [$roomId],
            self::BLOCKING_STATUSES,
            [$checkOut, $checkIn]
        );

        if ($excludeReservationId !== null && $excludeReservationId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeReservationId;
        }

        $sql .= ' ORDER BY check_in_date ASC';

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Boolean convenience: is there any overlap for this room + range?
     */
    public function hasOverlap(
        int $roomId,
        string $checkIn,
        string $checkOut,
        ?int $excludeReservationId = null
    ): bool {
        return $this->findOverlapping($roomId, $checkIn, $checkOut, $excludeReservationId) !== [];
    }

    // -----------------------------------------------------------------
    // Lookups
    // -----------------------------------------------------------------

    /**
     * @return array<string,mixed>|null
     */
    public function findByNo(string $reservationNo): ?array
    {
        return $this->findByOne('reservation_no', strtoupper(trim($reservationNo)));
    }

    /**
     * Full reservation with guest, room, room type, and creator info.
     *
     * @return array<string,mixed>|null
     */
    public function findByIdWithMeta(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT r.*,
                    g.guest_no,
                    g.given_name,
                    g.father_name,
                    g.grandfather_name,
                    g.family_name,
                    g.phone        AS guest_phone,
                    g.email        AS guest_email,
                    g.nationality  AS guest_nationality,
                    rm.room_number,
                    rm.status      AS room_status,
                    f.floor_number,
                    rt.code        AS room_type_code,
                    rt.name        AS room_type_name,
                    rt.base_price  AS room_type_price,
                    c.full_name    AS created_by_name
               FROM reservations r
               JOIN guests     g  ON g.id  = r.guest_id
               JOIN rooms      rm ON rm.id = r.room_id
               JOIN floors     f  ON f.id  = rm.floor_id
               JOIN room_types rt ON rt.id = r.room_type_id
               LEFT JOIN users c  ON c.id  = r.created_by
              WHERE r.id = ?
              LIMIT 1',
            [$id]
        );
    }

    // -----------------------------------------------------------------
    // Search / list
    // -----------------------------------------------------------------

    /**
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function search(array $filters = [], int $limit = 20, int $offset = 0): array
    {
        [$where, $params] = $this->buildSearchWhere($filters);

        $sql = 'SELECT r.*,
                       g.guest_no,
                       g.given_name,
                       g.father_name,
                       g.grandfather_name,
                       g.family_name,
                       g.phone AS guest_phone,
                       rm.room_number,
                       rt.code AS room_type_code,
                       rt.name AS room_type_name
                  FROM reservations r
                  JOIN guests     g  ON g.id  = r.guest_id
                  JOIN rooms      rm ON rm.id = r.room_id
                  JOIN room_types rt ON rt.id = r.room_type_id
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY r.check_in_date DESC, r.created_at DESC
                 LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * @param array<string,mixed> $filters
     */
    public function countSearch(array $filters = []): int
    {
        [$where, $params] = $this->buildSearchWhere($filters);

        return (int) $this->db->fetchValue(
            'SELECT COUNT(*)
               FROM reservations r
               JOIN guests     g  ON g.id  = r.guest_id
               JOIN rooms      rm ON rm.id = r.room_id
               JOIN room_types rt ON rt.id = r.room_type_id
              WHERE ' . implode(' AND ', $where),
            $params,
            0
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function forGuest(int $guestId, int $limit = 20): array
    {
        return $this->db->fetchAll(
            'SELECT r.*,
                    rm.room_number,
                    rt.name AS room_type_name
               FROM reservations r
               JOIN rooms      rm ON rm.id = r.room_id
               JOIN room_types rt ON rt.id = r.room_type_id
              WHERE r.guest_id = ?
              ORDER BY r.check_in_date DESC
              LIMIT ' . (int) $limit,
            [$guestId]
        );
    }

    /**
     * Recent and active reservations for a given room, with guest names.
     *
     * @return array<int,array<string,mixed>>
     */
    public function forRoom(int $roomId, int $limit = 15): array
    {
        return $this->db->fetchAll(
            "SELECT r.*,
                    TRIM(CONCAT_WS(' ', NULLIF(g.given_name, ''), NULLIF(g.father_name, ''))) AS guest_name,
                    g.phone AS guest_phone
               FROM reservations r
               JOIN guests g ON g.id = r.guest_id
              WHERE r.room_id = ?
              ORDER BY
                CASE r.status
                    WHEN 'checked_in' THEN 1
                    WHEN 'confirmed'  THEN 2
                    WHEN 'pending'    THEN 3
                    ELSE 4
                END,
                r.check_in_date DESC
              LIMIT " . (int) $limit,
            [$roomId]
        );
    }

    // -----------------------------------------------------------------
    // Aggregates
    // -----------------------------------------------------------------

    /**
     * @return array<string,int>
     */
    public function statusCounts(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT status, COUNT(*) AS cnt
               FROM reservations
              GROUP BY status'
        );

        $out = array_fill_keys(self::STATUSES, 0);
        foreach ($rows as $row) {
            $out[(string) $row['status']] = (int) $row['cnt'];
        }
        return $out;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function arrivingToday(?string $asOf = null): array
    {
        $date = $asOf ?? date('Y-m-d');

        return $this->db->fetchAll(
            "SELECT r.*,
                    g.given_name, g.father_name, g.family_name,
                    rm.room_number,
                    rt.name AS room_type_name
               FROM reservations r
               JOIN guests     g  ON g.id  = r.guest_id
               JOIN rooms      rm ON rm.id = r.room_id
               JOIN room_types rt ON rt.id = r.room_type_id
              WHERE r.check_in_date = ?
                AND r.status IN ('pending', 'confirmed')
              ORDER BY r.reservation_no ASC",
            [$date]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function departingToday(?string $asOf = null): array
    {
        $date = $asOf ?? date('Y-m-d');

        return $this->db->fetchAll(
            "SELECT r.*,
                    g.given_name, g.father_name, g.family_name,
                    rm.room_number,
                    rt.name AS room_type_name
               FROM reservations r
               JOIN guests     g  ON g.id  = r.guest_id
               JOIN rooms      rm ON rm.id = r.room_id
               JOIN room_types rt ON rt.id = r.room_type_id
              WHERE r.check_out_date = ?
                AND r.status = 'checked_in'
              ORDER BY r.reservation_no ASC",
            [$date]
        );
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    /**
     * @param array<string,mixed> $filters
     * @return array{0:array<int,string>,1:array<int,mixed>}
     */
    private function buildSearchWhere(array $filters): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $where[]  = 'r.status = ?';
            $params[] = (string) $filters['status'];
        }

        if (!empty($filters['guest_id'])) {
            $where[]  = 'r.guest_id = ?';
            $params[] = (int) $filters['guest_id'];
        }

        if (!empty($filters['room_id'])) {
            $where[]  = 'r.room_id = ?';
            $params[] = (int) $filters['room_id'];
        }

        if (!empty($filters['date_from'])) {
            $where[]  = 'r.check_in_date >= ?';
            $params[] = (string) $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $where[]  = 'r.check_out_date <= ?';
            $params[] = (string) $filters['date_to'];
        }

        if (!empty($filters['q'])) {
            $like = '%' . $filters['q'] . '%';
            $where[] = '(
                r.reservation_no LIKE ?
                OR g.given_name    LIKE ?
                OR g.father_name   LIKE ?
                OR g.phone         LIKE ?
                OR rm.room_number  LIKE ?
            )';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        return [$where, $params];
    }
}
