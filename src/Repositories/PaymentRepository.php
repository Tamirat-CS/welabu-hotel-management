<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * PaymentRepository
 * =========================================================
 * Data access for the `payments` table.
 *
 * Adds:
 *   - generatePaymentNo()          PAY-YYYY-NNNN (FOR UPDATE)
 *   - findByReservationId()        all payments for a reservation
  *   - sumPaidByReservation()       net money received (paid + partially_paid − refunded)
 *   - findByIdWithMeta()           joined reservation/guest/room/method/user
 * =========================================================
 */
final class PaymentRepository extends Repository
{
    protected string $table = 'payments';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'payment_no',
        'reservation_id',
        'amount',
        'method_id',
        'reference',
        'status',
        'paid_at',
        'received_by',
        'notes',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'paid_at DESC';

    /**
     * Generate the next payment number for the current year.
     * Must be called inside a transaction.
     */
    public function generatePaymentNo(): string
    {
        $prefix = 'PAY-' . date('Y') . '-';

        $lastNumber = $this->db->fetchValue(
            'SELECT payment_no
               FROM payments
              WHERE payment_no LIKE ?
              ORDER BY payment_no DESC
              LIMIT 1
              FOR UPDATE',
            [$prefix . '%'],
            null
        );

        $nextSeq = 1;
        if (is_string($lastNumber) && $lastNumber !== '') {
            $parts   = explode('-', $lastNumber);
            $lastSeq = (int) end($parts);
            $nextSeq = $lastSeq + 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function findByReservationId(int $reservationId): array
    {
        return $this->db->fetchAll(
            "SELECT p.*, pm.name AS method_name, pm.code AS method_code,
                    u.full_name AS received_by_name
               FROM payments p
               LEFT JOIN payment_methods pm ON pm.id = p.method_id
               LEFT JOIN users           u  ON u.id  = p.received_by
              WHERE p.reservation_id = ?
              ORDER BY p.paid_at ASC, p.id ASC",
            [$reservationId]
        );
    }

    /**
     * Money received against a reservation (paid + partially_paid).
     */
        public function sumPaidByReservation(int $reservationId): float
    {
        return (float) $this->db->fetchValue(
            "SELECT COALESCE(SUM(
                CASE
                    WHEN status IN ('paid','partially_paid') THEN amount
                    WHEN status = 'refunded'                 THEN -amount
                    ELSE 0
                END
            ), 0)
               FROM payments
              WHERE reservation_id = ?",
            [$reservationId],
            0.0
        );
    }
    /**
     * Single payment with all joined display data.
     *
     * @return array<string,mixed>|null
     */
    public function findByIdWithMeta(int $id): ?array
    {
        return $this->db->fetchOne(
            "SELECT p.*,
                    pm.name AS method_name,
                    pm.code AS method_code,
                    u.full_name AS received_by_name,
                    r.reservation_no,
                    r.check_in_date,
                    r.check_out_date,
                    g.given_name,
                    g.father_name,
                    g.grandfather_name,
                    g.family_name,
                    g.guest_no,
                    rm.room_number
               FROM payments p
               LEFT JOIN payment_methods pm ON pm.id = p.method_id
               LEFT JOIN users           u  ON u.id  = p.received_by
               JOIN reservations r ON r.id = p.reservation_id
               JOIN guests       g ON g.id = r.guest_id
               JOIN rooms        rm ON rm.id = r.room_id
              WHERE p.id = ?
              LIMIT 1",
            [$id]
        );
    }
}
