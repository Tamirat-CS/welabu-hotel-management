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
 *   $canInspect (bool)                 inspection/rejection permission (Phase 22)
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

// Phase 22 — workflow action availability
$activeTaskType   = $activeTask !== null ? (string) $activeTask['task_type']   : '';
$activeTaskStatus = $activeTask !== null ? (string) $activeTask['status']      : '';
$activeTaskId     = $activeTask !== null ? (int)    $activeTask['id']          : 0;
$activeAssignedId = $activeTask !== null ? (int) ($activeTask['assigned_to'] ?? 0) : 0;
$currentUserId    = (int) (\App\Core\Auth::id() ?? 0);
$isMine           = ($activeAssignedId === $currentUserId && $currentUserId > 0);

$canStart    = $canUpdate && $activeTaskType === 'cleaning'   && $activeTaskStatus === 'pending'
               && ($isMine || $canInspect);
$canComplete = $canUpdate && $activeTaskType === 'cleaning'   && $activeTaskStatus === 'in_progress'
               && ($isMine || $canInspect);
$canInspectThis  = $canInspect && $activeTaskType === 'inspection'
               && in_array($activeTaskStatus, ['pending', 'in_progress'], true);
$showWorkflow    = ($canStart || $canComplete || $canInspectThis);
?>

<div class="hk-card <?= $hasOpenMaint ? 'has-maintenance' : '' ?>">

    <div class="hk-card-header">
        <a href="<?= e(url('/housekeeping/room/' . (int) $room['id'])) ?>" class="hk-room-number text-decoration-none text-reset">
            <?= e((string) $room['room_number']) ?>
        </a>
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

        <?php if ($activeTask !== null): ?>
            <div class="small text-muted mt-1">
                <i class="bi bi-clipboard-check me-1"></i>
                <?= e(t('housekeeping.task.' . $activeTaskType)) ?>
                —
                <?= e(t('housekeeping.status.' . $activeTaskStatus)) ?>
            </div>
        <?php endif; ?>

    </div>

    <?php if ($showWorkflow): ?>
        <div class="hk-card-actions">
            <?php if ($canStart): ?>
                <form method="post" action="<?= e(url('/housekeeping/task/' . $activeTaskId . '/start')) ?>" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit"
                            class="btn btn-sm btn-warning"
                            title="<?= e(t('housekeeping.action.start')) ?>">
                        <i class="bi bi-play-fill"></i>
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($canComplete): ?>
                <form method="post" action="<?= e(url('/housekeeping/task/' . $activeTaskId . '/complete')) ?>" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit"
                            class="btn btn-sm btn-success"
                            title="<?= e(t('housekeeping.action.complete')) ?>">
                        <i class="bi bi-check2-circle"></i>
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($canInspectThis): ?>
                <form method="post" action="<?= e(url('/housekeeping/task/' . $activeTaskId . '/inspect')) ?>" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit"
                            class="btn btn-sm btn-success"
                            title="<?= e(t('housekeeping.action.inspect')) ?>">
                        <i class="bi bi-shield-check"></i>
                    </button>
                </form>
                <button type="button"
                        class="btn btn-sm btn-outline-danger"
                        data-bs-toggle="modal"
                        data-bs-target="#rejectModal"
                        data-task-id="<?= $activeTaskId ?>"
                        data-room-number="<?= e((string) $room['room_number']) ?>"
                        title="<?= e(t('housekeeping.action.reject')) ?>">
                    <i class="bi bi-x-lg"></i>
                </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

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

    <?php $showAssignBtn = $canAssign && !empty($staff); ?>
    <?php if ($showAssignBtn || $canReport): ?>
        <div class="hk-card-footer">
            <?php if ($showAssignBtn): ?>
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
