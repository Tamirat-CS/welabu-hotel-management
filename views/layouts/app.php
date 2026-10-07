<?php

declare(strict_types=1);

/**
 * views/layouts/app.php
 * =========================================================
 * Authenticated app shell: sidebar, top nav, user menu, content.
 *
 * Expected variables (set by the including page):
 *   $pageTitle  (string)  Page title. Required.
 *   $content    (string)  Page HTML. Required.
 *   $activeNav  (string)  Key of the current sidebar item. Optional.
 *   $bodyClass  (string)  Extra body classes. Optional.
 * =========================================================
 */

use App\Core\Auth;
use App\Core\Translator;

$user = Auth::user() ?? [];

$appName   = (string) config('app.name', 'Hotel Management System');
$pageTitle = isset($pageTitle) && $pageTitle !== ''
    ? $pageTitle . ' — ' . $appName
    : $appName;
$content   = $content ?? '';
$activeNav = $activeNav ?? '';
$bodyClass = trim('layout-app ' . ($bodyClass ?? ''));

$userName    = (string) ($user['full_name'] ?? 'User');
$userInitial = mb_strtoupper(mb_substr($userName, 0, 1));
$userRole    = (string) ($user['role_name'] ?? '');
$userLang    = Translator::currentMeta()['native_name'] ?? '';

/**
 * Sidebar menu definition.
 * Every item is optional except the dashboard.
 * Items with a 'permission' key are shown only if the user has it.
 */
$menu = [
    'main' => [
        ['key' => 'dashboard', 'label' => 'nav.dashboard', 'url' => '/dashboard', 'icon' => 'bi-speedometer2'],
    ],
    'operations' => [
        ['key' => 'reservations', 'label' => 'nav.reservations', 'url' => '/reservations', 'icon' => 'bi-calendar-check',      'permission' => 'reservations.view'],
        ['key' => 'guests',       'label' => 'nav.guests',       'url' => '/guests',       'icon' => 'bi-people',               'permission' => 'guests.view'],
        ['key' => 'checkin',      'label' => 'nav.checkin',      'url' => '/checkin',      'icon' => 'bi-box-arrow-in-right',   'permission' => 'reservations.checkin'],
        ['key' => 'checkout',     'label' => 'nav.checkout',     'url' => '/checkout',     'icon' => 'bi-box-arrow-right',      'permission' => 'reservations.checkout'],
    ],
    'hotel' => [
        ['key' => 'rooms',        'label' => 'nav.rooms',        'url' => '/rooms',        'icon' => 'bi-door-closed',  'permission' => 'rooms.view'],
        ['key' => 'services',     'label' => 'nav.services',     'url' => '/services',     'icon' => 'bi-basket',       'permission' => 'services.view'],
        ['key' => 'housekeeping', 'label' => 'nav.housekeeping', 'url' => '/housekeeping', 'icon' => 'bi-brush',        'permission' => 'housekeeping.view'],
        ['key' => 'maintenance',  'label' => 'nav.maintenance',  'url' => '/maintenance',  'icon' => 'bi-tools',        'permission' => 'maintenance.view'],
    ],
    'finance' => [
        ['key' => 'payments',     'label' => 'nav.payments',     'url' => '/payments',     'icon' => 'bi-cash-coin',    'permission' => 'payments.view'],
        ['key' => 'invoices',     'label' => 'nav.invoices',     'url' => '/invoices',     'icon' => 'bi-receipt',      'permission' => 'invoices.view'],
        ['key' => 'reports',      'label' => 'nav.reports',      'url' => '/reports',      'icon' => 'bi-graph-up',     'permission' => 'reports.view'],
    ],
    'admin' => [
        ['key' => 'users',        'label' => 'nav.users',        'url' => '/users',        'icon' => 'bi-person-badge', 'permission' => 'users.view'],
        ['key' => 'settings',     'label' => 'nav.settings',     'url' => '/settings',     'icon' => 'bi-gear',         'permission' => 'settings.view'],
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

/** Section labels for sidebar groupings. */
$groupLabels = [
    'main'       => '', // no label
    'operations' => 'nav.dashboard', // we'll just print "Operations" using English; can add proper keys later
    'hotel'      => 'nav.rooms',
    'finance'    => 'nav.payments',
    'admin'      => 'nav.settings',
];
// Simple English labels for now (translated via t() later if desired)
$groupTitles = [
    'operations' => 'Operations',
    'hotel'      => 'Hotel',
    'finance'    => 'Finance',
    'admin'      => 'Administration',
];
?>
<!DOCTYPE html>
<html lang="<?= e(lang()) ?>" dir="<?= e(lang_dir()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="theme-color" content="#0b6e3a">

    <title><?= e($pageTitle) ?></title>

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

<div class="app-shell">

    <!-- ============ SIDEBAR ============ -->
    <aside class="app-sidebar" id="appSidebar">

        <div class="app-sidebar-brand">
            <div class="brand-mark-sm">AH</div>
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
                    $isActive = ($activeNav === $key);
                ?>
                    <a href="<?= e(url($url)) ?>"
                       class="nav-item <?= $isActive ? 'is-active' : '' ?>">
                        <i class="bi <?= e($icon) ?>"></i>
                        <span><?= e(t($labelKey)) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>

        <div class="app-sidebar-footer">
            <div class="sidebar-version"><?= e(t('app.version')) ?> 0.4.0-dev</div>
        </div>
    </aside>

    <!-- ============ MAIN ============ -->
    <div class="app-main">

        <!-- Top nav -->
        <header class="app-topbar">
            <button class="topbar-menu-btn d-lg-none" type="button" aria-label="Open menu"
                    onclick="document.getElementById('appSidebar').classList.add('open')">
                <i class="bi bi-list"></i>
            </button>

            <div class="topbar-title">
                <?= e($pageTitle) ?>
            </div>

            <div class="topbar-actions">

                <!-- Language dropdown -->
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
                                   href="<?= e(url('/?lang=' . $code)) ?>">
                                    <?= e((string) $meta['flag']) ?>
                                    <?= e((string) $meta['native_name']) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- User dropdown -->
                <div class="dropdown">
                    <button class="btn btn-sm btn-light dropdown-toggle d-flex align-items-center gap-2"
                            type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="user-avatar"><?= e($userInitial) ?></span>
                        <span class="d-none d-md-inline"><?= e($userName) ?></span>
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

        <!-- Content -->
        <main class="app-content">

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

        </main>

        <footer class="app-footer">
            <div>&copy; <?= date('Y') ?> <?= e($appName) ?></div>
            <div class="text-muted small"><?= e(t('app.footer')) ?></div>
        </footer>
    </div>

</div>

<!-- Mobile backdrop for sidebar -->
<div class="sidebar-backdrop" aria-hidden="true"
     onclick="document.getElementById('appSidebar').classList.remove('open')"></div>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
    integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
    crossorigin="anonymous"></script>

<script src="<?= e(asset('js/app.js')) ?>" defer></script>

</body>
</html>
