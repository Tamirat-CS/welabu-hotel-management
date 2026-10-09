<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\FloorRepository;
use App\Repositories\RoomRepository;
use App\Repositories\RoomTypeRepository;
use App\Support\Validator;

/**
 * RoomService
 * =========================================================
 * Business logic for rooms.
 *
 * Result shapes match the other services:
 *   ['ok' => bool, 'errors' => [...], 'id' => ?int, 'room' => ?array]
 * =========================================================
 */
final class RoomService
{
    /** Operational statuses — must match the DB CHECK constraint. */
    public const STATUSES = [
        'available',
        'reserved',
        'occupied',
        'maintenance',
        'out_of_service',
    ];

    /** Housekeeping statuses — must match the DB CHECK constraint. */
    public const HK_STATUSES = [
        'clean',
        'dirty',
        'cleaning',
        'inspected',
    ];

    private RoomRepository $rooms;
    private FloorRepository $floors;
    private RoomTypeRepository $roomTypes;
    private Database $db;

    public function __construct(
        ?RoomRepository $rooms = null,
        ?FloorRepository $floors = null,
        ?RoomTypeRepository $roomTypes = null
    ) {
        $this->db        = Database::instance();
        $this->rooms     = $rooms     ?? new RoomRepository($this->db);
        $this->floors    = $floors    ?? new FloorRepository($this->db);
        $this->roomTypes = $roomTypes ?? new RoomTypeRepository($this->db);
    }

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * List rooms with related floor/type names, optional filters applied.
     *
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function listRooms(array $filters = []): array
    {
        return $this->rooms->findAllWithRelations($filters);
    }

    /**
     * Fetch a single room with joined data.
     *
     * @return array<string,mixed>|null
     */
    public function getRoom(int $id): ?array
    {
        return $this->rooms->findByIdWithRelations($id);
    }

    /**
     * Lists used by the list/form views.
     *
     * @return array{floors:array<int,array<string,mixed>>, roomTypes:array<int,array<string,mixed>>}
     */
    public function formOptions(): array
    {
        return [
            'floors'    => $this->floors->findAll(),
            'roomTypes' => $this->roomTypes->activeList(),
        ];
    }

    // -----------------------------------------------------------------
    // Writes
    // -----------------------------------------------------------------

    /**
     * Create a new room.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array<string,string>,id:?int,room:?array}
     */
    public function createRoom(array $input): array
    {
        $data = $this->prepareData($input, true);

        $result = Validator::validate($data, $this->rulesForCreate());
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'id' => null, 'room' => null];
        }

        $id = $this->rooms->insert($data);

        return [
            'ok'     => true,
            'errors' => [],
            'id'     => $id,
            'room'   => $this->rooms->findByIdWithRelations($id),
        ];
    }

    /**
     * Update an existing room.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array<string,string>,id:?int,room:?array}
     */
    public function updateRoom(int $id, array $input): array
    {
        $existing = $this->rooms->findById($id);
        if ($existing === null) {
            return [
                'ok'     => false,
                'errors' => ['_global' => t('rooms.not_found')],
                'id'     => null,
                'room'   => null,
            ];
        }

        $data = $this->prepareData($input, false);

        $result = Validator::validate($data, $this->rulesForUpdate($id));
        if (!$result['valid']) {
            return ['ok' => false, 'errors' => $result['errors'], 'id' => $id, 'room' => null];
        }

        $this->rooms->update($id, $data);

        return [
            'ok'     => true,
            'errors' => [],
            'id'     => $id,
            'room'   => $this->rooms->findByIdWithRelations($id),
        ];
    }

    /**
     * Delete or deactivate a room.
     *
     * If the room has active reservations, we deactivate (is_active=0).
     * Otherwise we hard-delete the row.
     *
     * @return array{ok:bool,errors:array<string,string>,deactivated:bool}
     */
    public function deleteRoom(int $id): array
    {
        $existing = $this->rooms->findById($id);
        if ($existing === null) {
            return [
                'ok'          => false,
                'errors'      => ['_global' => t('rooms.not_found')],
                'deactivated' => false,
            ];
        }

        if ($this->rooms->hasActiveReservations($id)) {
            // Soft deactivate to preserve history
            $this->rooms->update($id, ['is_active' => 0]);
            return [
                'ok'          => true,
                'errors'      => [],
                'deactivated' => true,
            ];
        }

        $this->rooms->delete($id);
        return [
            'ok'          => true,
            'errors'      => [],
            'deactivated' => false,
        ];
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function prepareData(array $input, bool $isCreate): array
    {
        $data = [
            'room_number'         => trim((string) ($input['room_number'] ?? '')),
            'floor_id'            => (int) ($input['floor_id'] ?? 0) ?: null,
            'room_type_id'        => (int) ($input['room_type_id'] ?? 0) ?: null,
            'status'              => (string) ($input['status'] ?? ($isCreate ? 'available' : '')),
            'housekeeping_status' => (string) ($input['housekeeping_status'] ?? ($isCreate ? 'dirty' : '')),
            'notes'               => trim((string) ($input['notes'] ?? '')) ?: null,
        ];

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
        $statuses = implode(',', self::STATUSES);
        $hkStatuses = implode(',', self::HK_STATUSES);

        return [
            'room_number'         => ['required', 'max:10', 'unique:rooms,room_number'],
            'floor_id'            => ['required', 'integer', 'exists:floors,id'],
            'room_type_id'        => ['required', 'integer', 'exists:room_types,id'],
            'status'              => ['required', 'in:' . $statuses],
            'housekeeping_status' => ['required', 'in:' . $hkStatuses],
            'notes'               => ['max:500'],
        ];
    }

    /**
     * @return array<string,array<int,string>>
     */
    private function rulesForUpdate(int $id): array
    {
        $statuses = implode(',', self::STATUSES);
        $hkStatuses = implode(',', self::HK_STATUSES);

        return [
            'room_number'         => ['required', 'max:10', 'unique:rooms,room_number,' . $id],
            'floor_id'            => ['required', 'integer', 'exists:floors,id'],
            'room_type_id'        => ['required', 'integer', 'exists:room_types,id'],
            'status'              => ['required', 'in:' . $statuses],
            'housekeeping_status' => ['required', 'in:' . $hkStatuses],
            'notes'               => ['max:500'],
        ];
    }
}
