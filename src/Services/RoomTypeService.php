<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\RoomTypeRepository;
use App\Support\Validator;

/**
 * RoomTypeService
 * =========================================================
 * Business logic for room types.
 *
 * Result shapes match FloorService for consistency.
 * =========================================================
 */
final class RoomTypeService
{
    private RoomTypeRepository $roomTypes;
    private Database $db;

    public function __construct(?RoomTypeRepository $roomTypes = null)
    {
        $this->db        = Database::instance();
        $this->roomTypes = $roomTypes ?? new RoomTypeRepository($this->db);
    }

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * List all room types with room counts attached.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listRoomTypes(): array
    {
        $types  = $this->roomTypes->findAll();
        $counts = $this->roomTypes->roomCountsByType();

        foreach ($types as &$type) {
            $type['room_count'] = $counts[(int) $type['id']] ?? 0;
        }
        unset($type);

        return $types;
    }

    /**
     * Fetch a room type with translations.
     *
     * @return array<string,mixed>|null
     */
    public function getRoomType(int $id): ?array
    {
        return $this->roomTypes->findById($id);
    }

    // -----------------------------------------------------------------
    // Writes
    // -----------------------------------------------------------------

    /**
     * Create a new room type.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array<string,string>,id:?int,room_type:?array}
     */
    public function createRoomType(array $input): array
    {
        $data = $this->prepareData($input, true);

        $result = Validator::validate($data, $this->rulesForCreate());
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'id' => null, 'room_type' => null];
        }

        $id = $this->roomTypes->insert($data);

        return [
            'ok'        => true,
            'errors'    => [],
            'id'        => $id,
            'room_type' => $this->roomTypes->findById($id),
        ];
    }

    /**
     * Update an existing room type.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array<string,string>,id:?int,room_type:?array}
     */
    public function updateRoomType(int $id, array $input): array
    {
        $existing = $this->roomTypes->findById($id);
        if ($existing === null) {
            return [
                'ok'        => false,
                'errors'    => ['_global' => t('room_types.not_found')],
                'id'        => null,
                'room_type' => null,
            ];
        }

        // Preserve the code — do not allow changing it.
        $data = $this->prepareData($input, false);
        $data['code'] = (string) $existing['code'];

        $result = Validator::validate($data, $this->rulesForUpdate($id));
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'id' => $id, 'room_type' => null];
        }

        $this->roomTypes->update($id, $data);

        return [
            'ok'        => true,
            'errors'    => [],
            'id'        => $id,
            'room_type' => $this->roomTypes->findById($id),
        ];
    }

    /**
     * Deactivate (soft-delete) a room type. Blocked if rooms reference it.
     *
     * @return array{ok:bool,errors:array<string,string>}
     */
    public function deactivateRoomType(int $id): array
    {
        $existing = $this->roomTypes->findById($id);
        if ($existing === null) {
            return ['ok' => false, 'errors' => ['_global' => t('room_types.not_found')]];
        }

        if ($this->roomTypes->hasRooms($id)) {
            return [
                'ok'     => false,
                'errors' => ['_global' => t('room_types.cannot_delete_has_rooms')],
            ];
        }

        $this->roomTypes->update($id, ['is_active' => 0]);

        return ['ok' => true, 'errors' => []];
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    /**
     * Normalize input before validation.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function prepareData(array $input, bool $isCreate): array
    {
        $data = [];

        if ($isCreate) {
            $code = $input['code'] ?? '';
            $data['code'] = strtoupper(trim((string) $code));
        }

        $data['name']        = trim((string) ($input['name'] ?? ''));
        $data['description'] = trim((string) ($input['description'] ?? '')) ?: null;

        // base_price: numeric
        $price = $input['base_price'] ?? '';
        $data['base_price'] = ($price === '' || $price === null) ? null : (float) $price;

        // capacities: integers
        $adults = $input['capacity_adults'] ?? 2;
        $children = $input['capacity_children'] ?? 0;
        $data['capacity_adults']   = ($adults === '' || $adults === null) ? null : (int) $adults;
        $data['capacity_children'] = ($children === '' || $children === null) ? 0 : (int) $children;

        // is_active: from checkbox, default 1 on create, keep existing otherwise
        if (array_key_exists('is_active', $input)) {
            $data['is_active'] = (int) ($input['is_active'] ? 1 : 0);
        } elseif ($isCreate) {
            $data['is_active'] = 1;
        }

        return $data;
    }

    /**
     * @return array<string,array<int,string>>
     */
    private function rulesForCreate(): array
    {
        return [
            'code'              => ['required', 'max:10', 'regex:/^[A-Z0-9_-]+$/', 'unique:room_types,code'],
            'name'              => ['required', 'max:80'],
            'base_price'        => ['required', 'numeric', 'min:0'],
            'capacity_adults'   => ['required', 'integer', 'min:1', 'max:20'],
            'capacity_children' => ['integer', 'min:0', 'max:20'],
        ];
    }

    /**
     * @return array<string,array<int,string>>
     */
    private function rulesForUpdate(int $id): array
    {
        return [
            'name'              => ['required', 'max:80'],
            'base_price'        => ['required', 'numeric', 'min:0'],
            'capacity_adults'   => ['required', 'integer', 'min:1', 'max:20'],
            'capacity_children' => ['integer', 'min:0', 'max:20'],
        ];
    }
}
