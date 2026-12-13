<?php

declare(strict_types=1);

/**
 * views/services/browse.php
 * Public Services & Photos Showcase — accessible WITHOUT registration.
 * Customers can review motel services, photos, prices, room rates, and track orders
 * before registering to place an order.
 */

$appName   = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
$hotelCity = (string) setting('hotel.city', 'Tulu Bolo');
$hotelAddr = (string) setting('hotel.address', 'Tulu Bolo Town, Addis-Jimma Main Road (Between Asgori & Waliso)');
$hotelPhone = (string) setting('hotel.phone', '+251 93 090 9214');
$pageTitle = t('services.browse_title');
$bodyClass = 'page-remote-order';

$catalog   = $catalog   ?? [];
$roomTypes = $roomTypes ?? [];
$customer  = $loggedCustomer ?? null;
$activeTab = 'browse';

ob_start();
?>

<div class="order-portal">

    <div class="order-hero-card mb-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="brand-mark-sm"><?php $wmSize = 24; require BASE_PATH . '/views/partials/wm_logo.php'; ?></span>
                    <span class="badge bg-warning text-dark fw-semibold">
                        <i class="bi bi-images me-1"></i><?= e($hotelCity) ?> &middot; <?= e(t('services.public_preview')) ?>
                    </span>
                </div>
                <h1 class="h3 text-white mb-1"><?= e($appName) ?> &mdash; <?= e(t('services.browse_title')) ?></h1>
                <p class="mb-0 small" style="color:#d1fae5;">
                    <i class="bi bi-geo-alt me-1"></i><?= e($hotelAddr) ?> &middot;
                    <i class="bi bi-telephone ms-1 me-1"></i><?= e($hotelPhone) ?>
                </p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="<?= e(url($customer !== null ? '/customer/dashboard' : '/login')) ?>" class="btn btn-sm btn-outline-light fw-bold">
                    <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
                </a>
                <a href="<?= e(url('/order/track')) ?>" class="btn btn-sm btn-light text-dark fw-bold">
                    <i class="bi bi-search me-1"></i><?= e(t('orders.track_order')) ?>
                </a>
                <?php if ($customer !== null): ?>
                    <a href="<?= e(url('/order')) ?>" class="btn btn-sm btn-warning text-dark fw-bold">
                        <i class="bi bi-bag-heart-fill me-1"></i><?= e(t('orders.order_now_btn')) ?>
                    </a>
                <?php else: ?>
                    <a href="<?= e(url('/register')) ?>" class="btn btn-sm btn-warning text-dark fw-bold">
                        <i class="bi bi-person-plus-fill me-1"></i><?= e(t('customer.register_btn_short')) ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($customer === null): ?>
        <div class="alert alert-success border-success d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 shadow-sm">
            <div class="small fw-semibold">
                <i class="bi bi-info-circle-fill me-1"></i>
                <?= e(t('services.register_to_order_note')) ?>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="<?= e(url('/register')) ?>" class="btn btn-sm btn-success fw-bold">
                    <i class="bi bi-person-plus-fill me-1"></i><?= e(t('customer.register_btn_short')) ?>
                </a>
                <a href="<?= e(url('/login')) ?>" class="btn btn-sm btn-outline-success fw-bold">
                    <i class="bi bi-box-arrow-in-right me-1"></i><?= e(t('auth.login_button')) ?>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
            <h2 class="h6 text-white fw-bold mb-0">
                <i class="bi bi-stars text-warning me-2"></i><?= e(t('customer.all_services_catalog')) ?>
            </h2>
            <span class="badge text-bg-warning text-dark fw-bold"><?= count($catalog) ?> Available</span>
        </div>
        <div class="card-body">
            <?php if ($catalog === []): ?>
                <p class="text-muted small mb-0"><?= e(t('common.no_results')) ?></p>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($catalog as $svc):
                        $hasImg  = !empty($svc['image_path']);
                        $isAvail = (bool) ($svc['is_available'] ?? ((int) ($svc['is_active'] ?? 1) === 1));
                        $whyOff  = (string) ($svc['availability_reason'] ?? 'Unavailable Today');
                        $svcUrl  = $customer !== null
                            ? url('/order?service=' . (int) $svc['id'])
                            : url('/register');
                    ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="card h-100 border shadow-sm overflow-hidden <?= $isAvail ? '' : 'opacity-75 border-danger-subtle' ?>">
                                <?php if ($hasImg): ?>
                                    <img src="<?= e(url('/services/' . (int) $svc['id'] . '/image')) ?>"
                                         alt="<?= e((string) $svc['name']) ?>"
                                         class="card-img-top"
                                         style="height:175px;object-fit:cover;<?= $isAvail ? '' : 'filter:grayscale(65%);' ?>">
                                <?php else: ?>
                                    <div class="d-flex flex-column align-items-center justify-content-center text-white"
                                         style="height:140px;background:linear-gradient(135deg,#074825 0%,#0b6e3a 60%,#ca8a04 100%);">
                                        <i class="bi bi-cup-hot-fill fs-1 text-warning mb-1"></i>
                                        <span class="small fw-bold opacity-75"><?= e((string) $svc['code']) ?></span>
                                    </div>
                                <?php endif; ?>
                                <div class="card-body d-flex flex-column">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                        <h3 class="h6 fw-bold text-dark mb-0"><?= e((string) $svc['name']) ?></h3>
                                        <span class="badge text-bg-success flex-shrink-0">ETB <?= e(number_format((float) $svc['price'], 2)) ?></span>
                                    </div>
                                    <div class="mb-2">
                                        <?php if ($isAvail): ?>
                                            <span class="badge text-bg-success-subtle text-success-emphasis border border-success-subtle">
                                                <i class="bi bi-check-circle-fill me-1"></i>Available Today (ON)
                                            </span>
                                        <?php else: ?>
                                            <span class="badge text-bg-danger">
                                                <i class="bi bi-slash-circle-fill me-1"></i><?= e($whyOff) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="small text-muted mb-3"><?= e((string) ($svc['description'] ?? '')) ?></p>
                                    <?php if ($isAvail): ?>
                                        <a href="<?= e($svcUrl) ?>" class="btn btn-sm btn-success fw-bold mt-auto">
                                            <i class="bi <?= $customer !== null ? 'bi-cart-plus-fill' : 'bi-person-plus-fill' ?> me-1"></i>
                                            <?= e($customer !== null ? t('orders.order_now_btn') : t('services.register_to_order_btn')) ?>
                                        </a>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-secondary fw-bold mt-auto" disabled>
                                            <i class="bi bi-lock-fill me-1"></i>Unavailable Today
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($roomTypes !== []): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
                <h2 class="h6 text-white fw-bold mb-0"><i class="bi bi-door-open-fill text-warning me-2"></i><?= e(t('customer.rooms_rates_title')) ?></h2>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <?php foreach ($roomTypes as $rt): ?>
                        <div class="col-md-6">
                            <div class="p-3 rounded-3 border bg-light-subtle d-flex justify-content-between align-items-center gap-2">
                                <div>
                                    <div class="fw-bold text-dark"><?= e((string) $rt['name']) ?></div>
                                    <div class="small text-muted"><?= e((string) ($rt['description'] ?? '')) ?></div>
                                </div>
                                <div class="text-end flex-shrink-0">
                                    <div class="fw-bold text-success">ETB <?= e(number_format((float) $rt['base_price'], 2)) ?>/night</div>
                                    <span class="badge text-bg-<?= (int) $rt['available_count'] > 0 ? 'info' : 'secondary' ?>">
                                        <?= (int) $rt['available_count'] ?> available
                                    </span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

</div>

<?php
$content = ob_get_clean();
if ($customer !== null) {
    require BASE_PATH . '/views/layouts/customer.php';
} else {
    require BASE_PATH . '/views/layouts/minimal.php';
}
