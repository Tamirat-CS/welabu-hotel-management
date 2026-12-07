<?php

declare(strict_types=1);

/**
 * views/layouts/minimal.php
 * =========================================================
 * Bare layout for pre-login screens and error pages.
 *
 * Expected variables (set by the including view):
 *   $pageTitle   (string)  Page <title>. Optional.
 *   $pageDesc    (string)  Meta description. Optional.
 *   $content     (string)  Main HTML. Required.
 *   $bodyClass   (string)  Extra classes on <body>. Optional.
 * =========================================================
 */

$appName   = (string) config('app.name', 'Welabu Motel');
if (function_exists('setting')) {
    try {
        $dbHotelName = (string) setting('hotel.name', '');
        if ($dbHotelName !== '') {
            $appName = $dbHotelName;
        }
    } catch (\Throwable) {
        // Fallback safely during DB/error screens
    }
}
$pageTitle = isset($pageTitle) && $pageTitle !== ''
    ? $pageTitle . ' — ' . $appName
    : $appName;
$pageDesc  = $pageDesc ?? (string) config('app.tagline', '');
$bodyClass = trim('layout-minimal ' . ($bodyClass ?? ''));
$content   = $content ?? '';

// Security headers already sent by front controller; nothing more here.
?>
<!DOCTYPE html>
<html lang="<?= e(lang()) ?>" dir="<?= e(lang_dir()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= e($pageDesc) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="theme-color" content="#0b6e3a">
    <?php require BASE_PATH . '/views/partials/pwa_head.php'; ?>

    <title><?= e($pageTitle) ?></title>

    <!-- Google Fonts: Poppins for login headings, Inter for body -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Ethiopic:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 (CDN for now; vendored later in Phase 19) -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
        crossorigin="anonymous">

    <!-- Bootstrap Icons -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet">

    <!-- Our own styles -->
    <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body class="<?= e($bodyClass) ?>">

    <?php require BASE_PATH . '/views/partials/window_titlebar.php'; ?>

    <!-- Ethiopian flag stripe -->
    <div class="flag-stripe" aria-hidden="true"></div>

    <main class="minimal-wrap">
        <?php if (has_flash('success')): ?>
            <div class="alert alert-success" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i><?= e((string) flash('success')) ?>
            </div>
        <?php endif; ?>

        <?php if (has_flash('error')): ?>
            <div class="alert alert-danger" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e((string) flash('error')) ?>
            </div>
        <?php endif; ?>

        <?php if (has_flash('warning')): ?>
            <div class="alert alert-warning" role="alert">
                <i class="bi bi-exclamation-circle-fill me-2"></i><?= e((string) flash('warning')) ?>
            </div>
        <?php endif; ?>

        <?php if (has_flash('info')): ?>
            <div class="alert alert-info" role="alert">
                <i class="bi bi-info-circle-fill me-2"></i><?= e((string) flash('info')) ?>
            </div>
        <?php endif; ?>

        <?= $content ?>
    </main>

    <footer class="minimal-footer">
        <div class="container">
            <button type="button" id="pwaInstallBtn" class="btn btn-xs btn-warning pwa-install-btn d-none me-2">
                <i class="bi bi-phone-fill"></i><span>Install Welabu Motel App</span>
            </button>
            <span>&copy; <?= date('Y') ?> <?= e($appName) ?></span>
            <span class="sep">&middot;</span>
            <span><?= e(t('app.footer')) ?></span>
            <span class="sep">&middot;</span>
            <?php $devBrandVariant = 'sidebar'; $devShowRole = false; require BASE_PATH . '/views/partials/developer_brand.php'; ?>
        </div>
    </footer>

    <!-- Bootstrap JS (bundle includes Popper) -->
    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"></script>

    <!-- Our own scripts + React 18 interactive app components -->
    <script src="<?= e(asset('js/vendor/react.production.min.js')) ?>" defer></script>
    <script src="<?= e(asset('js/vendor/react-dom.production.min.js')) ?>" defer></script>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
    <script src="<?= e(asset('js/welabu-react.js')) ?>" defer></script>
</body>
</html>
