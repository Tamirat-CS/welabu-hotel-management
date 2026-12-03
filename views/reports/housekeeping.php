<?php

declare(strict_types=1);

/**
 * views/reports/housekeeping.php
 * =========================================================
 * Housekeeping report page.
 *
 * Expected variables:
 *   $report    (array)   from HousekeepingReportService::generate()
 * =========================================================
 */

$from = (string) ($report['from'] ?? date('Y-m-01'));
$to   = (string) ($report['to']   ?? date('Y-m-d'));

$summary        = $report['summary']               ?? [];
$byHousekeeper  = $report['by_housekeeper']        ?? [];
$cleaningByRoom = $report['cleaning_time_by_room'] ?? [];
$agingRooms     = $report['aging_rooms']           ?? [];
$rejections     = $report['rejection_reasons']     ?? [];

$pageTitle = t('reports.housekeeping_title');
$activeNav = 'reports';
$bodyClass = 'page-reports page-reports-housekeeping';

ob_start();
?>

<div class="container-fluid py-3">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h3 mb-0">
            <i class="bi bi-brush me-2"></i><?= e(t('reports.housekeeping_title')) ?>
        </h1>
        <div class="d-flex gap-2">
            <a href="<?= e(url('/reports')) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-graph-up me-1"></i><?= e(t('reports.title')) ?>
            </a>
            <a href="<?= e(url('/dashboard')) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
            </a>
        </div>
    </div>

    <!-- Filter bar -->
    <form method="get" action="<?= e(url('/reports/housekeeping')) ?>" class="card card-body shadow-sm mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-sm-6 col-lg-2">
                <label class="form-label small mb-1"><?= e(t('reports.date_from')) ?></label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>">
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label small mb-1"><?= e(t('reports.date_to')) ?></label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>">
            </div>
            <div class="col-lg-6">
                <label class="form-label small mb-1 d-none d-lg-block">&nbsp;</label>
                <div class="btn-group-wrap w-100" role="group">
                    <a href="?from=<?= e(date('Y-m-d')) ?>&to=<?= e(date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary flex-fill"><?= e(t('reports.preset_today')) ?></a>
                    <a href="?from=<?= e(date('Y-m-d', strtotime('-6 days'))) ?>&to=<?= e(date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary flex-fill"><?= e(t('reports.preset_week')) ?></a>
                    <a href="?from=<?= e(date('Y-m-01')) ?>&to=<?= e(date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary flex-fill"><?= e(t('reports.preset_month')) ?></a>
                    <a href="?from=<?= e(date('Y-01-01')) ?>&to=<?= e(date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary flex-fill"><?= e(t('reports.preset_ytd')) ?></a>
                </div>
            </div>
            <div class="col-lg-2 d-grid">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-search me-1"></i><?= e(t('reports.generate')) ?>
                </button>
            </div>
        </div>
    </form>

    <!-- KPI cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.hk_total_tasks')) ?></div>
                <div class="h4 mb-0"><?= (int) ($summary['total_cleaning_tasks'] ?? 0) ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.hk_completed')) ?></div>
                <div class="h4 mb-0 text-success"><?= (int) ($summary['completed_cleanings'] ?? 0) ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.hk_avg_minutes')) ?></div>
                <div class="h4 mb-0">
                    <?php if (($summary['avg_cleaning_minutes'] ?? null) !== null): ?>
                        <?= e((string) $summary['avg_cleaning_minutes']) ?>
                        <small class="text-muted fs-6"><?= e(t('reports.hk_minutes')) ?></small>
                    <?php else: ?>
                        <span class="text-muted">—</span>
                    <?php endif; ?>
                </div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.hk_pass_rate')) ?></div>
                <div class="h4 mb-0">
                    <?php if (($summary['pass_rate'] ?? null) !== null): ?>
                        <span class="<?= (float) $summary['pass_rate'] >= 80 ? 'text-success' : ((float) $summary['pass_rate'] >= 50 ? 'text-warning' : 'text-danger') ?>">
                            <?= e((string) $summary['pass_rate']) ?>%
                        </span>
                    <?php else: ?>
                        <span class="text-muted">—</span>
                    <?php endif; ?>
                </div>
            </div></div>
        </div>
    </div>

    <!-- By housekeeper -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white">
            <h2 class="h6 mb-0"><i class="bi bi-people me-2"></i><?= e(t('reports.hk_by_housekeeper')) ?></h2>
        </div>
        <div class="card-body p-0">
            <?php if ($byHousekeeper === []): ?>
                <p class="text-muted small mb-0 p-3"><?= e(t('reports.hk_no_housekeepers')) ?></p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= e(t('reports.hk_col_housekeeper')) ?></th>
                                <th class="text-end"><?= e(t('reports.hk_col_cleanings')) ?></th>
                                <th class="text-end"><?= e(t('reports.hk_col_inspections')) ?></th>
                                <th class="text-end"><?= e(t('reports.hk_col_rejections')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byHousekeeper as $row): ?>
                                <tr>
                                    <td><?= e((string) $row['full_name']) ?></td>
                                    <td class="text-end"><?= (int) $row['cleanings_done'] ?></td>
                                    <td class="text-end"><?= (int) $row['inspections_done'] ?></td>
                                    <td class="text-end">
                                        <?php if ((int) $row['rejections_given'] > 0): ?>
                                            <span class="badge text-bg-danger"><?= (int) $row['rejections_given'] ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">0</span>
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

    <!-- Cleaning time by room -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white">
            <h2 class="h6 mb-0"><i class="bi bi-clock-history me-2"></i><?= e(t('reports.hk_cleaning_time')) ?></h2>
        </div>
        <div class="card-body p-0">
            <?php if ($cleaningByRoom === []): ?>
                <p class="text-muted small mb-0 p-3"><?= e(t('reports.hk_no_cleaning_time')) ?></p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= e(t('reports.hk_col_room')) ?></th>
                                <th class="text-end"><?= e(t('reports.hk_col_tasks')) ?></th>
                                <th class="text-end"><?= e(t('reports.hk_col_avg')) ?></th>
                                <th class="text-end"><?= e(t('reports.hk_col_min')) ?></th>
                                <th class="text-end"><?= e(t('reports.hk_col_max')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cleaningByRoom as $row): ?>
                                <tr>
                                    <td><span class="badge text-bg-dark"><?= e((string) $row['room_number']) ?></span></td>
                                    <td class="text-end"><?= (int) $row['task_count'] ?></td>
                                    <td class="text-end fw-semibold"><?= (int) $row['avg_minutes'] ?></td>
                                    <td class="text-end"><?= (int) $row['min_minutes'] ?></td>
                                    <td class="text-end"><?= (int) $row['max_minutes'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Aging dirty rooms -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white">
            <h2 class="h6 mb-0"><i class="bi bi-exclamation-triangle me-2"></i><?= e(t('reports.hk_aging_rooms')) ?></h2>
        </div>
        <div class="card-body p-0">
            <?php if ($agingRooms === []): ?>
                <p class="text-muted small mb-0 p-3"><?= e(t('reports.hk_no_aging')) ?></p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= e(t('reports.hk_col_room')) ?></th>
                                <th><?= e(t('reports.hk_col_hk_status')) ?></th>
                                <th><?= e(t('reports.hk_col_assigned_to')) ?></th>
                                <th class="text-end"><?= e(t('reports.hk_col_age_hours')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($agingRooms as $row):
                                $ageH = $row['age_hours'] !== null ? (int) $row['age_hours'] : null;
                                $badge = 'secondary';
                                if ($ageH !== null) {
                                    if ($ageH >= 24)      { $badge = 'danger'; }
                                    elseif ($ageH >= 12)  { $badge = 'warning'; }
                                    else                  { $badge = 'info'; }
                                }
                            ?>
                                <tr>
                                    <td><span class="badge text-bg-dark"><?= e((string) $row['room_number']) ?></span></td>
                                    <td>
                                        <span class="badge text-bg-<?= $row['housekeeping_status'] === 'dirty' ? 'danger' : 'warning' ?>">
                                            <?= e(t('rooms.hk.' . (string) $row['housekeeping_status'])) ?>
                                        </span>
                                    </td>
                                    <td class="small">
                                        <?= $row['assigned_to_name'] !== null ? e((string) $row['assigned_to_name']) : '<span class="text-muted">—</span>' ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($ageH !== null): ?>
                                            <span class="badge text-bg-<?= $badge ?>"><?= $ageH ?>h</span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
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

    <!-- Top rejection reasons -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white">
            <h2 class="h6 mb-0"><i class="bi bi-x-circle me-2"></i><?= e(t('reports.hk_rejections')) ?></h2>
        </div>
        <div class="card-body p-0">
            <?php if ($rejections === []): ?>
                <p class="text-muted small mb-0 p-3"><?= e(t('reports.hk_no_rejections')) ?></p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= e(t('reports.hk_col_reason')) ?></th>
                                <th class="text-end" style="width: 120px;"><?= e(t('reports.hk_col_count')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rejections as $row): ?>
                                <tr>
                                    <td class="small"><?= e((string) $row['reason']) ?></td>
                                    <td class="text-end">
                                        <span class="badge text-bg-danger"><?= (int) $row['count'] ?></span>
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

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
