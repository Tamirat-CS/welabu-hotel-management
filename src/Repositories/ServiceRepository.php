<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * ServiceRepository
 * =========================================================
 * Read access for the `services` catalog (restaurant, laundry,
 * spa, etc.). No create/update — the catalog is managed outside
 * this phase's scope.
 * =========================================================
 */
final class ServiceRepository extends Repository
{
    protected string $table = 'services';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'code',
        'name',
        'description',
        'price',
        'is_active',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'name ASC';

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listActive(): array
    {
        return $this->db->fetchAll(
            'SELECT id, code, name, description, price
               FROM services
              WHERE is_active = 1
              ORDER BY name ASC'
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findActiveById(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT id, code, name, description, price
               FROM services
              WHERE id = ? AND is_active = 1
              LIMIT 1',
            [$id]
        );
    }
}
