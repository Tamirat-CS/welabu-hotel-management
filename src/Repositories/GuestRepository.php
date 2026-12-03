<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * GuestRepository
 * =========================================================
 * Data access for the `guests` table.
 *
 * Extends Repository with:
 *   - generateGuestNo()  — per-year sequential G-YYYY-NNNN
 *   - findByPhone()      — for duplicate detection
 *   - findByGuestNo()
 *   - search()           — dynamic filtered list
 *   - findAllWithMeta()  — joined creator name for lists
 *   - findByIdWithMeta() — joined creator name for detail view
 *
 * Soft delete is enabled: rows are never physically removed
 * because guests have financial and legal history.
 * =========================================================
 */
final class GuestRepository extends Repository
{
    protected string $table = 'guests';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'guest_no',
        'given_name',
        'father_name',
        'grandfather_name',
        'family_name',
        'gender',
        'date_of_birth',
        'nationality',
        'country',
        'phone',
        'email',
        'region',
        'city',
        'sub_city',
        'woreda',
        'kebele',
        'house_number',
        'address_line',
        'id_type',
        'id_number',
        'id_issued_country',
        'emergency_name',
        'emergency_phone',
        'notes',
        'created_by',
    ];

    protected bool $timestamps = true;
    protected bool $softDelete = true;
    protected string $defaultOrder = 'created_at DESC';

    // -----------------------------------------------------------------
    // Guest number generation
    // -----------------------------------------------------------------

    /**
     * Generate the next guest number for the current year.
     * Format: G-YYYY-NNNN (e.g., G-2026-0001).
     *
     * Uses a SELECT ... FOR UPDATE inside a transaction so that two
     * concurrent registrations can never generate the same number.
     *
     * Must be called within a transaction that will commit the new
     * guest row to actually serialize the sequence.
     *
     * @return string  e.g. "G-2026-0042"
     */
    public function generateGuestNo(): string
    {
        $year   = date('Y');
        $prefix = 'G-' . $year . '-';

        // Lock the guests table rows we care about for the duration of
        // the enclosing transaction. InnoDB will not block reads of
        // other rows (gap locking is limited to the matched range).
        $lastNumber = $this->db->fetchValue(
            'SELECT guest_no
               FROM guests
              WHERE guest_no LIKE ?
              ORDER BY guest_no DESC
              LIMIT 1
              FOR UPDATE',
            [$prefix . '%'],
            null
        );

        $nextSeq = 1;
        if (is_string($lastNumber) && $lastNumber !== '') {
            // Extract the numeric suffix after the last dash
            $parts = explode('-', $lastNumber);
            $lastSeq = (int) end($parts);
            $nextSeq = $lastSeq + 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    // -----------------------------------------------------------------
    // Lookups
    // -----------------------------------------------------------------

    /**
     * Find a guest by their human-readable guest number.
     *
     * @return array<string,mixed>|null
     */
    public function findByGuestNo(string $guestNo): ?array
    {
        return $this->findByOne('guest_no', strtoupper(trim($guestNo)));
    }

    /**
     * Find a guest by phone (exact match, non-deleted).
     *
     * @return array<string,mixed>|null
     */
    public function findByPhone(string $phone): ?array
    {
        $phone = trim($phone);
        if ($phone === '') {
            return null;
        }
        return $this->findByOne('phone', $phone);
    }

    /**
     * Does any non-deleted guest already use this phone number?
     * Used for the soft "possible duplicate" warning on the form.
     */
    public function phoneExists(string $phone, ?int $exceptId = null): bool
    {
        $phone = trim($phone);
        if ($phone === '') {
            return false;
        }

        $sql    = 'SELECT COUNT(*) FROM guests WHERE phone = ? AND deleted_at IS NULL';
        $params = [$phone];

        if ($exceptId !== null && $exceptId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        return (int) $this->db->fetchValue($sql, $params, 0) > 0;
    }

    // -----------------------------------------------------------------
    // Search / list
    // -----------------------------------------------------------------

    /**
     * Dynamic list with optional filters.
     *
     * Supported filters:
     *   q           — free-text search across name, phone, email, guest_no
     *   country     — exact country match
     *   nationality — exact nationality match
     *   id_type     — exact id_type match
     *   active_only — if true, exclude soft-deleted rows
     *
     * @param array<string,mixed> $filters
     * @param int                 $limit
     * @param int                 $offset
     * @return array<int,array<string,mixed>>
     */
    public function search(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = $this->buildSearchWhere($filters);

        $sql = 'SELECT g.*,
                       c.full_name AS created_by_name
                  FROM guests g
                  LEFT JOIN users c ON c.id = g.created_by
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY g.created_at DESC
                 LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Count rows matching the same filters (for pagination).
     *
     * @param array<string,mixed> $filters
     */
    public function countSearch(array $filters = []): int
    {
        [$where, $params] = $this->buildSearchWhere($filters);

        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM guests g WHERE ' . implode(' AND ', $where),
            $params,
            0
        );
    }

    /**
     * Fetch a guest by id with the creator's name joined in.
     *
     * @return array<string,mixed>|null
     */
    public function findByIdWithMeta(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT g.*,
                    c.full_name AS created_by_name
               FROM guests g
               LEFT JOIN users c ON c.id = g.created_by
              WHERE g.id = ?
                AND g.deleted_at IS NULL
              LIMIT 1',
            [$id]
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

        // By default, exclude soft-deleted rows
        if (!isset($filters['include_deleted']) || !$filters['include_deleted']) {
            $where[] = 'g.deleted_at IS NULL';
        }

        if (!empty($filters['q'])) {
            $like = '%' . $filters['q'] . '%';
            $where[] = '(
                g.given_name        LIKE ?
                OR g.father_name       LIKE ?
                OR g.grandfather_name  LIKE ?
                OR g.family_name       LIKE ?
                OR g.phone             LIKE ?
                OR g.email             LIKE ?
                OR g.guest_no          LIKE ?
            )';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (!empty($filters['country'])) {
            $where[]  = 'g.country = ?';
            $params[] = (string) $filters['country'];
        }

        if (!empty($filters['nationality'])) {
            $where[]  = 'g.nationality = ?';
            $params[] = (string) $filters['nationality'];
        }

        if (!empty($filters['id_type'])) {
            $where[]  = 'g.id_type = ?';
            $params[] = (string) $filters['id_type'];
        }

        return [$where, $params];
    }
}
