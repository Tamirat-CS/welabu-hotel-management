<?php

declare(strict_types=1);

/**
 * views/users/form.php
 * =========================================================
 * Shared create/edit form for users.
 *
 * Expected variables:
 *   $mode    (string)   'create' | 'edit'
 *   $user    (array)    existing user row (edit only; may be [])
 *   $roles   (array)    id, code, name
 *   $errors  (array<string,string>)  field -> message (already translated)
 *   $action  (string)   form POST target URL
 *   $isSelf  (bool)     true if editing self (disables role/active fields)
 * =========================================================
 */

$mode  = $mode  ?? 'create';
$user  = $user  ?? [];
$roles = $roles ?? [];
$errors = $errors ?? [];
$action = $action ?? url('/users');
$isSelf = $isSelf ?? false;

$isEdit = ($mode === 'edit');

$pageTitle = $isEdit ? t('users.edit_title') : t('users.new_title');
$activeNav = 'users';
$bodyClass = 'page-users page-users-' . $mode;

$vUsername = (string) old('username',        $user['username']       ?? '');
$vFullName = (string) old('full_name',       $user['full_name']      ?? '');
$vEmail    = (string) old('email',           $user['email']          ?? '');
$vPhone    = (string) old('phone',           $user['phone']          ?? '');
$vRoleId   = (int)    old('role_id',         $user['role_id']        ?? 0);
$vLang     = (string) old('preferred_lang',  $user['preferred_lang'] ?? 'en');
$vActive   = (int)    old('is_active',       $user['is_active']      ?? 1) === 1 ? 1 : 0;

$errorClass = static fn (string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$errorText  = static function (string $f) use ($errors): string {
    return isset($errors[$f])
        ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>'
        : '';
};

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e($pageTitle) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/users')) ?>"><?= e(t('users.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($pageTitle) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if ($isEdit && !empty($user['id'])): ?>
            <a href="<?= e(url('/users/' . $user['id'] . '/overview')) ?>" class="btn btn-sm btn-outline-info text-dark fw-bold">
                <i class="bi bi-eye me-1"></i><?= e(t('users.overview_title')) ?>
            </a>
            <a href="<?= e(url('/users/' . $user['id'] . '/handover')) ?>" class="btn btn-sm btn-warning text-dark fw-bold">
                <i class="bi bi-arrow-left-right me-1"></i><?= e(t('users.handover_btn')) ?>
            </a>
        <?php endif; ?>
        <a href="<?= e(url('/users')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
    </div>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errors['_global']) ?>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <form method="post" action="<?= e($action) ?>" novalidate>
            <?= csrf_field() ?>

            <!-- Identity -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-dark text-white py-2 px-3">
                    <h2 class="h6 text-white fw-bold mb-0">
                        <i class="bi bi-person text-warning me-2"></i><?= e(t('users.section_identity')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="username" class="form-label">
                                <?= e(t('users.col_username')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input type="text"
                                   name="username"
                                   id="username"
                                   class="form-control<?= $errorClass('username') ?>"
                                   value="<?= e($vUsername) ?>"
                                   maxlength="50"
                                   required
                                   autofocus>
                            <?= $errorText('username') ?>
                        </div>
                        <div class="col-md-6">
                            <label for="full_name" class="form-label">
                                <?= e(t('users.col_name')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input type="text"
                                   name="full_name"
                                   id="full_name"
                                   class="form-control<?= $errorClass('full_name') ?>"
                                   value="<?= e($vFullName) ?>"
                                   maxlength="120"
                                   required>
                            <?= $errorText('full_name') ?>
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label">
                                <?= e(t('users.email')) ?>
                                <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <input type="email"
                                   name="email"
                                   id="email"
                                   class="form-control<?= $errorClass('email') ?>"
                                   value="<?= e($vEmail) ?>"
                                   maxlength="120">
                            <?= $errorText('email') ?>
                        </div>
                        <div class="col-md-6">
                            <label for="phone" class="form-label">
                                <?= e(t('users.phone')) ?>
                                <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <input type="tel"
                                   name="phone"
                                   id="phone"
                                   class="form-control<?= $errorClass('phone') ?>"
                                   value="<?= e($vPhone) ?>"
                                   maxlength="20">
                            <?= $errorText('phone') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Access & Role -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-dark text-white py-2 px-3">
                    <h2 class="h6 text-white fw-bold mb-0">
                        <i class="bi bi-shield-lock text-warning me-2"></i><?= e(t('users.section_access')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="role_id" class="form-label">
                                <?= e(t('users.role')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <select name="role_id"
                                    id="role_id"
                                    class="form-select<?= $errorClass('role_id') ?>"
                                    <?= $isSelf ? 'disabled' : '' ?>
                                    required>
                                <option value=""><?= e(t('common.select')) ?></option>
                                <?php foreach ($roles as $r): ?>
                                    <option value="<?= (int) $r['id'] ?>"
                                        <?= $vRoleId === (int) $r['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $r['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($isSelf): ?>
                                <input type="hidden" name="role_id" value="<?= $vRoleId ?>">
                                <div class="form-text"><?= e(t('users.err_self_demote')) ?></div>
                            <?php endif; ?>
                            <?= $errorText('role_id') ?>
                        </div>
                        <div class="col-md-6">
                            <label for="preferred_lang" class="form-label">
                                <?= e(t('users.preferred_lang')) ?>
                            </label>
                            <select name="preferred_lang" id="preferred_lang" class="form-select">
                                <option value="en" <?= $vLang === 'en' ? 'selected' : '' ?>>English</option>
                                <option value="am" <?= $vLang === 'am' ? 'selected' : '' ?>>አማርኛ</option>
                                <option value="om" <?= $vLang === 'om' ? 'selected' : '' ?>>Afaan Oromo</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <?php if (!$isSelf): ?>
                                    <input type="hidden" name="is_active" value="0">
                                <?php endif; ?>
                                <input class="form-check-input"
                                       type="checkbox"
                                       role="switch"
                                       name="is_active"
                                       id="is_active"
                                       value="1"
                                       <?= $vActive === 1 ? 'checked' : '' ?>
                                       <?= $isSelf ? 'disabled' : '' ?>>
                                <label class="form-check-label" for="is_active">
                                    <?= e(t('users.col_status')) ?> — <?= e(t('users.status_active')) ?>
                                </label>
                                <?php if ($isSelf): ?>
                                    <input type="hidden" name="is_active" value="1">
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Security -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-dark text-white py-2 px-3">
                    <h2 class="h6 text-white fw-bold mb-0">
                        <i class="bi bi-key text-warning me-2"></i><?= e(t('users.section_security')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="password" class="form-label">
                                <?= e(t('users.password')) ?>
                                <?php if ($isEdit): ?>
                                    <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                                <?php else: ?>
                                    <span class="text-danger">*</span>
                                <?php endif; ?>
                            </label>
                            <input type="password"
                                   name="password"
                                   id="password"
                                   class="form-control<?= $errorClass('password') ?>"
                                   autocomplete="new-password"
                                   <?= $isEdit ? '' : 'required' ?>>
                            <?= $errorText('password') ?>
                            <div class="form-text">
                                <?= $isEdit
                                    ? e(t('users.password_help'))
                                    : e(t('users.password_help_create')) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-check2-circle me-1"></i><?= e(t('common.save')) ?>
                </button>
                <a href="<?= e(url('/users')) ?>" class="btn btn-outline-secondary">
                    <?= e(t('common.cancel')) ?>
                </a>
            </div>

        </form>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
