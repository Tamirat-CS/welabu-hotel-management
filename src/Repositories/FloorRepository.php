<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * FloorRepository
 * =========================================================
 * Data access for the `floors` table.
 *
 * Inherits standard CRUD from Repository. Adds two helpers:
 *   - findByNumber(): lookup by unique floor number
 *   - hasRooms():    check if any rooms reference this floor
 * =========================================================
 */
final class FloorRepository extends Repository
{
    protected string $table = 'floors';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'floor_number',
        'name',
    ];

    protected bool $timestamps = false;   // floors table has no created_at/updated_at
    protected bool $softDelete = false;   // hard delete is fine for structural data
    protected string $defaultOrder = 'floor_number ASC';

    /**
     * Find a floor by its unique number.
     *
     * @return array<string,mixed>|null
     */
    public function findByNumber(int $floorNumber): ?array
    {
        return $this->findByOne('floor_number', $floorNumber);
    }

    /**
     * Does any room reference this floor?
     * Used to block deletion of a floor that still has rooms.
     */
    public function hasRooms(int $floorId): bool
    {
        $count = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM rooms WHERE floor_id = ?',
            [$floorId],
            0
        );
        return $count > 0;
    }

    /**
     * Count rooms on a given floor (used for display in the list view).
     */
    public function roomCount(int $floorId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM rooms WHERE floor_id = ?',
            [$floorId],
            0
        );
    }

    /**
     * Count rooms grouped by floor id, for list views that want
     * to avoid N+1 queries.
     *
     * @return array<int,int>  floor_id => room_count
     */
    public function roomCountsByFloor(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT floor_id, COUNT(*) AS cnt
               FROM rooms
              GROUP BY floor_id'
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['floor_id']] = (int) $row['cnt'];
        }
        return $map;
    }
}
