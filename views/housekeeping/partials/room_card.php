<?php

declare(strict_types=1);

/**
 * views/housekeeping/partials/room_card.php
 * =========================================================
 * Single room card for the housekeeping board.
 *
 * Expected variables:
 *   $room       (array<string,mixed>)  from HousekeepingService::getBoard()
 *   $canUpdate  (bool)                 HK status update permission
 *   $canAssign  (bool)                 assignment permission
 *   $canReport  (bool)                 maintenance report permission
 * =========================================================
 */

$hk = (string) $room['housekeeping_status'];

$statusBadge = [
    'available'      => 'success',
    'reserved'       => 'info',
    'occupied'       => 'primary',
    'maintenance'    => 'warning',
    'out_of_service' => 'danger',
];
$opStatus = (string) $room['status'];
$opColor  = $statusBadge[$opStatus] ?? 'secondary';

$activeTask       = $room['active_task'] ?? null;
$assignedTo       = $activeTask['assigned_to_name'] ?? null;
$hasOpenMaint     = !empty($room['has_open_maintenance']);
?>

<div class="hk-card <?= $hasOpenMaint ? 'has-maintenance' : '' ?>">

    <div class="hk-card-header">
        <div class="hk-room-number"><?= e((string) $room['room_number']) ?></div>
        <div class="hk-room-meta">
            <span class="text-muted small">
                <i class="bi bi-layers me-1"></i><?= e((string) $room['floor_number']) ?>
            </span>
            <span class="text-muted small ms-2">
                <i class="bi bi-grid-3x3-gap me-1"></i><?= e((string) $room['room_type_code']) ?>
            </span>
        </div>
    </div>

    <div class="hk-card-body">

        <div class="d-flex gap-1 flex-wrap mb-2">
            <span class="badge text-bg-<?= e($opColor) ?> small">
                <?= e(t('rooms.status.' . $opStatus)) ?>
            </span>
            <?php if ($hasOpenMaint): ?>
                <span class="badge text-bg-danger small" title="<?= e(t('maintenance.title')) ?>">
                    <i class="bi bi-tools me-1"></i><?= e(t('maintenance.title')) ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if ($assignedTo !== null): ?>
            <div class="hk-assigned">
                <i class="bi bi-person-check me-1"></i>
                <span class="text-truncate"><?= e((string) $assignedTo) ?></span>
            </div>
        <?php endif; ?>

    </div>

    <?php if ($canUpdate): ?>
        <div class="hk-card-actions">
            <?php
            $allStatuses = [
                'dirty'     => ['icon' => 'bi-exclamation-circle', 'color' => 'danger'],
                'cleaning'  => ['icon' => 'bi-arrow-repeat',       'color' => 'warning'],
                'clean'     => ['icon' => 'bi-check-circle',       'color' => 'success'],
                'inspected' => ['icon' => 'bi-shield-check',       'color' => 'info'],
            ];
            foreach ($allStatuses as $s => $meta):
                if ($s === $hk) { continue; } // don't show button for current status
            ?>
                <form method="post" action="<?= e(url('/housekeeping/' . $room['id'] . '/status')) ?>" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="status" value="<?= e($s) ?>">
                    <button type="submit"
                            class="btn btn-sm btn-outline-<?= e($meta['color']) ?>"
                            title="<?= e(t('rooms.hk.' . $s)) ?>">
                        <i class="bi <?= e($meta['icon']) ?>"></i>
                    </button>
                </form>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($canAssign || $canReport): ?>
        <div class="hk-card-footer">
            <?php if ($canAssign): ?>
                <button type="button"
                        class="btn btn-sm btn-link text-decoration-none p-0"
                        data-bs-toggle="modal"
                        data-bs-target="#assignModal"
                        data-room-id="<?= (int) $room['id'] ?>"
                        data-room-number="<?= e((string) $room['room_number']) ?>"
                        data-assigned-to-id="<?= (int) ($activeTask['assigned_to'] ?? 0) ?>">
                    <i class="bi bi-person-plus me-1"></i><?= e(t('housekeeping.assigned')) ?>
                </button>
            <?php endif; ?>
            <?php if ($canReport): ?>
                <a href="<?= e(url('/maintenance/new?room=' . $room['id'])) ?>"
                   class="btn btn-sm btn-link text-decoration-none p-0 text-danger">
                    <i class="bi bi-tools me-1"></i><?= e(t('maintenance.report')) ?>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>
