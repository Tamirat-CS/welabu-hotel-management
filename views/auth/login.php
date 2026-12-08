<?php

declare(strict_types=1);

/**
 * views/auth/login.php
 * =========================================================
 * Login screen.
 *
 * Uses the minimal layout (no sidebar — user isn't authenticated yet).
 * Renders flash messages set by /login POST handler.
 * =========================================================
 */

use App\Core\Translator;

$appName    = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
$portalSpec = is_array($portalSpec ?? null) ? $portalSpec : null;
$loginAction = (string) ($loginAction ?? '/login');
$portalTitle = $portalSpec !== null
    ? ((string) $portalSpec['label'] . ' Portal — ' . t('auth.login_title'))
    : t('auth.login_title');
$pageTitle = $portalTitle;

$hadError  = has_flash('error') || has_flash('warning');

// Old username (kept on error)
$oldUsername = (string) old('username', '');

// Language metadata
$currentLang  = Translator::current();
$currentMeta  = Translator::currentMeta();
$languages    = Translator::languages();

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
                <div class="login-brand-sub"><?= e(t('app.tagline')) ?></div>
            </div>
        </div>

        <hr class="login-divider">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <?php if ($portalSpec !== null): ?>
                <span class="badge text-bg-<?= e((string) $portalSpec['badge']) ?> fs-6 px-3 py-2">
                    <i class="bi <?= e((string) $portalSpec['icon']) ?> me-1"></i>
                    <?= e((string) $portalSpec['label']) ?> Portal
                </span>
            <?php else: ?>
                <span class="badge role-badge-customer px-3 py-2">
                    <i class="bi bi-bag-heart-fill me-1"></i><?= e(t('auth.customer_portal_badge')) ?>
                </span>
            <?php endif; ?>
            <span class="badge text-bg-light border text-dark fw-semibold">
                <i class="bi bi-lock-fill text-success me-1"></i><?= e(t('auth.private_credentials')) ?>
            </span>
        </div>

        <h1 class="login-title" id="loginHeading">
            <?= e($portalSpec !== null ? ($portalSpec['label'] . ' Sign In') : t('auth.login_title')) ?>
        </h1>

        <?php if (has_flash('error')): ?>
            <div class="alert alert-danger d-flex align-items-start" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 mt-1"></i>
                <div><?= e((string) flash('error')) ?></div>
            </div>
        <?php endif; ?>

        <?php if (has_flash('warning')): ?>
            <div class="alert alert-warning d-flex align-items-start" role="alert">
                <i class="bi bi-info-circle-fill me-2 mt-1"></i>
                <div><?= e((string) flash('warning')) ?></div>
            </div>
        <?php endif; ?>

        <?php if (!empty($dbWarning)): ?>
            <div class="alert alert-warning d-flex align-items-start" role="alert">
                <i class="bi bi-database-exclamation me-2 mt-1"></i>
                <div><?= e((string) $dbWarning) ?></div>
            </div>
        <?php endif; ?>

        <?php if (has_flash('success')): ?>
            <div class="alert alert-success d-flex align-items-start" role="alert">
                <i class="bi bi-check-circle-fill me-2 mt-1"></i>
                <div><?= e((string) flash('success')) ?></div>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url($loginAction)) ?>" novalidate autocomplete="on">

            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="username" class="form-label">
                    <?= e(t('auth.username')) ?>
                </label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="form-control <?= $hadError ? 'is-invalid' : '' ?>"
                        placeholder="<?= e(t('auth.username_placeholder')) ?>"
                        value="<?= e($oldUsername) ?>"
                        autocomplete="username"
                        autocapitalize="none"
                        autocorrect="off"
                        spellcheck="false"
                        autofocus
                        required>
                </div>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">
                    <?= e(t('auth.password')) ?>
                </label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control <?= $hadError ? 'is-invalid' : '' ?>"
                        placeholder="<?= e(t('auth.password_placeholder')) ?>"
                        autocomplete="current-password"
                        required>
                    <button
                        class="btn btn-outline-secondary toggle-password"
                        type="button"
                        tabindex="-1"
                        aria-label="Show password"
                        onclick="togglePassword('password', this)">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div class="form-check mb-0">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        id="remember_username"
                        name="remember_username"
                        value="1">
                    <label class="form-check-label small fw-bold text-dark" for="remember_username">
                        <?= e(t('auth.remember_me')) ?>
                    </label>
                </div>
                <a href="<?= e(url('/forgot-password')) ?>" class="btn btn-sm btn-outline-success fw-bold px-3">
                    <i class="bi bi-key-fill me-1"></i><?= e(t('auth.forgot_password')) ?>
                </a>
            </div>

            <button type="submit" class="btn btn-login w-100 fw-bold" id="loginSubmitBtn">
                <i class="bi bi-box-arrow-in-right btn-icon"></i>
                <span class="btn-spinner" aria-hidden="true"></span>
                <span><?= e(t('auth.login_button')) ?></span>
            </button>

        </form>

        <?php if ($portalSpec === null): ?>
            <div class="mt-3 p-3 rounded-3 border bg-light-subtle text-center">
                <div class="small fw-bold text-dark mb-1">
                    <i class="bi bi-geo-alt-fill text-success me-1"></i>
                    <?= e((string) setting('hotel.name', 'Welabu Motel')) ?> &mdash; <?= e((string) setting('hotel.city', 'Tulu Bolo')) ?>
                </div>
                <div class="text-muted fw-medium mb-2" style="font-size:.78rem;">
                    <?= e(t('orders.login_promo')) ?>
                </div>
                <div class="d-flex gap-2 justify-content-center flex-wrap">
                    <a href="<?= e(url('/services/browse')) ?>" class="btn btn-sm btn-outline-success fw-bold">
                        <i class="bi bi-images me-1"></i><?= e(t('services.browse_btn')) ?>
                    </a>
                    <a href="<?= e(url('/register')) ?>" class="btn btn-sm btn-success fw-bold">
                        <i class="bi bi-person-plus-fill me-1"></i><?= e(t('customer.register_btn_short')) ?>
                    </a>
                    <a href="<?= e(url('/order')) ?>" class="btn btn-sm btn-primary fw-bold">
                        <i class="bi bi-bag-heart-fill me-1"></i><?= e(t('orders.order_now_btn')) ?>
                    </a>
                    <a href="<?= e(url('/order/track')) ?>" class="btn btn-sm btn-warning text-dark fw-bold">
                        <i class="bi bi-search me-1"></i><?= e(t('orders.track_order')) ?>
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="mt-3 p-2 rounded-3 border bg-light-subtle d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="small text-muted fw-semibold">
                    <i class="bi bi-shield-check text-success me-1"></i>
                    <?= e((string) $portalSpec['label']) ?> portal &middot; isolated credentials required
                </span>
                <a href="<?= e(url('/login')) ?>" class="btn btn-xs btn-outline-secondary fw-bold">
                    <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
                </a>
            </div>
        <?php endif; ?>

        <div class="login-footer">

            <div class="dropdown">
                <button class="btn btn-sm btn-outline-success fw-bold dropdown-toggle"
                        type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-translate me-1"></i>
                    <?= e((string) ($currentMeta['flag'] ?? '')) ?>
                    <?= e((string) ($currentMeta['native_name'] ?? $currentLang)) ?>
                </button>
                <ul class="dropdown-menu">
                    <?php foreach ($languages as $code => $meta): ?>
                        <li>
                            <a class="dropdown-item fw-semibold <?= $code === $currentLang ? 'active' : '' ?>"
                               href="<?= e(url('/language/switch?to=' . $code)) ?>">
                                <?= e((string) $meta['flag']) ?>
                                <?= e((string) $meta['native_name']) ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="text-dark fw-semibold small">
                &copy; <?= date('Y') ?> <?= e($appName) ?>
            </div>

        </div>

    </div>

