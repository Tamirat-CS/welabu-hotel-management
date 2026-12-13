<?php

declare(strict_types=1);

/**
 * views/orders/create.php
 * =========================================================
 * Public Remote Ordering & Delivery Portal:
 *   - Welabu Hotel, Tulu Bolo Town
 *   - Pickup / Delivery along Tulu Bolo Town / Asgori <-> Waliso Corridor
 *   - Browser Geolocation + Corridor Checkpoint + Haversine Distance & ETA
 *   - Online Payment: CBE (1000371325836) / Telebirr (0930909214)
 *   - Payment Receipt Screenshot Upload
 * =========================================================
 */

use App\Services\LocationService;

$appName     = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
$hotelCity   = (string) setting('hotel.city', 'Tulu Bolo');
$hotelAddr   = (string) setting('hotel.address', 'Tulu Bolo Town, Addis-Jimma Main Road (Between Asgori & Waliso)');
$hotelPhone  = (string) setting('hotel.phone', '+251 93 090 9214');
$pageTitle   = t('orders.portal_title');
$bodyClass   = 'page-remote-order';

$catalog     = $catalog     ?? [];
$accounts    = $accounts    ?? ['cbe' => '1000371325836', 'telebirr' => '0930909214'];
$checkpoints = $checkpoints ?? LocationService::corridorCheckpoints();
$hotelLat    = (float) ($hotelCoords['lat'] ?? LocationService::DEFAULT_LAT);
$hotelLng    = (float) ($hotelCoords['lng'] ?? LocationService::DEFAULT_LNG);
$townFee     = (float) service_config('delivery.tulu_bolo_fee', 50.0);
$corridorFee = (float) service_config('delivery.corridor_fee', 150.0);
$errors      = $errors      ?? [];
$customer    = $loggedCustomer ?? null;
$preSvcId    = (int) ($_GET['service'] ?? 0);

$oldQty      = old('qty', []);
if (!is_array($oldQty)) {
    $oldQty = [];
}
if ($oldQty === [] && $preSvcId > 0) {
    $oldQty[$preSvcId] = 1;
}
$activeTab = 'order';

ob_start();
?>

