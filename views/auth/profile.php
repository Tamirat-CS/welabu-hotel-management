<?php

declare(strict_types=1);

/**
 * views/auth/profile.php
 * =========================================================
 * User profile page: view own account info, edit language + phone.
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
            <div class="card-body">

                <h3 class="h6 text-uppercase text-muted mb-3">
                    <i class="bi bi-sliders me-1"></i>
                    <?= e(t('settings.title')) ?>
                </h3>

                <form method="post" action="<?= e(url('/profile/preferences')) ?>" novalidate>

                    <?= csrf_field() ?>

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
                            This becomes your default language when you sign in on a new device.
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="phone" class="form-label">
                            <?= e(t('users.phone')) ?>
                        </label>
                        <input
                            type="text"
                            name="phone"
                            id="phone"
                            class="form-control"
                            value="<?= e((string) ($user['phone'] ?? '')) ?>"
                            placeholder="+251 9XX XXX XXX"
                            maxlength="20">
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
            <div class="card-body">
                <h3 class="h6 text-uppercase text-muted mb-3">
                    <i class="bi bi-shield-lock me-1"></i>
                    <?= e(t('auth.password')) ?>
                </h3>
                <p class="text-muted small mb-0">
                    Password change is coming in a later phase with a dedicated
                    security flow (current password + new password + confirmation).
                </p>
            </div>
        </div>
    </div>

</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
