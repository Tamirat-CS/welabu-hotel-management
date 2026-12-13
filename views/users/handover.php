<?php

declare(strict_types=1);

/**
 * views/users/handover.php
 * =========================================================
 * Staff Leave / Handover & Seat Replacement form.
 * When a staff role taker leaves work, System Admin assigns
 * the new worker's full name, username, contact details,
 * and fresh password while preserving the role & audit history.
 *
 * Expected variables:
 *   $user    (array<string,mixed>)
 *   $errors  (array<string,string>)
 * =========================================================
 */

$user   = $user ?? [];
$errors = $errors ?? [];
$uid    = (int) ($user['id'] ?? 0);

$pageTitle = t('users.handover_title');
$activeNav = 'users';
$bodyClass = 'page-users page-users-handover';

$vFullName = (string) old('full_name', '');
$vUsername = (string) old('username', '');
$vEmail    = (string) old('email', '');
$vPhone    = (string) old('phone', '');
$vReason   = (string) old('reason', 'Previous staff member left work');

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">
            <i class="bi bi-arrow-left-right text-warning me-2"></i><?= e(t('users.handover_title')) ?>
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a></li>
                <li class="breadcrumb-item"><a href="<?= e(url('/users')) ?>"><?= e(t('users.title')) ?></a></li>
                <li class="breadcrumb-item"><a href="<?= e(url('/users/' . $uid . '/overview')) ?>"><?= e(t('users.overview_title')) ?></a></li>
                <li class="breadcrumb-item active" aria-current="page"><?= e(t('users.handover_title')) ?></li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/users')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
        <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
    </a>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errors['_global']) ?>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white py-2 px-3">
                <h2 class="h6 text-white fw-bold mb-0">
                    <i class="bi bi-person-dash text-warning me-2"></i><?= e(t('users.handover_current_holder')) ?>
                </h2>
            </div>
            <div class="card-body">
                <div class="mb-2">
                    <span class="badge text-bg-primary fs-6"><?= e((string) ($user['role_name'] ?? '')) ?></span>
                </div>
                <p class="fw-bold fs-5 mb-1"><?= e((string) ($user['full_name'] ?? '')) ?></p>
                <p class="font-monospace text-muted mb-3">@<?= e((string) ($user['username'] ?? '')) ?></p>
                <ul class="list-unstyled small text-muted mb-0">
                    <li class="mb-1"><strong><?= e(t('users.email')) ?>:</strong> <?= !empty($user['email']) ? e((string) $user['email']) : '—' ?></li>
                    <li class="mb-1"><strong><?= e(t('users.phone')) ?>:</strong> <?= !empty($user['phone']) ? e((string) $user['phone']) : '—' ?></li>
                    <li><strong><?= e(t('users.col_last_login')) ?>:</strong> <?= !empty($user['last_login_at']) ? e((string) $user['last_login_at']) : '—' ?></li>
                </ul>
                <hr>
                <p class="small text-muted mb-0">
                    <i class="bi bi-shield-check text-success me-1"></i>
                    <?= e(t('users.handover_security_note')) ?>
                </p>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-dark text-white py-2 px-3">
                <h2 class="h6 text-white fw-bold mb-0">
                    <i class="bi bi-person-check text-warning me-2"></i><?= e(t('users.handover_new_holder')) ?>
                </h2>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(url('/users/' . $uid . '/handover')) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="ho_full_name" class="form-label fw-semibold">
                                <?= e(t('users.handover_new_name')) ?> <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="full_name" id="ho_full_name" class="form-control"
                                   value="<?= e($vFullName) ?>" maxlength="120" required autofocus>
                        </div>
                        <div class="col-md-6">
                            <label for="ho_username" class="form-label fw-semibold">
                                <?= e(t('users.handover_new_username')) ?> <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="username" id="ho_username" class="form-control font-monospace"
                                   value="<?= e($vUsername) ?>" minlength="3" maxlength="50" pattern="[A-Za-z0-9_.-]+" required>
                            <div class="form-text"><?= e(t('profile.username_invalid')) ?></div>
                        </div>
                        <div class="col-md-6">
                            <label for="ho_email" class="form-label fw-semibold">
                                <?= e(t('users.email')) ?> <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <input type="email" name="email" id="ho_email" class="form-control"
                                   value="<?= e($vEmail) ?>" maxlength="120" placeholder="new.staff@welabuhotel.et">
                            <div class="form-text"><?= e(t('users.handover_email_note')) ?></div>
                        </div>
                        <div class="col-md-6">
                            <label for="ho_phone" class="form-label fw-semibold">
                                <?= e(t('users.phone')) ?> <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <input type="tel" name="phone" id="ho_phone" class="form-control"
                                   value="<?= e($vPhone) ?>" maxlength="20" placeholder="+251 9XX XXX XXX">
                        </div>
                        <div class="col-md-6">
                            <label for="ho_password" class="form-label fw-semibold">
                                <?= e(t('users.handover_new_password')) ?> <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <input type="password" name="password" id="ho_password" class="form-control"
                                   minlength="8" autocomplete="new-password">
                            <div class="form-text"><?= e(t('users.password_help')) ?></div>
                        </div>
                        <div class="col-md-6">
                            <label for="ho_reason" class="form-label fw-semibold">
                                <?= e(t('users.handover_reason')) ?>
                            </label>
                            <input type="text" name="reason" id="ho_reason" class="form-control"
                                   value="<?= e($vReason) ?>" maxlength="80">
                        </div>
                    </div>

                    <div class="form-check form-switch mb-4">
                        <input type="hidden" name="reactivate" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="ho_reactivate" name="reactivate" value="1" checked>
                        <label class="form-check-label fw-semibold" for="ho_reactivate">
                            <?= e(t('users.handover_keep_active')) ?>
                        </label>
                    </div>

                    <div class="d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-warning text-dark fw-bold">
                            <i class="bi bi-check2-circle me-1"></i><?= e(t('users.handover_submit')) ?>
                        </button>
                        <a href="<?= e(url('/users')) ?>" class="btn btn-outline-secondary fw-bold">
                            <?= e(t('common.cancel')) ?>
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
