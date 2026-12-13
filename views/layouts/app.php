<?php

declare(strict_types=1);

/**
 * views/layouts/app.php
 * =========================================================
 * Authenticated app shell: sidebar, top nav, user menu, content.
 * =========================================================
 */

use App\Core\Auth;
use App\Core\Translator;

$user = Auth::user() ?? [];

$appName   = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
$appMonogram = hotel_initials($appName);
$pageTitle = isset($pageTitle) && $pageTitle !== ''
    ? $pageTitle . ' — ' . $appName
    : $appName;
$content   = $content ?? '';
$activeNav = $activeNav ?? '';
$roleSlug  = preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) ($user['role_code'] ?? 'staff')));
$navSlug   = preg_replace('/[^a-z0-9-]+/', '-', strtolower($activeNav !== '' ? $activeNav : 'dashboard'));
$bodyClass = trim('layout-app role-' . $roleSlug . ' page-dashboard-' . $roleSlug . ' nav-' . $navSlug . ' ' . ($bodyClass ?? ''));

$userName    = (string) ($user['full_name'] ?? 'User');
$userInitial = mb_strtoupper(mb_substr($userName, 0, 1));
$userRole    = (string) ($user['role_name'] ?? '');
$userLang    = Translator::currentMeta()['native_name'] ?? '';

/**
 * Sidebar menu definition.
 *
 * IMPORTANT: all 'url' values must point at routes that exist in
 * public/index.php. There are NO standalone /checkin, /checkout,
 * /services or /payments routes — those are per-reservation or
 * per-invoice URLs. The nav links below point at list pages that
 * filter by status, or at the parent list page.
 */
$menu = [
    'main' => [
        ['key' => 'dashboard', 'label' => 'nav.dashboard', 'url' => '/dashboard', 'icon' => 'bi-speedometer2'],
    ],
    'operations' => [
        ['key' => 'reservations', 'label' => 'nav.reservations', 'url' => '/reservations', 'icon' => 'bi-calendar-check',    'permission' => 'reservations.view'],
        ['key' => 'guests',       'label' => 'nav.guests',       'url' => '/guests',       'icon' => 'bi-people',             'permission' => 'guests.view'],
        ['key' => 'checkin',      'label' => 'nav.arrivals',     'url' => '/reservations?status=confirmed', 'icon' => 'bi-box-arrow-in-right', 'permission' => 'reservations.checkin'],
        ['key' => 'checkout',     'label' => 'nav.departures',   'url' => '/reservations?status=checked_in', 'icon' => 'bi-box-arrow-right',   'permission' => 'reservations.checkout'],
        ['key' => 'remote_orders','label' => 'nav.remote_orders','url' => '/remote-orders','icon' => 'bi-bag-heart',          'permission' => 'remote_orders.view'],
    ],
    'hotel' => [
        ['key' => 'floors',       'label' => 'nav.floors',       'url' => '/floors',       'icon' => 'bi-layers',        'permission' => 'floors.view'],
        ['key' => 'room_types',   'label' => 'nav.room_types',   'url' => '/room-types',   'icon' => 'bi-grid-3x3-gap',  'permission' => 'room_types.view'],
        ['key' => 'rooms',        'label' => 'nav.rooms',        'url' => '/rooms',        'icon' => 'bi-door-closed',   'permission' => 'rooms.view'],
        ['key' => 'housekeeping', 'label' => 'nav.housekeeping', 'url' => '/housekeeping', 'icon' => 'bi-brush',         'permission' => 'housekeeping.view'],
        ['key' => 'my_tasks',     'label' => 'nav.my_tasks',     'url' => '/housekeeping/my', 'icon' => 'bi-person-check', 'permission' => 'housekeeping.view'],
        ['key' => 'maintenance',  'label' => 'nav.maintenance',  'url' => '/maintenance',  'icon' => 'bi-tools',         'permission' => 'maintenance.view'],
    ],
    'finance' => [
        ['key' => 'invoices',     'label' => 'nav.invoices',     'url' => '/invoices',     'icon' => 'bi-receipt',       'permission' => 'invoices.view'],
        ['key' => 'reports',      'label' => 'nav.reports',      'url' => '/reports',      'icon' => 'bi-graph-up',      'permission' => 'reports.view'],
    ],
    'admin' => [
        ['key' => 'services',     'label' => 'nav.services',     'url' => '/services',     'icon' => 'bi-images',        'permission' => 'settings.update'],
        ['key' => 'users',        'label' => 'nav.users',        'url' => '/users',        'icon' => 'bi-person-badge',  'permission' => 'users.view'],
        ['key' => 'roles',        'label' => 'nav.roles',        'url' => '/roles',        'icon' => 'bi-shield-lock',   'permission' => 'roles.view'],
        ['key' => 'audit',        'label' => 'nav.audit',        'url' => '/audit',        'icon' => 'bi-journal-text',  'permission' => 'audit.view'],
        ['key' => 'settings',     'label' => 'nav.settings',     'url' => '/settings',     'icon' => 'bi-gear',          'permission' => 'settings.view'],
    ],
];

