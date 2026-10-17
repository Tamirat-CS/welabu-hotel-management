<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * RoomTransferRepository
 * =========================================================
 * Data access for the `room_transfers` audit table.
 * =========================================================
 */
final class RoomTransferRepository extends Repository
{
    protected string $table = 'room_transfers';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'reservation_id',
        'from_room_id',
        'to_room_id',
        'from_rate',
        'to_rate',
        'price_delta',
        'reason',
        'transferred_by',
        'transferred_at',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'transferred_at DESC';

    /**
     * @return array<int,array<string,mixed>>
     */
    public function findByReservationId(int $reservationId): array
    {
        return $this->db->fetchAll(
            "SELECT rt.*,
                    rf.room_number  AS from_room_number,
                    rt2.room_number AS to_room_number,
                    u.full_name     AS transferred_by_name
               FROM room_transfers rt
               JOIN rooms rf  ON rf.id  = rt.from_room_id
               JOIN rooms rt2 ON rt2.id = rt.to_room_id
               LEFT JOIN users u ON u.id = rt.transferred_by
              WHERE rt.reservation_id = ?
              ORDER BY rt.transferred_at ASC, rt.id ASC",
            [$reservationId]
        );
    }
}
