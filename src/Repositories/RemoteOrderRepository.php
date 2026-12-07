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
        'screenshot_path', 'receipt_mime', 'receipt_data',
        'national_id_path', 'national_id_mime', 'national_id_data',
        'subtotal', 'delivery_fee', 'total_amount',
        'notes', 'status', 'verified_by', 'verified_at', 'rejection_reason',
        'customer_ack_recipient', 'customer_ack_message', 'customer_ack_at',
    ];

    private const LIST_COLUMNS = 'o.id, o.customer_id, o.order_no, o.customer_name, o.customer_phone, o.customer_email,
        o.service_mode, o.corridor_point, o.delivery_address,
        o.customer_lat, o.customer_lng, o.distance_km, o.delivery_zone,
        o.payment_method, o.payment_account, o.payment_reference,
        o.screenshot_path, o.receipt_mime, o.national_id_path, o.national_id_mime,
        o.subtotal, o.delivery_fee, o.total_amount,
        o.notes, o.status, o.verified_by, o.verified_at, o.rejection_reason,
        o.customer_ack_recipient, o.customer_ack_message, o.customer_ack_at,
        o.created_at, o.updated_at';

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
        $maxSeq = (int) $this->db->fetchValue(
            "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(order_no, '-', -1) AS UNSIGNED)), 0)
               FROM remote_orders
              WHERE order_no LIKE ?",
            [$prefix . '%'],
            0
        );

        $seq = max(1, $maxSeq + 1);
        for ($i = 0; $i < 25; $i++) {
            $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $exists    = (int) $this->db->fetchValue(
                'SELECT COUNT(*) FROM remote_orders WHERE order_no = ?',
                [$candidate],
                0
            );
            if ($exists === 0) {
                return $candidate;
            }
            $seq++;
        }

        return $prefix . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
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
            'SELECT ' . self::LIST_COLUMNS . ', u.full_name AS verified_by_name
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
     * Fetch stored payment receipt or customer National ID binary/base64 payload from the database.
     *
     * @return array{path:?string,mime:?string,data:?string}|null
     */
    public function findStoredDocument(int $orderId, string $kind): ?array
    {
        $cols = $kind === 'national_id'
            ? 'national_id_path AS path, national_id_mime AS mime, national_id_data AS data'
            : 'screenshot_path AS path, receipt_mime AS mime, receipt_data AS data';

        return $this->db->fetchOne(
            "SELECT {$cols} FROM remote_orders WHERE id = ? LIMIT 1",
            [$orderId]
        );
    }

    /**
     * Fetch payment receipt binary/base64 payload stored in the database.
     *
     * @return array{screenshot_path:string,receipt_mime:?string,receipt_data:?string}|null
     */
    public function findReceipt(int $orderId): ?array
    {
        return $this->db->fetchOne(
            'SELECT screenshot_path, receipt_mime, receipt_data
               FROM remote_orders
              WHERE id = ?
              LIMIT 1',
            [$orderId]
        );
    }

    /**
     * Recent delivered-service thank-you confirmations addressed to Admin or Manager.
     *
     * @return array<int,array<string,mixed>>
     */
    public function recentAcknowledgementsForRole(string $roleCode, int $limit = 10): array
    {
        if (!in_array($roleCode, ['admin', 'manager'], true)) {
            return [];
        }

        try {
            $rows = $this->db->fetchAll(
                "SELECT " . self::LIST_COLUMNS . "
                   FROM remote_orders o
                  WHERE o.status = 'delivered'
                    AND o.customer_ack_at IS NOT NULL
                    AND o.customer_ack_recipient IN (?, 'both')
                  ORDER BY o.customer_ack_at DESC, o.id DESC
                  LIMIT " . max(1, (int) $limit),
                [$roleCode]
            );
            return $this->attachItems($rows);
        } catch (\Throwable) {
            return [];
        }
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
            'SELECT ' . self::LIST_COLUMNS . ' FROM remote_orders o WHERE UPPER(o.order_no) = ? LIMIT 1',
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
        $sql    = 'SELECT ' . self::LIST_COLUMNS . ',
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

        $sql .= " ORDER BY FIELD(o.status, 'pending_verification', 'verified', 'preparing', 'out_for_delivery', 'delivered', 'rejected', 'cancelled'), o.id DESC";

        return $this->attachItems($this->db->fetchAll($sql, $params));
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
        $sql    = 'SELECT ' . self::LIST_COLUMNS . ' FROM remote_orders o WHERE (o.customer_id = ?';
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

        return $this->attachItems($this->db->fetchAll($sql, $params));
    }

    /**
     * Dashboard summary for Manager / Admin / Receptionist / Accountant / Housekeeping.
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

            $recentRows = $this->db->fetchAll(
                'SELECT ' . self::LIST_COLUMNS . ',
                        (SELECT COUNT(*) FROM remote_order_items i WHERE i.remote_order_id = o.id) AS item_count
                   FROM remote_orders o
                  ORDER BY FIELD(o.status, \'pending_verification\', \'verified\', \'preparing\', \'out_for_delivery\', \'delivered\', \'rejected\', \'cancelled\'), o.id DESC
                  LIMIT ' . max(1, (int) $limit)
            );
            $empty['recent'] = $this->attachItems($recentRows);
        } catch (\Throwable) {
            return $empty;
        }

        return $empty;
    }

    /**
     * Batch-load ordered items without N+1 per-row overhead when empty, keeping one clean helper.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function attachItems(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_values(array_unique(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows)));
        $ids = array_filter($ids, static fn (int $id): bool => $id > 0);
        if ($ids === []) {
            return $rows;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $itemRows     = $this->db->fetchAll(
            "SELECT * FROM remote_order_items WHERE remote_order_id IN ({$placeholders}) ORDER BY id ASC",
            $ids
        );

        $byOrder = [];
        foreach ($itemRows as $it) {
            $oid = (int) $it['remote_order_id'];
            $byOrder[$oid][] = $it;
        }

        foreach ($rows as &$row) {
            $oid          = (int) ($row['id'] ?? 0);
            $row['items'] = $byOrder[$oid] ?? [];
            if (!isset($row['item_count'])) {
                $row['item_count'] = count($row['items']);
            }
        }
        unset($row);

        return $rows;
    }
}
