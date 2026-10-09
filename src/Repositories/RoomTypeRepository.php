<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * RoomTypeRepository
 * =========================================================
 * Data access for the `room_types` table.
 *
 * Inherits standard CRUD from Repository. Adds:
 *   - findByCode()
 *   - activeList()          — id/name pairs for dropdowns
 *   - roomCountsByType()    — avoid N+1 in the list view
 *   - hasRooms()            — for safe-delete decisions
 *   - findWithTranslations() — localized name lookup
 * =========================================================
 */
final class RoomTypeRepository extends Repository
{
    protected string $table = 'room_types';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'code',
        'name',
        'description',
        'base_price',
        'capacity_adults',
        'capacity_children',
        'is_active',
    ];

    protected bool $timestamps = true;   // room_types has created_at / updated_at
    protected bool $softDelete = false;  // we use is_active instead
    protected string $defaultOrder = 'id ASC';

    /**
     * Find a room type by its stable code (e.g., 'STD').
     *
     * @return array<string,mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return $this->findByOne('code', strtoupper($code));
    }

    /**
     * Active room types as id => name pairs. For use in dropdowns.
     *
     * @return array<int,array<string,mixed>>
     */
    public function activeList(): array
    {
        return $this->db->fetchAll(
            'SELECT id, code, name, base_price, capacity_adults, capacity_children
               FROM room_types
              WHERE is_active = 1
              ORDER BY base_price ASC, name ASC'
        );
    }

    /**
     * Rooms per room type — flat map.
     *
     * @return array<int,int>  room_type_id => count
     */
    public function roomCountsByType(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT room_type_id, COUNT(*) AS cnt
               FROM rooms
              WHERE is_active = 1
              GROUP BY room_type_id'
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['room_type_id']] = (int) $row['cnt'];
        }
        return $map;
    }

    /**
     * Does any active room reference this room type?
     */
    public function hasRooms(int $roomTypeId): bool
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM rooms WHERE room_type_id = ? AND is_active = 1',
            [$roomTypeId],
            0
        ) > 0;
    }

    /**
     * Fetch one room type together with its translations.
     *
     * @return array{
     *   room_type:array<string,mixed>,
     *   translations:array<string,array{name:string,description:?string}>
     * }|null
     */
    public function findWithTranslations(int $id): ?array
    {
        $roomType = $this->findById($id);
        if ($roomType === null) {
            return null;
        }

        $rows = $this->db->fetchAll(
            'SELECT lang, name, description
               FROM room_type_translations
              WHERE room_type_id = ?',
            [$id]
        );

        $translations = [];
        foreach ($rows as $row) {
            $translations[(string) $row['lang']] = [
                'name'        => (string) $row['name'],
                'description' => $row['description'] !== null
                    ? (string) $row['description']
                    : null,
            ];
        }

        return ['room_type' => $roomType, 'translations' => $translations];
    }
}
