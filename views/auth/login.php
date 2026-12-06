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

$appName   = (string) setting('hotel.name', config('app.name', 'Hotel Management System'));
$pageTitle = t('auth.login_title');

$hadError  = has_flash('error') || has_flash('warning');

// Old username (kept on error)
$oldUsername      = (string) old('username', '');
$staffAccounts    = $staffAccounts ?? [];
$customerAccounts = $customerAccounts ?? [];

// Language metadata
$currentLang  = Translator::current();
$currentMeta  = Translator::currentMeta();
$languages    = Translator::languages();

ob_start();
?>

<div class="login-page">

    <div class="login-card">

        <div class="login-brand">
            <div class="brand-mark-lg" aria-hidden="true"><?= e(hotel_initials($appName)) ?></div>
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

        <form method="post" action="<?= e(url('/login')) ?>" novalidate autocomplete="on">

            <?= csrf_field() ?>

            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="loginAccountSelect" class="form-label mb-0">
                        <i class="bi bi-people-fill text-success me-1"></i><?= e(t('auth.quick_select_account')) ?>
                    </label>
                    <span id="selectedRoleBadge" class="badge d-none"></span>
                </div>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person-lines-fill"></i></span>
                    <select id="loginAccountSelect" class="form-select" aria-label="<?= e(t('auth.quick_select_account')) ?>">
                        <option value=""><?= e(t('auth.quick_select_placeholder')) ?></option>
                        <?php if ($staffAccounts !== []): ?>
                            <optgroup label="<?= e(t('auth.staff_group')) ?>">
                                <?php foreach ($staffAccounts as $sa):
                                    $uName = (string) ($sa['username'] ?? '');
                                    $rCode = (string) ($sa['role_code'] ?? '');
                                    $rName = (string) ($sa['role_name'] ?? ucfirst($rCode));
                                ?>
                                    <option value="<?= e($uName) ?>"
                                            data-role="<?= e($rCode) ?>"
                                            data-role-label="<?= e($rName) ?>"
                                            <?= $oldUsername === $uName ? 'selected' : '' ?>>
                                        <?= e($rName) ?> &mdash; <?= e($uName) ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <optgroup label="<?= e(t('auth.customer_group')) ?>">
                            <?php foreach ($customerAccounts as $ca):
                                $cUser = (string) ($ca['username'] ?? '');
                            ?>
                                <option value="<?= e($cUser) ?>"
                                        data-role="customer"
                                        data-role-label="<?= e(t('auth.customer_role_label')) ?>"
                                        <?= $oldUsername === $cUser ? 'selected' : '' ?>>
                                    <?= e(t('auth.customer_role_label')) ?> &mdash; <?= e($cUser) ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="__register_customer__" data-role="customer">
                                + <?= e(t('customer.register_btn_short')) ?>...
                            </option>
                        </optgroup>
                    </select>
                </div>
            </div>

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
                <a href="<?= e(url('/forgot-password')) ?>" class="small text-decoration-none link-secondary">
                    <i class="bi bi-key me-1"></i><?= e(t('auth.forgot_password')) ?>
                </a>
            </div>

            <button type="submit" class="btn btn-login w-100" id="loginSubmitBtn">
                <i class="bi bi-box-arrow-in-right btn-icon"></i>
                <span class="btn-spinner" aria-hidden="true"></span>
                <span><?= e(t('auth.login_button')) ?></span>
            </button>

        </form>

        <div class="mt-3 p-3 rounded-3 border bg-light-subtle text-center">
            <div class="small fw-semibold text-dark mb-1">
                <i class="bi bi-geo-alt-fill text-success me-1"></i>
                <?= e((string) setting('hotel.name', 'Welabu Hotel')) ?> &mdash; <?= e((string) setting('hotel.city', 'Tulu Bolo')) ?>
            </div>
            <div class="text-muted mb-2" style="font-size:.78rem;">
                <?= e(t('orders.login_promo')) ?>
            </div>
            <div class="d-flex gap-2 justify-content-center flex-wrap">
                <a href="<?= e(url('/register')) ?>" class="btn btn-sm btn-success fw-semibold">
                    <i class="bi bi-person-plus-fill me-1"></i><?= e(t('customer.register_btn_short')) ?>
                </a>
                <a href="<?= e(url('/order')) ?>" class="btn btn-sm btn-outline-success fw-semibold">
                    <i class="bi bi-bag-heart me-1"></i><?= e(t('orders.order_now_btn')) ?>
                </a>
                <a href="<?= e(url('/order/track')) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-search me-1"></i><?= e(t('orders.track_order')) ?>
                </a>
            </div>
        </div>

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
                               href="<?= e(url('/language/switch?to=' . $code)) ?>">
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

            var btn = document.getElementById('loginSubmitBtn');
            if (btn && !btn.disabled) {
                btn.classList.add('loading');
                btn.disabled = true;
            }
        });
    }
})();

(function () {
    var sel   = document.getElementById('loginAccountSelect');
    var input = document.getElementById('username');
    var pw    = document.getElementById('password');
    var badge = document.getElementById('selectedRoleBadge');
    if (!sel || !input) return;

    var roleBadgeClass = {
        admin: 'badge text-bg-danger',
        manager: 'badge text-bg-primary',
        accountant: 'badge text-bg-warning text-dark',
        receptionist: 'badge text-bg-info text-dark',
        housekeeping: 'badge text-bg-success',
        customer: 'badge role-badge-customer'
    };

    function updateBadge() {
        if (!badge) return;
        var opt = sel.options[sel.selectedIndex];
        var role = opt ? (opt.getAttribute('data-role') || '') : '';
        var label = opt ? (opt.getAttribute('data-role-label') || '') : '';
        if (!sel.value || sel.value === '__register_customer__' || !label) {
            badge.className = 'badge d-none';
            badge.textContent = '';
            return;
        }
        badge.className = roleBadgeClass[role] || 'badge text-bg-secondary';
        badge.textContent = label;
    }

    function syncSelectFromInput() {
        var val = (input.value || '').trim().toLowerCase();
        var matched = '';
        for (var i = 0; i < sel.options.length; i++) {
            var optVal = sel.options[i].value;
            if (optVal && optVal !== '__register_customer__' && optVal.toLowerCase() === val) {
                matched = optVal;
                break;
            }
        }
        sel.value = matched;
        updateBadge();
    }

    sel.addEventListener('change', function () {
        if (sel.value === '__register_customer__') {
            window.location.href = <?= json_encode(url('/register'), JSON_UNESCAPED_SLASHES) ?>;
            return;
        }
        if (sel.value !== '') {
            input.value = sel.value;
            input.classList.remove('is-invalid');
            updateBadge();
            if (pw) pw.focus();
        } else {
            updateBadge();
        }
    });

    input.addEventListener('input', syncSelectFromInput);
    syncSelectFromInput();
})();
</script>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
