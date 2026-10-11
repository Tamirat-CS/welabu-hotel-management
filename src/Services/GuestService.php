<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\GuestRepository;
use App\Support\Validator;

/**
 * GuestService
 * =========================================================
 * Business logic for guest management.
 * =========================================================
 */
final class GuestService
{
    private GuestRepository $guests;
    private Database $db;

    public function __construct(?GuestRepository $guests = null)
    {
        $this->db     = Database::instance();
        $this->guests = $guests ?? new GuestRepository($this->db);
    }

    // =================================================================
    // Reads
    // =================================================================

    /**
     * @param array<string,mixed> $filters
     * @return array{items:array,total:int,page:int,per_page:int,last_page:int,from:int,to:int}
     */
    public function listGuests(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $total    = $this->guests->countSearch($filters);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page     = min($page, $lastPage);
        $offset   = ($page - 1) * $perPage;

        $items = $this->guests->search($filters, $perPage, $offset);

        return [
            'items'     => $items,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => $lastPage,
            'from'      => $total > 0 ? $offset + 1 : 0,
            'to'        => min($offset + $perPage, $total),
        ];
    }

    public function getGuest(int $id): ?array
    {
        return $this->guests->findByIdWithMeta($id);
    }

    // =================================================================
    // Writes
    // =================================================================

