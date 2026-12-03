<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Repository;

/**
 * RemoteOrderRepository
 * =========================================================
 * Persistence for `remote_orders` and `remote_order_items`.
 * =========================================================
 */
final class RemoteOrderRepository extends Repository
{
    protected string $table = 'remote_orders';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'customer_id', 'order_no', 'customer_name', 'customer_phone', 'customer_email',
        'service_mode', 'corridor_point', 'delivery_address',
        'customer_lat', 'customer_lng', 'distance_km', 'delivery_zone',
        'payment_method', 'payment_account', 'payment_reference',
        'screenshot_path', 'subtotal', 'delivery_fee', 'total_amount',
        'notes', 'status', 'verified_by', 'verified_at', 'rejection_reason',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'id DESC';

    public function __construct(?Database $db = null)
    {
        parent::__construct($db ?? Database::instance());
    }

    public function nextOrderNo(): string
    {
        $prefix = 'WH-ORD-' . date('Ymd') . '-';
        $count  = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM remote_orders WHERE order_no LIKE ?',
            [$prefix . '%'],
            0
        );
        return $prefix . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string,mixed>               $orderData
     * @param array<int,array<string,mixed>>    $items
     */
    public function createWithItems(array $orderData, array $items): int
    {
        $orderId = 0;

        $this->db->transaction(function (Database $db) use ($orderData, $items, &$orderId): void {
            $orderId = (int) $this->insert($orderData);

            foreach ($items as $item) {
                $db->execute(
                    'INSERT INTO remote_order_items
                        (remote_order_id, service_id, item_name, unit_price, quantity, line_total)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [
                        $orderId,
                        $item['service_id'],
                        $item['item_name'],
                        $item['unit_price'],
                        $item['quantity'],
                        $item['line_total'],
                    ]
                );
            }
        });

        return $orderId;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findWithItems(int $orderId): ?array
    {
        $order = $this->db->fetchOne(
            'SELECT o.*, u.full_name AS verified_by_name
               FROM remote_orders o
               LEFT JOIN users u ON u.id = o.verified_by
              WHERE o.id = ?
              LIMIT 1',
            [$orderId]
        );
        if ($order === null) {
            return null;
        }

        $order['items'] = $this->db->fetchAll(
            'SELECT * FROM remote_order_items WHERE remote_order_id = ? ORDER BY id ASC',
            [$orderId]
        );

        return $order;
    }

    /**
     * Public tracker lookup by order number + matching phone suffix.
     *
     * @return array<string,mixed>|null
     */
    public function findByOrderNoAndPhone(string $orderNo, string $phone): ?array
    {
        $orderNo = strtoupper(trim($orderNo));
        $digits  = preg_replace('/\D+/', '', $phone) ?? '';
        if ($orderNo === '' || strlen($digits) < 6) {
            return null;
        }

        $order = $this->db->fetchOne(
            'SELECT * FROM remote_orders WHERE UPPER(order_no) = ? LIMIT 1',
            [$orderNo]
        );
        if ($order === null) {
            return null;
        }

        $storedDigits = preg_replace('/\D+/', '', (string) ($order['customer_phone'] ?? '')) ?? '';
        if (!str_ends_with($storedDigits, substr($digits, -8)) && $storedDigits !== $digits) {
            return null;
        }

        $order['items'] = $this->db->fetchAll(
            'SELECT * FROM remote_order_items WHERE remote_order_id = ? ORDER BY id ASC',
            [(int) $order['id']]
        );

        return $order;
    }

    /**
     * @param array{q?:string,status?:string,payment_method?:string,service_mode?:string} $filters
     * @return array<int,array<string,mixed>>
     */
    public function listFiltered(array $filters = []): array
    {
        $sql    = 'SELECT o.*,
                          (SELECT COUNT(*) FROM remote_order_items i WHERE i.remote_order_id = o.id) AS item_count,
                          u.full_name AS verified_by_name
                     FROM remote_orders o
                     LEFT JOIN users u ON u.id = o.verified_by
                    WHERE 1=1';
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND (o.order_no LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ? OR o.corridor_point LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $sql .= ' AND o.status = ?';
            $params[] = $status;
        }

        $pm = trim((string) ($filters['payment_method'] ?? ''));
        if ($pm !== '') {
            $sql .= ' AND o.payment_method = ?';
            $params[] = $pm;
        }

        $sm = trim((string) ($filters['service_mode'] ?? ''));
        if ($sm !== '') {
            $sql .= ' AND o.service_mode = ?';
            $params[] = $sm;
        }

        $sql .= ' ORDER BY FIELD(o.status, "pending_verification", "verified", "preparing", "out_for_delivery", "delivered", "rejected", "cancelled"), o.id DESC';

        return $this->db->fetchAll($sql, $params);
    }

    public function countPendingVerification(): int
    {
        try {
            return (int) $this->db->fetchValue(
                "SELECT COUNT(*) FROM remote_orders WHERE status = 'pending_verification'",
                [],
                0
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * List all remote orders belonging to a logged-in customer (matched by customer_id or phone/email).
     *
     * @return array<int,array<string,mixed>>
     */
    public function listForCustomer(int $customerId, string $phone = '', string $email = ''): array
    {
        $sql    = 'SELECT o.* FROM remote_orders o WHERE (o.customer_id = ?';
        $params = [$customerId];

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) >= 7) {
            $sql .= ' OR REPLACE(REPLACE(o.customer_phone, "+", ""), " ", "") LIKE ?';
            $params[] = '%' . substr($digits, -9);
        }
        $email = strtolower(trim($email));
        if ($email !== '') {
            $sql .= ' OR LOWER(o.customer_email) = ?';
            $params[] = $email;
        }

        $sql .= ') ORDER BY o.id DESC LIMIT 50';

        $rows = $this->db->fetchAll($sql, $params);
        foreach ($rows as &$row) {
            $row['items'] = $this->db->fetchAll(
                'SELECT * FROM remote_order_items WHERE remote_order_id = ? ORDER BY id ASC',
                [(int) $row['id']]
            );
        }
        unset($row);

        return $rows;
    }

    /**
     * Dashboard summary for Manager / Admin / Receptionist.
     *
     * @return array{total:int,pending:int,active_delivery:int,delivered:int,today_revenue:float,recent:array<int,array<string,mixed>>}
     */
    public function dashboardSummary(int $limit = 8): array
    {
        $empty = [
            'total'           => 0,
            'pending'         => 0,
            'active_delivery' => 0,
            'delivered'       => 0,
            'today_revenue'   => 0.0,
            'recent'          => [],
        ];

        try {
            $counts = $this->db->fetchAll('SELECT status, COUNT(*) AS cnt FROM remote_orders GROUP BY status');
            foreach ($counts as $c) {
                $st  = (string) $c['status'];
                $cnt = (int) $c['cnt'];
                $empty['total'] += $cnt;
                if ($st === 'pending_verification') {
                    $empty['pending'] += $cnt;
                } elseif (in_array($st, ['verified', 'preparing', 'out_for_delivery'], true)) {
                    $empty['active_delivery'] += $cnt;
                } elseif ($st === 'delivered') {
                    $empty['delivered'] += $cnt;
                }
            }

            $empty['today_revenue'] = (float) $this->db->fetchValue(
                "SELECT COALESCE(SUM(total_amount), 0)
                   FROM remote_orders
                  WHERE DATE(created_at) = CURDATE()
                    AND status IN ('verified', 'preparing', 'out_for_delivery', 'delivered')",
                [],
                0.0
            );

            $empty['recent'] = $this->db->fetchAll(
                'SELECT o.*,
                        (SELECT COUNT(*) FROM remote_order_items i WHERE i.remote_order_id = o.id) AS item_count
                   FROM remote_orders o
                  ORDER BY FIELD(o.status, "pending_verification", "verified", "preparing", "out_for_delivery", "delivered", "rejected", "cancelled"), o.id DESC
                  LIMIT ' . max(1, (int) $limit)
            );
        } catch (\Throwable) {
            return $empty;
        }

        return $empty;
    }
}
