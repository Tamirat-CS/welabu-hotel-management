<?php

declare(strict_types=1);

/**
 * views/rooms/show.php
 * =========================================================
 * Room detail overview: specs, amenities, recent bookings,
 * housekeeping history, and maintenance log.
 *
 * Expected variables:
 *   $room         (array<string,mixed>)
 *   $roomType     (?array<string,mixed>)
 *   $amenities    (array<int,array<string,mixed>>)
 *   $reservations (array<int,array<string,mixed>>)
 *   $hkTasks      (array<int,array<string,mixed>>)
 *   $maintenance  (array<int,array<string,mixed>>)
 *   $canEdit      (bool)
 *   $canHk        (bool)
 *   $canMaint     (bool)
 *   $canMaintNew  (bool)
 * =========================================================
 */

$roomNumber = (string) ($room['room_number'] ?? '');
$status     = (string) ($room['status'] ?? 'available');
$hk         = (string) ($room['housekeeping_status'] ?? 'dirty');
$isActive   = (int) ($room['is_active'] ?? 1) === 1;

$statusBadge = [
    'available'      => 'success',
    'reserved'       => 'info',
    'occupied'       => 'primary',
    'maintenance'    => 'warning',
    'out_of_service' => 'danger',
];

$hkBadge = [
    'dirty'     => 'danger',
    'cleaning'  => 'warning',
    'clean'     => 'success',
    'inspected' => 'info',
];

$priorityBadge = [
    'low'    => 'secondary',
    'normal' => 'info',
    'high'   => 'warning',
    'urgent' => 'danger',
];

$maintBadge = [
    'open'        => 'danger',
    'in_progress' => 'warning',
    'resolved'    => 'success',
    'cancelled'   => 'secondary',
];

$pageTitle = t('rooms.room_number') . ' ' . $roomNumber;
$activeNav = 'rooms';
$bodyClass = 'page-rooms page-room-show';

ob_start();
?>

