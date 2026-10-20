<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * RoleRepository
 * =========================================================
 * Data access for the `roles` and `role_permissions` tables.
 *
 * Roles are looked up by `code` (a stable string like 'admin')
 * rather than by `id`, so seed data and code never drift.
 * =========================================================
 */
final class RoleRepository extends Repository
{
    protected string $table = 'roles';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'code', 'name', 'description', 'is_system',
    ];

    protected bool $timestamps = true;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'id ASC';

    /**
     * Find a role by its stable code (e.g. 'admin', 'receptionist').
     *
     * @return array<string,mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return $this->findByOne('code', $code);
    }

    /**
     * Return all permission CODES granted to a given role.
     *
     * Example result for 'receptionist':
     *   ['guests.view', 'guests.create', 'reservations.view', ...]
     *
     * @return array<int,string>
     */
    public function permissionsFor(int $roleId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT p.code
               FROM permissions p
               JOIN role_permissions rp ON rp.permission_id = p.id
              WHERE rp.role_id = ?
              ORDER BY p.code ASC',
            [$roleId]
        );

        return array_map(
            static fn (array $r): string => (string) $r['code'],
            $rows
        );
    }

    /**
     * Return the number of permissions a role has.
     * Useful for admin listing screens.
     */
    public function permissionCount(int $roleId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM role_permissions WHERE role_id = ?',
            [$roleId],
            0
        );
    }

    // -----------------------------------------------------------------
    // Phase 21 — admin listing + permission sync
    // -----------------------------------------------------------------

    /**
     * List all roles with their permission counts.
     * Ordered by id so the seeded order (admin, manager, …) is preserved.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listWithPermissionCounts(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT r.id, r.code, r.name, r.description, r.is_system,
                    r.created_at, r.updated_at,
                    COUNT(rp.permission_id) AS permission_count
               FROM roles r
               LEFT JOIN role_permissions rp ON rp.role_id = r.id
              GROUP BY r.id, r.code, r.name, r.description, r.is_system,
                       r.created_at, r.updated_at
              ORDER BY r.id ASC'
        );

        foreach ($rows as &$r) {
            $r['permission_count'] = (int) $r['permission_count'];
        }
        unset($r);

        return $rows;
    }

    /**
     * Find a single role by id, with its permission_count.
     *
     * @return array<string,mixed>|null
     */
    public function findByIdWithPermissionCounts(int $id): ?array
    {
        $row = $this->db->fetchOne(
            'SELECT r.id, r.code, r.name, r.description, r.is_system,
                    r.created_at, r.updated_at,
                    COUNT(rp.permission_id) AS permission_count
               FROM roles r
               LEFT JOIN role_permissions rp ON rp.role_id = r.id
              WHERE r.id = ?
              GROUP BY r.id, r.code, r.name, r.description, r.is_system,
                       r.created_at, r.updated_at
              LIMIT 1',
            [$id]
        );

        if ($row !== null) {
            $row['permission_count'] = (int) $row['permission_count'];
        }

        return $row;
    }

    /**
     * Replace a role's permission set atomically.
     *
     * - Deletes all current role_permissions for the role
     * - Inserts the given permission codes (resolving them to ids)
     *
     * Caller MUST have validated that every code exists. Any unknown
     * code causes an exception — this method does NOT silently ignore
     * bad input, because a permission typo in a matrix POST is a bug.
     *
     * @param int                $roleId
     * @param array<int,string>  $permissionCodes
     * @throws \App\Exceptions\RoleException on unknown codes
     */
    public function syncPermissions(int $roleId, array $permissionCodes): void
    {
        // Normalize: unique, non-empty strings
        $codes = [];
        foreach ($permissionCodes as $c) {
            $c = trim((string) $c);
            if ($c !== '') {
                $codes[$c] = true;
            }
        }
        $codes = array_keys($codes);

        // Resolve ids (throws if any unknown)
        $ids = [];
        foreach ($codes as $code) {
            $perm = $this->db->fetchOne(
                'SELECT id FROM permissions WHERE code = ? LIMIT 1',
                [$code]
            );
            if ($perm === null) {
                throw new \App\Exceptions\RoleException(
                    'unknown_permission',
                    $roleId,
                    "Unknown permission code: {$code}"
                );
            }
            $ids[] = (int) $perm['id'];
        }

        $this->db->transaction(function () use ($roleId, $ids): void {
            $this->db->execute(
                'DELETE FROM role_permissions WHERE role_id = ?',
                [$roleId]
            );

            foreach ($ids as $pid) {
                $this->db->execute(
                    'INSERT INTO role_permissions (role_id, permission_id)
                     VALUES (?, ?)',
                    [$roleId, $pid]
                );
            }
        });
    }
}
