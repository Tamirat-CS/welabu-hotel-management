<?php

declare(strict_types=1);

/**
 * views/floors/form.php
 * =========================================================
 * Shared create/edit form for floors.
 *
 * Expected variables:
 *   $mode    (string)  'create' | 'edit'
 *   $floor   (array<string,mixed>|null)  existing floor on edit
 *   $errors  (array<string,string>)      field => message
 *   $action  (string)  form POST target
 * =========================================================
 */

$mode  = $mode ?? 'create';
$floor = $floor ?? null;
$errors = $errors ?? [];
$action = $action ?? url('/floors');

$isEdit = $mode === 'edit';
$pageTitle = $isEdit ? t('floors.edit') : t('floors.add');
$activeNav = 'floors';
$bodyClass = 'page-floors page-floor-' . $mode;

// Sticky values: old() first, then existing row, then default
$valueFloorNumber = old('floor_number', $floor['floor_number'] ?? '');
$valueName        = old('name',         $floor['name']         ?? '');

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
                    <a href="<?= e(url('/floors')) ?>"><?= e(t('floors.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($pageTitle) ?></li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/floors')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
        <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
    </a>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errors['_global']) ?>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-6 col-xl-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body">

                <form method="post" action="<?= e($action) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="floor_number" class="form-label">
                            <?= e(t('floors.number')) ?>
                            <span class="text-danger">*</span>
                        </label>
                        <input
                            type="number"
                            id="floor_number"
                            name="floor_number"
                            class="form-control<?= $errorClass('floor_number') ?>"
                            value="<?= e((string) $valueFloorNumber) ?>"
                            min="-5"
                            max="200"
                            required
                            autofocus>
                        <?= $errorText('floor_number') ?>
                        <div class="form-text">
                            Use 0 for ground floor, negative for basement.
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="name" class="form-label">
                            <?= e(t('floors.name')) ?>
                            <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                        </label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            class="form-control<?= $errorClass('name') ?>"
                            value="<?= e((string) $valueName) ?>"
                            maxlength="60"
                            placeholder="First Floor">
                        <?= $errorText('name') ?>
                    </div>

                    <div class="d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-check2-circle me-1"></i>
                            <?= e($isEdit ? t('common.save_changes') : t('common.save')) ?>
                        </button>
                        <a href="<?= e(url('/floors')) ?>" class="btn btn-outline-secondary">
                            <?= e(t('common.cancel')) ?>
                        </a>

                        <?php if ($isEdit && !empty($floor['id'])): ?>
                            <div class="ms-auto">
                                <button type="button"
                                        class="btn btn-outline-danger"
                                        data-bs-toggle="modal"
                                        data-bs-target="#deleteFloorModal"
                                        data-delete-action="<?= e(url('/floors/' . $floor['id'] . '/delete')) ?>"
                                        data-delete-name="<?= e((string) $floor['floor_number']) ?>">
                                    <i class="bi bi-trash me-1"></i><?= e(t('common.delete')) ?>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                </form>

            </div>
        </div>
    </div>
</div>

<?php if ($isEdit && !empty($floor['id'])): ?>
    <?php require __DIR__ . '/_delete_modal.php'; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
