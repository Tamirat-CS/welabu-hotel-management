<?php

declare(strict_types=1);

/**
 * views/auth/forgot_password.php
 * =========================================================
 * Step 1: Enter email to request a password-reset OTP.
 * =========================================================
 */

$appName   = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
$pageTitle = t('auth.forgot_title');
$devOtp    = (string) flash('dev_otp');  // only non-empty in debug mode

ob_start();
?>

<div class="login-page">

    <div class="login-card">

        <div class="login-brand">
            <div class="brand-mark-lg" aria-label="Welabu Motel Logo WM">
                <?php $wmSize = 40; require BASE_PATH . '/views/partials/wm_logo.php'; ?>
            </div>
            <div class="login-brand-text">
                <div class="login-brand-name"><?= e($appName) ?></div>
                <div class="login-brand-sub"><?= e(t('auth.forgot_title')) ?></div>
            </div>
        </div>

        <hr class="login-divider">

        <h1 class="login-title"><?= e(t('auth.forgot_title')) ?></h1>
        <p class="text-muted small mb-3"><?= e(t('auth.forgot_intro')) ?></p>

        <?php if (has_flash('info')): ?>
            <div class="alert alert-info d-flex align-items-start" role="alert">
                <i class="bi bi-envelope-check-fill me-2 mt-1"></i>
                <div><?= e((string) flash('info')) ?></div>
            </div>
        <?php endif; ?>

        <?php if (has_flash('error')): ?>
            <div class="alert alert-danger d-flex align-items-start" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 mt-1"></i>
                <div><?= e((string) flash('error')) ?></div>
            </div>
        <?php endif; ?>

        <?php if ($devOtp !== ''): ?>
            <div class="alert alert-warning d-flex align-items-start" role="alert">
                <i class="bi bi-bug-fill me-2 mt-1"></i>
                <div>
                    <strong>DEV MODE — OTP:</strong>
                    <span class="font-monospace fw-bold fs-5 ms-2"><?= e($devOtp) ?></span>
                </div>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('/forgot-password')) ?>" novalidate>

            <?= csrf_field() ?>

            <div class="mb-4">
                <label for="forgot_email" class="form-label">
                    <?= e(t('auth.forgot_email_label')) ?>
                </label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                    <input
                        type="email"
                        id="forgot_email"
                        name="email"
                        class="form-control"
                        placeholder="you@example.com"
                        value="<?= e((string) old('email', $_GET['email'] ?? '')) ?>"
                        autocomplete="email"
                        autofocus
                        required>
                </div>
                <div class="form-text small mt-1">
                    <?= e(t('auth.forgot_profile_hint')) ?>
                </div>
            </div>

            <button type="submit" class="btn btn-login w-100">
                <i class="bi bi-send btn-icon"></i>
                <span><?= e(t('auth.forgot_send_otp')) ?></span>
            </button>

        </form>

        <div class="login-footer mt-3">
            <a href="<?= e(url('/login')) ?>" class="btn btn-link btn-sm text-decoration-none">
                <i class="bi bi-arrow-left me-1"></i><?= e(t('auth.forgot_back_login')) ?>
            </a>
            <div class="text-muted small">
                &copy; <?= date('Y') ?> <?= e($appName) ?>
            </div>
        </div>

    </div>

</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
