<?php

declare(strict_types=1);

/**
 * views/users/customer_form.php
 * =========================================================
 * Edit Registered Customer Portal Account (System Admin).
 * Allows System Admin to change a customer's full name,
 * username, email, phone, status, and optional password.
 * =========================================================
 */

$customer = $customer ?? [];
$errors   = $errors ?? [];
$cid      = (int) ($customer['id'] ?? 0);

$pageTitle = t('users.customer_edit_title');
$activeNav = 'users';
$bodyClass = 'page-users page-users-customer-edit';

$vUsername = (string) old('username',       $customer['username']       ?? '');
$vFullName = (string) old('full_name',      $customer['full_name']      ?? '');
$vEmail    = (string) old('email',          $customer['email']          ?? '');
$vPhone    = (string) old('phone',          $customer['phone']          ?? '');
$vLang     = (string) old('preferred_lang', $customer['preferred_lang'] ?? 'en');
$vActive   = (int)    old('is_active',      $customer['is_active']      ?? 1) === 1 ? 1 : 0;

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">
            <i class="bi bi-person-hearts text-success me-2"></i><?= e(t('users.customer_edit_title')) ?>
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a></li>
                <li class="breadcrumb-item"><a href="<?= e(url('/users')) ?>"><?= e(t('users.title')) ?></a></li>
                <li class="breadcrumb-item active" aria-current="page">@<?= e((string) ($customer['username'] ?? '')) ?></li>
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

<div class="row">
    <div class="col-lg-8">
        <form method="post" action="<?= e(url('/users/customers/' . $cid)) ?>" novalidate>
            <?= csrf_field() ?>

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-dark text-white py-2 px-3">
                    <h2 class="h6 text-white fw-bold mb-0">
                        <i class="bi bi-person-badge text-warning me-2"></i><?= e(t('users.section_identity')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="cu_username" class="form-label fw-semibold">
                                <?= e(t('users.col_username')) ?> <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="username" id="cu_username" class="form-control font-monospace"
                                   value="<?= e($vUsername) ?>" minlength="3" maxlength="50" pattern="[A-Za-z0-9_.-]+" required autofocus>
                        </div>
                        <div class="col-md-6">
                            <label for="cu_full_name" class="form-label fw-semibold">
                                <?= e(t('users.col_name')) ?> <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="full_name" id="cu_full_name" class="form-control"
                                   value="<?= e($vFullName) ?>" maxlength="120" required>
                        </div>
                        <div class="col-md-6">
                            <label for="cu_email" class="form-label fw-semibold">
                                <?= e(t('users.email')) ?> <span class="text-danger">*</span>
                            </label>
                            <input type="email" name="email" id="cu_email" class="form-control"
                                   value="<?= e($vEmail) ?>" maxlength="120" required>
                        </div>
                        <div class="col-md-6">
                            <label for="cu_phone" class="form-label fw-semibold">
                                <?= e(t('users.phone')) ?> <span class="text-danger">*</span>
                            </label>
                            <input type="tel" name="phone" id="cu_phone" class="form-control"
                                   value="<?= e($vPhone) ?>" maxlength="25" required>
                        </div>
                        <div class="col-md-6">
                            <label for="cu_lang" class="form-label fw-semibold"><?= e(t('users.preferred_lang')) ?></label>
                            <select name="preferred_lang" id="cu_lang" class="form-select">
                                <option value="en" <?= $vLang === 'en' ? 'selected' : '' ?>>English</option>
                                <option value="am" <?= $vLang === 'am' ? 'selected' : '' ?>>አማርኛ</option>
                                <option value="om" <?= $vLang === 'om' ? 'selected' : '' ?>>Afaan Oromo</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="cu_active" name="is_active" value="1" <?= $vActive === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="cu_active">
                                    <?= e(t('users.col_status')) ?> — <?= e(t('users.status_active')) ?>
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="cu_pw" class="form-label fw-semibold">
                                <?= e(t('users.password')) ?> <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <input type="password" name="password" id="cu_pw" class="form-control" minlength="8" autocomplete="new-password">
                            <div class="form-text"><?= e(t('users.password_help')) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-success fw-bold">
                    <i class="bi bi-check2-circle me-1"></i><?= e(t('common.save')) ?>
                </button>
                <a href="<?= e(url('/users')) ?>" class="btn btn-outline-secondary fw-bold">
                    <?= e(t('common.cancel')) ?>
                </a>
            </div>
        </form>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