</div>

<script>
// Password visibility toggle (progressive enhancement; works with no JS too)
function togglePassword(inputId, buttonEl) {
    var input = document.getElementById(inputId);
    if (!input) return;
    var isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';
    var icon = buttonEl.querySelector('i');
    if (icon) {
        icon.classList.toggle('bi-eye', !isPassword);
        icon.classList.toggle('bi-eye-slash', isPassword);
    }
    buttonEl.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
    input.focus();
}

// Persist username in localStorage when "remember me" is checked
(function () {
    var input = document.getElementById('username');
    var remember = document.getElementById('remember_username');
    if (!input || !remember) return;

    try {
        var saved = localStorage.getItem('hms_username');
        if (saved && input.value === '') {
            input.value = saved;
            remember.checked = true;
            // Focus password since username is filled
            var pw = document.getElementById('password');
            if (pw) pw.focus();
        }
    } catch (e) { /* localStorage might be blocked */ }

    var form = input.closest('form');
    if (form) {
        form.addEventListener('submit', function () {
            try {
                if (remember.checked) {
                    localStorage.setItem('hms_username', input.value);
                } else {
                    localStorage.removeItem('hms_username');
                }
            } catch (e) { /* ignore */ }

            var btn = document.getElementById('loginSubmitBtn');
            if (btn && !btn.disabled) {
                btn.classList.add('loading');
                btn.disabled = true;
            }
        });
    }
})();
</script>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
