<?php

declare(strict_types=1);

/**
 * views/errors/_base.php
 * =========================================================
 * Shared shell for all error pages.
 *
 * Callers set these variables BEFORE including this file:
 *   $errorCode    (int)     e.g. 403
 *   $errorTitle   (string)  translated title
 *   $errorMessage (string)  translated message
 *   $errorIcon    (string)  Bootstrap icon class, e.g. 'bi-shield-lock'
 *
 * Optionally:
 *   $errorBackUrl   (string)  defaults to url('/')
 *   $errorBackLabel (string)  defaults to t('error.back_home')
 *   $errorHomeButton (bool)   defaults to true
 * =========================================================
 */

$errorCode    = $errorCode    ?? 500;
$errorTitle   = $errorTitle   ?? t('error.500.title');
$errorMessage = $errorMessage ?? t('error.500.message');
$errorIcon    = $errorIcon    ?? 'bi-exclamation-triangle';
$errorBackUrl = $errorBackUrl ?? url('/');
$errorBackLabel = $errorBackLabel ?? t('error.back_home');
$showHomeButton = $errorHomeButton ?? true;

$pageTitle = $errorTitle;
$bodyClass = 'page-error page-error-' . $errorCode;

ob_start();
?>
<div class="error-card">

    <div class="error-code" aria-hidden="true"><?= e((string) $errorCode) ?></div>

    <div class="error-icon" aria-hidden="true">
        <i class="bi <?= e($errorIcon) ?>"></i>
    </div>

    <h1 class="error-title"><?= e($errorTitle) ?></h1>
    <p class="error-message"><?= e($errorMessage) ?></p>

    <?php if ($showHomeButton): ?>
        <div class="error-actions">
            <a class="btn btn-success" href="<?= e($errorBackUrl) ?>">
                <i class="bi bi-house-door me-2"></i><?= e($errorBackLabel) ?>
            </a>
        </div>
    <?php endif; ?>

    <p class="error-footer-text">
        <?= e(function_exists('setting') ? (string) setting('hotel.name', config('app.name', 'Welabu Motel')) : config('app.name', 'Welabu Motel')) ?>
    </p>

</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
