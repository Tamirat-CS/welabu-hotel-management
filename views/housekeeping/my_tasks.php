<?php

declare(strict_types=1);

/**
 * views/housekeeping/my_tasks.php
 * =========================================================
 * Tasks assigned to the current user (pending + in_progress).
 *
 * Expected variables:
 *   $tasks       (array<int,array<string,mixed>>)
 *   $canUpdate   (bool)
 *   $canInspect  (bool)
 *   $currentUserId (int)
 * =========================================================
 */

$pageTitle = t('housekeeping.my_tasks');
$activeNav = 'housekeeping';
$bodyClass = 'page-housekeeping page-housekeeping-my';

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('housekeeping.my_tasks')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/housekeeping')) ?>"><?= e(t('housekeeping.board')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('housekeeping.my_tasks')) ?>
                </li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/housekeeping')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-grid-3x3-gap me-1"></i><?= e(t('housekeeping.board')) ?>
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if ($tasks === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-check2-circle text-success" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('housekeeping.no_tasks')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 90px;"><?= e(t('rooms.room_number')) ?></th>
                            <th style="width: 130px;"><?= e(t('housekeeping.task_type')) ?></th>
                            <th class="text-center" style="width: 130px;"><?= e(t('common.status')) ?></th>
                            <th><?= e(t('common.notes')) ?></th>
                            <th class="text-end" style="width: 180px;"><?= e(t('common.time')) ?></th>
                            <th class="text-end" style="width: 260px;"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tasks as $task):
                            $status = (string) $task['status'];
                            $type   = (string) $task['task_type'];
                            $tid    = (int) $task['id'];
                        ?>
                            <tr>
                                <td>
                                    <span class="badge text-bg-dark"><?= e((string) $task['room_number']) ?></span>
                                </td>
                                <td>
                                    <span class="badge text-bg-info">
                                        <?= e(t('housekeeping.task.' . $type)) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-<?= $status === 'in_progress' ? 'warning' : 'secondary' ?>">
                                        <?= e(t('housekeeping.status.' . $status)) ?>
                                    </span>
                                </td>
                                <td class="small text-muted">
                                    <?= e((string) ($task['notes'] ?? '—')) ?>
                                </td>
                                <td class="text-end small text-muted">
                                    <?= e((string) $task['created_at']) ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($type === 'cleaning' && $status === 'pending' && $canUpdate): ?>
                                        <form method="post" action="<?= e(url('/housekeeping/task/' . $tid . '/start')) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-warning">
                                                <i class="bi bi-play-fill me-1"></i><?= e(t('housekeeping.action.start')) ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($type === 'cleaning' && $status === 'in_progress' && $canUpdate): ?>
                                        <form method="post" action="<?= e(url('/housekeeping/task/' . $tid . '/complete')) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-check2-circle me-1"></i><?= e(t('housekeeping.action.complete')) ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($type === 'inspection' && $canInspect): ?>
                                        <form method="post" action="<?= e(url('/housekeeping/task/' . $tid . '/inspect')) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-shield-check me-1"></i><?= e(t('housekeeping.action.inspect')) ?>
                                            </button>
                                        </form>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#rejectModal"
                                                data-task-id="<?= $tid ?>"
                                                data-room-number="<?= e((string) $task['room_number']) ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= e(t('housekeeping.action.reject')) ?>
                                        </button>
                                    <?php endif; ?>

                                    <a href="<?= e(url('/housekeeping/room/' . (int) $task['room_id'])) ?>"
                                       class="btn btn-sm btn-outline-secondary ms-1">
                                        <i class="bi bi-info-circle"></i>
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

<?php if ($canInspect && $tasks !== []): ?>
    <!-- Reject inspection modal -->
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
                            <?= e(t('housekeeping.reject_reason')) ?>
                            <span class="text-danger">*</span>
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
        var tid = btn.getAttribute('data-task-id');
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
