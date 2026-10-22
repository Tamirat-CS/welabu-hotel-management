<?php

declare(strict_types=1);

/**
 * views/dashboard/accountant.php
 * =========================================================
 * Accountant dashboard: revenue, outstanding, payments.
 * =========================================================
 */

/** @var array<string,mixed> $summary */
/** @var array<string,mixed> $user */

$revenue7 = $summary['revenue_7days'];

$maxRevenue = 0.0;
foreach ($revenue7 as $v) { if ($v > $maxRevenue) $maxRevenue = $v; }
if ($maxRevenue <= 0) $maxRevenue = 1;

ob_start();
?>

<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <h2 class="h4 mb-1">
                        <?= e(t('dashboard.welcome', ['name' => (string) ($user['full_name'] ?? '')])) ?>
                    </h2>
                    <p class="text-muted mb-0">
                        <i class="bi bi-calculator me-1"></i>
                        <?= e(t('users.role')) ?>: <?= e((string) ($user['role_name'] ?? '')) ?>
                    </p>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a class="btn btn-outline-primary" href="<?= e(url('/invoices')) ?>">
                        <i class="bi bi-receipt me-1"></i><?= e(t('dashboard.all_invoices')) ?>
                    </a>
                    <a class="btn btn-primary" href="<?= e(url('/reports')) ?>">
                        <i class="bi bi-graph-up me-1"></i><?= e(t('nav.reports')) ?>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.revenue_today');
        $kpiValue = 'ETB ' . number_format((float) $summary['revenue_today'], 2);
        $kpiIcon  = 'bi-cash-coin';
        $kpiColor = 'text-bg-success';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/reports');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.revenue_month');
        $kpiValue = 'ETB ' . number_format((float) $summary['revenue_month'], 2);
        $kpiIcon  = 'bi-graph-up-arrow';
        $kpiColor = 'text-bg-primary';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/reports');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('reports.revenue');
        $kpiValue = 'ETB ' . number_format((float) $summary['revenue_year'], 2);
        $kpiIcon  = 'bi-calendar3';
        $kpiColor = 'text-bg-info';
        $kpiHint  = 'this year';
        $kpiHref  = url('/reports');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.outstanding');
        $kpiValue = 'ETB ' . number_format((float) $summary['outstanding'], 2);
        $kpiIcon  = 'bi-exclamation-diamond';
        $kpiColor = 'text-bg-danger';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/invoices');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h3 class="h6 text-uppercase text-muted mb-3">
                    <i class="bi bi-bar-chart-line me-1"></i>
                    Revenue — Last 7 days
                </h3>
                <div class="revenue-bars">
                    <?php foreach ($revenue7 as $day => $amount):
                        $pct = ($amount / $maxRevenue) * 100;
                        $pct = max(4, min(100, $pct));
                        ?>
                        <div class="revenue-bar-wrap" title="<?= e($day) ?> — ETB <?= e(number_format($amount, 2)) ?>">
                            <div class="revenue-bar-value small text-muted">
                                <?= $amount > 0 ? e(number_format($amount, 0)) : '' ?>
                            </div>
                            <div class="revenue-bar-track">
                                <div class="revenue-bar-fill" style="height: <?= (float) $pct ?>%;"></div>
                            </div>
                            <div class="revenue-bar-label small text-muted">
                                <?= e(date('D', strtotime($day))) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