<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">
            <i class="bi bi-door-closed me-2 text-success"></i>
            <?= e(t('rooms.room_number')) ?> <?= e($roomNumber) ?>
            <?php if (!$isActive): ?>
                <span class="badge text-bg-secondary ms-2"><?= e(t('room_types.inactive')) ?></span>
            <?php endif; ?>
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a></li>
                <li class="breadcrumb-item"><a href="<?= e(url('/rooms')) ?>"><?= e(t('rooms.title')) ?></a></li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($roomNumber) ?></li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('/rooms')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <?php if ($canHk): ?>
            <a href="<?= e(url('/housekeeping/room/' . (int) $room['id'])) ?>" class="btn btn-outline-info btn-sm">
                <i class="bi bi-brush me-1"></i><?= e(t('nav.housekeeping')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canMaintNew): ?>
            <a href="<?= e(url('/maintenance/new?room=' . (int) $room['id'])) ?>" class="btn btn-outline-warning btn-sm">
                <i class="bi bi-tools me-1"></i><?= e(t('maintenance.report')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canEdit): ?>
            <a href="<?= e(url('/rooms/' . (int) $room['id'] . '/edit')) ?>" class="btn btn-primary btn-sm">
                <i class="bi bi-pencil me-1"></i><?= e(t('common.edit')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <!-- Left column: room specs & amenities -->
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="res-status-avatar">
                        <?= e($roomNumber) ?>
                    </div>
                    <div>
                        <div class="fw-semibold fs-6"><?= e((string) ($room['room_type_name'] ?? '')) ?></div>
                        <div class="small text-muted">
                            <span class="font-monospace"><?= e((string) ($room['room_type_code'] ?? '')) ?></span>
                            &middot;
                            <?= e(t('rooms.floor')) ?> <?= e((string) ($room['floor_number'] ?? '')) ?>
                            <?php if (!empty($room['floor_name'])): ?>
                                (<?= e((string) $room['floor_name']) ?>)
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 flex-wrap mb-3">
                    <span class="badge text-bg-<?= e($statusBadge[$status] ?? 'secondary') ?>">
                        <?= e(t('rooms.status.' . $status)) ?>
                    </span>
                    <span class="badge text-bg-<?= e($hkBadge[$hk] ?? 'secondary') ?>">
                        <?= e(t('rooms.hk.' . $hk)) ?>
                    </span>
                </div>

                <dl class="row mb-0 small g-2">
                    <dt class="col-6 text-muted"><?= e(t('room_types.base_price')) ?></dt>
                    <dd class="col-6 text-end fw-semibold mb-1">
                        <?= e((string) setting('currency.symbol', 'ETB')) ?>
                        <?= e(number_format((float) ($room['room_type_price'] ?? 0), 2)) ?>
                    </dd>

                    <?php if ($roomType !== null): ?>
                        <dt class="col-6 text-muted"><?= e(t('room_types.capacity')) ?></dt>
                        <dd class="col-6 text-end mb-1">
                            <?= (int) ($roomType['capacity_adults'] ?? 1) ?> <?= e(t('reservations.adults')) ?>
                            <?php if ((int) ($roomType['capacity_children'] ?? 0) > 0): ?>
                                &middot; <?= (int) $roomType['capacity_children'] ?> <?= e(t('reservations.children')) ?>
                            <?php endif; ?>
                        </dd>
                    <?php endif; ?>

                    <?php if (!empty($room['notes'])): ?>
                        <dt class="col-12 text-muted mt-2"><?= e(t('common.notes')) ?></dt>
                        <dd class="col-12 mb-0"><?= nl2br(e((string) $room['notes'])) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-stars me-1"></i><?= e(t('rooms.amenities')) ?>
                </h2>
            </div>
            <div class="card-body">
                <?php if ($amenities === []): ?>
                    <p class="text-muted small mb-0"><?= e(t('rooms.no_amenities')) ?></p>
                <?php else: ?>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($amenities as $am): ?>
                            <span class="badge rounded-pill text-bg-light border px-3 py-2 fw-normal">
                                <?php if (!empty($am['icon'])): ?>
                                    <i class="bi <?= e((string) $am['icon']) ?> me-1 text-success"></i>
                                <?php endif; ?>
                                <?= e((string) $am['name']) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right column: bookings, housekeeping, maintenance -->
    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-calendar-check me-1"></i><?= e(t('rooms.recent_reservations')) ?>
                </h2>
            </div>
            <div class="card-body p-0">
                <?php if ($reservations === []): ?>
                    <div class="text-center py-4 text-muted small"><?= e(t('rooms.no_reservations')) ?></div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th><?= e(t('reservations.no')) ?></th>
                                    <th><?= e(t('reservations.guest')) ?></th>
                                    <th><?= e(t('reservations.check_in')) ?></th>
                                    <th><?= e(t('reservations.check_out')) ?></th>
                                    <th class="text-center"><?= e(t('common.status')) ?></th>
                                    <th class="text-end"><?= e(t('common.actions')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reservations as $res):
                                    $status = (string) ($res['status'] ?? 'pending');
                                ?>
                                    <tr>
                                        <td class="font-monospace small fw-semibold"><?= e((string) $res['reservation_no']) ?></td>
                                        <td class="small">
                                            <?= e((string) ($res['guest_name'] ?? '—')) ?>
                                            <?php if (!empty($res['guest_phone'])): ?>
                                                <div class="text-muted"><?= e((string) $res['guest_phone']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small"><?= e((string) $res['check_in_date']) ?></td>
                                        <td class="small"><?= e((string) $res['check_out_date']) ?></td>
                                        <td class="text-center">
                                            <?php require BASE_PATH . '/views/reservations/partials/status_badge.php'; ?>
                                        </td>
                                        <td class="text-end">
                                            <a href="<?= e(url('/reservations/' . (int) $res['id'])) ?>"
                                               class="btn btn-sm btn-outline-secondary">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-12 col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-bottom">
                        <h2 class="h6 mb-0 text-uppercase text-muted">
                            <i class="bi bi-brush me-1"></i><?= e(t('rooms.housekeeping_history')) ?>
                        </h2>
                    </div>
                    <div class="card-body p-0">
                        <?php if ($hkTasks === []): ?>
                            <div class="text-center py-4 text-muted small"><?= e(t('common.no_results')) ?></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <tbody>
                                        <?php foreach ($hkTasks as $tRow): ?>
                                            <tr>
                                                <td class="small ps-3">
                                                    <div class="fw-semibold"><?= e(t('housekeeping.task.' . $tRow['task_type'])) ?></div>
                                                    <div class="text-muted">
                                                        <?= e((string) ($tRow['assigned_to_name'] ?? t('housekeeping.unassigned'))) ?>
                                                    </div>
                                                </td>
                                                <td class="small">
                                                    <span class="badge text-bg-light border">
                                                        <?= e(t('housekeeping.status.' . $tRow['status'])) ?>
                                                    </span>
                                                </td>
                                                <td class="small text-muted text-end pe-3">
                                                    <?= e(ago((string) ($tRow['created_at'] ?? ''))) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-12 col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-bottom">
                        <h2 class="h6 mb-0 text-uppercase text-muted">
                            <i class="bi bi-tools me-1"></i><?= e(t('rooms.maintenance_history')) ?>
                        </h2>
                    </div>
                    <div class="card-body p-0">
                        <?php if ($maintenance === []): ?>
                            <div class="text-center py-4 text-muted small"><?= e(t('dashboard.no_maintenance')) ?></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <tbody>
                                        <?php foreach ($maintenance as $mRow):
                                            $mPri = (string) ($mRow['priority'] ?? 'normal');
                                            $mSt  = (string) ($mRow['status'] ?? 'open');
                                        ?>
                                            <tr>
                                                <td class="small ps-3">
                                                    <div class="fw-semibold text-truncate" style="max-width: 190px;">
                                                        <?= e((string) $mRow['description']) ?>
                                                    </div>
                                                    <div class="text-muted">
                                                        <?= e((string) ($mRow['reported_by_name'] ?? '—')) ?>
                                                        &middot;
                                                        <?= e(ago((string) ($mRow['created_at'] ?? ''))) ?>
                                                    </div>
                                                </td>
                                                <td class="text-end pe-3">
                                                    <span class="badge text-bg-<?= e($priorityBadge[$mPri] ?? 'secondary') ?>">
                                                        <?= e(t('maintenance.priority.' . $mPri)) ?>
                                                    </span>
                                                    <span class="badge text-bg-<?= e($maintBadge[$mSt] ?? 'secondary') ?>">
                                                        <?= e(t('maintenance.status.' . $mSt)) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
