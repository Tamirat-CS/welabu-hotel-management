<?php

declare(strict_types=1);

/**
 * views/rooms/index.php
 * =========================================================
 * Rooms list with filters.
 *
 * Expected variables:
 *   $rooms         (array<int,array<string,mixed>>)
 *   $floors        (array<int,array<string,mixed>>)
 *   $roomTypes     (array<int,array<string,mixed>>)
 *   $filters       (array<string,mixed>)   current filter values
 *   $statuses      (array<int,string>)     RoomService::STATUSES
 *   $hkStatuses    (array<int,string>)     RoomService::HK_STATUSES
 *   $canCreate     (bool)
 *   $canEdit       (bool)
 *   $canDelete     (bool)
 * =========================================================
 */

$pageTitle = t('rooms.title');
$activeNav = 'rooms';
$bodyClass = 'page-rooms';

/** Status → Bootstrap color for badges. */
$statusBadge = [
    'available'      => 'success',
    'reserved'       => 'info',
    'occupied'       => 'primary',
    'maintenance'    => 'warning',
    'out_of_service' => 'danger',
];

$hkBadge = [
    'clean'     => 'success',
    'dirty'     => 'danger',
    'cleaning'  => 'warning',
    'inspected' => 'info',
];

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('rooms.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('rooms.title')) ?>
                </li>
            </ol>
        </nav>
    </div>

    <?php if ($canCreate): ?>
        <a href="<?= e(url('/rooms/new')) ?>" class="btn btn-success">
            <i class="bi bi-plus-circle me-1"></i><?= e(t('rooms.add')) ?>
        </a>
    <?php endif; ?>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('/rooms')) ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="f-floor" class="form-label small text-muted mb-1"><?= e(t('rooms.floor')) ?></label>
                <select name="floor" id="f-floor" class="form-select form-select-sm">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach ($floors as $f): ?>
                        <option value="<?= (int) $f['id'] ?>"
                            <?= (int) ($filters['floor_id'] ?? 0) === (int) $f['id'] ? 'selected' : '' ?>>
                            <?= e((string) $f['floor_number']) ?>
                            <?php if (!empty($f['name'])): ?> — <?= e((string) $f['name']) ?><?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label for="f-type" class="form-label small text-muted mb-1"><?= e(t('rooms.room_type')) ?></label>
                <select name="type" id="f-type" class="form-select form-select-sm">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach ($roomTypes as $rt): ?>
                        <option value="<?= (int) $rt['id'] ?>"
                            <?= (int) ($filters['room_type_id'] ?? 0) === (int) $rt['id'] ? 'selected' : '' ?>>
                            <?= e((string) $rt['code']) ?> — <?= e((string) $rt['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label for="f-status" class="form-label small text-muted mb-1"><?= e(t('rooms.status')) ?></label>
                <select name="status" id="f-status" class="form-select form-select-sm">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach ($statuses as $s): ?>
                        <option value="<?= e($s) ?>" <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>>
                            <?= e(t('rooms.status.' . $s)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label for="f-q" class="form-label small text-muted mb-1"><?= e(t('common.search')) ?></label>
                <input type="text" name="q" id="f-q" class="form-control form-control-sm"
                       value="<?= e((string) ($filters['q'] ?? '')) ?>"
                       placeholder="<?= e(t('rooms.room_number')) ?>">
            </div>

            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">
                    <i class="bi bi-funnel"></i>
                </button>
                <a href="<?= e(url('/rooms')) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-circle"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- List -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if ($rooms === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-door-closed text-muted" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('common.no_results')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 100px;"><?= e(t('rooms.room_number')) ?></th>
                            <th><?= e(t('rooms.room_type')) ?></th>
                            <th style="width: 140px;"><?= e(t('rooms.floor')) ?></th>
                            <th class="text-center" style="width: 130px;"><?= e(t('rooms.status')) ?></th>
                            <th class="text-center" style="width: 140px;"><?= e(t('rooms.housekeeping_status')) ?></th>
                            <th class="text-end" style="width: 200px;"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rooms as $r):
                            $status = (string) $r['status'];
                            $hk     = (string) $r['housekeeping_status'];
                            $isActive = (int) $r['is_active'] === 1;
                        ?>
                            <tr class="<?= $isActive ? '' : 'opacity-50' ?>">
                                <td>
                                    <a href="<?= e(url('/rooms/' . (int) $r['id'])) ?>" class="text-decoration-none">
                                        <span class="badge text-bg-dark fs-6"><?= e((string) $r['room_number']) ?></span>
                                    </a>
                                    <?php if (!$isActive): ?>
                                        <div class="small text-muted mt-1"><?= e(t('room_types.inactive')) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold small"><?= e((string) $r['room_type_name']) ?></div>
                                    <div class="text-muted small">
                                        ETB <?= e(number_format((float) $r['room_type_price'], 2)) ?>
                                    </div>
                                </td>
                                <td class="small">
                                    <?= e((string) $r['floor_number']) ?>
                                    <?php if (!empty($r['floor_name'])): ?>
                                        <div class="text-muted"><?= e((string) $r['floor_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-<?= e($statusBadge[$status] ?? 'secondary') ?>">
                                        <?= e(t('rooms.status.' . $status)) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-<?= e($hkBadge[$hk] ?? 'secondary') ?>">
                                        <?= e(t('rooms.hk.' . $hk)) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="<?= e(url('/rooms/' . (int) $r['id'])) ?>"
                                       class="btn btn-sm btn-outline-secondary"
                                       title="<?= e(t('common.view')) ?>">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <?php if ($canEdit): ?>
                                        <a href="<?= e(url('/rooms/' . $r['id'] . '/edit')) ?>"
                                           class="btn btn-sm btn-outline-primary"
                                           title="<?= e(t('common.edit')) ?>">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteRoomModal"
                                                data-delete-action="<?= e(url('/rooms/' . $r['id'] . '/delete')) ?>"
                                                data-delete-name="<?= e(t('rooms.room_number')) ?> <?= e((string) $r['room_number']) ?> — <?= e((string) $r['room_type_name']) ?>">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canDelete && $rooms !== []): ?>
    <?php require __DIR__ . '/_delete_modal.php'; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
