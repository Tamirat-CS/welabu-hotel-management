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
 *   - listInvoices()               paginated list with filters
 *   - statusCounts()               header stat cards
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

    /**
     * Paginated list with filters.
     *
     * @param array{q?:string,date_from?:string,date_to?:string,status?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int,pages:int}
     */
    public function listInvoices(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['q'])) {
            $where[] = '(i.invoice_no LIKE ? OR r.reservation_no LIKE ?
                         OR g.given_name LIKE ? OR g.father_name LIKE ?
                         OR g.phone LIKE ?)';
            $like = '%' . $filters['q'] . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }

        if (!empty($filters['date_from'])) {
            $where[]  = 'DATE(i.issued_at) >= ?';
            $params[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $where[]  = 'DATE(i.issued_at) <= ?';
            $params[] = $filters['date_to'];
        }

        if (!empty($filters['status'])) {
            if ($filters['status'] === 'paid') {
                $where[] = 'i.balance_amount <= 0.01';
            } elseif ($filters['status'] === 'unpaid') {
                $where[] = 'i.balance_amount > 0.01 AND i.paid_amount <= 0.01';
            } elseif ($filters['status'] === 'partial') {
                $where[] = 'i.paid_amount > 0.01 AND i.balance_amount > 0.01';
            }
        }

        $whereSql = $where === [] ? '' : ('WHERE ' . implode(' AND ', $where));

        $from = '
            FROM invoices i
            JOIN reservations r ON r.id = i.reservation_id
            JOIN guests       g ON g.id = r.guest_id
            JOIN rooms        rm ON rm.id = r.room_id
            JOIN room_types   rt ON rt.id = r.room_type_id
        ';

        $total = (int) $this->db->fetchValue(
            'SELECT COUNT(*) ' . $from . $whereSql,
            $params,
            0
        );

        $perPage = max(1, min(100, $perPage));
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = max(1, min($pages, $page));
        $offset  = ($page - 1) * $perPage;

        $items = $this->db->fetchAll(
            'SELECT i.id, i.invoice_no, i.reservation_id,
                    i.subtotal, i.discount_amount, i.tax_amount, i.service_amount,
                    i.total_amount, i.paid_amount, i.balance_amount,
                    i.issued_at, i.issued_by,
                    r.reservation_no, r.check_in_date, r.check_out_date, r.nights,
                    g.guest_no,
                    g.given_name, g.father_name, g.grandfather_name, g.family_name,
                    g.phone AS guest_phone,
                    rm.room_number,
                    rt.name AS room_type_name
             ' . $from . $whereSql . '
             ORDER BY i.issued_at DESC, i.id DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return [
            'items'    => $items,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
            'pages'    => $pages,
        ];
    }

    /**
     * Simple status counts for the list page header.
     *
     * @return array{total:int,paid:int,partial:int,unpaid:float}
     */
    public function statusCounts(): array
    {
        $total   = (int)   $this->db->fetchValue('SELECT COUNT(*) FROM invoices', [], 0);
        $paid    = (int)   $this->db->fetchValue('SELECT COUNT(*) FROM invoices WHERE balance_amount <= 0.01', [], 0);
        $partial = (int)   $this->db->fetchValue('SELECT COUNT(*) FROM invoices WHERE paid_amount > 0.01 AND balance_amount > 0.01', [], 0);
        $unpaid  = (float) $this->db->fetchValue('SELECT COALESCE(SUM(balance_amount),0) FROM invoices WHERE balance_amount > 0.01', [], 0.0);

        return ['total' => $total, 'paid' => $paid, 'partial' => $partial, 'unpaid' => $unpaid];
    }
}
