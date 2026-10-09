<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\FloorRepository;
use App\Support\Validator;
use InvalidArgumentException;

/**
 * FloorService
 * =========================================================
 * Business logic for floors.
 *
 * Returns structured results so callers (routes/controllers)
 * can decide what to render or redirect to without catching
 * exceptions for expected validation failures.
 *
 * Result shape for create/update:
 *   [
 *     'ok'     => bool,
 *     'errors' => array<string,string>,   // field => message
 *     'id'     => ?int,                   // the affected floor id on success
 *     'floor'  => ?array,                 // the fresh row on success
 *   ]
 *
 * Result shape for delete:
 *   [
 *     'ok'     => bool,
 *     'errors' => array<string,string>,
 *   ]
 * =========================================================
 */
final class FloorService
{
    private FloorRepository $floors;
    private Database $db;

    public function __construct(?FloorRepository $floors = null)
    {
        $this->db     = Database::instance();
        $this->floors = $floors ?? new FloorRepository($this->db);
    }

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * List all floors with room counts attached.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listFloors(): array
    {
        $floors = $this->floors->findAll();

        $counts = $this->floors->roomCountsByFloor();
        foreach ($floors as &$floor) {
            $floor['room_count'] = $counts[(int) $floor['id']] ?? 0;
        }
        unset($floor);

        return $floors;
    }

    /**
     * Fetch one floor.
     *
     * @return array<string,mixed>|null
     */
    public function getFloor(int $id): ?array
    {
        return $this->floors->findById($id);
    }

    // -----------------------------------------------------------------
    // Writes
    // -----------------------------------------------------------------

    /**
     * Create a new floor.
     *
     * @param array<string,mixed> $input  Usually $_POST
     * @return array{ok:bool,errors:array<string,string>,id:?int,floor:?array}
     */
    public function createFloor(array $input): array
    {
        $data = $this->prepareData($input);

        $result = Validator::validate($data, $this->rulesForCreate());
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'id' => null, 'floor' => null];
        }

        $id = $this->floors->insert($data);

        return [
            'ok'     => true,
            'errors' => [],
            'id'     => $id,
            'floor'  => $this->floors->findById($id),
        ];
    }

    /**
     * Update an existing floor.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array<string,string>,id:?int,floor:?array}
     */
    public function updateFloor(int $id, array $input): array
    {
        $existing = $this->floors->findById($id);
        if ($existing === null) {
            return [
                'ok'     => false,
                'errors' => ['_global' => t('floors.not_found')],
                'id'     => null,
                'floor'  => null,
            ];
        }

        $data = $this->prepareData($input);

        $result = Validator::validate($data, $this->rulesForUpdate($id));
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'id' => $id, 'floor' => null];
        }

        $this->floors->update($id, $data);

        return [
            'ok'     => true,
            'errors' => [],
            'id'     => $id,
            'floor'  => $this->floors->findById($id),
        ];
    }

    /**
     * Delete a floor. Blocked if any rooms exist on it.
     *
     * @return array{ok:bool,errors:array<string,string>}
     */
    public function deleteFloor(int $id): array
    {
        $existing = $this->floors->findById($id);
        if ($existing === null) {
            return ['ok' => false, 'errors' => ['_global' => t('floors.not_found')]];
        }

        if ($this->floors->hasRooms($id)) {
            return [
                'ok'     => false,
                'errors' => ['_global' => t('floors.cannot_delete_has_rooms')],
            ];
        }

        $this->floors->delete($id);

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
    private function prepareData(array $input): array
    {
        $floorNumber = $input['floor_number'] ?? null;
        if (is_string($floorNumber) && trim($floorNumber) === '') {
            $floorNumber = null;
        } elseif ($floorNumber !== null) {
            $floorNumber = (int) $floorNumber;
        }

        $name = $input['name'] ?? null;
        if (is_string($name)) {
            $name = trim($name);
            if ($name === '') {
                $name = null;
            }
        }

        return [
            'floor_number' => $floorNumber,
            'name'         => $name,
        ];
    }

    /**
     * @return array<string,array<int,string>>
     */
    private function rulesForCreate(): array
    {
        return [
            'floor_number' => [
                'required',
                'integer',
                'unique:floors,floor_number',
            ],
            'name' => ['max:60'],
        ];
    }

    /**
     * @return array<string,array<int,string>>
     */
    private function rulesForUpdate(int $id): array
    {
        return [
            'floor_number' => [
                'required',
                'integer',
                'unique:floors,floor_number,' . $id,
            ],
            'name' => ['max:60'],
        ];
    }
}