    /**
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array,warning:?string,id:?int,guest:?array}
     */
    public function createGuest(array $input, int $createdBy): array
    {
        $data = $this->prepareData($input);

        $result = Validator::validate($data, $this->rulesForCreate());
        if (!$result['valid']) {
            return [
                'ok'      => false,
                'errors'  => $result['errors'],
                'warning' => null,
                'id'      => null,
                'guest'   => null,
            ];
        }

        $warning = null;
        if (!empty($data['phone']) && $this->guests->phoneExists((string) $data['phone'])) {
            $existing = $this->guests->findByPhone((string) $data['phone']);
            if ($existing !== null) {
                $warning = t('guests.possible_duplicate', [
                    'name' => $this->formatName($existing),
                    'no'   => (string) ($existing['guest_no'] ?? ''),
                ]);
            }
        }

        $id = 0;
        try {
            $id = $this->db->transaction(function (Database $db) use ($data, $createdBy): int {
                $guestNo = $this->guests->generateGuestNo();
                $data['guest_no']   = $guestNo;
                $data['created_by'] = $createdBy;
                return $this->guests->insert($data);
            });
        } catch (\Throwable $e) {
            return [
                'ok'      => false,
                'errors'  => ['_global' => t('guests.create_failed')],
                'warning' => null,
                'id'      => null,
                'guest'   => null,
            ];
        }

        return [
            'ok'      => true,
            'errors'  => [],
            'warning' => $warning,
            'id'      => $id,
            'guest'   => $this->guests->findByIdWithMeta($id),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array,warning:?string,id:?int,guest:?array}
     */
    public function updateGuest(int $id, array $input): array
    {
        $existing = $this->guests->findById($id);
        if ($existing === null) {
            return [
                'ok'      => false,
                'errors'  => ['_global' => t('guests.not_found')],
                'warning' => null,
                'id'      => null,
                'guest'   => null,
            ];
        }

        $data = $this->prepareData($input);
        unset($data['guest_no'], $data['created_by']);

        $result = Validator::validate($data, $this->rulesForUpdate($id));
        if (!$result['valid']) {
            return [
                'ok'      => false,
                'errors'  => $result['errors'],
                'warning' => null,
                'id'      => $id,
                'guest'   => null,
            ];
        }

        $warning = null;
        if (!empty($data['phone']) && $this->guests->phoneExists((string) $data['phone'], $id)) {
            $other = $this->guests->findByPhone((string) $data['phone']);
            if ($other !== null && (int) $other['id'] !== $id) {
                $warning = t('guests.possible_duplicate', [
                    'name' => $this->formatName($other),
                    'no'   => (string) ($other['guest_no'] ?? ''),
                ]);
            }
        }

        $this->guests->update($id, $data);

        return [
            'ok'      => true,
            'errors'  => [],
            'warning' => $warning,
            'id'      => $id,
            'guest'   => $this->guests->findByIdWithMeta($id),
        ];
    }

    /**
     * @return array{ok:bool,errors:array}
     */
    public function deleteGuest(int $id): array
    {
        $existing = $this->guests->findById($id);
        if ($existing === null) {
            return ['ok' => false, 'errors' => ['_global' => t('guests.not_found')]];
        }

        $this->guests->delete($id);

        return ['ok' => true, 'errors' => []];
    }

    // =================================================================
    // Display helpers
    // =================================================================

    /**
     * @param array<string,mixed> $guest
     */
    public function formatName(array $guest): string
    {
        $parts = array_filter([
            trim((string) ($guest['given_name']       ?? '')),
            trim((string) ($guest['father_name']      ?? '')),
            trim((string) ($guest['grandfather_name'] ?? '')),
            trim((string) ($guest['family_name']      ?? '')),
        ], static fn (string $p): bool => $p !== '');

        return $parts === [] ? '—' : implode(' ', $parts);
    }

    public function maskId(?string $idNumber): string
    {
        if ($idNumber === null || $idNumber === '') {
            return '—';
        }

        $idNumber = trim($idNumber);
        $len = mb_strlen($idNumber);

        if ($len <= 4) {
            return str_repeat('•', $len);
        }

        return '•••• ' . mb_substr($idNumber, -4);
    }

    // =================================================================
    // Internals
    // =================================================================

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function prepareData(array $input): array
    {
        $nullable = static function (mixed $v): ?string {
            if ($v === null) {
                return null;
            }
            $s = trim((string) $v);
            return $s === '' ? null : $s;
        };

        return [
            'given_name'        => trim((string) ($input['given_name'] ?? '')),
            'father_name'       => $nullable($input['father_name']      ?? null),
            'grandfather_name'  => $nullable($input['grandfather_name'] ?? null),
            'family_name'       => $nullable($input['family_name']      ?? null),
            'gender'            => $nullable($input['gender']           ?? null),
            'date_of_birth'     => $nullable($input['date_of_birth']    ?? null),
            'nationality'       => $nullable($input['nationality']      ?? null),
            'country'           => $nullable($input['country']          ?? null),
            'phone'             => $nullable($input['phone']            ?? null),
            'email'             => $nullable($input['email']            ?? null),
            'region'            => $nullable($input['region']           ?? null),
            'city'              => $nullable($input['city']             ?? null),
            'sub_city'          => $nullable($input['sub_city']         ?? null),
            'woreda'            => $nullable($input['woreda']           ?? null),
            'kebele'            => $nullable($input['kebele']           ?? null),
            'house_number'      => $nullable($input['house_number']     ?? null),
            'address_line'      => $nullable($input['address_line']     ?? null),
            'id_type'           => $nullable($input['id_type']          ?? null),
            'id_number'         => $nullable($input['id_number']        ?? null),
            'id_issued_country' => $nullable($input['id_issued_country'] ?? null),
            'emergency_name'    => $nullable($input['emergency_name']   ?? null),
            'emergency_phone'   => $nullable($input['emergency_phone']  ?? null),
            'notes'             => $nullable($input['notes']            ?? null),
        ];
    }

    /**
     * @return array<string,array<int,string>>
     */
    private function rulesForCreate(): array
    {
        return [
            'given_name'        => ['required', 'maxlen:80'],
            'father_name'       => ['maxlen:80'],
            'grandfather_name'  => ['maxlen:80'],
            'family_name'       => ['maxlen:80'],
            'gender'            => ['in:male,female,other,undisclosed'],
            'date_of_birth'     => ['date'],
            'nationality'       => ['maxlen:60'],
            'country'           => ['maxlen:60'],
            'phone'             => ['maxlen:20', 'regex:/^[+\d][\d\s\-()]{4,19}$/'],
            'email'             => ['email', 'maxlen:120'],
            'region'            => ['maxlen:60'],
            'city'              => ['maxlen:60'],
            'sub_city'          => ['maxlen:60'],
            'woreda'            => ['maxlen:60'],
            'kebele'            => ['maxlen:60'],
            'house_number'      => ['maxlen:30'],
            'address_line'      => ['maxlen:255'],
            'id_type'           => ['in:kebele_id,passport,drivers_license,resident_permit,other'],
            'id_number'         => ['maxlen:60'],
            'id_issued_country' => ['maxlen:60'],
            'emergency_name'    => ['maxlen:120'],
            'emergency_phone'   => ['maxlen:20'],
            'notes'             => ['maxlen:1000'],
        ];
    }

    /**
     * @return array<string,array<int,string>>
     */
    private function rulesForUpdate(int $id): array
    {
        return $this->rulesForCreate();
    }
}