/** Filter menu groups: keep only items the user can see. */
$visibleMenu = [];
foreach ($menu as $groupKey => $items) {
    $kept = [];
    foreach ($items as $item) {
        $perm = $item['permission'] ?? null;
        if ($perm === null || Auth::can($perm)) {
            $kept[] = $item;
        }
    }
    if ($kept !== []) {
        $visibleMenu[$groupKey] = $kept;
    }
}

$groupTitles = [
    'operations' => 'Operations',
    'hotel'      => 'Hotel',
    'finance'    => 'Finance',
    'admin'      => 'Administration',
];

$pendingRemoteOrders = Auth::can('remote_orders.view')
    ? (new \App\Repositories\RemoteOrderRepository(db()))->countPendingVerification()
    : 0;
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

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
        crossorigin="anonymous">

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet">

    <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body class="<?= e($bodyClass) ?>">

<?php require BASE_PATH . '/views/partials/window_titlebar.php'; ?>

<div class="app-shell">

    <aside class="app-sidebar" id="appSidebar">

        <div class="app-sidebar-brand">
            <div class="brand-mark-sm" aria-label="Welabu Motel Logo WM">
                <?php $wmSize = 26; require BASE_PATH . '/views/partials/wm_logo.php'; ?>
            </div>
            <div class="brand-text">
                <div class="brand-name"><?= e($appName) ?></div>
                <div class="brand-sub"><?= e(t('app.footer')) ?></div>
            </div>
            <button class="sidebar-close d-lg-none" type="button" aria-label="Close menu"
                    onclick="document.getElementById('appSidebar').classList.remove('open')">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <nav class="app-sidebar-nav">
            <?php foreach ($visibleMenu as $groupKey => $items): ?>
                <?php if (isset($groupTitles[$groupKey])): ?>
                    <div class="nav-group-title"><?= e($groupTitles[$groupKey]) ?></div>
                <?php endif; ?>

                <?php foreach ($items as $item):
                    $key      = (string) $item['key'];
                    $labelKey = (string) $item['label'];
                    $url      = (string) $item['url'];
                    $icon     = (string) $item['icon'];
                    $titleKey = $item['title'] ?? null;
                    $isActive = ($activeNav === $key);
                ?>
                    <a href="<?= e(url($url)) ?>"
                       class="nav-item <?= $isActive ? 'is-active' : '' ?>"
                       <?= $titleKey !== null ? 'title="' . e(t($titleKey)) . '"' : '' ?>>
                        <i class="bi <?= e($icon) ?>"></i>
                        <span><?= e(t($labelKey)) ?></span>
                        <?php if ($key === 'remote_orders' && $pendingRemoteOrders > 0): ?>
                            <span class="badge text-bg-danger ms-auto ro-nav-badge"><?= $pendingRemoteOrders ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>

        <div class="app-sidebar-footer">
            <div class="sidebar-version"><?= e(t('app.version')) ?> 1.0.0</div>
            <div class="sidebar-dev-credit">
                <?php $devBrandVariant = 'sidebar'; $devShowRole = false; require BASE_PATH . '/views/partials/developer_brand.php'; ?>
            </div>
        </div>
    </aside>

    <div class="app-main">

        <header class="app-topbar">
            <button class="topbar-menu-btn d-lg-none" type="button" aria-label="Open menu"
                    onclick="document.getElementById('appSidebar').classList.add('open')">
                <i class="bi bi-list"></i>
            </button>

            <div class="topbar-title">
                <?= e($pageTitle) ?>
            </div>

            <div class="topbar-actions">

                <button type="button" id="pwaInstallBtn" class="btn btn-sm btn-warning pwa-install-btn d-none" title="Install Welabu Motel App">
                    <i class="bi bi-phone-fill"></i>
                    <span class="d-none d-sm-inline">Install App</span>
                </button>

                <div class="dropdown">
                    <button class="btn btn-sm btn-light dropdown-toggle" type="button"
                            data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-translate"></i>
                        <span class="d-none d-sm-inline ms-1"><?= e((string) $userLang) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <?php foreach (Translator::languages() as $code => $meta): ?>
                            <li>
                                <a class="dropdown-item <?= $code === lang() ? 'active' : '' ?>"
                                   href="<?= e(url('/language/switch?to=' . $code)) ?>">
                                    <?= e((string) $meta['flag']) ?>
                                    <?= e((string) $meta['native_name']) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="dropdown">
                    <button class="btn btn-sm btn-light dropdown-toggle d-flex align-items-center gap-2"
                            type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="user-avatar"><?= e($userInitial) ?></span>
                        <span class="d-none d-md-inline fw-bold"><?= e($userName) ?></span>
                        <?php if ($userRole !== ''): ?>
                            <span class="badge text-bg-success wb-topbar-role-pill d-none d-sm-inline-block"><?= e($userRole) ?></span>
                        <?php endif; ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li class="dropdown-header">
                            <div class="fw-semibold"><?= e($userName) ?></div>
                            <div class="text-muted small"><?= e($userRole) ?></div>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="<?= e(url('/profile')) ?>">
                                <i class="bi bi-person me-2"></i><?= e(t('nav.profile')) ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= e(url('/language')) ?>">
                                <i class="bi bi-translate me-2"></i><?= e(t('language.change')) ?>
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="post" action="<?= e(url('/logout')) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="dropdown-item text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i><?= e(t('nav.logout')) ?>
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="app-content">
            <div class="app-container-inner">
                <div id="reactAppLiveMount"
                     data-portal="staff"
                     data-role="<?= e($roleSlug) ?>"
                     data-user="<?= e($userName) ?>"
                     data-base="<?= e(rtrim(url('/'), '/')) ?>"
                     data-orders-view="<?= Auth::can('remote_orders.view') ? '1' : '0' ?>"></div>

                <?php if (has_flash('success')): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i><?= e((string) flash('success')) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                <?php if (has_flash('error')): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e((string) flash('error')) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                <?php if (has_flash('warning')): ?>
                    <div class="alert alert-warning alert-dismissible fade show" role="alert">
                        <i class="bi bi-exclamation-circle-fill me-2"></i><?= e((string) flash('warning')) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                <?php if (has_flash('info')): ?>
                    <div class="alert alert-info alert-dismissible fade show" role="alert">
                        <i class="bi bi-info-circle-fill me-2"></i><?= e((string) flash('info')) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?= $content ?>
            </div>
        </main>

        <footer class="app-footer">
            <div>&copy; <?= date('Y') ?> <?= e($appName) ?> · <?= e(t('app.footer')) ?></div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php $devBrandVariant = 'light'; $devShowRole = false; require BASE_PATH . '/views/partials/developer_brand.php'; ?>
            </div>
        </footer>
    </div>

