<?php

declare(strict_types=1);

/**
 * views/housekeeping/room_detail.php
 * =========================================================
 * Task history + action panel for one room.
 *
 * Expected variables:
 *   $room       (array<string,mixed>)  room row with relations
 *   $history    (array<int,array<string,mixed>>)  tasks newest-first
 *   $activeTask (array<string,mixed>|null)
 *   $canUpdate  (bool)
 *   $canInspect (bool)
 * =========================================================
 */

$pageTitle = t('housekeeping.room_history') . ' — ' . (string) $room['room_number'];
$activeNav = 'housekeeping';
$bodyClass = 'page-housekeeping page-housekeeping-room';

$hkBadge = [
    'dirty'     => 'danger',
    'cleaning'  => 'warning',
    'clean'     => 'success',
    'inspected' => 'info',
];

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">
            <?= e(t('rooms.room_number')) ?> <?= e((string) $room['room_number']) ?>
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/housekeeping')) ?>"><?= e(t('housekeeping.board')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e((string) $room['room_number']) ?>
                </li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/housekeeping')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i><?= e(t('housekeeping.board')) ?>
    </a>
</div>

<!-- Room summary -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <div class="small text-muted"><?= e(t('rooms.room_type')) ?></div>
                <div class="fw-semibold"><?= e((string) ($room['room_type_name'] ?? '—')) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted"><?= e(t('rooms.floor')) ?></div>
                <div class="fw-semibold"><?= e((string) ($room['floor_number'] ?? '—')) ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted"><?= e(t('rooms.status')) ?></div>
                <div class="fw-semibold">
                    <span class="badge text-bg-secondary"><?= e((string) $room['status']) ?></span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted"><?= e(t('rooms.hk.label')) ?></div>
                <div class="fw-semibold">
                    <span class="badge text-bg-<?= e($hkBadge[(string) $room['housekeeping_status']] ?? 'secondary') ?>">
                        <?= e(t('rooms.hk.' . (string) $room['housekeeping_status'])) ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Active task panel -->
