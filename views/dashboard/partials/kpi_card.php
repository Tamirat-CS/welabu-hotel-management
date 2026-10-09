<?php

declare(strict_types=1);

/**
 * views/dashboard/partials/kpi_card.php
 * =========================================================
 * Reusable KPI card.
 *
 * Expected variables BEFORE including:
 *   $kpiLabel     (string)  translated label
 *   $kpiValue     (string)  value to display (already formatted)
 *   $kpiIcon      (string)  Bootstrap icon class, e.g. 'bi-door-closed'
 *   $kpiColor     (string)  badge color class, e.g. 'text-bg-success'
 *   $kpiHint      (string)  optional small hint below the value
 *   $kpiHref      (string)  optional link to make the card clickable
 * =========================================================
 */

$kpiLabel = $kpiLabel ?? '';
$kpiValue = $kpiValue ?? '0';
$kpiIcon  = $kpiIcon  ?? 'bi-info-circle';
$kpiColor = $kpiColor ?? 'text-bg-secondary';
$kpiHint  = $kpiHint  ?? '';
$kpiHref  = $kpiHref  ?? '';

$tag      = $kpiHref !== '' ? 'a' : 'div';
$hrefAttr = $kpiHref !== '' ? ' href="' . e($kpiHref) . '"' : '';
?>
<<?= $tag ?> class="kpi-card"<?= $hrefAttr ?>>
    <div class="kpi-body">
        <div class="kpi-label"><?= e($kpiLabel) ?></div>
        <div class="kpi-value"><?= e($kpiValue) ?></div>
        <?php if ($kpiHint !== ''): ?>
            <div class="kpi-hint"><?= e($kpiHint) ?></div>
        <?php endif; ?>
    </div>
    <span class="kpi-badge <?= e($kpiColor) ?>">
        <i class="bi <?= e($kpiIcon) ?>"></i>
    </span>
</<?= $tag ?>>
