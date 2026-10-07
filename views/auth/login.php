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

$appName   = (string) config('app.name', 'Hotel Management System');
$pageTitle = t('auth.login_title');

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
            <div class="brand-mark-lg" aria-hidden="true">AH</div>
            <div class="login-brand-text">
                <div class="login-brand-name"><?= e($appName) ?></div>
                <div class="login-brand-sub"><?= e(t('app.tagline')) ?></div>
            </div>
        </div>

        <hr class="login-divider">

        <h1 class="login-title"><?= e(t('auth.login_title')) ?></h1>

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

        <?php if (has_flash('success')): ?>
            <div class="alert alert-success d-flex align-items-start" role="alert">
                <i class="bi bi-check-circle-fill me-2 mt-1"></i>
                <div><?= e((string) flash('success')) ?></div>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('/login')) ?>" novalidate autocomplete="on">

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

            <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="form-check">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        id="remember_username"
                        name="remember_username"
                        value="1">
                    <label class="form-check-label small" for="remember_username">
                        <?= e(t('auth.remember_me')) ?>
                    </label>
                </div>
            </div>

            <button type="submit" class="btn btn-success w-100 py-2">
                <i class="bi bi-box-arrow-in-right me-2"></i><?= e(t('auth.login_button')) ?>
            </button>

        </form>

        <div class="login-footer">

            <div class="dropdown">
                <button class="btn btn-sm btn-link text-decoration-none dropdown-toggle"
                        type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-translate me-1"></i>
                    <?= e((string) ($currentMeta['flag'] ?? '')) ?>
                    <?= e((string) ($currentMeta['native_name'] ?? $currentLang)) ?>
                </button>
                <ul class="dropdown-menu">
                    <?php foreach ($languages as $code => $meta): ?>
                        <li>
                            <a class="dropdown-item <?= $code === $currentLang ? 'active' : '' ?>"
                               href="<?= e(url('/?lang=' . $code)) ?>">
                                <?= e((string) $meta['flag']) ?>
                                <?= e((string) $meta['native_name']) ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="text-muted small">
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
        });
    }
})();
</script>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
