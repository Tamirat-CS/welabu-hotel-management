<?php

declare(strict_types=1);

/**
 * views/layouts/customer.php
 * =========================================================
 * Authenticated Customer Portal shell with vibrant emerald/gold
 * navigation, Welabu Hotel Tulu Bolo branding, and Dev. Tamirat A. footer.
 * =========================================================
 */

use App\Core\Translator;

$appName     = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
$hotelCity   = (string) setting('hotel.city', 'Tulu Bolo');
$appMonogram = hotel_initials($appName);
$pageTitle   = isset($pageTitle) && $pageTitle !== ''
    ? $pageTitle . ' — ' . $appName
    : $appName;
$content     = $content ?? '';
$activeTab   = $activeTab ?? 'dashboard';
$customer    = $customer ?? [];
$custName    = (string) ($customer['full_name'] ?? 'Customer');
$custInit    = mb_strtoupper(mb_substr($custName, 0, 1));
$currentLang = Translator::current();
?>
<!DOCTYPE html>
<html lang="<?= e(lang()) ?>" dir="<?= e(lang_dir()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="theme-color" content="#0b6e3a">
    <?php require BASE_PATH . '/views/partials/pwa_head.php'; ?>
    <title><?= e($pageTitle) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Ethiopic:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body class="page-customer-portal">

<?php require BASE_PATH . '/views/partials/window_titlebar.php'; ?>

<nav class="customer-topbar">
    <div class="container-xl d-flex align-items-center justify-content-between flex-wrap gap-2 py-2">
        <a href="<?= e(url('/customer/dashboard')) ?>" class="d-flex align-items-center gap-2 text-decoration-none text-white">
            <span class="brand-mark-sm"><?php $wmSize = 26; require BASE_PATH . '/views/partials/wm_logo.php'; ?></span>
            <div>
                <div class="fw-bold" style="line-height:1.15;"><?= e($appName) ?></div>
                <div class="small" style="color:#d1fae5;font-size:.72rem;">
                    <i class="bi bi-geo-alt-fill text-warning me-1"></i><?= e($hotelCity) ?> &middot; Customer Portal
                </div>
            </div>
        </a>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <button type="button" id="pwaInstallBtn" class="btn btn-sm btn-warning pwa-install-btn d-none">
                <i class="bi bi-phone-fill"></i><span>Install App</span>
            </button>
            <a href="<?= e(url('/customer/dashboard')) ?>"
               class="btn btn-sm <?= $activeTab === 'dashboard' ? 'btn-warning text-dark' : 'btn-outline-light' ?>">
                <i class="bi bi-speedometer2 me-1"></i><?= e(t('nav.dashboard')) ?>
            </a>
            <a href="<?= e(url('/order')) ?>"
               class="btn btn-sm <?= $activeTab === 'order' ? 'btn-warning text-dark' : 'btn-outline-light' ?>">
                <i class="bi bi-bag-heart-fill me-1"></i><?= e(t('orders.order_now_btn')) ?>
            </a>
            <a href="<?= e(url('/order/track')) ?>"
               class="btn btn-sm <?= $activeTab === 'track' ? 'btn-warning text-dark' : 'btn-outline-light' ?>">
                <i class="bi bi-truck me-1"></i><?= e(t('orders.track_order')) ?>
            </a>
            <a href="<?= e(url('/customer/profile')) ?>"
               class="btn btn-sm <?= $activeTab === 'profile' ? 'btn-warning text-dark' : 'btn-outline-light' ?>">
                <span class="badge bg-white text-success rounded-pill me-1"><?= e($custInit) ?></span><?= e($custName) ?>
            </a>

            <div class="dropdown">
                <button class="btn btn-sm btn-outline-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                    <i class="bi bi-translate"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <?php foreach (Translator::languages() as $code => $meta): ?>
                        <li>
                            <a class="dropdown-item <?= $code === $currentLang ? 'active' : '' ?>"
                               href="<?= e(url('/language/switch?to=' . $code)) ?>">
                                <?= e((string) $meta['flag']) ?> <?= e((string) $meta['native_name']) ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <form method="post" action="<?= e(url('/logout')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-danger">
                    <i class="bi bi-box-arrow-right"></i> <?= e(t('nav.logout')) ?>
                </button>
            </form>
        </div>
    </div>
</nav>

<main class="container-xl py-4">
    <div id="reactAppLiveMount"
         data-portal="customer"
         data-role="customer"
         data-user="<?= e($custName) ?>"
         data-base="<?= e(rtrim(url('/'), '/')) ?>"
         data-orders-view="1"></div>
    <?php if (has_flash('success')): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= e((string) flash('success')) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (has_flash('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e((string) flash('error')) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (has_flash('info')): ?>
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i><?= e((string) flash('info')) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?= $content ?>
</main>

<footer class="app-footer mt-auto">
    <div class="container-xl d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>&copy; <?= date('Y') ?> <?= e($appName) ?> &middot; <?= e($hotelCity) ?></div>
        <div><?php $devBrandVariant = 'light'; $devShowRole = true; require BASE_PATH . '/views/partials/developer_brand.php'; ?></div>
    </div>
</footer>

<nav class="app-bottom-nav" aria-label="Customer App Navigation">
    <a href="<?= e(url('/customer/dashboard')) ?>" class="app-bottom-item <?= $activeTab === 'dashboard' ? 'is-active' : '' ?>">
        <i class="bi bi-speedometer2"></i><span><?= e(t('nav.dashboard')) ?></span>
    </a>
    <a href="<?= e(url('/order')) ?>" class="app-bottom-item <?= $activeTab === 'order' ? 'is-active' : '' ?>">
        <i class="bi bi-bag-heart-fill"></i><span><?= e(t('orders.new_order')) ?></span>
    </a>
    <a href="<?= e(url('/order/track')) ?>" class="app-bottom-item <?= $activeTab === 'track' ? 'is-active' : '' ?>">
        <i class="bi bi-truck"></i><span><?= e(t('orders.track_order')) ?></span>
    </a>
    <a href="<?= e(url('/customer/profile')) ?>" class="app-bottom-item <?= $activeTab === 'profile' ? 'is-active' : '' ?>">
        <i class="bi bi-person-circle"></i><span><?= e(t('nav.profile')) ?></span>
    </a>
</nav>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="<?= e(asset('js/vendor/react.production.min.js')) ?>" defer></script>
<script src="<?= e(asset('js/vendor/react-dom.production.min.js')) ?>" defer></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<script src="<?= e(asset('js/welabu-react.js')) ?>" defer></script>
</body>
</html>
