<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * RoomRepository
 * =========================================================
 * Data access for the `rooms` table.
 *
 * Extends Repository with:
 *   - findAllWithRelations()  — rooms + floor + room type (join)
 *   - findByNumber()
 *   - activeRoomsForDropdown()
 *   - statusCounts()          — for dashboards
 *   - hasActiveReservations() — for safe-delete checks
 *   - searchAndFilter()       — for the list page
 * =========================================================
 */
final class RoomRepository extends Repository
{
    protected string $table = 'rooms';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'room_number',
        'floor_id',
        'room_type_id',
        'status',
        'housekeeping_status',
        'notes',
        'is_active',
    ];

    protected bool $timestamps = true;
    protected bool $softDelete = false;  // use is_active instead
    protected string $defaultOrder = 'room_number ASC';

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    /**
     * One room with joined floor + room type + active reservation info.
     *
     * @return array<string,mixed>|null
     */
    public function findByIdWithRelations(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT r.*,
                    f.floor_number,
                    f.name   AS floor_name,
                    rt.code  AS room_type_code,
                    rt.name  AS room_type_name,
                    rt.base_price AS room_type_price
               FROM rooms r
               JOIN floors f      ON f.id  = r.floor_id
               JOIN room_types rt ON rt.id = r.room_type_id
              WHERE r.id = ?
              LIMIT 1',
            [$id]
        );
    }

    /**
     * All rooms with joined floor + room type names.
     * Optional filters: floor_id, room_type_id, status, housekeeping_status.
     *
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function findAllWithRelations(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['floor_id'])) {
            $where[]  = 'r.floor_id = ?';
            $params[] = (int) $filters['floor_id'];
        }
        if (!empty($filters['room_type_id'])) {
            $where[]  = 'r.room_type_id = ?';
            $params[] = (int) $filters['room_type_id'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'r.status = ?';
            $params[] = (string) $filters['status'];
        }
        if (!empty($filters['housekeeping_status'])) {
            $where[]  = 'r.housekeeping_status = ?';
            $params[] = (string) $filters['housekeeping_status'];
        }
        if (!empty($filters['is_active']) && (int) $filters['is_active'] === 1) {
            $where[] = 'r.is_active = 1';
        }
        if (!empty($filters['q'])) {
            // search by number or room type name
            $where[]  = '(r.room_number LIKE ? OR rt.name LIKE ?)';
            $like     = '%' . $filters['q'] . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $sql = 'SELECT r.*,
                       f.floor_number,
                       f.name   AS floor_name,
                       rt.code  AS room_type_code,
                       rt.name  AS room_type_name,
                       rt.base_price AS room_type_price
                  FROM rooms r
                  JOIN floors f      ON f.id  = r.floor_id
                  JOIN room_types rt ON rt.id = r.room_type_id
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY CAST(r.room_number AS UNSIGNED), r.room_number ASC';

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Find room by unique room number.
     *
     * @return array<string,mixed>|null
     */
    public function findByNumber(string $roomNumber): ?array
    {
        return $this->findByOne('room_number', trim($roomNumber));
    }

    /**
     * Active rooms as id / number pairs for dropdowns.
     *
     * @return array<int,array<string,mixed>>
     */
    public function activeRoomsForDropdown(): array
    {
        return $this->db->fetchAll(
            'SELECT id, room_number, room_type_id, status
               FROM rooms
              WHERE is_active = 1
              ORDER BY CAST(room_number AS UNSIGNED), room_number ASC'
        );
    }

    /**
     * Count rooms grouped by status.
     *
     * @return array<string,int>
     */
    public function statusCounts(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT status, COUNT(*) AS cnt
               FROM rooms
              WHERE is_active = 1
              GROUP BY status'
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['status']] = (int) $row['cnt'];
        }
        return $map;
    }

    /**
     * Does any non-cancelled reservation reference this room?
     */
    public function hasActiveReservations(int $roomId): bool
    {
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*)
               FROM reservations
              WHERE room_id = ?
                AND status NOT IN ('cancelled', 'no_show')",
            [$roomId],
            0
        ) > 0;
    }
}
