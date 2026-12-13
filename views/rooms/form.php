<?php

declare(strict_types=1);

/**
 * views/rooms/form.php
 * =========================================================
 * Shared create/edit form for rooms.
 *
 * Expected variables:
 *   $mode       (string)  'create' | 'edit'
 *   $room       (array<string,mixed>|null)
 *   $errors     (array<string,string>)
 *   $action     (string)
 *   $floors     (array<int,array<string,mixed>>)
 *   $roomTypes  (array<int,array<string,mixed>>)
 *   $statuses   (array<int,string>)
 *   $hkStatuses (array<int,string>)
 * =========================================================
 */

$mode       = $mode       ?? 'create';
$room       = $room       ?? null;
$errors     = $errors     ?? [];
$action     = $action     ?? url('/rooms');
$floors     = $floors     ?? [];
$roomTypes  = $roomTypes  ?? [];
$statuses   = $statuses   ?? [];
$hkStatuses = $hkStatuses ?? [];

$isEdit = $mode === 'edit';
$pageTitle = $isEdit ? t('rooms.edit') : t('rooms.add');
$activeNav = 'rooms';
$bodyClass = 'page-rooms page-room-' . $mode;

$valueNumber   = old('room_number',         $room['room_number']         ?? '');
$valueFloorId  = (int) old('floor_id',      $room['floor_id']            ?? 0);
$valueTypeId   = (int) old('room_type_id',  $room['room_type_id']        ?? 0);
$valueStatus   = old('status',              $room['status']              ?? 'available');
$valueHk       = old('housekeeping_status', $room['housekeeping_status'] ?? 'dirty');
$valueNotes    = old('notes',               $room['notes']               ?? '');
$valueActive   = (int) old('is_active',     $room['is_active']           ?? 1);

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
                    <a href="<?= e(url('/rooms')) ?>"><?= e(t('rooms.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($pageTitle) ?></li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/rooms')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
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
                            <label for="room_number" class="form-label">
                                <?= e(t('rooms.room_number')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                id="room_number"
                                name="room_number"
                                class="form-control font-monospace<?= $errorClass('room_number') ?>"
                                value="<?= e((string) $valueNumber) ?>"
                                maxlength="10"
                                required
                                autofocus>
                            <?= $errorText('room_number') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="floor_id" class="form-label">
                                <?= e(t('rooms.floor')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <select name="floor_id" id="floor_id" class="form-select<?= $errorClass('floor_id') ?>" required>
                                <option value=""><?= e(t('common.select')) ?></option>
                                <?php foreach ($floors as $f): ?>
                                    <option value="<?= (int) $f['id'] ?>" <?= $valueFloorId === (int) $f['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $f['floor_number']) ?><?php if (!empty($f['name'])): ?> — <?= e((string) $f['name']) ?><?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= $errorText('floor_id') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="room_type_id" class="form-label">
                                <?= e(t('rooms.room_type')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <select name="room_type_id" id="room_type_id" class="form-select<?= $errorClass('room_type_id') ?>" required>
                                <option value=""><?= e(t('common.select')) ?></option>
                                <?php foreach ($roomTypes as $rt): ?>
                                    <option value="<?= (int) $rt['id'] ?>" <?= $valueTypeId === (int) $rt['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $rt['code']) ?> — <?= e((string) $rt['name']) ?>
                                        (ETB <?= e(number_format((float) $rt['base_price'], 2)) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= $errorText('room_type_id') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="status" class="form-label">
                                <?= e(t('rooms.status')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <select name="status" id="status" class="form-select<?= $errorClass('status') ?>" required>
                                <?php foreach ($statuses as $s): ?>
                                    <option value="<?= e($s) ?>" <?= $valueStatus === $s ? 'selected' : '' ?>>
                                        <?= e(t('rooms.status.' . $s)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= $errorText('status') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="housekeeping_status" class="form-label">
                                <?= e(t('rooms.housekeeping_status')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <select name="housekeeping_status" id="housekeeping_status" class="form-select<?= $errorClass('housekeeping_status') ?>" required>
                                <?php foreach ($hkStatuses as $s): ?>
                                    <option value="<?= e($s) ?>" <?= $valueHk === $s ? 'selected' : '' ?>>
                                        <?= e(t('rooms.hk.' . $s)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= $errorText('housekeeping_status') ?>
                        </div>

                        <div class="col-12">
                            <label for="notes" class="form-label">
                                <?= e(t('common.notes')) ?>
                                <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <textarea
                                id="notes"
                                name="notes"
                                class="form-control<?= $errorClass('notes') ?>"
                                rows="2"
                                maxlength="500"><?= e((string) $valueNotes) ?></textarea>
                            <?= $errorText('notes') ?>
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
                                        <?= $valueActive === 1 ? 'checked' : '' ?>>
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
                        <a href="<?= e(url('/rooms')) ?>" class="btn btn-outline-secondary">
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
