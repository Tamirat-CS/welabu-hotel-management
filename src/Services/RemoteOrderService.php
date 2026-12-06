<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\RemoteOrderRepository;

/**
 * RemoteOrderService
 * =========================================================
 * Handles Welabu Hotel remote ordering, CBE/Telebirr payment
 * screenshot upload & verification, and Tulu Bolo /
 * Asgori-Waliso corridor delivery management.
 * =========================================================
 */
final class RemoteOrderService
{
    public const CBE_DEFAULT      = '1000371325836';
    public const TELEBIRR_DEFAULT = '0930909214';
    private const MAX_UPLOAD_BYTES = 5242880; // 5 MB

    public const STATUSES = [
        'pending_verification',
        'verified',
        'preparing',
        'out_for_delivery',
        'delivered',
        'rejected',
        'cancelled',
    ];

    private RemoteOrderRepository $orders;
    private LocationService $location;
    private Database $db;
    private AuditService $audit;

    public function __construct(
        ?RemoteOrderRepository $orders = null,
        ?LocationService $location = null,
        ?Database $db = null,
        ?AuditService $audit = null
    ) {
        $this->db       = $db ?? Database::instance();
        $this->orders   = $orders ?? new RemoteOrderRepository($this->db);
        $this->location = $location ?? new LocationService();
        $this->audit    = $audit ?? new AuditService(null, $this->db);
    }

    /**
     * Configured payment accounts (CBE & Telebirr).
     *
     * @return array{cbe:string,telebirr:string}
     */
    public function paymentAccounts(): array
    {
        $cbe = function_exists('service_config')
            ? (string) service_config('payment.cbe_account', self::CBE_DEFAULT)
            : self::CBE_DEFAULT;
        $telebirr = function_exists('service_config')
            ? (string) service_config('payment.telebirr_number', self::TELEBIRR_DEFAULT)
            : self::TELEBIRR_DEFAULT;

        return [
            'cbe'      => $cbe !== '' ? $cbe : self::CBE_DEFAULT,
            'telebirr' => $telebirr !== '' ? $telebirr : self::TELEBIRR_DEFAULT,
        ];
    }

    /**
     * Active catalog items customers can order remotely.
     *
     * @return array<int,array<string,mixed>>
     */
    public function catalog(): array
    {
        return $this->db->fetchAll(
            'SELECT id, code, name, description, price
               FROM services
              WHERE is_active = 1
              ORDER BY id ASC'
        );
    }

    public function uploadDirectory(): string
    {
        $base = defined('STORAGE_PATH') ? STORAGE_PATH : (dirname(__DIR__, 2) . '/storage');
        return rtrim($base, '/\\') . '/uploads/payment_screenshots';
    }

