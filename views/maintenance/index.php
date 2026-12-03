<?php

declare(strict_types=1);

/**
 * views/maintenance/index.php
 * =========================================================
 * Maintenance reports list.
 *
 * Expected variables:
 *   $reports    (array<int,array<string,mixed>>)
 *   $stats      (array<string,mixed>)
 *   $rooms      (array<int,array<string,mixed>>)
 *   $filters    (array<string,mixed>)
 *   $canCreate  (bool)
 *   $canManage  (bool)
 * =========================================================
 */

$pageTitle = t('maintenance.title');
$activeNav = 'maintenance';
$bodyClass = 'page-maintenance';

$priorityBadge = [
    'low'    => 'secondary',
    'normal' => 'info',
    'high'   => 'warning',
    'urgent' => 'danger',
];

$statusBadge = [
    'open'        => 'danger',
    'in_progress' => 'warning',
    'resolved'    => 'success',
    'cancelled'   => 'secondary',
];

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('maintenance.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('maintenance.title')) ?>
                </li>
            </ol>
        </nav>
    </div>

    <?php if ($canCreate): ?>
        <a href="<?= e(url('/maintenance/new')) ?>" class="btn btn-success">
            <i class="bi bi-plus-circle me-1"></i><?= e(t('maintenance.report')) ?>
        </a>
    <?php endif; ?>
</div>

<!-- KPI cards -->
<div class="row g-2 mb-3">
    <?php
    $kpis = [
        ['maintenance.status.open',        $stats['open'],        'danger'],
        ['maintenance.status.in_progress', $stats['in_progress'], 'warning'],
        ['maintenance.status.resolved',    $stats['resolved'],    'success'],
    ];
    foreach ($kpis as [$labelKey, $value, $color]):
    ?>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small"><?= e(t($labelKey)) ?></div>
                    <div class="fs-3 fw-semibold">
                        <span class="text-<?= e($color) ?>"><?= (int) $value ?></span>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small"><?= e(t('maintenance.avg_resolution')) ?></div>
                <div class="fs-3 fw-semibold">
                    <?= $stats['avg_resolution_hrs'] !== null
                        ? e((string) $stats['avg_resolution_hrs'])
                        : '—' ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('/maintenance')) ?>" class="row g-2 align-items-end">
            <div class="col-md-3 col-lg-2">
                <label for="f-status" class="form-label small text-muted mb-1"><?= e(t('common.status')) ?></label>
                <select name="status" id="f-status" class="form-select form-select-sm">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach (App\Repositories\MaintenanceRepository::STATUSES as $s): ?>
                        <option value="<?= e($s) ?>" <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>>
                            <?= e(t('maintenance.status.' . $s)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-lg-2">
                <label for="f-priority" class="form-label small text-muted mb-1"><?= e(t('maintenance.priority')) ?></label>
                <select name="priority" id="f-priority" class="form-select form-select-sm">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach (App\Repositories\MaintenanceRepository::PRIORITIES as $p): ?>
                        <option value="<?= e($p) ?>" <?= ($filters['priority'] ?? '') === $p ? 'selected' : '' ?>>
                            <?= e(t('maintenance.priority.' . $p)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-lg-3">
                <label for="f-room" class="form-label small text-muted mb-1"><?= e(t('rooms.room_number')) ?></label>
                <select name="room" id="f-room" class="form-select form-select-sm">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach ($rooms as $r): ?>
                        <option value="<?= (int) $r['id'] ?>" <?= (int) ($filters['room_id'] ?? 0) === (int) $r['id'] ? 'selected' : '' ?>>
                            <?= e((string) $r['room_number']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-lg-3">
                <label for="f-q" class="form-label small text-muted mb-1"><?= e(t('common.search')) ?></label>
                <input type="text" name="q" id="f-q" class="form-control form-control-sm"
                       value="<?= e((string) ($filters['q'] ?? '')) ?>">
            </div>
            <div class="col-md-12 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">
                    <i class="bi bi-funnel"></i>
                </button>
                <a href="<?= e(url('/maintenance')) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-circle"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- List -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if ($reports === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-tools text-muted" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('common.no_results')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 80px;"><?= e(t('rooms.room_number')) ?></th>
                            <th><?= e(t('maintenance.description')) ?></th>
                            <th class="text-center" style="width: 100px;"><?= e(t('maintenance.priority')) ?></th>
                            <th class="text-center" style="width: 130px;"><?= e(t('common.status')) ?></th>
                            <th style="width: 180px;"><?= e(t('audit.user')) ?></th>
                            <th class="text-end" style="width: 130px;"><?= e(t('common.time')) ?></th>
                            <?php if ($canManage): ?>
                                <th class="text-end" style="width: 160px;"><?= e(t('common.actions')) ?></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reports as $r):
                            $status   = (string) $r['status'];
                            $priority = (string) $r['priority'];
                            $canAct   = in_array($status, ['open', 'in_progress'], true);
                        ?>
                            <tr>
                                <td>
                                    <span class="badge text-bg-dark"><?= e((string) $r['room_number']) ?></span>
                                </td>
                                <td>
                                    <div class="small"><?= e(mb_strimwidth((string) $r['description'], 0, 90, '...')) ?></div>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-<?= e($priorityBadge[$priority] ?? 'secondary') ?>">
                                        <?= e(t('maintenance.priority.' . $priority)) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-<?= e($statusBadge[$status] ?? 'secondary') ?>">
                                        <?= e(t('maintenance.status.' . $status)) ?>
                                    </span>
                                </td>
                                <td class="small text-muted">
                                    <?= e((string) ($r['reported_by_name'] ?? '—')) ?>
                                    <?php if ($status === 'resolved' && !empty($r['resolved_by_name'])): ?>
                                        <div class="small">
                                            <i class="bi bi-check2-circle text-success"></i>
                                            <?= e((string) $r['resolved_by_name']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end small text-muted">
                                    <?= e(ago((string) $r['created_at'])) ?>
                                </td>
                                <?php if ($canManage): ?>
                                    <td class="text-end">
                                        <?php if ($canAct && $status === 'open'): ?>
                                            <form method="post" action="<?= e(url('/maintenance/' . $r['id'] . '/start')) ?>" class="d-inline">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-sm btn-outline-warning" title="<?= e(t('housekeeping.status.in_progress')) ?>">
                                                    <i class="bi bi-play-fill"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($canAct): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-success"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#resolveModal"
                                                    data-report-id="<?= (int) $r['id'] ?>"
                                                    data-room-number="<?= e((string) $r['room_number']) ?>">
                                                <i class="bi bi-check2"></i>
                                            </button>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#cancelModal"
                                                    data-report-id="<?= (int) $r['id'] ?>"
                                                    data-room-number="<?= e((string) $r['room_number']) ?>">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage && $reports !== []): ?>
    <?php require __DIR__ . '/_resolve_modal.php'; ?>
    <?php require __DIR__ . '/_cancel_modal.php'; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
