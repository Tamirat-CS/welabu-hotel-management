<?php

declare(strict_types=1);

/**
 * views/auth/forgot_password_verify.php
 * =========================================================
 * Step 2: Enter OTP code + new password to complete reset.
 * =========================================================
 */

$appName   = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
$pageTitle = t('auth.otp.title');

// Email is stored in session by the POST /forgot-password handler
$otpEmail  = htmlspecialchars_decode(e((string)($email ?? '')));

ob_start();
?>

<div class="login-page">

    <div class="login-card" style="max-width:440px">

        <div class="login-brand">
            <div class="brand-mark-lg" aria-label="Welabu Motel Logo WM">
                <?php $wmSize = 40; require BASE_PATH . '/views/partials/wm_logo.php'; ?>
            </div>
            <div class="login-brand-text">
                <div class="login-brand-name"><?= e($appName) ?></div>
                <div class="login-brand-sub"><?= e(t('auth.otp.title')) ?></div>
            </div>
        </div>

        <hr class="login-divider">

        <h1 class="login-title"><?= e(t('auth.otp.title')) ?></h1>

        <?php if ($otpEmail !== ''): ?>
            <p class="text-muted small mb-3">
                <?= e(str_replace(':email', $otpEmail, t('auth.otp.intro'))) ?>
            </p>
        <?php endif; ?>

        <?php if (has_flash('error')): ?>
            <div class="alert alert-danger d-flex align-items-start" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 mt-1"></i>
                <div><?= e((string) flash('error')) ?></div>
            </div>
        <?php endif; ?>

        <?php if (has_flash('info')): ?>
            <div class="alert alert-info d-flex align-items-start" role="alert">
                <i class="bi bi-envelope-check-fill me-2 mt-1"></i>
                <div><?= e((string) flash('info')) ?></div>
            </div>
        <?php endif; ?>

        <?php
        $devOtp = has_flash('dev_otp') ? (string) flash('dev_otp') : '';
        if ($devOtp !== ''): ?>
            <div class="alert alert-warning d-flex align-items-start" role="alert">
                <i class="bi bi-bug-fill me-2 mt-1"></i>
                <div>
                    <div class="fw-semibold small"><?= e(t('auth.otp.dev_mode_label')) ?></div>
                    <div class="font-monospace fw-bold fs-4 mt-1"><?= e($devOtp) ?></div>
                    <div class="small text-muted mt-1"><?= e(t('auth.otp.dev_mode_hint')) ?></div>
                </div>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('/forgot-password/verify')) ?>" novalidate>

            <?= csrf_field() ?>

            <!-- OTP Code -->
            <div class="mb-3">
                <label for="otp_code" class="form-label fw-semibold">
                    <?= e(t('auth.otp.code_label')) ?>
                </label>
                <input
                    type="text"
                    id="otp_code"
                    name="otp"
                    class="form-control form-control-lg font-monospace text-center fw-bold tracking-wider"
                    placeholder="000000"
                    maxlength="6"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    autocomplete="one-time-code"
                    autofocus
                    required
                    style="letter-spacing:0.35em;font-size:1.6rem;">
            </div>

            <!-- New Password -->
            <div class="mb-3">
                <label for="new_password" class="form-label">
                    <?= e(t('auth.otp.new_password_label')) ?>
                </label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input
                        type="password"
                        id="new_password"
                        name="new_password"
                        class="form-control"
                        placeholder="••••••••"
                        autocomplete="new-password"
                        minlength="8"
                        required>
                    <button class="btn btn-outline-secondary toggle-password" type="button"
                            tabindex="-1" aria-label="Show password"
                            onclick="togglePw('new_password', this)">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <!-- Confirm Password -->
            <div class="mb-4">
                <label for="confirm_password" class="form-label">
                    <?= e(t('auth.otp.confirm_password_label')) ?>
                </label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        class="form-control"
                        placeholder="••••••••"
                        autocomplete="new-password"
                        minlength="8"
                        required>
                    <button class="btn btn-outline-secondary toggle-password" type="button"
                            tabindex="-1" aria-label="Show password"
                            onclick="togglePw('confirm_password', this)">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-login w-100 mb-3">
                <i class="bi bi-shield-lock btn-icon"></i>
                <span><?= e(t('auth.otp.submit')) ?></span>
            </button>

        </form>

        <div class="login-footer">
            <a href="<?= e(url('/forgot-password' . ($otpEmail !== '' ? '?email=' . urlencode($otpEmail) : ''))) ?>"
               class="btn btn-link btn-sm text-decoration-none">
                <i class="bi bi-arrow-counterclockwise me-1"></i><?= e(t('auth.otp.resend')) ?>
            </a>
            <a href="<?= e(url('/login')) ?>" class="btn btn-link btn-sm text-decoration-none">
                <i class="bi bi-arrow-left me-1"></i><?= e(t('auth.forgot_back_login')) ?>
            </a>
        </div>

    </div>

</div>

<script>
function togglePw(inputId, btn) {
    var input = document.getElementById(inputId);
    if (!input) return;
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    var icon = btn.querySelector('i');
    if (icon) {
        icon.classList.toggle('bi-eye', !show);
        icon.classList.toggle('bi-eye-slash', show);
    }
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
}

// Auto-advance: submit when 6 digits are pasted/entered
(function () {
    var otpInput = document.getElementById('otp_code');
    if (!otpInput) return;
    otpInput.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 6);
    });
})();
</script>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
