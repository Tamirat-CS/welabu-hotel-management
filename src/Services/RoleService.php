<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\RoleException;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;

/**
 * RoleService
 * =========================================================
 * Business logic for role listing and permission assignment.
 *
 * Phase 21 does not expose role creation/deletion — only:
 *   - list roles with their permission counts
 *   - view/edit a role's permission matrix
 *
 * Grouping of permissions for the matrix UI lives here so the
 * view stays dumb (structure decisions belong in the service).
 * =========================================================
 */
final class RoleService
{
    private RoleRepository $roles;
    private PermissionRepository $permissions;
    private Database $db;

    public function __construct(
        ?RoleRepository $roles = null,
        ?PermissionRepository $permissions = null,
        ?Database $db = null
    ) {
        $this->db          = $db ?? Database::instance();
        $this->roles       = $roles ?? new RoleRepository($this->db);
        $this->permissions = $permissions ?? new PermissionRepository($this->db);
    }

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * All roles with permission_count.
     *
     * @return array<int,array<string,mixed>>
     */
    public function list(): array
    {
        return $this->roles->listWithPermissionCounts();
    }

    /**
     * A single role with permission_count, or null.
     *
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->roles->findByIdWithPermissionCounts($id);
    }

    /**
     * Full permission matrix for a role, grouped by module.
     *
     * @return array{
     *   role: array<string,mixed>,
     *   groups: array<int,array{
     *     key: string,
     *     label_key: string,
     *     permissions: array<int,array{
     *       code: string,
     *       description: string,
     *       granted: bool
     *     }>
     *   }>
     * }
     * @throws RoleException
     */
    public function matrix(int $roleId): array
    {
        $role = $this->roles->findByIdWithPermissionCounts($roleId);
        if ($role === null) {
            throw new RoleException('not_found', $roleId);
        }

        $granted = array_fill_keys($this->roles->permissionsFor($roleId), true);

        $groupMeta = [
            'reservations'   => 'roles.group_operations',
            'guests'         => 'roles.group_operations',
            'housekeeping'   => 'roles.group_operations',
            'maintenance'    => 'roles.group_operations',
            'rooms'          => 'roles.group_hotel',
            'room_types'     => 'roles.group_hotel',
            'floors'         => 'roles.group_hotel',
            'services'       => 'roles.group_hotel',
            'amenities'      => 'roles.group_hotel',
            'payments'       => 'roles.group_finance',
            'invoices'       => 'roles.group_finance',
            'reports'        => 'roles.group_finance',
            'users'          => 'roles.group_administration',
            'roles'          => 'roles.group_administration',
            'settings'       => 'roles.group_administration',
            'audit'          => 'roles.group_administration',
        ];

        $all = $this->db->fetchAll(
            'SELECT code, module, action, description
               FROM permissions
              ORDER BY module ASC, action ASC'
        );

        $byGroup = [];
        foreach ($all as $p) {
            $module = (string) $p['module'];
            $byGroup[$module][] = $p;
        }

        $groups = [];
        $orderedModules = [
            // Operations
            'reservations', 'guests', 'housekeeping', 'maintenance',
            // Hotel
            'rooms', 'room_types', 'floors', 'services', 'amenities',
            // Finance
            'payments', 'invoices', 'reports',
            // Administration
            'users', 'roles', 'settings', 'audit',
        ];

        foreach ($orderedModules as $module) {
            if (!isset($byGroup[$module])) {
                continue;
            }
            $permRows = [];
            foreach ($byGroup[$module] as $p) {
                $code = (string) $p['code'];
                $permRows[] = [
                    'code'        => $code,
                    'description' => (string) ($p['description'] ?? $code),
                    'granted'     => isset($granted[$code]),
                ];
            }
            $groups[] = [
                'key'         => $module,
                'label_key'   => $groupMeta[$module] ?? 'roles.group_other',
                'permissions' => $permRows,
            ];
            unset($byGroup[$module]);
        }

        // Any leftover modules (future additions)
        foreach ($byGroup as $module => $permRowsRaw) {
            $permRows = [];
            foreach ($permRowsRaw as $p) {
                $code = (string) $p['code'];
                $permRows[] = [
                    'code'        => $code,
                    'description' => (string) ($p['description'] ?? $code),
                    'granted'     => isset($granted[$code]),
                ];
            }
            $groups[] = [
                'key'         => $module,
                'label_key'   => 'roles.group_other',
                'permissions' => $permRows,
            ];
        }

        return [
            'role'   => $role,
            'groups' => $groups,
        ];
    }

    // -----------------------------------------------------------------
    // Write
    // -----------------------------------------------------------------

    /**
     * Replace a role's permission set.
     *
     * @param array<int,string> $codes
     * @param int               $actorId
     * @return array{ok:bool,role_id:int,count:int}
     * @throws RoleException
     */
    public function syncPermissions(int $roleId, array $codes, int $actorId): array
    {
        $role = $this->roles->findById($roleId);
        if ($role === null) {
            throw new RoleException('not_found', $roleId);
        }

        $valid = [];
        $seen  = [];
        foreach ($codes as $raw) {
            $code = trim((string) $raw);
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;

            $perm = $this->permissions->findByCode($code);
            if ($perm === null) {
                throw new RoleException(
                    'unknown_permission',
                    $roleId,
                    "Unknown permission code: {$code}"
                );
            }
            $valid[] = $code;
        }

        $this->roles->syncPermissions($roleId, $valid);

        return [
            'ok'      => true,
            'role_id' => $roleId,
            'count'   => count($valid),
        ];
    }
}
