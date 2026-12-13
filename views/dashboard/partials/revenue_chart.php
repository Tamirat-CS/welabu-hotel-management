<?php

declare(strict_types=1);

/**
 * views/dashboard/partials/revenue_chart.php
 * =========================================================
 * Shared 7-day revenue CSS bar chart card across Admin,
 * Manager, and Accountant dashboards.
 *
 * Expected variables:
 *   $revenue7    (array<string,float>)
 *   $maxRevenue  (float)
 * =========================================================
 */

$revenue7   = $revenue7 ?? [];
$maxRevenue = (float) ($maxRevenue ?? 1);
if ($maxRevenue <= 0) {
    $maxRevenue = 1;
}
?>
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
                <h3 class="h6 text-uppercase text-white fw-bold mb-0">
                    <i class="bi bi-bar-chart-line-fill text-warning me-2"></i>
                    <?= e(t('dashboard.revenue_7days')) ?>
                </h3>
                <span class="badge text-bg-warning text-dark fw-bold">ETB</span>
            </div>
            <div class="card-body">
                <div class="revenue-bars">
                    <?php foreach ($revenue7 as $day => $amount):
                        $pct = $amount > 0 ? ($amount / $maxRevenue) * 100 : 0;
                        $pct = max(4, min(100, $pct));
                    ?>
                        <div class="revenue-bar-wrap" title="<?= e($day) ?> — ETB <?= e(number_format($amount, 2)) ?>">
                            <div class="revenue-bar-value small fw-bold text-dark">
                                <?= $amount > 0 ? e(number_format($amount, 0)) : '' ?>
                            </div>
                            <div class="revenue-bar-track">
                                <div class="revenue-bar-fill" style="height: <?= (float) $pct ?>%;"></div>
                            </div>
                            <div class="revenue-bar-label small fw-bold text-muted">
                                <?= e(date('D', strtotime($day))) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
