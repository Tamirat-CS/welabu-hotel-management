<?php

declare(strict_types=1);

/**
 * views/dashboard/manager.php
 * =========================================================
 * Manager dashboard: operational overview, room type
 * breakdown, revenue, arrivals/departures.
 * =========================================================
 */

/** @var array<string,mixed> $summary */
/** @var array<string,mixed> $user */

$rooms        = $summary['rooms'];
$roomTypes    = $summary['room_types'];
$guests       = $summary['guests'];
$reservations = $summary['reservations'];
$occupancy    = $summary['occupancy'];
$revenue7     = $summary['revenue_7days'];

$maxRevenue = 0.0;
foreach ($revenue7 as $v) { if ($v > $maxRevenue) $maxRevenue = $v; }
if ($maxRevenue <= 0) $maxRevenue = 1;

ob_start();
?>

<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm dashboard-hero">
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <div class="hero-hotel-tag">
                        <i class="bi bi-geo-alt-fill"></i>
                        <?= e((string) setting('hotel.name', config('app.name', 'Welabu Motel'))) ?> &middot; <?= e((string) setting('hotel.city', 'Tulu Bolo')) ?>
                    </div>
                    <h2 class="h4 mb-1">
                        <?= e(t('dashboard.welcome', ['name' => (string) ($user['full_name'] ?? '')])) ?>
                    </h2>
                    <p class="text-muted mb-0">
                        <i class="bi bi-briefcase me-1"></i>
                        <?= e(t('users.role')) ?>: <?= e((string) ($user['role_name'] ?? '')) ?>
                    </p>
                </div>
                <div class="d-flex flex-column align-items-start align-items-md-end gap-2">
                    <?php $devBrandVariant = 'dark'; require BASE_PATH . '/views/partials/developer_brand.php'; ?>
                    <div class="d-flex gap-2 flex-wrap">
                        <?php $roPendingCount = (int) ($summary['remote_orders']['pending'] ?? 0); ?>
                        <a class="btn btn-warning text-dark btn-sm fw-bold" href="<?= e(url('/remote-orders')) ?>">
                            <i class="bi bi-bag-heart-fill me-1"></i><?= e(t('nav.remote_orders')) ?>
                            <?php if ($roPendingCount > 0): ?>
                                <span class="badge text-bg-danger ms-1"><?= $roPendingCount ?></span>
                            <?php endif; ?>
                        </a>
                        <a class="btn btn-light text-dark btn-sm fw-bold" href="<?= e(url('/reports')) ?>">
                            <i class="bi bi-graph-up-arrow text-primary me-1"></i><?= e(t('nav.reports')) ?>
                        </a>
                        <a class="btn btn-outline-light btn-sm fw-bold" href="<?= e(url('/rooms')) ?>">
                            <i class="bi bi-door-closed-fill me-1"></i><?= e(t('nav.rooms')) ?>
                        </a>
                        <a class="btn btn-outline-light btn-sm fw-bold" href="<?= e(url('/profile')) ?>">
                            <i class="bi bi-person-gear me-1"></i><?= e(t('nav.profile')) ?>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.occupancy_rate');
        $kpiValue = $occupancy['rate'] . '%';
        $kpiIcon  = 'bi-speedometer2';
        $kpiColor = 'text-bg-success';
        $kpiHint  = $occupancy['occupied'] . ' / ' . $occupancy['total'] . ' rooms';
        $kpiHref  = url('/rooms');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.revenue_month');
        $kpiValue = 'ETB ' . number_format((float) $summary['revenue_month'], 2);
        $kpiIcon  = 'bi-cash-coin';
        $kpiColor = 'text-bg-primary';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/reports');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $roStats = $summary['remote_orders'] ?? ['pending' => 0, 'total' => 0];
        $kpiLabel = t('nav.remote_orders');
        $kpiValue = (string) ($roStats['total'] ?? 0);
        $kpiIcon  = 'bi-bag-heart-fill';
        $kpiColor = 'text-bg-warning';
        $kpiHint  = (int) ($roStats['pending'] ?? 0) . ' pending verification';
        $kpiHref  = url('/remote-orders');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('nav.reservations');
        $kpiValue = (string) $reservations['total'];
        $kpiIcon  = 'bi-calendar-check';
        $kpiColor = 'text-bg-info';
        $kpiHint  = $guests['total'] . ' guests total';
        $kpiHref  = url('/reservations');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
</div>

<?php
$remoteOrders = $summary['remote_orders'] ?? [];
include __DIR__ . '/partials/remote_orders_list.php';

$thankYous = $summary['customer_thank_yous'] ?? [];
include __DIR__ . '/partials/customer_thank_yous_list.php';
?>

<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h3 class="h6 text-uppercase text-muted mb-3">
                    <i class="bi bi-bar-chart-line me-1"></i>
                    <?= e(t('dashboard.revenue_7days')) ?>
                </h3>
                <div class="revenue-bars">
                    <?php foreach ($revenue7 as $day => $amount):
                        $pct = $amount > 0 ? ($amount / $maxRevenue) * 100 : 0;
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

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <?php
        $arrivals = $summary['arrivals'];
        include __DIR__ . '/partials/arrivals_list.php';
        ?>
    </div>
    <div class="col-lg-6">
        <?php
        $departures = $summary['departures'];
        include __DIR__ . '/partials/departures_list.php';
        ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
                <h3 class="h6 text-uppercase text-white fw-bold mb-0">
                    <i class="bi bi-grid-1x2-fill text-warning me-2"></i><?= e(t('nav.room_types')) ?>
                </h3>
                <a href="<?= e(url('/room-types')) ?>" class="btn btn-xs btn-warning text-dark fw-bold">
                    <i class="bi bi-eye me-1"></i><?= e(t('dashboard.view_all')) ?>
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th><?= e(t('room_types.name')) ?></th>
                                <th class="text-end"><?= e(t('common.total')) ?></th>
                                <th class="text-end"><?= e(t('dashboard.occupied_rooms')) ?></th>
                                <th class="text-end">%</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($roomTypes as $rt): ?>
                                <tr>
                                    <td class="small fw-bold text-dark"><?= e($rt['name']) ?></td>
                                    <td class="small text-end fw-semibold"><?= (int) $rt['total'] ?></td>
                                    <td class="small text-end fw-semibold"><?= (int) $rt['occupied'] ?></td>
                                    <td class="small text-end">
                                        <span class="badge text-bg-<?= ((float) $rt['rate']) >= 70 ? 'success' : 'info' ?>">
                                            <?= e((string) $rt['rate']) ?>%
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
