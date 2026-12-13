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
     * Active catalog items customers can order remotely (including optional service photo metadata).
     *
     * @return array<int,array<string,mixed>>
     */
    public function catalog(bool $includeInactive = false): array
    {
        $where = $includeInactive ? '' : 'WHERE is_active = 1 ';
        return $this->db->fetchAll(
            "SELECT id, code, name, description, price, image_path, image_mime, is_active
               FROM services
              {$where}ORDER BY id ASC"
        );
    }

    /**
     * Return catalog services annotated with live availability (`is_available`,
     * `availability_reason`), including both Admin ON/OFF state and same-day
     * single-venue exclusivity (e.g., Conference Room already reserved today).
     *
     * @return array<int,array<string,mixed>>
     */
    public function catalogWithAvailability(bool $includeInactive = true): array
    {
        $rows       = $this->catalog($includeInactive);
        $takenToday = $this->unavailableTodayMap();

        foreach ($rows as &$row) {
            $id     = (int) ($row['id'] ?? 0);
            $active = ((int) ($row['is_active'] ?? 0) === 1);
            if (!$active) {
                $row['is_available']        = false;
                $row['availability_reason'] = 'Turned OFF / Unavailable Today';
            } elseif (isset($takenToday[$id])) {
                $row['is_available']        = false;
                $row['availability_reason'] = $takenToday[$id];
            } else {
                $row['is_available']        = true;
                $row['availability_reason'] = '';
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Admin instant ON / OFF availability toggle for any service.
     *
     * @return array{ok:bool,is_active:int,name:string,error:?string}
     */
    public function toggleServiceActive(int $serviceId, int $actorId = 0): array
    {
        $row = $this->db->fetchOne('SELECT id, code, name, is_active FROM services WHERE id = ? LIMIT 1', [$serviceId]);
        if ($row === null) {
            return ['ok' => false, 'is_active' => 0, 'name' => '', 'error' => 'Service not found.'];
        }

        $newActive = ((int) ($row['is_active'] ?? 0) === 1) ? 0 : 1;
        $this->db->execute('UPDATE services SET is_active = ? WHERE id = ?', [$newActive, $serviceId]);

        $stateLabel = $newActive === 1 ? 'ON (Available)' : 'OFF (Unavailable)';
        if ($actorId > 0) {
            $this->audit->log(
                $actorId,
                'services',
                'service.toggle',
                $serviceId,
                "Toggled service '{$row['name']}' ({$row['code']}) to {$stateLabel}"
            );
        }

        return [
            'ok'        => true,
            'is_active' => $newActive,
            'name'      => (string) $row['name'],
            'error'     => null,
        ];
    }

    /**
     * Detect exclusive single-capacity services (such as Conference Room `CONF`)
     * already taken today by an active remote order or active hotel reservation.
     *
     * @return array<int,string> Map of service_id => reason
     */
    public function unavailableTodayMap(): array
    {
        $taken = [];
        try {
            $orderRows = $this->db->fetchAll(
                "SELECT DISTINCT s.id
                   FROM services s
                   JOIN remote_order_items roi ON roi.service_id = s.id
                   JOIN remote_orders ro       ON ro.id = roi.remote_order_id
                  WHERE UPPER(s.code) = 'CONF'
                    AND DATE(ro.created_at) = CURDATE()
                    AND ro.status NOT IN ('rejected', 'cancelled')"
            );
            foreach ($orderRows as $r) {
                $taken[(int) $r['id']] = 'Already booked today — unavailable for another guest';
            }

            $resRows = $this->db->fetchAll(
                "SELECT DISTINCT s.id
                   FROM services s
                   JOIN reservation_services rs ON rs.service_id = s.id
                   JOIN reservations r          ON r.id = rs.reservation_id
                  WHERE UPPER(s.code) = 'CONF'
                    AND rs.service_date = CURDATE()
                    AND r.status NOT IN ('cancelled', 'no_show', 'checked_out')"
            );
            foreach ($resRows as $r) {
                $taken[(int) $r['id']] = 'Already reserved for an in-house guest today';
            }
        } catch (\Throwable) {
            // Optional fallback for minimal test schemas
        }
        return $taken;
    }

    /**
     * Admin creates or updates a service in the catalog, optionally uploading a service photo (JPG, PNG, WEBP).
     *
     * @param array<string,mixed>      $post
     * @param array<string,mixed>|null $photoFile
     * @return array{ok:bool,error:?string,service_id:?int}
     */
    public function saveCatalogService(array $post, ?array $photoFile = null, ?int $serviceId = null, int $actorId = 0): array
    {
        $name        = trim((string) ($post['name'] ?? ''));
        $code        = strtoupper(preg_replace('/[^A-Za-z0-9_-]+/', '_', trim((string) ($post['code'] ?? ''))) ?? '');
        $description = trim((string) ($post['description'] ?? ''));
        $priceRaw    = trim((string) ($post['price'] ?? ''));
        $isActive    = isset($post['is_active']) ? (int) ((bool) $post['is_active']) : 1;

        if ($name === '' || mb_strlen($name) > 80) {
            return ['ok' => false, 'error' => 'Please enter a valid service name (max 80 chars).', 'service_id' => null];
        }
        if ($code === '') {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $name) ?? 'SVC');
            $code = trim(substr($code, 0, 24), '_');
            if ($code === '') {
                $code = 'SVC_' . substr(bin2hex(random_bytes(2)), 0, 4);
            }
        }
        if (!is_numeric($priceRaw) || (float) $priceRaw < 0) {
            return ['ok' => false, 'error' => 'Please enter a valid non-negative service price.', 'service_id' => null];
        }
        $price = number_format((float) $priceRaw, 2, '.', '');

        $imgData = null;
        if (is_array($photoFile) && (int) ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $up = $this->storeUploadedDocument($photoFile, 'svc_', 'service photo', false);
            if (!$up['ok']) {
                return ['ok' => false, 'error' => $up['error'], 'service_id' => null];
            }
            $imgData = $up;
        }

        $dupParams = [$code];
        $dupSql    = 'SELECT id FROM services WHERE code = ?';
        if ($serviceId !== null && $serviceId > 0) {
            $dupSql .= ' AND id != ?';
            $dupParams[] = $serviceId;
        }
        if ($this->db->fetchOne($dupSql . ' LIMIT 1', $dupParams) !== null) {
            return ['ok' => false, 'error' => "Service code '{$code}' already exists.", 'service_id' => null];
        }

        if ($serviceId !== null && $serviceId > 0) {
            $fields = 'code = ?, name = ?, description = ?, price = ?, is_active = ?';
            $params = [$code, $name, $description !== '' ? $description : null, $price, $isActive];
            if ($imgData !== null) {
                $fields .= ', image_path = ?, image_mime = ?, image_data = ?';
                array_push($params, $imgData['filename'], $imgData['mime'], $imgData['data']);
            }
            $params[] = $serviceId;
            $this->db->execute("UPDATE services SET {$fields} WHERE id = ?", $params);
            $savedId = $serviceId;
        } else {
            $this->db->execute(
                'INSERT INTO services (code, name, description, price, image_path, image_mime, image_data, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $code,
                    $name,
                    $description !== '' ? $description : null,
                    $price,
                    $imgData['filename'] ?? null,
                    $imgData['mime']     ?? null,
                    $imgData['data']     ?? null,
                    $isActive,
                ]
            );
            $savedId = (int) $this->db->lastInsertId();
        }

        if ($actorId > 0) {
            $this->audit->log($actorId, 'services', $serviceId ? 'service.update' : 'service.create', $savedId, "Saved service {$name} ({$code})");
        }

        return ['ok' => true, 'error' => null, 'service_id' => $savedId];
    }

    /**
     * Resolve disk or DB-persisted photo for a catalog service.
     *
     * @return array{path:string,mime:string,bytes:?string}|null
     */
    public function serviceImageFile(int $serviceId): ?array
    {
        $row = $this->db->fetchOne(
            'SELECT code, image_path AS path, image_mime AS mime, image_data AS data FROM services WHERE id = ? LIMIT 1',
            [$serviceId]
        );
        if ($row === null) {
            return null;
        }
        $resolved = $this->resolveDocumentRecord($row);
        if ($resolved !== null) {
            return $resolved;
        }

        // Fall back to committed bundled service photo matching the service code (if present)
        $codeSlug = strtolower(preg_replace('/[^a-z0-9_-]+/i', '', (string) ($row['code'] ?? '')) ?? '');
        if ($codeSlug !== '') {
            $bundled = $this->resolveBundledServiceAsset('assets/images/services/' . $codeSlug . '.jpg');
            if ($bundled !== null) {
                return $bundled;
            }
        }
        return null;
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

        // Validate items from DB catalog (checking both ON/OFF toggle and single-slot today bookings)
        $rawQtys = $post['qty'] ?? [];
        if (!is_array($rawQtys)) {
            $rawQtys = [];
        }

        $catalogById = [];
        foreach ($this->catalogWithAvailability(true) as $svc) {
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
            $svc = $catalogById[$svcId];
            if (empty($svc['is_available'])) {
                $why = (string) ($svc['availability_reason'] ?? 'Unavailable today');
                $errors[] = "Service '{$svc['name']}' is not available ({$why}) and cannot be ordered.";
                continue;
            }
            $qty       = min(100, $qty);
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

        if ($items === [] && $errors === []) {
            $errors[] = 'Please choose at least one available item or service with quantity 1 or more.';
        }

        // Evaluate delivery location along Tulu Bolo & Asgori-Waliso corridor
        $locEval = $this->location->evaluateDelivery($serviceMode, $corridorKey, $lat, $lng);
        if (!$locEval['ok']) {
            $errors[] = 'Selected location is ' . $locEval['distance_km'] . ' km from Welabu Motel (Tulu Bolo). Delivery is available along Tulu Bolo town and the Asgori to Waliso corridor (up to 45 km).';
        }

        // Validate payment screenshot and National ID uploads
        $upload         = $files['payment_screenshot'] ?? null;
        $nationalIdFile = $files['national_id_file'] ?? null;
        if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Please attach a screenshot photo or PDF of your CBE or Telebirr payment receipt.';
        }
        if (!is_array($nationalIdFile) || (int) ($nationalIdFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Please upload a photo or PDF copy of your National ID.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'order_no' => null, 'order_id' => null];
        }

        $uploadRes = $this->storeUploadedDocument($upload, 'pay_', 'payment receipt');
        if (!$uploadRes['ok']) {
            return ['ok' => false, 'errors' => [$uploadRes['error']], 'order_no' => null, 'order_id' => null];
        }
        $nidRes = $this->storeUploadedDocument($nationalIdFile, 'nid_', 'National ID');
        if (!$nidRes['ok']) {
            return ['ok' => false, 'errors' => [$nidRes['error']], 'order_no' => null, 'order_id' => null];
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
            'delivery_address'  => $address !== '' ? $address : 'Welabu Motel, Tulu Bolo',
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
            'national_id_path'  => $nidRes['filename'],
            'national_id_mime'  => $nidRes['mime'],
            'national_id_data'  => $nidRes['data'],
            'subtotal'          => number_format($subtotal, 2, '.', ''),
            'delivery_fee'      => number_format($deliveryFee, 2, '.', ''),
            'total_amount'      => number_format($totalAmount, 2, '.', ''),
            'notes'             => $notes !== '' ? $notes : null,
            'status'            => 'pending_verification',
        ], $items);

        return ['ok' => true, 'errors' => [], 'order_no' => $orderNo, 'order_id' => $orderId];
    }

    /**
     * Validate and store an uploaded document (payment receipt or National ID: JPG, PNG, WEBP or PDF)
     * in the database (for cloud persistence) and safely outside the web root on disk.
     *
     * @param array<string,mixed> $file
     * @return array{ok:bool,filename:string,mime:string,data:?string,error:string}
     */
    private function storeUploadedDocument(
        array $file,
        string $prefix = 'doc_',
        string $label = 'document',
        bool $allowPdf = true
    ): array {
        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size    = (int) ($file['size'] ?? 0);

        if ($tmpPath === '' || (!is_uploaded_file($tmpPath) && !is_file($tmpPath))) {
            return ['ok' => false, 'filename' => '', 'mime' => '', 'data' => null, 'error' => "Invalid uploaded {$label} file."];
        }
        if ($size <= 0 || $size > self::MAX_UPLOAD_BYTES) {
            return ['ok' => false, 'filename' => '', 'mime' => '', 'data' => null, 'error' => ucfirst($label) . ' file size must be under 5 MB.'];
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

        // 1. Accept real PDF document when allowed
        if ($allowPdf && is_string($header) && str_starts_with($header, '%PDF-')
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
            $types = $allowPdf ? 'photo (JPG, PNG, WEBP) or PDF file' : 'photo (JPG, PNG, WEBP)';
            return ['ok' => false, 'filename' => '', 'mime' => '', 'data' => null, 'error' => "Uploaded {$label} must be a valid {$types}."];
        }

        $rawBytes    = @file_get_contents($tmpPath);
        $encodedData = is_string($rawBytes) && $rawBytes !== '' ? base64_encode($rawBytes) : null;
        $filename    = $prefix . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;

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
            return ['ok' => false, 'filename' => '', 'mime' => '', 'data' => null, 'error' => "Failed to save {$label} file."];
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
        return $this->resolveStoredDocument($orderId, 'receipt');
    }

    /**
     * Resolve safe disk path or DB-persisted bytes & MIME for an order's customer National ID (photo or PDF).
     *
     * @return array{path:string,mime:string,bytes:?string}|null
     */
    public function nationalIdFile(int $orderId): ?array
    {
        return $this->resolveStoredDocument($orderId, 'national_id');
    }

    /**
     * @return array{path:string,mime:string,bytes:?string}|null
     */
    private function resolveStoredDocument(int $orderId, string $kind): ?array
    {
        return $this->resolveDocumentRecord($this->orders->findStoredDocument($orderId, $kind));
    }

    /**
     * @param array<string,mixed>|null $doc
     * @return array{path:string,mime:string,bytes:?string}|null
     */
    private function resolveDocumentRecord(?array $doc): ?array
    {
        if ($doc === null) {
            return null;
        }
        $name = basename((string) ($doc['path'] ?? ''));
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = (string) ($doc['mime'] ?? '');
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

        $b64 = (string) ($doc['data'] ?? '');
        if ($b64 !== '') {
            $decoded = base64_decode($b64, true);
            if (is_string($decoded) && $decoded !== '') {
                return ['path' => '', 'mime' => $mime, 'bytes' => $decoded];
            }
        }

        $rel = ltrim(str_replace('\\', '/', (string) ($doc['path'] ?? '')), '/');
        if (str_starts_with($rel, 'assets/images/services/')) {
            return $this->resolveBundledServiceAsset($rel, $mime);
        }

        return null;
    }

    /**
     * Resolve a bundled static service photograph shipped in public/assets/images/services/.
     *
     * @return array{path:string,mime:string,bytes:?string}|null
     */
    private function resolveBundledServiceAsset(string $relPath, string $fallbackMime = 'image/jpeg'): ?array
    {
        $baseDir = realpath(BASE_PATH . '/public/assets/images/services');
        if ($baseDir === false) {
            return null;
        }
        $target = realpath(BASE_PATH . '/public/' . ltrim($relPath, '/'));
        if ($target === false || !is_file($target) || !str_starts_with($target, $baseDir . DIRECTORY_SEPARATOR)) {
            return null;
        }
        $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png'   => 'image/png',
            'webp'  => 'image/webp',
            'jpg',
            'jpeg'  => 'image/jpeg',
            default => $fallbackMime,
        };
        return ['path' => $target, 'mime' => $mime, 'bytes' => null];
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

    /**
     * Allow a customer to send a post-delivery "Thank you, your services are met / delivered"
     * confirmation to the Admin or Manager STRICTLY when order status is `delivered`.
     *
     * @return array{ok:bool,error:?string}
     */
    public function submitDeliveryThankYou(
        int $orderId,
        string $recipient,
        string $message,
        ?int $customerId = null,
        string $phone = '',
        string $customerEmail = ''
    ): array {
        $order = $this->orders->findWithItems($orderId);
        if ($order === null) {
            return ['ok' => false, 'error' => 'Order not found.'];
        }

        // Verify ownership either by signed-in customer identity or by matching phone suffix from tracker
        $authorized = false;
        if ($customerId !== null && $customerId > 0) {
            $rowCustId = (int) ($order['customer_id'] ?? 0);
            if ($rowCustId === $customerId) {
                $authorized = true;
            } else {
                $storedDigits = preg_replace('/\D+/', '', (string) ($order['customer_phone'] ?? '')) ?? '';
                $custDigits   = preg_replace('/\D+/', '', $phone) ?? '';
                $emailMatch   = $customerEmail !== ''
                    && strtolower(trim((string) ($order['customer_email'] ?? ''))) === strtolower(trim($customerEmail));
                if ($emailMatch || (strlen($custDigits) >= 7 && str_ends_with($storedDigits, substr($custDigits, -9)))) {
                    $authorized = true;
                }
            }
        } else {
            $inputDigits  = preg_replace('/\D+/', '', $phone) ?? '';
            $storedDigits = preg_replace('/\D+/', '', (string) ($order['customer_phone'] ?? '')) ?? '';
            if (strlen($inputDigits) >= 6 && (str_ends_with($storedDigits, substr($inputDigits, -8)) || $storedDigits === $inputDigits)) {
                $authorized = true;
            }
        }

        if (!$authorized) {
            return ['ok' => false, 'error' => 'Unable to verify ownership for this order.'];
        }

        // Strict business rule: ONLY when services are delivered!
        if ((string) ($order['status'] ?? '') !== 'delivered') {
            return ['ok' => false, 'error' => 'Thank-you confirmation can only be sent after your services are marked as delivered.'];
        }

        $recipient = strtolower(trim($recipient));
        if (!in_array($recipient, ['admin', 'manager', 'both'], true)) {
            $recipient = 'both';
        }

        $cleanMsg = trim($message);
        if ($cleanMsg === '') {
            $cleanMsg = 'Thank you! Your services are met and delivered to me. Thank you!';
        }
        $cleanMsg = mb_substr($cleanMsg, 0, 400);

        $this->orders->update($orderId, [
            'customer_ack_recipient' => $recipient,
            'customer_ack_message'   => $cleanMsg,
            'customer_ack_at'        => date('Y-m-d H:i:s'),
        ]);

        $this->audit->log(
            0,
            'remote_orders',
            'remote_order.customer_thank_you',
            $orderId,
            "Customer confirmed delivery & sent thank-you for {$order['order_no']} to {$recipient}"
        );

        return ['ok' => true, 'error' => null];
    }
}