<?php if ($activeTask !== null): ?>
    <?php
    $atType   = (string) $activeTask['task_type'];
    $atStatus = (string) $activeTask['status'];
    $atId     = (int) $activeTask['id'];
    ?>
    <div class="card border-0 shadow-sm mb-3 border-start border-4 border-warning">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <div>
                    <div class="small text-muted"><?= e(t('housekeeping.active_task')) ?></div>
                    <h2 class="h6 mb-1">
                        <span class="badge text-bg-info"><?= e(t('housekeeping.task.' . $atType)) ?></span>
                        <span class="badge text-bg-<?= $atStatus === 'in_progress' ? 'warning' : 'secondary' ?>">
                            <?= e(t('housekeeping.status.' . $atStatus)) ?>
                        </span>
                    </h2>
                    <div class="small text-muted">
                        <?= e(t('housekeeping.assigned_to')) ?>:
                        <strong><?= e((string) ($activeTask['assigned_to_name'] ?? t('common.none'))) ?></strong>
                    </div>
                    <?php if (!empty($activeTask['notes'])): ?>
                        <div class="small mt-1"><?= e((string) $activeTask['notes']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <?php if ($atType === 'cleaning' && $atStatus === 'pending' && $canUpdate): ?>
                        <form method="post" action="<?= e(url('/housekeeping/task/' . $atId . '/start')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-warning">
                                <i class="bi bi-play-fill me-1"></i><?= e(t('housekeeping.action.start')) ?>
                            </button>
                        </form>
                    <?php endif; ?>

                    <?php if ($atType === 'cleaning' && $atStatus === 'in_progress' && $canUpdate): ?>
                        <form method="post" action="<?= e(url('/housekeeping/task/' . $atId . '/complete')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-success">
                                <i class="bi bi-check2-circle me-1"></i><?= e(t('housekeeping.action.complete')) ?>
                            </button>
                        </form>
                    <?php endif; ?>

                    <?php if ($atType === 'inspection' && $canInspect): ?>
                        <form method="post" action="<?= e(url('/housekeeping/task/' . $atId . '/inspect')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-success">
                                <i class="bi bi-shield-check me-1"></i><?= e(t('housekeeping.action.inspect')) ?>
                            </button>
                        </form>
                        <button type="button" class="btn btn-outline-danger"
                                data-bs-toggle="modal" data-bs-target="#rejectModal"
                                data-task-id="<?= $atId ?>"
                                data-room-number="<?= e((string) $room['room_number']) ?>">
                            <i class="bi bi-x-lg me-1"></i><?= e(t('housekeeping.action.reject')) ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-secondary d-flex align-items-center" role="alert">
        <i class="bi bi-info-circle me-2"></i>
        <div><?= e(t('housekeeping.no_active_task')) ?></div>
    </div>
<?php endif; ?>

<!-- Task history -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <h2 class="h6 mb-0">
            <i class="bi bi-clock-history me-2"></i><?= e(t('housekeeping.room_history')) ?>
        </h2>
    </div>
    <div class="card-body p-0">
        <?php if ($history === []): ?>
            <div class="text-center py-4 text-muted small">
                <?= e(t('housekeeping.no_history')) ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 70px;">#</th>
                            <th style="width: 130px;"><?= e(t('housekeeping.task_type')) ?></th>
                            <th class="text-center" style="width: 120px;"><?= e(t('common.status')) ?></th>
                            <th><?= e(t('housekeeping.assigned_to')) ?></th>
                            <th><?= e(t('common.notes')) ?></th>
                            <th class="text-end" style="width: 160px;"><?= e(t('housekeeping.created')) ?></th>
                            <th class="text-end" style="width: 160px;"><?= e(t('housekeeping.completed')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $h):
                            $hStatus = (string) $h['status'];
                            $hType   = (string) $h['task_type'];
                        ?>
                            <tr>
                                <td class="text-muted small"><?= (int) $h['id'] ?></td>
                                <td>
                                    <span class="badge text-bg-info"><?= e(t('housekeeping.task.' . $hType)) ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-<?=
                                        $hStatus === 'done' || $hStatus === 'verified' ? 'success'
                                        : ($hStatus === 'in_progress' ? 'warning' : 'secondary')
                                    ?>">
                                        <?= e(t('housekeeping.status.' . $hStatus)) ?>
                                    </span>
                                </td>
                                <td class="small"><?= e((string) ($h['assigned_to_name'] ?? '—')) ?></td>
                                <td class="small text-muted"><?= e((string) ($h['notes'] ?? '—')) ?></td>
                                <td class="text-end small text-muted"><?= e((string) $h['created_at']) ?></td>
                                <td class="text-end small text-muted"><?= e((string) ($h['completed_at'] ?? '—')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canInspect && $activeTask !== null && (string) $activeTask['task_type'] === 'inspection'): ?>
    <div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="post" id="rejectForm" action="">
                <?= csrf_field() ?>
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title"><?= e(t('housekeeping.action.reject')) ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <label for="reject-reason" class="form-label">
                            <?= e(t('housekeeping.reject_reason')) ?> <span class="text-danger">*</span>
                        </label>
                        <textarea name="reason" id="reject-reason" class="form-control" rows="3" required minlength="5" maxlength="255"></textarea>
                        <div class="form-text"><?= e(t('housekeeping.reject_reason_help')) ?></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= e(t('common.cancel')) ?></button>
                        <button type="submit" class="btn btn-danger"><?= e(t('housekeeping.action.reject')) ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
    document.getElementById('rejectModal').addEventListener('show.bs.modal', function (ev) {
        var btn = ev.relatedTarget;
        if (!btn) return;
        var tid = btn.getAttribute('data-task-id');
        document.getElementById('rejectForm').action = '<?= e(url('/housekeeping/task')) ?>/' + tid + '/reject';
        document.getElementById('reject-reason').value = '';
    });
    </script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
