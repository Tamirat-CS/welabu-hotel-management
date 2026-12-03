<?php
declare(strict_types=1);

/** @var array<string,mixed> $report */
/** @var bool $canViewFinancial */

$from = (string) ($report['from'] ?? date('Y-m-01'));
$to   = (string) ($report['to']   ?? date('Y-m-d'));

$operational = $report['operational'] ?? [];
$financial   = $report['financial']   ?? null;
$includeFin  = !empty($report['include_financial']) && $financial !== null;

$reservations = $operational['reservations'] ?? ['total' => 0, 'by_status' => []];
$guests       = $operational['guests']       ?? ['total' => 0, 'new' => 0];
$occupancy    = $operational['occupancy']    ?? [];
$transfers    = $operational['transfers']    ?? ['count' => 0, 'delta_sum' => 0.0, 'rows' => []];

// Average occupancy across days
$avgOccupancy = 0.0;
if ($occupancy !== []) {
    $sum = 0.0;
    foreach ($occupancy as $o) { $sum += (float) $o['rate']; }
    $avgOccupancy = round($sum / count($occupancy), 1);
}

$pageTitle = t('reports.title');
$activeNav = 'reports';
$bodyClass = 'page-reports page-reports-index';

ob_start();
?>

<div class="container-fluid py-3">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h3 mb-0"><i class="bi bi-graph-up me-2"></i><?= e(t('reports.title')) ?></h1>
        <a href="<?= e(url('/dashboard')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
    </div>

    <!-- Filter bar -->
    <form method="get" action="<?= e(url('/reports')) ?>" class="card card-body shadow-sm mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-sm-6 col-lg-2">
                <label class="form-label small mb-1"><?= e(t('reports.date_from')) ?></label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>">
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label small mb-1"><?= e(t('reports.date_to')) ?></label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>">
            </div>
            <div class="col-lg-5">
                <label class="form-label small mb-1 d-none d-lg-block">&nbsp;</label>
                <div class="btn-group-wrap w-100" role="group">
                    <a href="?from=<?= e(date('Y-m-d')) ?>&to=<?= e(date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary flex-fill"><?= e(t('reports.preset_today')) ?></a>
                    <a href="?from=<?= e(date('Y-m-d', strtotime('-6 days'))) ?>&to=<?= e(date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary flex-fill"><?= e(t('reports.preset_week')) ?></a>
                    <a href="?from=<?= e(date('Y-m-01')) ?>&to=<?= e(date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary flex-fill"><?= e(t('reports.preset_month')) ?></a>
                    <a href="?from=<?= e(date('Y-01-01')) ?>&to=<?= e(date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary flex-fill"><?= e(t('reports.preset_ytd')) ?></a>
                </div>
            </div>
            <div class="col-lg-3 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-fill">
                    <i class="bi bi-search me-1"></i><?= e(t('reports.generate')) ?>
                </button>
                <a href="<?= e(url('/reports/housekeeping')) ?>" class="btn btn-outline-secondary btn-sm flex-fill">
                    <i class="bi bi-brush me-1"></i><?= e(t('reports.housekeeping_link')) ?>
                </a>
            </div>
        </div>
    </form>

    <?php if ($includeFin): ?>
    <!-- Financial summary -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.gross_revenue')) ?></div>
                <div class="h4 mb-0">ETB <?= e(number_format((float) $financial['summary']['gross_revenue'], 2)) ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.refunds')) ?></div>
                <div class="h4 mb-0 text-danger">-ETB <?= e(number_format((float) $financial['summary']['refunds'], 2)) ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.net_revenue')) ?></div>
                <div class="h4 mb-0 text-success">ETB <?= e(number_format((float) $financial['summary']['net_revenue'], 2)) ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.outstanding_total')) ?></div>
                <div class="h4 mb-0 text-warning">ETB <?= e(number_format((float) $financial['outstanding'], 2)) ?></div>
            </div></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Operational summary -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.total_reservations')) ?></div>
                <div class="h4 mb-0"><?= (int) $reservations['total'] ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.avg_occupancy')) ?></div>
                <div class="h4 mb-0"><?= e((string) $avgOccupancy) ?>%</div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.new_guests')) ?></div>
                <div class="h4 mb-0"><?= (int) $guests['new'] ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small"><?= e(t('reports.transfers_count')) ?></div>
                <div class="h4 mb-0"><?= (int) $transfers['count'] ?></div>
            </div></div>
        </div>
    </div>

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-3" role="tablist">
        <?php if ($includeFin): ?>
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-revenue" type="button"><?= e(t('reports.tab_revenue')) ?></button></li>
        <?php endif; ?>
        <li class="nav-item"><button class="nav-link <?= $includeFin ? '' : 'active' ?>" data-bs-toggle="tab" data-bs-target="#tab-occupancy" type="button"><?= e(t('reports.tab_occupancy')) ?></button></li>
        <?php if ($includeFin): ?>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-payments" type="button"><?= e(t('reports.tab_payments')) ?></button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-room_types" type="button"><?= e(t('reports.tab_room_types')) ?></button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-services" type="button"><?= e(t('reports.tab_services')) ?></button></li>
        <?php endif; ?>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-transfers" type="button"><?= e(t('reports.tab_transfers')) ?></button></li>
    </ul>

    <div class="tab-content">

        <?php if ($includeFin): ?>
        <div class="tab-pane fade show active" id="tab-revenue">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <?php if ($financial['daily'] === []): ?>
                        <p class="text-muted small mb-0"><?= e(t('reports.no_data')) ?></p>
                    <?php else: ?>
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('reports.col_day')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_gross')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_refunds')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_net')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($financial['daily'] as $day => $amt): ?>
                                    <tr>
                                        <td class="small"><?= e($day) ?></td>
                                        <td class="text-end small"><?= e(number_format((float) $amt['gross'], 2)) ?></td>
                                        <td class="text-end small text-danger"><?= $amt['refunds'] > 0 ? '-' . e(number_format((float) $amt['refunds'], 2)) : '0.00' ?></td>
                                        <td class="text-end small fw-semibold"><?= e(number_format((float) $amt['net'], 2)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="tab-pane fade <?= $includeFin ? '' : 'show active' ?>" id="tab-occupancy">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <?php if ($occupancy === []): ?>
                        <p class="text-muted small mb-0"><?= e(t('reports.no_data')) ?></p>
                    <?php else: ?>
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('reports.col_day')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_occupied')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_total_rooms')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_rate')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($occupancy as $day => $o): ?>
                                    <tr>
                                        <td class="small"><?= e($day) ?></td>
                                        <td class="text-end small"><?= (int) $o['occupied'] ?></td>
                                        <td class="text-end small"><?= (int) $o['total'] ?></td>
                                        <td class="text-end small fw-semibold"><?= e((string) $o['rate']) ?>%</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($includeFin): ?>
        <div class="tab-pane fade" id="tab-payments">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <?php if ($financial['by_method'] === []): ?>
                        <p class="text-muted small mb-0"><?= e(t('reports.no_data')) ?></p>
                    <?php else: ?>
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('reports.col_method')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_count')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_total')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($financial['by_method'] as $m): ?>
                                    <tr>
                                        <td><?= e($m['name']) ?></td>
                                        <td class="text-end"><?= (int) $m['count'] ?></td>
                                        <td class="text-end">ETB <?= e(number_format((float) $m['total'], 2)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-room_types">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <?php if ($financial['by_room_type'] === []): ?>
                        <p class="text-muted small mb-0"><?= e(t('reports.no_data')) ?></p>
                    <?php else: ?>
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('room_types.name')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_reservations')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_total')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($financial['by_room_type'] as $rt): ?>
                                    <tr>
                                        <td><?= e($rt['name']) ?></td>
                                        <td class="text-end"><?= (int) $rt['reservations'] ?></td>
                                        <td class="text-end">ETB <?= e(number_format((float) $rt['revenue'], 2)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-services">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <?php if ($financial['by_service'] === []): ?>
                        <p class="text-muted small mb-0"><?= e(t('reports.no_data')) ?></p>
                    <?php else: ?>
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('services.name')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_count')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_total')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($financial['by_service'] as $s): ?>
                                    <tr>
                                        <td><?= e($s['name']) ?></td>
                                        <td class="text-end"><?= (int) $s['uses'] ?></td>
                                        <td class="text-end">ETB <?= e(number_format((float) $s['revenue'], 2)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="tab-pane fade" id="tab-transfers">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <?php if ($transfers['rows'] === []): ?>
                        <p class="text-muted small mb-0"><?= e(t('reports.no_data')) ?></p>
                    <?php else: ?>
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('reports.col_day')) ?></th>
                                    <th><?= e(t('invoices.reservation_no')) ?></th>
                                    <th><?= e(t('reports.col_from')) ?></th>
                                    <th><?= e(t('reports.col_to')) ?></th>
                                    <th class="text-end"><?= e(t('reports.col_delta')) ?></th>
                                    <th><?= e(t('reports.col_reason')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($transfers['rows'] as $row): ?>
                                    <tr>
                                        <td class="small"><?= e(date('Y-m-d', strtotime((string) $row['transferred_at']))) ?></td>
                                        <td class="small font-monospace"><?= e((string) $row['reservation_no']) ?></td>
                                        <td class="small font-monospace"><?= e((string) $row['from_room']) ?></td>
                                        <td class="small font-monospace"><?= e((string) $row['to_room']) ?></td>
                                        <td class="text-end small"><?= e(number_format((float) $row['price_delta'], 2)) ?></td>
                                        <td class="small"><?= e((string) $row['reason']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>

</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
