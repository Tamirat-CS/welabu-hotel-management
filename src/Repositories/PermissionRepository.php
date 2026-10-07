<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * PermissionRepository
 * =========================================================
 * Data access for the `permissions` table.
 *
 * Permissions are identified by their `code` column, formatted
 * as `module.action` (e.g. `reservations.create`).
 * =========================================================
 */
final class PermissionRepository extends Repository
{
    protected string $table = 'permissions';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'code', 'module', 'action', 'description',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'module ASC, action ASC';

    /**
     * Find a permission by its code.
     *
     * @return array<string,mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return $this->findByOne('code', $code);
    }

    /**
     * Return all permission codes, grouped by module.
     *
     * Example:
     *   [
     *     'reservations' => ['reservations.create', 'reservations.view', ...],
     *     'rooms'        => ['rooms.create', 'rooms.view', ...],
     *   ]
     *
     * @return array<string,array<int,string>>
     */
    public function groupedByModule(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT code, module FROM permissions ORDER BY module ASC, action ASC'
        );

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) $row['module']][] = (string) $row['code'];
        }
        return $grouped;
    }
}
