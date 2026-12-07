<?php

declare(strict_types=1);

/**
 * views/auth/register.php
 * =========================================================
 * Customer self-registration page ("Join Welabu Hotel").
 * Allows customers to join the system, log in from the same
 * /login page, order hotel/delivery services, and recover
 * passwords via real-email OTP.
 * =========================================================
 */

$appName   = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
$hotelCity = (string) setting('hotel.city', 'Tulu Bolo');
$pageTitle = t('customer.register_title');
$errors    = $errors ?? [];

$errCls = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : '';
$errMsg = static fn (string $k): string => isset($errors[$k])
    ? '<div class="invalid-feedback">' . e($errors[$k]) . '</div>'
    : '';

ob_start();
?>

<div class="login-page" style="max-width:520px;">
    <div class="login-card">
        <div class="login-brand">
            <div class="brand-mark-lg" aria-label="Welabu Motel Logo WM">
                <?php $wmSize = 40; require BASE_PATH . '/views/partials/wm_logo.php'; ?>
            </div>
            <div class="login-brand-text">
                <div class="login-brand-name"><?= e($appName) ?> &middot; <?= e($hotelCity) ?></div>
                <div class="login-brand-sub"><?= e(t('customer.join_subtitle')) ?></div>
            </div>
        </div>

        <hr class="login-divider">

        <h1 class="login-title"><?= e(t('customer.register_title')) ?></h1>

        <form method="post" action="<?= e(url('/register')) ?>" novalidate>
            <?= csrf_field() ?>

            <div class="row g-3 mb-3">
                <div class="col-12">
                    <label for="reg_name" class="form-label"><?= e(t('orders.customer_name')) ?> <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                        <input type="text" id="reg_name" name="full_name" class="form-control<?= $errCls('full_name') ?>"
                               value="<?= e((string) old('full_name', '')) ?>" placeholder="Abebe Kebede" required autofocus>
                        <?= $errMsg('full_name') ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <label for="reg_user" class="form-label"><?= e(t('auth.username')) ?> <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-at"></i></span>
                        <input type="text" id="reg_user" name="username" class="form-control<?= $errCls('username') ?>"
                               value="<?= e((string) old('username', '')) ?>" placeholder="abebe_k" required>
                        <?= $errMsg('username') ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <label for="reg_phone" class="form-label"><?= e(t('orders.customer_phone')) ?> <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                        <input type="tel" id="reg_phone" name="phone" class="form-control<?= $errCls('phone') ?>"
                               value="<?= e((string) old('phone', '')) ?>" placeholder="09XXXXXXXX" required>
                        <?= $errMsg('phone') ?>
                    </div>
                </div>

                <div class="col-12">
                    <label for="reg_email" class="form-label">
                        <?= e(t('users.email')) ?> <span class="text-danger">*</span>
                        <span class="badge text-bg-success ms-1" style="font-size:.7rem;">OTP &amp; Receipts</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                        <input type="email" id="reg_email" name="email" class="form-control<?= $errCls('email') ?>"
                               value="<?= e((string) old('email', '')) ?>" placeholder="yourname@gmail.com" required>
                        <?= $errMsg('email') ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <label for="reg_pw" class="form-label"><?= e(t('auth.password')) ?> <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" id="reg_pw" name="password" class="form-control<?= $errCls('password') ?>"
                               minlength="8" placeholder="Min 8 chars" required>
                        <?= $errMsg('password') ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <label for="reg_pw2" class="form-label"><?= e(t('otp.confirm_password_short')) ?> <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                        <input type="password" id="reg_pw2" name="password_confirm" class="form-control<?= $errCls('password_confirm') ?>"
                               minlength="8" placeholder="Repeat password" required>
                        <?= $errMsg('password_confirm') ?>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-login w-100 mt-1">
                <i class="bi bi-person-plus-fill btn-icon"></i>
                <span><?= e(t('customer.register_btn')) ?></span>
            </button>
        </form>

        <div class="login-footer">
            <a href="<?= e(url('/login')) ?>" class="btn btn-sm btn-link text-decoration-none">
                <i class="bi bi-box-arrow-in-right me-1"></i><?= e(t('customer.already_have_account')) ?>
            </a>
            <a href="<?= e(url('/order')) ?>" class="btn btn-sm btn-outline-success">
                <i class="bi bi-bag-heart me-1"></i><?= e(t('orders.order_now_btn')) ?>
            </a>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
