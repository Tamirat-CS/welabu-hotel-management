<?php

declare(strict_types=1);

/**
 * views/auth/profile.php
 * =========================================================
 * User profile page: view own account info, edit language + phone,
 * change password.
 *
 * Uses the app layout (sidebar + topbar).
 * =========================================================
 */

use App\Core\Auth;
use App\Core\Translator;

$user = Auth::user() ?? [];

$pageTitle = t('nav.profile');
$activeNav = 'profile';
$bodyClass = 'page-profile';

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><i class="bi bi-person-badge text-success me-2"></i><?= e(t('nav.profile')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a></li>
                <li class="breadcrumb-item active" aria-current="page"><?= e(t('nav.profile')) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <span class="badge text-bg-light border">
            <i class="bi bi-shield-check text-success me-1"></i><?= e((string) ($user['role_name'] ?? '')) ?>
        </span>
        <a href="<?= e(url('/dashboard')) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
    </div>
</div>

<div class="row g-3">

    <!-- ==================== Left column: identity ==================== -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body text-center">

                <div class="profile-avatar mx-auto mb-3">
                    <?= e(mb_strtoupper(mb_substr((string) ($user['full_name'] ?? '?'), 0, 1))) ?>
                </div>

                <h2 class="h5 mb-1"><?= e((string) ($user['full_name'] ?? '')) ?></h2>
                <div class="text-muted small mb-3">
                    <?= e((string) ($user['role_name'] ?? '')) ?>
                    <span class="text-muted">(<?= e((string) ($user['role_code'] ?? '')) ?>)</span>
                </div>

                <?php if (!empty($user['last_login_at'])): ?>
                    <div class="badge text-bg-light mb-3">
                        <i class="bi bi-clock-history me-1"></i>
                        <?= e(t('audit.timestamp')) ?>:
                        <?= e((string) $user['last_login_at']) ?>
                    </div>
                <?php endif; ?>

                <hr class="my-3">

                <ul class="list-unstyled small text-start mb-0">
                    <li class="mb-2">
                        <i class="bi bi-person me-2 text-muted"></i>
                        <strong><?= e(t('auth.username')) ?>:</strong>
                        <?= e((string) ($user['username'] ?? '')) ?>
                    </li>
                    <?php if (!empty($user['email'])): ?>
                        <li class="mb-2">
                            <i class="bi bi-envelope me-2 text-muted"></i>
                            <strong><?= e(t('users.email')) ?>:</strong>
                            <?= e((string) $user['email']) ?>
                        </li>
                    <?php endif; ?>
                    <?php if (!empty($user['phone'])): ?>
                        <li class="mb-2">
                            <i class="bi bi-telephone me-2 text-muted"></i>
                            <strong><?= e(t('users.phone')) ?>:</strong>
                            <?= e((string) $user['phone']) ?>
                        </li>
                    <?php endif; ?>
                    <li class="mb-2">
                        <i class="bi bi-translate me-2 text-muted"></i>
                        <strong><?= e(t('language.current')) ?>:</strong>
                        <?= e((string) (Translator::currentMeta()['native_name'] ?? '')) ?>
                    </li>
                </ul>

            </div>
        </div>
    </div>

    <!-- ==================== Right column: preferences ==================== -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-dark text-white py-2 px-3">
                <h3 class="h6 text-uppercase text-white fw-bold mb-0">
                    <i class="bi bi-sliders text-warning me-2"></i>
                    <?= e(t('settings.title')) ?>
                </h3>
            </div>
            <div class="card-body">

                <?php if (has_flash('error')): ?>
                    <div class="alert alert-danger d-flex align-items-start mb-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2 mt-1"></i>
                        <div><?= e((string) flash('error')) ?></div>
                    </div>
                <?php endif; ?>
                <?php if (has_flash('success')): ?>
                    <div class="alert alert-success d-flex align-items-start mb-3" role="alert">
                        <i class="bi bi-check-circle-fill me-2 mt-1"></i>
                        <div><?= e((string) flash('success')) ?></div>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('/profile/preferences')) ?>" novalidate>

                    <?= csrf_field() ?>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="profile_full_name" class="form-label fw-semibold">
                                <?= e(t('orders.customer_name')) ?> <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                                <input
                                    type="text"
                                    name="full_name"
                                    id="profile_full_name"
                                    class="form-control fw-semibold"
                                    value="<?= e((string) old('full_name', $user['full_name'] ?? '')) ?>"
                                    maxlength="120"
                                    required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="profile_username" class="form-label fw-semibold">
                                <?= e(t('auth.username')) ?> <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-at"></i></span>
                                <input
                                    type="text"
                                    name="username"
                                    id="profile_username"
                                    class="form-control fw-semibold font-monospace"
                                    value="<?= e((string) old('username', $user['username'] ?? '')) ?>"
                                    minlength="3"
                                    maxlength="50"
                                    pattern="[A-Za-z0-9_.-]+"
                                    required>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="preferred_lang" class="form-label">
                            <?= e(t('users.preferred_lang')) ?>
                        </label>
                        <select name="preferred_lang" id="preferred_lang" class="form-select">
                            <?php foreach (Translator::languages() as $code => $meta): ?>
                                <option
                                    value="<?= e($code) ?>"
                                    <?= $code === Translator::current() ? 'selected' : '' ?>>
                                    <?= e((string) $meta['flag']) ?>
                                    <?= e((string) $meta['native_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">
                            <?= e(t('profile.lang_help')) ?>
                        </div>
                    </div>

                    <!-- Email — required for password-reset OTP -->
                    <div class="mb-3">
                        <label for="profile_email" class="form-label fw-semibold">
                            <?= e(t('users.email')) ?>
                            <span class="badge text-bg-warning ms-1 fw-normal" style="font-size:.7em;">
                                <i class="bi bi-key me-1"></i><?= e(t('profile.email_otp_note')) ?>
                            </span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input
                                type="email"
                                name="email"
                                id="profile_email"
                                class="form-control"
                                value="<?= e((string) old('email', $user['email'] ?? '')) ?>"
                                placeholder="you@example.com"
                                maxlength="120"
                                autocomplete="email">
                        </div>
                        <div class="form-text"><?= e(t('profile.email_help')) ?></div>
                    </div>

                    <div class="mb-4">
                        <label for="phone" class="form-label">
                            <?= e(t('users.phone')) ?>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                            <input
                                type="text"
                                name="phone"
                                id="phone"
                                class="form-control"
                                value="<?= e((string) old('phone', $user['phone'] ?? '')) ?>"
                                placeholder="+251 9XX XXX XXX"
                                maxlength="20">
                        </div>
                    </div>

                    <div class="d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-check2-circle me-1"></i><?= e(t('common.save_changes')) ?>
                        </button>
                        <a class="btn btn-outline-secondary" href="<?= e(url('/dashboard')) ?>">
                            <?= e(t('common.cancel')) ?>
                        </a>
                    </div>

                </form>

            </div>
        </div>

        <div class="card border-0 shadow-sm mt-3">
            <div class="card-header bg-dark text-white py-2 px-3">
                <h3 class="h6 text-uppercase text-white fw-bold mb-0">
                    <i class="bi bi-shield-lock text-warning me-2"></i>
                    <?= e(t('profile.password.title')) ?>
                </h3>
            </div>
            <div class="card-body">

                <form method="post" action="<?= e(url('/profile/password')) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="current_password" class="form-label">
                            <?= e(t('profile.password.current')) ?>
                        </label>
                        <input
                            type="password"
                            name="current_password"
                            id="current_password"
                            class="form-control"
                            autocomplete="current-password"
                            required>
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label">
                            <?= e(t('profile.password.new')) ?>
                        </label>
                        <input
                            type="password"
                            name="new_password"
                            id="new_password"
                            class="form-control"
                            autocomplete="new-password"
                            minlength="8"
                            required>
                        <div class="form-text"><?= e(t('profile.password.new_help')) ?></div>
                    </div>

                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">
                            <?= e(t('profile.password.confirm')) ?>
                        </label>
                        <input
                            type="password"
                            name="confirm_password"
                            id="confirm_password"
                            class="form-control"
                            autocomplete="new-password"
                            minlength="8"
                            required>
                    </div>

                    <button type="submit" class="btn btn-warning">
                        <i class="bi bi-key me-1"></i><?= e(t('profile.password.submit')) ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
