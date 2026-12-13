<?php

declare(strict_types=1);

/**
 * views/room_types/form.php
 * =========================================================
 * Shared create/edit form for room types.
 *
 * Expected variables:
 *   $mode      (string)  'create' | 'edit'
 *   $roomType  (array<string,mixed>|null)
 *   $errors    (array<string,string>)
 *   $action    (string)
 * =========================================================
 */

$mode     = $mode     ?? 'create';
$roomType = $roomType ?? null;
$errors   = $errors   ?? [];
$action   = $action   ?? url('/room-types');

$isEdit = $mode === 'edit';
$pageTitle = $isEdit ? t('room_types.edit') : t('room_types.add');
$activeNav = 'room_types';
$bodyClass = 'page-room-types page-room-type-' . $mode;

// Sticky values: old() > existing row > default
$valueCode              = old('code',              $roomType['code']              ?? '');
$valueName              = old('name',              $roomType['name']              ?? '');
$valueDescription       = old('description',       $roomType['description']       ?? '');
$valueBasePrice         = old('base_price',        $roomType['base_price']        ?? '1800.00');
$valueCapacityAdults    = old('capacity_adults',   $roomType['capacity_adults']   ?? 2);
$valueCapacityChildren  = old('capacity_children', $roomType['capacity_children'] ?? 0);
$valueIsActive          = (int) old('is_active',   $roomType['is_active']         ?? 1);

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
                    <a href="<?= e(url('/room-types')) ?>"><?= e(t('room_types.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($pageTitle) ?></li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/room-types')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
        <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
    </a>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errors['_global']) ?>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8 col-xl-7">
        <div class="card border-0 shadow-sm">
            <div class="card-body">

                <form method="post" action="<?= e($action) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="code" class="form-label">
                                <?= e(t('room_types.code')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                id="code"
                                name="code"
                                class="form-control font-monospace text-uppercase<?= $errorClass('code') ?>"
                                value="<?= e((string) $valueCode) ?>"
                                maxlength="10"
                                <?= $isEdit ? 'disabled' : 'required autofocus' ?>>
                            <?php if ($isEdit): ?>
                                <input type="hidden" name="code" value="<?= e((string) $valueCode) ?>">
                            <?php endif; ?>
                            <?= $errorText('code') ?>
                            <div class="form-text"><?= e(t('room_types.code_hint')) ?></div>
                        </div>

                        <div class="col-md-8">
                            <label for="name" class="form-label">
                                <?= e(t('room_types.name')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                id="name"
                                name="name"
                                class="form-control<?= $errorClass('name') ?>"
                                value="<?= e((string) $valueName) ?>"
                                maxlength="80"
                                required>
                            <?= $errorText('name') ?>
                        </div>

                        <div class="col-12">
                            <label for="description" class="form-label">
                                <?= e(t('room_types.description')) ?>
                                <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <textarea
                                id="description"
                                name="description"
                                class="form-control<?= $errorClass('description') ?>"
                                rows="2"
                                maxlength="500"><?= e((string) $valueDescription) ?></textarea>
                            <?= $errorText('description') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="base_price" class="form-label">
                                <?= e(t('room_types.base_price')) ?> (ETB)
                                <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">ETB</span>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    id="base_price"
                                    name="base_price"
                                    class="form-control<?= $errorClass('base_price') ?>"
                                    value="<?= e((string) $valueBasePrice) ?>"
                                    required>
                                <?= $errorText('base_price') ?>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label for="capacity_adults" class="form-label">
                                <?= e(t('room_types.adults')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                type="number"
                                min="1"
                                max="20"
                                id="capacity_adults"
                                name="capacity_adults"
                                class="form-control<?= $errorClass('capacity_adults') ?>"
                                value="<?= e((string) $valueCapacityAdults) ?>"
                                required>
                            <?= $errorText('capacity_adults') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="capacity_children" class="form-label">
                                <?= e(t('room_types.children')) ?>
                            </label>
                            <input
                                type="number"
                                min="0"
                                max="20"
                                id="capacity_children"
                                name="capacity_children"
                                class="form-control<?= $errorClass('capacity_children') ?>"
                                value="<?= e((string) $valueCapacityChildren) ?>">
                            <?= $errorText('capacity_children') ?>
                        </div>

                        <?php if ($isEdit): ?>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input
                                        type="checkbox"
                                        id="is_active"
                                        name="is_active"
                                        class="form-check-input"
                                        value="1"
                                        <?= $valueIsActive === 1 ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="is_active">
                                        <?= e(t('room_types.active')) ?>
                                    </label>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <hr class="my-4">

                    <div class="d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-check2-circle me-1"></i>
                            <?= e($isEdit ? t('common.save_changes') : t('common.save')) ?>
                        </button>
                        <a href="<?= e(url('/room-types')) ?>" class="btn btn-outline-secondary">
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
