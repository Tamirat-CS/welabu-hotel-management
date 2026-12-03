<?php

declare(strict_types=1);

/**
 * views/housekeeping/board.php
 * =========================================================
 * Interactive housekeeping board.
 *
 * Expected variables:
 *   $board       (array)  from HousekeepingService::getBoard()
 *   $stats       (array)  from HousekeepingService::stats()
 *   $staff       (array)  from HousekeepingService::staffOptions()
 *   $activity    (array)  from HousekeepingService::recentActivity()
 *   $canUpdate   (bool)
 *   $canAssign   (bool)
 *   $canReport   (bool)
 *   $canInspect  (bool)
 * =========================================================
 */

$pageTitle = t('housekeeping.board');
$activeNav = 'housekeeping';
$bodyClass = 'page-housekeeping';

// Propagate $canInspect into the partial scope.
if (!isset($canInspect)) { $canInspect = false; }

$columns = [
    'dirty'     => ['label' => t('rooms.hk.dirty'),     'color' => 'danger',  'icon' => 'bi-exclamation-circle'],
    'cleaning'  => ['label' => t('rooms.hk.cleaning'),  'color' => 'warning', 'icon' => 'bi-arrow-repeat'],
    'clean'     => ['label' => t('rooms.hk.clean'),     'color' => 'success', 'icon' => 'bi-check-circle'],
    'inspected' => ['label' => t('rooms.hk.inspected'), 'color' => 'info',    'icon' => 'bi-shield-check'],
];

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('housekeeping.board')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('housekeeping.board')) ?>
                </li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="<?= e(url('/housekeeping/my')) ?>" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-person-check me-1"></i><?= e(t('housekeeping.my_tasks')) ?>
        </a>
        <div class="text-end small text-muted">
            <i class="bi bi-clock-history me-1"></i>
            <?= e(date('Y-m-d H:i')) ?>
        </div>
    </div>
</div>

<!-- Stats row -->
<div class="row g-2 mb-3">
    <?php
    $kpis = [
        ['rooms.hk.dirty',     $stats['dirty'],           'danger'],
        ['rooms.hk.cleaning',  $stats['cleaning'],        'warning'],
        ['rooms.hk.clean',     $stats['clean'],           'success'],
        ['rooms.hk.inspected', $stats['inspected'],       'info'],
        ['housekeeping.title', $stats['open_tasks'],      'primary'],
    ];
    foreach ($kpis as [$labelKey, $value, $color]):
    ?>
        <div class="col-6 col-md-4 col-lg">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="small text-muted"><?= e(t($labelKey)) ?></div>
                        <span class="badge text-bg-<?= e($color) ?>"><?= (int) $value ?></span>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Board -->
<div class="hk-board">

    <?php foreach ($columns as $status => $col):
        $rooms = $board[$status] ?? [];
    ?>
        <div class="hk-column hk-column-<?= e($col['color']) ?>">

            <div class="hk-column-header">
                <div class="hk-column-title">
                    <i class="bi <?= e($col['icon']) ?> me-1"></i>
                    <?= e($col['label']) ?>
                </div>
                <span class="badge text-bg-<?= e($col['color']) ?>"><?= count($rooms) ?></span>
            </div>

            <div class="hk-column-body">
                <?php if ($rooms === []): ?>
                    <div class="hk-empty">
                        <i class="bi bi-check2-circle text-muted"></i>
                        <div class="small text-muted mt-1"><?= e(t('common.none')) ?></div>
                    </div>
                <?php else: ?>
                    <?php foreach ($rooms as $room): ?>
                        <?php require __DIR__ . '/partials/room_card.php'; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

        </div>
    <?php endforeach; ?>

</div>

<!-- Recent activity -->
<div class="card border-0 shadow-sm mt-4">
    <div class="card-body">
        <h3 class="h6 text-uppercase text-muted mb-3">
            <i class="bi bi-clock-history me-1"></i>
            <?= e(t('housekeeping.recent_activity')) ?>
        </h3>

        <?php if ($activity === []): ?>
            <p class="text-muted small mb-0"><?= e(t('common.no_results')) ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="small text-muted">
                        <tr>
                            <th><?= e(t('rooms.room_number')) ?></th>
                            <th><?= e(t('housekeeping.task.cleaning')) ?></th>
                            <th><?= e(t('common.status')) ?></th>
                            <th><?= e(t('housekeeping.assigned')) ?></th>
                            <th class="text-end"><?= e(t('common.time')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activity as $a): ?>
                            <tr>
                                <td class="small fw-semibold"><?= e((string) $a['room_number']) ?></td>
                                <td class="small"><?= e(t('housekeeping.task.' . $a['task_type'])) ?></td>
                                <td class="small">
                                    <span class="badge text-bg-light border">
                                        <?= e(t('housekeeping.status.' . $a['status'])) ?>
                                    </span>
                                </td>
                                <td class="small text-muted">
                                    <?= e((string) ($a['assigned_to_name'] ?? '—')) ?>
                                </td>
                                <td class="small text-muted text-end">
                                    <?= e((string) $a['created_at']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canAssign && $staff !== []): ?>
    <?php require __DIR__ . '/partials/assign_modal.php'; ?>
<?php endif; ?>

<?php if ($canInspect): ?>
    <!-- Reject inspection modal — triggered from any inspection card -->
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
                        <p class="small text-muted mb-2">
                            <?= e(t('housekeeping.reject_room')) ?>:
                            <strong id="rejectRoomNumber">—</strong>
                        </p>
                        <label for="reject-reason" class="form-label">
                            <?= e(t('housekeeping.reject_reason')) ?> <span class="text-danger">*</span>
                        </label>
                        <textarea name="reason" id="reject-reason" class="form-control" rows="3" required minlength="5" maxlength="255"></textarea>
                        <div class="form-text"><?= e(t('housekeeping.reject_reason_help')) ?></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                            <?= e(t('common.cancel')) ?>
                        </button>
                        <button type="submit" class="btn btn-danger">
                            <?= e(t('housekeeping.action.reject')) ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
    document.getElementById('rejectModal').addEventListener('show.bs.modal', function (ev) {
        var btn = ev.relatedTarget;
        if (!btn) return;
        var tid  = btn.getAttribute('data-task-id');
        var room = btn.getAttribute('data-room-number');
        document.getElementById('rejectForm').action = '<?= e(url('/housekeeping/task')) ?>/' + tid + '/reject';
        document.getElementById('rejectRoomNumber').textContent = room;
        document.getElementById('reject-reason').value = '';
    });
    </script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
