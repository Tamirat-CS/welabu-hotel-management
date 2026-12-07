<?php

declare(strict_types=1);

$pageTitle = 'Offline — Welabu Motel';
$bodyClass = 'page-offline';

ob_start();
?>
<div class="login-page">
    <div class="login-card text-center">
        <div class="brand-mark-lg mx-auto mb-3" aria-label="Welabu Motel Logo WM">
            <?php $wmSize = 40; require BASE_PATH . '/views/partials/wm_logo.php'; ?>
        </div>
        <h1 class="login-title mb-2">You Are Offline</h1>
        <p class="text-muted small mb-4">
            Welabu Motel App cannot reach the server right now. Check your mobile data or Wi-Fi connection and tap Retry.
        </p>
        <div class="d-grid gap-2">
            <button type="button" class="btn btn-login" onclick="window.location.reload()">
                <i class="bi bi-arrow-clockwise me-1"></i>Retry Connection
            </button>
            <a href="<?= e(url('/login')) ?>" class="btn btn-outline-success">
                <i class="bi bi-house-door me-1"></i>Back to Home
            </a>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