<div class="order-portal">

    <!-- Portal Header Banner -->
    <div class="order-hero-card mb-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="brand-mark-sm"><?php $wmSize = 24; require BASE_PATH . '/views/partials/wm_logo.php'; ?></span>
                    <span class="badge bg-warning text-dark fw-semibold">
                        <i class="bi bi-geo-alt-fill me-1"></i><?= e($hotelCity) ?> &middot; Asgori &harr; Waliso Corridor
                    </span>
                </div>
                <h1 class="h3 fw-bold text-white mb-1"><?= e($appName) ?> &mdash; <?= e(t('orders.portal_title')) ?></h1>
                <p class="text-white-50 mb-0 small">
                    <i class="bi bi-pin-map me-1"></i><?= e($hotelAddr) ?> &middot;
                    <i class="bi bi-telephone ms-1 me-1"></i><?= e($hotelPhone) ?>
                </p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="<?= e(url($customer !== null ? '/customer/dashboard' : '/services/browse')) ?>" class="btn btn-outline-light btn-sm fw-bold">
                    <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
                </a>
                <a href="<?= e(url('/services/browse')) ?>" class="btn btn-light text-dark btn-sm fw-bold">
                    <i class="bi bi-images text-success me-1"></i><?= e(t('services.browse_btn')) ?>
                </a>
                <?php if ($customer !== null): ?>
                    <a href="<?= e(url('/customer/dashboard')) ?>" class="btn btn-warning text-dark btn-sm fw-semibold">
                        <i class="bi bi-speedometer2 me-1"></i>My Dashboard
                    </a>
                <?php else: ?>
                    <a href="<?= e(url('/register')) ?>" class="btn btn-warning text-dark btn-sm fw-semibold">
                        <i class="bi bi-person-plus me-1"></i>Join / Register
                    </a>
                    <a href="<?= e(url('/login')) ?>" class="btn btn-outline-light btn-sm">
                        <i class="bi bi-box-arrow-in-right me-1"></i><?= e(t('auth.login_button')) ?>
                    </a>
                <?php endif; ?>
                <a href="<?= e(url('/order/track')) ?>" class="btn btn-light btn-sm fw-semibold">
                    <i class="bi bi-search me-1"></i><?= e(t('orders.track_order')) ?>
                </a>
            </div>
        </div>
    </div>

    <?php if (!empty($requiresRegistration)): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-dark text-white py-2 px-3">
                <h2 class="h6 text-white fw-bold mb-0"><i class="bi bi-person-check-fill text-warning me-2"></i><?= e(t('orders.registration_gate_title')) ?></h2>
            </div>
            <div class="card-body p-4 text-center">
                <p class="mb-3 fw-semibold text-dark"><?= e(t('orders.registration_required')) ?></p>
                <div class="d-flex gap-2 justify-content-center flex-wrap">
                    <a href="<?= e(url('/services/browse')) ?>" class="btn btn-outline-success fw-bold">
                        <i class="bi bi-images me-1"></i><?= e(t('services.browse_btn')) ?>
                    </a>
                    <a href="<?= e(url('/register')) ?>" class="btn btn-success fw-bold">
                        <i class="bi bi-person-plus-fill me-1"></i><?= e(t('customer.register_btn_short')) ?>
                    </a>
                    <a href="<?= e(url('/login')) ?>" class="btn btn-primary fw-bold">
                        <i class="bi bi-box-arrow-in-right me-1"></i><?= e(t('auth.login_button')) ?>
                    </a>
                    <a href="<?= e(url('/order/track')) ?>" class="btn btn-warning text-dark fw-bold">
                        <i class="bi bi-search me-1"></i><?= e(t('orders.track_order')) ?>
                    </a>
                </div>
            </div>
        </div>
    <?php else: ?>

    <?php if ($errors !== []): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4" role="alert">
            <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= e(t('orders.fix_errors')) ?></div>
            <ul class="mb-0 small">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/order')) ?>" enctype="multipart/form-data" id="remoteOrderForm" novalidate>
        <?= csrf_field() ?>

        <div class="row g-4">

            <!-- LEFT COLUMN: Services + Delivery Location -->
            <div class="col-lg-7">

                <!-- 1. Select Services / Menu Items -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h2 class="h6 mb-0"><i class="bi bi-bag-heart text-success me-2"></i>1. <?= e(t('orders.step_items')) ?></h2>
                        <span class="badge text-bg-success" id="selectedItemsCount">0 selected</span>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <?php foreach ($catalog as $svc):
                                $id      = (int) $svc['id'];
                                $price   = (float) $svc['price'];
                                $isAvail = (bool) ($svc['is_available'] ?? ((int) ($svc['is_active'] ?? 1) === 1));
                                $whyOff  = (string) ($svc['availability_reason'] ?? 'Unavailable Today');
                                $qty     = $isAvail ? (int) ($oldQty[$id] ?? 0) : 0;
                            ?>
                                <div class="col-md-6">
                                    <div class="order-item-tile <?= $qty > 0 ? 'is-selected' : '' ?> <?= $isAvail ? '' : 'opacity-75 bg-light border-danger-subtle' ?>" data-price="<?= e((string) $price) ?>">
                                        <?php if (!empty($svc['image_path'])): ?>
                                            <img src="<?= e(url('/services/' . $id . '/image')) ?>"
                                                 alt="<?= e((string) $svc['name']) ?>"
                                                 class="w-100 rounded mb-2"
                                                 style="height:105px;object-fit:cover;<?= $isAvail ? '' : 'filter:grayscale(65%);' ?>">
                                        <?php endif; ?>
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                            <div class="fw-semibold"><?= e((string) $svc['name']) ?></div>
                                            <span class="badge text-bg-light border text-success fw-bold flex-shrink-0">
                                                ETB <?= e(number_format($price, 2)) ?>
                                            </span>
                                        </div>
                                        <?php if (!$isAvail): ?>
                                            <div class="mb-2">
                                                <span class="badge text-bg-danger"><i class="bi bi-slash-circle-fill me-1"></i><?= e($whyOff) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($svc['description'])): ?>
                                            <div class="small text-muted mb-2"><?= e((string) $svc['description']) ?></div>
                                        <?php endif; ?>
                                        <div class="d-flex align-items-center justify-content-between mt-auto pt-1">
                                            <span class="small text-muted"><?= e(t('services.quantity')) ?></span>
                                            <?php if ($isAvail): ?>
                                                <div class="input-group input-group-sm" style="width:110px;">
                                                    <button type="button" class="btn btn-outline-secondary qty-dec" aria-label="Decrease">&minus;</button>
                                                    <input type="number" name="qty[<?= $id ?>]" min="0" max="100"
                                                           value="<?= $qty ?>"
                                                           class="form-control text-center qty-input fw-semibold"
                                                           aria-label="<?= e((string) $svc['name']) ?> quantity">
                                                    <button type="button" class="btn btn-outline-secondary qty-inc" aria-label="Increase">+</button>
                                                </div>
                                            <?php else: ?>
                                                <span class="badge text-bg-secondary"><i class="bi bi-lock-fill me-1"></i>Unavailable</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- 2. Customer Info & Location-Based Delivery (Tulu Bolo & Asgori <-> Waliso) -->
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white">
                        <h2 class="h6 mb-0">
                            <i class="bi bi-geo-alt-fill text-success me-2"></i>2. <?= e(t('orders.step_location')) ?>
                        </h2>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="c_name" class="form-label"><?= e(t('orders.customer_name')) ?> <span class="text-danger">*</span></label>
                                <input type="text" name="customer_name" id="c_name" class="form-control"
                                       value="<?= e((string) old('customer_name', $customer['full_name'] ?? '')) ?>"
                                       placeholder="Abebe Kebede" required>
                            </div>
                            <div class="col-md-6">
                                <label for="c_phone" class="form-label"><?= e(t('orders.customer_phone')) ?> <span class="text-danger">*</span></label>
                                <input type="tel" name="customer_phone" id="c_phone" class="form-control"
                                       value="<?= e((string) old('customer_phone', $customer['phone'] ?? '')) ?>"
                                       placeholder="09XXXXXXXX" required>
                            </div>
                            <div class="col-md-12">
                                <label for="c_email" class="form-label"><?= e(t('users.email')) ?> <span class="text-danger">*</span></label>
                                <input type="email" name="customer_email" id="c_email" class="form-control"
                                       value="<?= e((string) old('customer_email', $customer['email'] ?? '')) ?>"
                                       placeholder="customer@gmail.com" required>
                            </div>
                        </div>

                        <?php $oldMode = (string) old('service_mode', 'tulu_bolo_delivery'); ?>
                        <label class="form-label fw-semibold"><?= e(t('orders.service_area')) ?></label>
                        <div class="row g-2 mb-3">
                            <div class="col-sm-4">
                                <label class="delivery-mode-card">
                                    <input type="radio" name="service_mode" value="tulu_bolo_delivery"
                                           <?= $oldMode === 'tulu_bolo_delivery' ? 'checked' : '' ?>>
                                    <div>
                                        <div class="fw-semibold small"><i class="bi bi-bicycle text-success me-1"></i>Tulu Bolo Town</div>
                                        <div class="text-muted" style="font-size:.75rem;">ETB <?= e(number_format($townFee, 0)) ?> delivery</div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-sm-4">
                                <label class="delivery-mode-card">
                                    <input type="radio" name="service_mode" value="corridor_delivery"
                                           <?= $oldMode === 'corridor_delivery' ? 'checked' : '' ?>>
                                    <div>
                                        <div class="fw-semibold small"><i class="bi bi-truck text-primary me-1"></i>Asgori &harr; Waliso</div>
                                        <div class="text-muted" style="font-size:.75rem;">ETB <?= e(number_format($corridorFee, 0)) ?> corridor</div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-sm-4">
                                <label class="delivery-mode-card">
                                    <input type="radio" name="service_mode" value="pickup"
                                           <?= $oldMode === 'pickup' ? 'checked' : '' ?>>
                                    <div>
                                        <div class="fw-semibold small"><i class="bi bi-shop text-warning me-1"></i>Hotel Pickup</div>
                                        <div class="text-muted" style="font-size:.75rem;">Free &middot; Tulu Bolo</div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div id="deliveryDetailsBlock">
                            <div class="row g-3 mb-3">
                                <div class="col-md-7">
                                    <label for="corridor_point" class="form-label"><?= e(t('orders.corridor_checkpoint')) ?></label>
                                    <?php $oldCp = (string) old('corridor_point', 'tulu_bolo_center'); ?>
                                    <select name="corridor_point" id="corridor_point" class="form-select">
                                        <?php foreach ($checkpoints as $cpKey => $cp): ?>
                                            <option value="<?= e($cpKey) ?>" data-lat="<?= e((string) $cp['lat']) ?>" data-lng="<?= e((string) $cp['lng']) ?>" <?= $oldCp === $cpKey ? 'selected' : '' ?>><?= e($cp['label']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-5 d-flex flex-column justify-content-end">
                                    <button type="button" class="btn btn-outline-success w-100" id="detectGpsBtn">
                                        <i class="bi bi-crosshair me-1"></i><?= e(t('orders.detect_gps')) ?>
                                    </button>
                                </div>
                                <div class="col-12">
                                    <label for="delivery_address" class="form-label"><?= e(t('orders.delivery_address')) ?></label>
                                    <input type="text" name="delivery_address" id="delivery_address" class="form-control"
                                           value="<?= e((string) old('delivery_address', '')) ?>"
                                           placeholder="Kebele / House / Landmark along Tulu Bolo - Asgori - Waliso road">
                                </div>
                            </div>

                            <input type="hidden" name="customer_lat" id="customer_lat" value="<?= e((string) old('customer_lat', (string) $hotelLat)) ?>">
                            <input type="hidden" name="customer_lng" id="customer_lng" value="<?= e((string) old('customer_lng', (string) $hotelLng)) ?>">

                            <div class="location-status-box mb-3" id="locationStatusBox">
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <div>
                                        <span class="fw-semibold text-success"><i class="bi bi-compass me-1"></i>Location Estimate:</span>
                                        <span id="locationSummaryText">Tulu Bolo Town (0.0 km from Welabu Motel)</span>
                                    </div>
                                    <a href="https://www.openstreetmap.org/?mlat=<?= e((string) $hotelLat) ?>&mlon=<?= e((string) $hotelLng) ?>#map=13/<?= e((string) $hotelLat) ?>/<?= e((string) $hotelLng) ?>"
                                       target="_blank" rel="noopener" id="mapPreviewLink" class="small fw-semibold">
                                        <i class="bi bi-map me-1"></i>View on Map
                                    </a>
                                </div>
                            </div>
                        </div>

                        <div class="mb-0">
                            <label for="c_notes" class="form-label"><?= e(t('common.notes')) ?> <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span></label>
                            <textarea name="notes" id="c_notes" rows="2" class="form-control"
                                      placeholder="Room / delivery timing / extra spice / special instructions..."><?= e((string) old('notes', '')) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT COLUMN: Payment Instructions + Screenshot Upload + Order Summary -->
            <div class="col-lg-5">

                <!-- 3. Online Payment (CBE + Telebirr) & Screenshot -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-white">
                        <h2 class="h6 mb-0">
                            <i class="bi bi-wallet2 text-success me-2"></i>3. <?= e(t('orders.step_payment')) ?>
                        </h2>
                    </div>
                    <div class="card-body">
                        <p class="small text-muted mb-3">
                            <?= e(t('orders.payment_instructions')) ?>
                        </p>

                        <?php $oldPay = (string) old('payment_method', 'telebirr'); ?>
                        <div class="d-flex flex-column gap-2 mb-3">
                            <div class="payment-account-box">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <label class="d-flex align-items-center gap-2 mb-0 cursor-pointer flex-grow-1">
                                        <input type="radio" name="payment_method" value="cbe" <?= $oldPay === 'cbe' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="fw-bold text-dark">CBE (Commercial Bank of Ethiopia)</div>
                                            <div class="font-monospace fw-bold text-success fs-6"><?= e($accounts['cbe']) ?></div>
                                            <div class="small text-muted"><?= e($appName) ?></div>
                                        </div>
                                    </label>
                                    <button type="button" class="btn btn-sm btn-outline-success copy-acct-btn flex-shrink-0 text-nowrap" data-copy="<?= e($accounts['cbe']) ?>">
                                        <i class="bi bi-clipboard me-1"></i>Copy
                                    </button>
                                </div>
                            </div>

                            <div class="payment-account-box">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <label class="d-flex align-items-center gap-2 mb-0 cursor-pointer flex-grow-1">
                                        <input type="radio" name="payment_method" value="telebirr" <?= $oldPay === 'telebirr' ? 'checked' : '' ?>>
                                        <div>
                                            <div class="fw-bold text-dark">Telebirr</div>
                                            <div class="font-monospace fw-bold text-success fs-6"><?= e($accounts['telebirr']) ?></div>
                                            <div class="small text-muted"><?= e($appName) ?></div>
                                        </div>
                                    </label>
                                    <button type="button" class="btn btn-sm btn-outline-success copy-acct-btn flex-shrink-0 text-nowrap" data-copy="<?= e($accounts['telebirr']) ?>">
                                        <i class="bi bi-clipboard me-1"></i>Copy
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="payment_reference" class="form-label">Transaction ID / Reference <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span></label>
                            <input type="text" name="payment_reference" id="payment_reference" class="form-control font-monospace"
                                   value="<?= e((string) old('payment_reference', '')) ?>"
                                   placeholder="e.g. FT2633... / Telebirr Ref">
                        </div>

                        <div class="mb-3">
                            <label for="payment_screenshot" class="form-label fw-semibold">
                                <i class="bi bi-file-earmark-arrow-up me-1 text-success"></i><?= e(t('orders.upload_screenshot')) ?> <span class="text-danger">*</span>
                            </label>
                            <input type="file" name="payment_screenshot" id="payment_screenshot"
                                   class="form-control" accept="image/png,image/jpeg,image/webp,application/pdf,.pdf" required>
                            <div class="form-text small">Accepted: Payment Photo (JPG, PNG, WEBP) or PDF Receipt (max 5 MB).</div>
                            <div id="screenshotPreviewWrap" class="mt-2 d-none">
                                <img id="screenshotPreviewImg" src="" alt="Payment receipt preview"
                                     class="img-fluid rounded border shadow-sm d-none" style="max-height:190px;object-fit:contain;">
                                <div id="screenshotPreviewPdf" class="alert alert-success py-2 px-3 small mb-0 d-none align-items-center gap-2">
                                    <i class="bi bi-file-earmark-pdf-fill text-danger fs-4"></i>
                                    <span id="screenshotPreviewPdfName" class="fw-semibold"></span>
                                </div>
                            </div>
                        </div>

                        <div class="mb-0 pt-2 border-top">
                            <label for="national_id_file" class="form-label fw-semibold">
                                <i class="bi bi-person-vcard-fill me-1 text-success"></i><?= e(t('orders.upload_national_id')) ?> <span class="text-danger">*</span>
                            </label>
                            <input type="file" name="national_id_file" id="national_id_file"
                                   class="form-control" accept="image/png,image/jpeg,image/webp,application/pdf,.pdf" required>
                            <div class="form-text small"><?= e(t('orders.national_id_hint')) ?></div>
                            <div id="nationalIdPreviewWrap" class="mt-2 d-none">
                                <img id="nationalIdPreviewImg" src="" alt="National ID preview"
                                     class="img-fluid rounded border shadow-sm d-none" style="max-height:190px;object-fit:contain;">
                                <div id="nationalIdPreviewPdf" class="alert alert-success py-2 px-3 small mb-0 d-none align-items-center gap-2">
                                    <i class="bi bi-file-earmark-pdf-fill text-danger fs-4"></i>
                                    <span id="nationalIdPreviewPdfName" class="fw-semibold"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Summary & Submit -->
                <div class="card border-0 shadow-sm order-summary-card">
                    <div class="card-body">
                        <h3 class="h6 text-uppercase text-muted mb-3"><?= e(t('orders.order_summary')) ?></h3>
                        <div class="d-flex justify-content-between mb-2 small">
                            <span class="text-muted"><?= e(t('orders.items_subtotal')) ?></span>
                            <strong id="summarySubtotal">ETB 0.00</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2 small">
                            <span class="text-muted"><?= e(t('orders.delivery_fee')) ?></span>
                            <strong id="summaryDeliveryFee">ETB <?= e(number_format($townFee, 2)) ?></strong>
                        </div>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="fw-bold"><?= e(t('common.total')) ?></span>
                            <span class="h4 mb-0 fw-bold text-success" id="summaryTotal">ETB <?= e(number_format($townFee, 2)) ?></span>
                        </div>
                        <button type="submit" class="btn btn-login w-100">
                            <i class="bi bi-check2-circle btn-icon"></i>
                            <span><?= e(t('orders.place_order')) ?></span>
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </form>
    <?php endif; ?>

</div>

<script>
(function () {
    const HOTEL_LAT = <?= json_encode($hotelLat) ?>;
    const HOTEL_LNG = <?= json_encode($hotelLng) ?>;
    const TOWN_FEE = <?= json_encode($townFee) ?>;
    const CORRIDOR_FEE = <?= json_encode($corridorFee) ?>;

    function haversineKm(lat1, lng1, lat2, lng2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLng = (lng2 - lng1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) ** 2 +
            Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
            Math.sin(dLng / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));
    }

    function selectedMode() {
        const el = document.querySelector('input[name="service_mode"]:checked');
        return el ? el.value : 'tulu_bolo_delivery';
    }

    function recalc() {
        let subtotal = 0;
        let count = 0;
        document.querySelectorAll('.order-item-tile').forEach(tile => {
            const price = parseFloat(tile.dataset.price || '0');
            const input = tile.querySelector('.qty-input');
            const qty = Math.max(0, parseInt(input.value || '0', 10) || 0);
            tile.classList.toggle('is-selected', qty > 0);
            subtotal += price * qty;
            if (qty > 0) count += qty;
        });

        const mode = selectedMode();
        const delivBlock = document.getElementById('deliveryDetailsBlock');
        if (delivBlock) delivBlock.style.display = mode === 'pickup' ? 'none' : '';

        const lat = parseFloat(document.getElementById('customer_lat').value || String(HOTEL_LAT));
        const lng = parseFloat(document.getElementById('customer_lng').value || String(HOTEL_LNG));
        const dist = haversineKm(HOTEL_LAT, HOTEL_LNG, lat, lng);

        let fee = 0;
        if (mode === 'pickup') {
            fee = 0;
        } else if (dist <= 6.0 && mode === 'tulu_bolo_delivery') {
            fee = TOWN_FEE;
        } else {
            fee = dist <= 6.0 ? TOWN_FEE : CORRIDOR_FEE;
        }

        const sumText = document.getElementById('locationSummaryText');
        if (sumText) {
            const zoneLabel = dist <= 6.0 ? 'Tulu Bolo Town' : (dist <= 45.0 ? 'Asgori <-> Waliso Corridor' : 'Outside Corridor (>45 km)');
            sumText.textContent = zoneLabel + ' (' + dist.toFixed(1) + ' km from Welabu Motel)';
        }
        const mapLink = document.getElementById('mapPreviewLink');
        if (mapLink) {
            mapLink.href = 'https://www.openstreetmap.org/?mlat=' + lat + '&mlon=' + lng + '#map=13/' + lat + '/' + lng;
        }

        document.getElementById('selectedItemsCount').textContent = count + ' selected';
        document.getElementById('summarySubtotal').textContent = 'ETB ' + subtotal.toFixed(2);
        document.getElementById('summaryDeliveryFee').textContent = 'ETB ' + fee.toFixed(2);
        document.getElementById('summaryTotal').textContent = 'ETB ' + (subtotal + fee).toFixed(2);
    }

    document.querySelectorAll('.qty-inc').forEach(btn => {
        btn.addEventListener('click', () => {
            const inp = btn.parentElement.querySelector('.qty-input');
            inp.value = Math.min(100, (parseInt(inp.value || '0', 10) || 0) + 1);
            recalc();
        });
    });
    document.querySelectorAll('.qty-dec').forEach(btn => {
        btn.addEventListener('click', () => {
            const inp = btn.parentElement.querySelector('.qty-input');
            inp.value = Math.max(0, (parseInt(inp.value || '0', 10) || 0) - 1);
            recalc();
        });
    });
    document.querySelectorAll('.qty-input').forEach(inp => inp.addEventListener('input', recalc));
    document.querySelectorAll('input[name="service_mode"]').forEach(r => r.addEventListener('change', () => {
        const cp = document.getElementById('corridor_point');
        if (r.value === 'tulu_bolo_delivery' && cp) {
            cp.value = 'tulu_bolo_center';
            const opt = cp.options[cp.selectedIndex];
            if (opt) {
                document.getElementById('customer_lat').value = opt.dataset.lat;
                document.getElementById('customer_lng').value = opt.dataset.lng;
            }
        }
        recalc();
    }));

    const cpSelect = document.getElementById('corridor_point');
    if (cpSelect) {
        cpSelect.addEventListener('change', () => {
            const opt = cpSelect.options[cpSelect.selectedIndex];
            if (opt && opt.dataset.lat && opt.dataset.lng) {
                document.getElementById('customer_lat').value = opt.dataset.lat;
                document.getElementById('customer_lng').value = opt.dataset.lng;
                if (cpSelect.value !== 'tulu_bolo_center') {
                    const corRadio = document.querySelector('input[name="service_mode"][value="corridor_delivery"]');
                    if (corRadio) corRadio.checked = true;
                }
                recalc();
            }
        });
    }

    const gpsBtn = document.getElementById('detectGpsBtn');
    if (gpsBtn && navigator.geolocation) {
        gpsBtn.addEventListener('click', () => {
            gpsBtn.disabled = true;
            gpsBtn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Detecting...';
            navigator.geolocation.getCurrentPosition(pos => {
                document.getElementById('customer_lat').value = pos.coords.latitude.toFixed(6);
                document.getElementById('customer_lng').value = pos.coords.longitude.toFixed(6);
                gpsBtn.disabled = false;
                gpsBtn.innerHTML = '<i class="bi bi-check-circle me-1"></i>GPS Locked';
                recalc();
            }, () => {
                gpsBtn.disabled = false;
                gpsBtn.innerHTML = '<i class="bi bi-crosshair me-1"></i>Detect My GPS Location';
                alert('Could not access GPS permission. Please choose your town checkpoint from the dropdown.');
            }, { enableHighAccuracy: true, timeout: 10000 });
        });
    }

    document.querySelectorAll('.copy-acct-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const val = btn.dataset.copy || '';
            if (navigator.clipboard && val) {
                navigator.clipboard.writeText(val);
                const old = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check"></i> Copied';
                setTimeout(() => { btn.innerHTML = old; }, 1600);
            }
        });
    });

    function bindDocPreview(inputId, wrapId, imgId, pdfId, pdfNameId) {
        const fileInput = document.getElementById(inputId);
        if (!fileInput) return;
        fileInput.addEventListener('change', () => {
            const wrap = document.getElementById(wrapId);
            const img = document.getElementById(imgId);
            const pdfBox = document.getElementById(pdfId);
            const pdfName = document.getElementById(pdfNameId);
            if (fileInput.files && fileInput.files[0]) {
                const f = fileInput.files[0];
                wrap.classList.remove('d-none');
                if (f.type === 'application/pdf' || f.name.toLowerCase().endsWith('.pdf')) {
                    img.classList.add('d-none');
                    pdfBox.classList.remove('d-none');
                    pdfBox.classList.add('d-flex');
                    pdfName.textContent = f.name + ' (' + Math.max(1, Math.round(f.size / 1024)) + ' KB PDF)';
                } else {
                    pdfBox.classList.add('d-none');
                    pdfBox.classList.remove('d-flex');
                    const reader = new FileReader();
                    reader.onload = e => {
                        img.src = e.target.result;
                        img.classList.remove('d-none');
                    };
                    reader.readAsDataURL(f);
                }
            }
        });
    }

    bindDocPreview('payment_screenshot', 'screenshotPreviewWrap', 'screenshotPreviewImg', 'screenshotPreviewPdf', 'screenshotPreviewPdfName');
    bindDocPreview('national_id_file', 'nationalIdPreviewWrap', 'nationalIdPreviewImg', 'nationalIdPreviewPdf', 'nationalIdPreviewPdfName');

    recalc();
})();
</script>

<?php
$content = ob_get_clean();
if ($customer !== null) {
    require BASE_PATH . '/views/layouts/customer.php';
} else {
    require BASE_PATH . '/views/layouts/minimal.php';
}
