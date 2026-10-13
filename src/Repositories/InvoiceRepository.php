<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * InvoiceRepository
 * =========================================================
 * Data access for the `invoices` table.
 *
 * Adds:
 *   - generateInvoiceNo()          INV-YYYY-NNNN (FOR UPDATE)
 *   - findByReservationId()        one invoice per reservation
 *   - findByIdWithMeta()           joined reservation/guest/room info
 * =========================================================
 */
final class InvoiceRepository extends Repository
{
    protected string $table = 'invoices';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'invoice_no',
        'reservation_id',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'service_amount',
        'total_amount',
        'paid_amount',
        'balance_amount',
        'issued_at',
        'issued_by',
        'pdf_path',
        'notes',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'issued_at DESC';

    /**
     * Generate the next invoice number for the current year.
     * Must be called inside a transaction.
     */
    public function generateInvoiceNo(): string
    {
        $prefix = 'INV-' . date('Y') . '-';

        $lastNumber = $this->db->fetchValue(
            'SELECT invoice_no
               FROM invoices
              WHERE invoice_no LIKE ?
              ORDER BY invoice_no DESC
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
     * @return array<string,mixed>|null
     */
    public function findByReservationId(int $reservationId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM invoices WHERE reservation_id = ? LIMIT 1',
            [$reservationId]
        );
    }

    /**
     * Invoice joined with reservation, guest, and room info.
     *
     * @return array<string,mixed>|null
     */
    public function findByIdWithMeta(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT i.*,
                    r.reservation_no,
                    r.check_in_date,
                    r.check_out_date,
                    r.nights,
                    r.room_rate,
                    r.adults,
                    r.children,
                    g.guest_no,
                    g.given_name,
                    g.father_name,
                    g.grandfather_name,
                    g.family_name,
                    g.phone       AS guest_phone,
                    g.email       AS guest_email,
                    rm.room_number,
                    rt.name       AS room_type_name,
                    issuer.full_name AS issued_by_name
               FROM invoices i
               JOIN reservations r ON r.id = i.reservation_id
               JOIN guests       g ON g.id = r.guest_id
               JOIN rooms        rm ON rm.id = r.room_id
               JOIN room_types   rt ON rt.id = r.room_type_id
               LEFT JOIN users   issuer ON issuer.id = i.issued_by
              WHERE i.id = ?
              LIMIT 1',
            [$id]
        );
    }
}
