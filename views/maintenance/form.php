<?php

declare(strict_types=1);

/**
 * views/maintenance/form.php
 * =========================================================
 * File a new maintenance report.
 *
 * Expected variables:
 *   $rooms     (array<int,array<string,mixed>>)
 *   $errors    (array<string,string>)
 *   $preRoomId (int)   Optional preselected room id (?room=ID)
 *   $action    (string)
 * =========================================================
 */

$errors    = $errors    ?? [];
$rooms     = $rooms     ?? [];
$preRoomId = (int) ($preRoomId ?? 0);
$action    = $action    ?? url('/maintenance');

$pageTitle = t('maintenance.report');
$activeNav = 'maintenance';
$bodyClass = 'page-maintenance page-maintenance-new';

$valueRoomId    = (int) old('room_id', $preRoomId);
$valueDescription = old('description', '');
$valuePriority  = old('priority', 'normal');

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
                    <a href="<?= e(url('/maintenance')) ?>"><?= e(t('maintenance.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($pageTitle) ?></li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/maintenance')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
        <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
    </a>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errors['_global']) ?>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-7 col-xl-6">
        <div class="card border-0 shadow-sm">
            <div class="card-body">

                <form method="post" action="<?= e($action) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="room_id" class="form-label">
                            <?= e(t('rooms.room_number')) ?>
                            <span class="text-danger">*</span>
                        </label>
                        <select name="room_id" id="room_id" class="form-select<?= $errorClass('room_id') ?>" required autofocus>
                            <option value=""><?= e(t('common.select')) ?></option>
                            <?php foreach ($rooms as $r): ?>
                                <option value="<?= (int) $r['id'] ?>" <?= $valueRoomId === (int) $r['id'] ? 'selected' : '' ?>>
                                    <?= e((string) $r['room_number']) ?>
                                    — <?= e((string) $r['room_type_name']) ?>
                                    (floor <?= e((string) $r['floor_number']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $errorText('room_id') ?>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">
                            <?= e(t('maintenance.description')) ?>
                            <span class="text-danger">*</span>
                        </label>
                        <textarea
                            name="description"
                            id="description"
                            class="form-control<?= $errorClass('description') ?>"
                            rows="4"
                            maxlength="1000"
                            required><?= e((string) $valueDescription) ?></textarea>
                        <?= $errorText('description') ?>
                        <div class="form-text">
                            Describe the issue in detail. Minimum 5 characters.
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="priority" class="form-label">
                            <?= e(t('maintenance.priority')) ?>
                            <span class="text-danger">*</span>
                        </label>
                        <select name="priority" id="priority" class="form-select<?= $errorClass('priority') ?>" required>
                            <?php foreach (App\Repositories\MaintenanceRepository::PRIORITIES as $p): ?>
                                <option value="<?= e($p) ?>" <?= $valuePriority === $p ? 'selected' : '' ?>>
                                    <?= e(t('maintenance.priority.' . $p)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= $errorText('priority') ?>
                    </div>

                    <div class="d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-check2-circle me-1"></i><?= e(t('common.save')) ?>
                        </button>
                        <a href="<?= e(url('/maintenance')) ?>" class="btn btn-outline-secondary">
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