</div>

<div class="sidebar-backdrop" aria-hidden="true"
     onclick="document.getElementById('appSidebar').classList.remove('open')"></div>

<nav class="app-bottom-nav" aria-label="Mobile App Navigation">
    <a href="<?= e(url('/dashboard')) ?>" class="app-bottom-item <?= $activeNav === 'dashboard' ? 'is-active' : '' ?>">
        <i class="bi bi-speedometer2"></i><span><?= e(t('nav.dashboard')) ?></span>
    </a>
    <?php if (Auth::can('remote_orders.view')): ?>
        <a href="<?= e(url('/remote-orders')) ?>" class="app-bottom-item <?= $activeNav === 'remote_orders' ? 'is-active' : '' ?>">
            <i class="bi bi-bag-heart-fill"></i><span><?= e(t('nav.remote_orders')) ?><?php if ($pendingRemoteOrders > 0): ?> <span class="badge text-bg-danger ro-nav-badge"><?= $pendingRemoteOrders ?></span><?php endif; ?></span>
        </a>
    <?php elseif (Auth::can('housekeeping.view')): ?>
        <a href="<?= e(url('/housekeeping/my')) ?>" class="app-bottom-item <?= $activeNav === 'my_tasks' ? 'is-active' : '' ?>">
            <i class="bi bi-check2-square"></i><span><?= e(t('nav.my_tasks')) ?></span>
        </a>
    <?php endif; ?>
    <?php if (Auth::can('reservations.view')): ?>
        <a href="<?= e(url('/reservations')) ?>" class="app-bottom-item <?= $activeNav === 'reservations' ? 'is-active' : '' ?>">
            <i class="bi bi-calendar-check"></i><span><?= e(t('nav.reservations')) ?></span>
        </a>
    <?php elseif (Auth::can('rooms.view')): ?>
        <a href="<?= e(url('/rooms')) ?>" class="app-bottom-item <?= $activeNav === 'rooms' ? 'is-active' : '' ?>">
            <i class="bi bi-door-open"></i><span><?= e(t('nav.rooms')) ?></span>
        </a>
    <?php endif; ?>
    <a href="<?= e(url('/profile')) ?>" class="app-bottom-item <?= $activeNav === 'profile' ? 'is-active' : '' ?>">
        <i class="bi bi-person-circle"></i><span><?= e(t('nav.profile')) ?></span>
    </a>
</nav>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
    integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
    crossorigin="anonymous"></script>

<script src="<?= e(asset('js/vendor/react.production.min.js')) ?>" defer></script>
<script src="<?= e(asset('js/vendor/react-dom.production.min.js')) ?>" defer></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<script src="<?= e(asset('js/welabu-react.js')) ?>" defer></script>

</body>
</html>
