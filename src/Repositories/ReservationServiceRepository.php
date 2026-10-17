<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * ReservationServiceRepository
 * =========================================================
 * Data access for `reservation_services` line items — one row
 * per service attached to a stay.
 * =========================================================
 */
final class ReservationServiceRepository extends Repository
{
    protected string $table = 'reservation_services';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'reservation_id',
        'service_id',
        'quantity',
        'unit_price',
        'amount',
        'service_date',
        'added_by',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'service_date ASC, id ASC';

    /**
     * @return array<int,array<string,mixed>>
     */
    public function findByReservationId(int $reservationId): array
    {
        return $this->db->fetchAll(
            "SELECT rs.*, s.name AS service_name, s.code AS service_code,
                    u.full_name AS added_by_name
               FROM reservation_services rs
               JOIN services s ON s.id = rs.service_id
               LEFT JOIN users u ON u.id = rs.added_by
              WHERE rs.reservation_id = ?
              ORDER BY rs.service_date ASC, rs.id ASC",
            [$reservationId]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByIdWithMeta(int $id): ?array
    {
        return $this->db->fetchOne(
            "SELECT rs.*, s.name AS service_name, s.code AS service_code,
                    u.full_name AS added_by_name
               FROM reservation_services rs
               JOIN services s ON s.id = rs.service_id
               LEFT JOIN users u ON u.id = rs.added_by
              WHERE rs.id = ?
              LIMIT 1",
            [$id]
        );
    }

    /**
     * Money represented by all services on a reservation.
     */
    public function sumByReservation(int $reservationId): float
    {
        return (float) $this->db->fetchValue(
            'SELECT COALESCE(SUM(amount), 0)
               FROM reservation_services
              WHERE reservation_id = ?',
            [$reservationId],
            0.0
        );
    }
}