    /**
     * Validate and submit a customer's remote order with payment receipt (photo or PDF).
     *
     * @param array<string,mixed> $post
     * @param array<string,mixed> $files
     * @return array{ok:bool,errors:array<int,string>,order_no:?string,order_id:?int}
     */
    public function submitOrder(array $post, array $files, ?int $customerId = null): array
    {
        $errors = [];

        $customerName  = trim((string) ($post['customer_name'] ?? ''));
        $customerPhone = trim((string) ($post['customer_phone'] ?? ''));
        $customerEmail = strtolower(trim((string) ($post['customer_email'] ?? '')));
        $serviceMode   = trim((string) ($post['service_mode'] ?? 'tulu_bolo_delivery'));
        $corridorKey   = trim((string) ($post['corridor_point'] ?? 'tulu_bolo_center'));
        $address       = trim((string) ($post['delivery_address'] ?? ''));
        $paymentMethod = strtolower(trim((string) ($post['payment_method'] ?? '')));
        $paymentRef    = trim((string) ($post['payment_reference'] ?? ''));
        $notes         = trim((string) ($post['notes'] ?? ''));

        $latRaw = trim((string) ($post['customer_lat'] ?? ''));
        $lngRaw = trim((string) ($post['customer_lng'] ?? ''));
        $lat    = is_numeric($latRaw) ? (float) $latRaw : null;
        $lng    = is_numeric($lngRaw) ? (float) $lngRaw : null;

        if ($customerName === '' || mb_strlen($customerName) > 120) {
            $errors[] = 'Please enter your full name.';
        }
        if ($customerEmail === '' || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($customerEmail) > 120) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($customerPhone === '' || mb_strlen($customerPhone) < 7 || mb_strlen($customerPhone) > 25) {
            $errors[] = 'Please enter a valid phone number.';
        }
        if (!in_array($serviceMode, ['pickup', 'tulu_bolo_delivery', 'corridor_delivery'], true)) {
            $errors[] = 'Invalid service or delivery mode selected.';
        }
        if ($serviceMode !== 'pickup' && $address === '') {
            $errors[] = 'Please enter a delivery address or landmark along your route.';
        }
        if (!in_array($paymentMethod, ['cbe', 'telebirr'], true)) {
            $errors[] = 'Please select CBE or Telebirr as your payment method.';
        }

        // Validate items from DB catalog
        $rawQtys = $post['qty'] ?? [];
        if (!is_array($rawQtys)) {
            $rawQtys = [];
        }

        $catalogById = [];
        foreach ($this->catalog() as $svc) {
            $catalogById[(int) $svc['id']] = $svc;
        }

        $items    = [];
        $subtotal = 0.0;
        foreach ($rawQtys as $svcIdRaw => $qtyRaw) {
            $svcId = (int) $svcIdRaw;
            $qty   = (int) $qtyRaw;
            if ($qty <= 0 || !isset($catalogById[$svcId])) {
                continue;
            }
            $qty       = min(100, $qty);
            $svc       = $catalogById[$svcId];
            $unitPrice = (float) $svc['price'];
            $lineTotal = round($unitPrice * $qty, 2);
            $subtotal += $lineTotal;
            $items[] = [
                'service_id' => $svcId,
                'item_name'  => (string) $svc['name'],
                'unit_price' => number_format($unitPrice, 2, '.', ''),
                'quantity'   => $qty,
                'line_total' => number_format($lineTotal, 2, '.', ''),
            ];
        }

        if ($items === []) {
            $errors[] = 'Please choose at least one item or service with quantity 1 or more.';
        }

        // Evaluate delivery location along Tulu Bolo & Asgori-Waliso corridor
        $locEval = $this->location->evaluateDelivery($serviceMode, $corridorKey, $lat, $lng);
        if (!$locEval['ok']) {
            $errors[] = 'Selected location is ' . $locEval['distance_km'] . ' km from Welabu Hotel (Tulu Bolo). Delivery is available along Tulu Bolo town and the Asgori to Waliso corridor (up to 45 km).';
        }

        // Validate payment screenshot upload
        $upload = $files['payment_screenshot'] ?? null;
        $storedFilename = null;
        if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Please attach a screenshot photo of your CBE or Telebirr payment receipt.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'order_no' => null, 'order_id' => null];
        }

        $uploadRes = $this->storeScreenshot($upload);
        if (!$uploadRes['ok']) {
            return ['ok' => false, 'errors' => [$uploadRes['error']], 'order_no' => null, 'order_id' => null];
        }
        $storedFilename = $uploadRes['filename'];

        $accounts       = $this->paymentAccounts();
        $paymentAccount = $paymentMethod === 'cbe' ? $accounts['cbe'] : $accounts['telebirr'];
        $deliveryFee    = (float) $locEval['delivery_fee'];
        $totalAmount    = round($subtotal + $deliveryFee, 2);
        $orderNo        = $this->orders->nextOrderNo();

        $orderId = $this->orders->createWithItems([
            'customer_id'       => $customerId && $customerId > 0 ? $customerId : null,
            'order_no'          => $orderNo,
            'customer_name'     => $customerName,
            'customer_phone'    => $customerPhone,
            'customer_email'    => $customerEmail,
            'service_mode'      => $locEval['service_mode'],
            'corridor_point'    => $locEval['corridor_point'],
            'delivery_address'  => $address !== '' ? $address : 'Welabu Hotel, Tulu Bolo',
            'customer_lat'      => $locEval['lat'],
            'customer_lng'      => $locEval['lng'],
            'distance_km'       => $locEval['distance_km'],
            'delivery_zone'     => $locEval['delivery_zone'],
            'payment_method'    => $paymentMethod,
            'payment_account'   => $paymentAccount,
            'payment_reference' => $paymentRef !== '' ? $paymentRef : null,
            'screenshot_path'   => $storedFilename,
            'receipt_mime'      => $uploadRes['mime'],
            'receipt_data'      => $uploadRes['data'],
            'subtotal'          => number_format($subtotal, 2, '.', ''),
            'delivery_fee'      => number_format($deliveryFee, 2, '.', ''),
            'total_amount'      => number_format($totalAmount, 2, '.', ''),
            'notes'             => $notes !== '' ? $notes : null,
            'status'            => 'pending_verification',
        ], $items);

        return ['ok' => true, 'errors' => [], 'order_no' => $orderNo, 'order_id' => $orderId];
    }

    /**
     * Validate and store an uploaded payment receipt (JPG, PNG, WEBP photo or PDF)
     * in the database (for cloud persistence) and safely outside the web root on disk.
     *
     * @param array<string,mixed> $file
     * @return array{ok:bool,filename:string,mime:string,data:?string,error:string}
     */
    private function storeScreenshot(array $file): array
    {
        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size    = (int) ($file['size'] ?? 0);

        if ($tmpPath === '' || (!is_uploaded_file($tmpPath) && !is_file($tmpPath))) {
            return ['ok' => false, 'filename' => '', 'mime' => '', 'data' => null, 'error' => 'Invalid uploaded file.'];
        }
        if ($size <= 0 || $size > self::MAX_UPLOAD_BYTES) {
            return ['ok' => false, 'filename' => '', 'mime' => '', 'data' => null, 'error' => 'Receipt file size must be under 5 MB.'];
        }

        $ext       = null;
        $mimeOut   = 'image/jpeg';
        $header    = @file_get_contents($tmpPath, false, null, 0, 8);
        $finfoMime = '';
        if (function_exists('finfo_open')) {
            $fi = @finfo_open(FILEINFO_MIME_TYPE);
            if ($fi !== false) {
                $finfoMime = (string) @finfo_file($fi, $tmpPath);
                @finfo_close($fi);
            }
        }

        // 1. Accept real PDF receipt
        if (is_string($header) && str_starts_with($header, '%PDF-')
            && ($finfoMime === '' || $finfoMime === 'application/pdf')) {
            $ext     = 'pdf';
            $mimeOut = 'application/pdf';
        } else {
            // 2. Accept real photo (JPG, PNG, WEBP)
            $imgInfo = @getimagesize($tmpPath);
            $mimeMap = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];
            $mime = is_array($imgInfo) ? (string) ($imgInfo['mime'] ?? '') : '';
            if (isset($mimeMap[$mime])) {
                $ext     = $mimeMap[$mime];
                $mimeOut = $mime;
            }
        }

        if ($ext === null) {
            return ['ok' => false, 'filename' => '', 'mime' => '', 'data' => null, 'error' => 'Uploaded receipt must be a valid photo (JPG, PNG, WEBP) or PDF file.'];
        }

        $rawBytes    = @file_get_contents($tmpPath);
        $encodedData = is_string($rawBytes) && $rawBytes !== '' ? base64_encode($rawBytes) : null;
        $filename    = 'pay_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;

        // Also cache on disk when storage directory is writable (best-effort on ephemeral cloud containers)
        $dir = $this->uploadDirectory();
        if (is_dir($dir) || @mkdir($dir, 0775, true)) {
            $dest = $dir . DIRECTORY_SEPARATOR . $filename;
            if (is_uploaded_file($tmpPath)) {
                @move_uploaded_file($tmpPath, $dest);
            } else {
                @copy($tmpPath, $dest);
            }
        }

        if ($encodedData === null && !is_file($dir . DIRECTORY_SEPARATOR . $filename)) {
            return ['ok' => false, 'filename' => '', 'mime' => '', 'data' => null, 'error' => 'Failed to save payment receipt file.'];
        }

        return ['ok' => true, 'filename' => $filename, 'mime' => $mimeOut, 'data' => $encodedData, 'error' => ''];
    }

    /**
     * Resolve safe disk path or DB-persisted bytes & MIME for an order's payment receipt (photo or PDF).
     *
     * @return array{path:string,mime:string,bytes:?string}|null
     */
    public function screenshotFile(int $orderId): ?array
    {
        $order = $this->orders->findReceipt($orderId);
        if ($order === null) {
            return null;
        }
        $name = basename((string) ($order['screenshot_path'] ?? ''));
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = (string) ($order['receipt_mime'] ?? '');
        if ($mime === '') {
            $mime = match ($ext) {
                'pdf'   => 'application/pdf',
                'png'   => 'image/png',
                'webp'  => 'image/webp',
                default => 'image/jpeg',
            };
        }

        if ($name !== '') {
            $full = $this->uploadDirectory() . DIRECTORY_SEPARATOR . $name;
            if (is_file($full)) {
                return ['path' => $full, 'mime' => $mime, 'bytes' => null];
            }
        }

        $b64 = (string) ($order['receipt_data'] ?? '');
        if ($b64 !== '') {
            $decoded = base64_decode($b64, true);
            if (is_string($decoded) && $decoded !== '') {
                return ['path' => '', 'mime' => $mime, 'bytes' => $decoded];
            }
        }

        return null;
    }

    /**
     * Update an order status (payment verify/reject, preparing, out_for_delivery, delivered).
     *
     * @return array{ok:bool,error:?string}
     */
    public function updateStatus(int $orderId, string $newStatus, int $actorId, string $reason = ''): array
    {
        if (!in_array($newStatus, self::STATUSES, true)) {
            return ['ok' => false, 'error' => 'Invalid order status.'];
        }
        $order = $this->orders->findWithItems($orderId);
        if ($order === null) {
            return ['ok' => false, 'error' => 'Order not found.'];
        }

        $update = ['status' => $newStatus];
        if (in_array($newStatus, ['verified', 'preparing', 'out_for_delivery', 'delivered'], true)
            && empty($order['verified_by'])) {
            $update['verified_by'] = $actorId;
            $update['verified_at'] = date('Y-m-d H:i:s');
        }
        if ($newStatus === 'rejected') {
            $update['verified_by']      = $actorId;
            $update['verified_at']      = date('Y-m-d H:i:s');
            $update['rejection_reason'] = $reason !== '' ? mb_substr($reason, 0, 255) : 'Payment screenshot could not be verified.';
        }

        $this->orders->update($orderId, $update);
        $this->audit->log(
            $actorId,
            'remote_orders',
            'remote_order.' . $newStatus,
            $orderId,
            "Remote order {$order['order_no']} status changed to {$newStatus}"
        );

        return ['ok' => true, 'error' => null];
    }
}
