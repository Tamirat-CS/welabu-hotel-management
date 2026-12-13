<?php

declare(strict_types=1);

/**
 * views/dashboard/admin.php
 * =========================================================
 * Admin dashboard: full KPI view, arrivals, departures,
 * pending, top services, room type breakdown, revenue chart.
 *
 * Expected variables (set by /dashboard route):
 *   $summary  (array<string,mixed>)  from DashboardRepository::adminSummary()
 *   $user     (array<string,mixed>)  current user row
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

// Max value in the 7-day chart, for scaling the bars.
$maxRevenue = 0.0;
foreach ($revenue7 as $v) {
    if ($v > $maxRevenue) $maxRevenue = $v;
}
if ($maxRevenue <= 0) $maxRevenue = 1;

ob_start();
?>

<!-- Welcome row -->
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
                    <p class="text-muted mb-2">
                        <i class="bi bi-person-badge me-1"></i>
                        <strong><?= e(t('users.role')) ?>:</strong>
                        <?= e((string) ($user['role_name'] ?? '')) ?>
                    </p>
                    <div class="d-flex gap-2 flex-wrap">
                        <a class="btn btn-sm btn-warning text-dark fw-bold" href="<?= e(url('/services')) ?>">
                            <i class="bi bi-images me-1"></i><?= e(t('nav.services')) ?> &amp; Photos
                        </a>
                        <a class="btn btn-sm btn-light text-dark fw-bold" href="<?= e(url('/users')) ?>">
                            <i class="bi bi-people-fill text-success me-1"></i><?= e(t('nav.users')) ?>
                        </a>
                        <?php $roPendingCount = (int) ($summary['remote_orders']['pending'] ?? 0); ?>
                        <a class="btn btn-sm btn-light text-dark fw-bold" href="<?= e(url('/remote-orders')) ?>">
                            <i class="bi bi-bag-heart-fill text-success me-1"></i><?= e(t('nav.remote_orders')) ?>
                            <?php if ($roPendingCount > 0): ?>
                                <span class="badge text-bg-danger ms-1"><?= $roPendingCount ?></span>
                            <?php endif; ?>
                        </a>
                        <a class="btn btn-sm btn-outline-light fw-bold" href="<?= e(url('/settings')) ?>">
                            <i class="bi bi-gear-fill me-1"></i><?= e(t('nav.settings')) ?>
                        </a>
                        <a class="btn btn-sm btn-outline-light fw-bold" href="<?= e(url('/profile')) ?>">
                            <i class="bi bi-person-gear me-1"></i><?= e(t('nav.profile')) ?>
                        </a>
                    </div>
                </div>
                <div class="d-flex flex-column align-items-start align-items-md-end gap-2">
                    <?php $devBrandVariant = 'dark'; require BASE_PATH . '/views/partials/developer_brand.php'; ?>
                    <div class="text-md-end">
                        <span class="badge text-bg-success mb-1">
                            <i class="bi bi-broadcast me-1"></i><?= e(t('dashboard.live_data')) ?>
                        </span>
                        <div class="text-muted small">
                            <i class="bi bi-clock-history me-1"></i>
                            <?= e(t('dashboard.last_refreshed')) ?>:
                            <?= e(date('Y-m-d H:i')) ?> &middot; <strong><?= e(date('D, d M Y')) ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Primary KPIs -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.total_rooms');
        $kpiValue = (string) $rooms['total'];
        $kpiIcon  = 'bi-door-closed';
        $kpiColor = 'text-bg-success';
        $kpiHint  = $rooms['available'] . ' ' . t('dashboard.available_rooms');
        $kpiHref  = url('/rooms');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.occupied_rooms');
        $kpiValue = (string) $rooms['occupied'];
        $kpiIcon  = 'bi-person-check';
        $kpiColor = 'text-bg-primary';
        $kpiHint  = $occupancy['rate'] . '% ' . t('dashboard.occupancy_rate');
        $kpiHref  = url('/rooms?status=occupied');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('nav.guests');
        $kpiValue = (string) $guests['total'];
        $kpiIcon  = 'bi-people';
        $kpiColor = 'text-bg-info';
        $kpiHint  = '+' . $guests['new_this_month'] . ' ' . t('dashboard.new_this_month');
        $kpiHref  = url('/guests');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('nav.reservations');
        $kpiValue = (string) $reservations['total'];
        $kpiIcon  = 'bi-calendar-check';
        $kpiColor = 'text-bg-warning';
        $kpiHint  = $reservations['pending'] . ' ' . t('reservations.status.pending');
        $kpiHref  = url('/reservations');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
</div>

<!-- Revenue row -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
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
    <div class="col-12 col-md-4">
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
    <div class="col-12 col-md-4">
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

<!-- 7-day revenue chart (shared CSS animated chart) -->
<?php include __DIR__ . '/partials/revenue_chart.php'; ?>

<!-- Incoming Customer Service Orders -->
<?php
$remoteOrders = $summary['remote_orders'] ?? [];
include __DIR__ . '/partials/remote_orders_list.php';

$thankYous = $summary['customer_thank_yous'] ?? [];
include __DIR__ . '/partials/customer_thank_yous_list.php';
?>

<!-- Operational lists -->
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

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <?php
        $pending = $summary['pending'];
        include __DIR__ . '/partials/pending_list.php';
        ?>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
                <h3 class="h6 text-uppercase text-white fw-bold mb-0">
                    <i class="bi bi-grid-1x2-fill text-warning me-2"></i>
                    <?= e(t('nav.room_types')) ?>
                </h3>
                <a href="<?= e(url('/room-types')) ?>" class="btn btn-xs btn-warning text-dark fw-bold">
                    <i class="bi bi-eye me-1"></i><?= e(t('dashboard.view_all')) ?>
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-sm align-middle mb-0">
                        <thead class="table-light">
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
                                    <td class="small"><?= e($rt['name']) ?></td>
                                    <td class="small text-end"><?= (int) $rt['total'] ?></td>
                                    <td class="small text-end"><?= (int) $rt['occupied'] ?></td>
                                    <td class="small text-end"><?= e((string) $rt['rate']) ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Top services + maintenance -->
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
                <h3 class="h6 text-uppercase text-white fw-bold mb-0">
                    <i class="bi bi-star-fill text-warning me-2"></i>
                    <?= e(t('services.title')) ?>
                </h3>
                <a href="<?= e(url('/services')) ?>" class="btn btn-xs btn-warning text-dark fw-bold">
                    <i class="bi bi-images me-1"></i><?= e(t('dashboard.view_all')) ?>
                </a>
            </div>
            <div class="card-body">
                <?php if ($summary['top_services'] === []): ?>
                    <p class="text-muted small mb-0"><?= e(t('common.no_results')) ?></p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($summary['top_services'] as $s):
                            $svcId  = (int) ($s['id'] ?? 0);
                            $hasImg = !empty($s['image_path']) && $svcId > 0;
                            $svcOn  = ((int) ($s['is_active'] ?? 1) === 1);
                        ?>
                            <li class="d-flex justify-content-between align-items-center py-2 border-bottom gap-2">
                                <div class="d-flex align-items-center gap-2 min-width-0">
                                    <?php if ($hasImg): ?>
                                        <img src="<?= e(url('/services/' . $svcId . '/image')) ?>"
                                             alt="<?= e((string) $s['name']) ?>"
                                             class="rounded shadow-sm flex-shrink-0"
                                             style="width:46px;height:34px;object-fit:cover;<?= $svcOn ? '' : 'filter:grayscale(65%);opacity:.7;' ?>">
                                    <?php else: ?>
                                        <span class="badge text-bg-success-subtle text-success-emphasis flex-shrink-0">
                                            <i class="bi bi-stars"></i>
                                        </span>
                                    <?php endif; ?>
                                    <div class="min-width-0">
                                        <div class="small fw-bold text-dark text-truncate">
                                            <?= e((string) $s['name']) ?>
                                            <span class="badge text-bg-<?= $svcOn ? 'success' : 'danger' ?> ms-1" style="font-size:.65rem;">
                                                <?= $svcOn ? 'ON' : 'OFF' ?>
                                            </span>
                                        </div>
                                        <div class="text-muted" style="font-size:.72rem;">
                                            Rate: ETB <?= e(number_format((float) ($s['price'] ?? 0), 2)) ?> &middot; Rev: ETB <?= e(number_format((float) $s['revenue'], 2)) ?>
                                        </div>
                                    </div>
                                </div>
                                <?php if ($svcId > 0): ?>
                                    <form method="post" action="<?= e(url('/services/' . $svcId . '/toggle')) ?>" class="flex-shrink-0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="_return" value="dashboard">
                                        <button type="submit" class="btn btn-xs btn-outline-<?= $svcOn ? 'danger' : 'success' ?> fw-bold"
                                                title="<?= $svcOn ? 'Turn OFF (Unavailable)' : 'Turn ON (Available)' ?>">
                                            <i class="bi bi-toggle-<?= $svcOn ? 'off' : 'on' ?> me-1"></i><?= $svcOn ? 'OFF' : 'ON' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
                <h3 class="h6 text-uppercase text-white fw-bold mb-0">
                    <i class="bi bi-tools text-warning me-2"></i>
                    <?= e(t('maintenance.title')) ?>
                </h3>
                <a href="<?= e(url('/maintenance')) ?>" class="btn btn-xs btn-warning text-dark fw-bold">
                    <?= e(t('dashboard.view_all')) ?>
                </a>
            </div>
            <div class="card-body">
                <?php if ($summary['maintenance'] === []): ?>
                    <p class="text-muted small mb-0"><?= e(t('dashboard.no_maintenance')) ?></p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($summary['maintenance'] as $m): ?>
                            <li class="py-2 border-bottom d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small fw-semibold">
                                        <a href="<?= e(url('/rooms/' . (int) $m['room_id'])) ?>" class="text-dark text-decoration-none">
                                            <?= e(t('rooms.room_number')) ?> <?= e((string) $m['room_number']) ?>
                                        </a>
                                        — <span class="badge text-bg-<?= in_array((string)$m['priority'], ['high', 'urgent'], true) ? 'danger' : 'warning' ?>"><?= e((string) $m['priority']) ?></span>
                                    </div>
                                    <div class="small text-muted"><?= e((string) $m['description']) ?></div>
                                </div>
                                <a href="<?= e(url('/maintenance')) ?>" class="btn btn-xs btn-outline-secondary py-0 px-2 small">
                                    <?= e(t('common.view')) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Footer note -->
<div class="row mt-2">
    <div class="col-12 text-center text-muted small">
        <i class="bi bi-info-circle me-1"></i>
        <?= e(t('app.footer')) ?> &middot; <?= e(date('Y-m-d H:i:s')) ?>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
