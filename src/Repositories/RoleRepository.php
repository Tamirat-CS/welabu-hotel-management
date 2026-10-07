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
}
