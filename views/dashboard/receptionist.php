<?php

declare(strict_types=1);

/**
 * views/dashboard/receptionist.php
 * =========================================================
 * Receptionist dashboard: today's arrivals, departures,
 * pending reservations, quick booking.
 * =========================================================
 */

/** @var array<string,mixed> $summary */
/** @var array<string,mixed> $user */

$rooms        = $summary['rooms'];
$guests       = $summary['guests'];
$reservations = $summary['reservations'];
$occupancy    = $summary['occupancy'];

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
                        <i class="bi bi-person-badge me-1"></i>
                        <?= e(t('users.role')) ?>: <?= e((string) ($user['role_name'] ?? '')) ?>
                    </p>
                </div>
                <div class="d-flex flex-column align-items-start align-items-md-end gap-2">
                    <?php $devBrandVariant = 'dark'; require BASE_PATH . '/views/partials/developer_brand.php'; ?>
                    <div class="d-flex gap-2 flex-wrap">
                        <?php if (\App\Core\Auth::can('reservations.create')): ?>
                            <a class="btn btn-warning text-dark btn-sm fw-bold" href="<?= e(url('/reservations/new')) ?>">
                                <i class="bi bi-plus-circle-fill me-1"></i><?= e(t('reservations.add')) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (\App\Core\Auth::can('guests.create')): ?>
                            <a class="btn btn-light text-dark btn-sm fw-bold" href="<?= e(url('/guests/new')) ?>">
                                <i class="bi bi-person-plus-fill text-success me-1"></i><?= e(t('guests.add')) ?>
                            </a>
                        <?php endif; ?>
                        <?php $roPendingCount = (int) ($summary['remote_orders']['pending'] ?? 0); ?>
                        <a class="btn btn-outline-light btn-sm fw-bold" href="<?= e(url('/remote-orders')) ?>">
                            <i class="bi bi-bag-heart-fill me-1"></i><?= e(t('nav.remote_orders')) ?>
                            <?php if ($roPendingCount > 0): ?>
                                <span class="badge text-bg-danger ms-1"><?= $roPendingCount ?></span>
                            <?php endif; ?>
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
        $kpiLabel = t('dashboard.today_arrivals');
        $kpiValue = (string) count($summary['arrivals']);
        $kpiIcon  = 'bi-box-arrow-in-right';
        $kpiColor = 'text-bg-success';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/reservations?status=confirmed');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.today_departures');
        $kpiValue = (string) count($summary['departures']);
        $kpiIcon  = 'bi-box-arrow-right';
        $kpiColor = 'text-bg-danger';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/reservations?status=checked_in');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.available_rooms');
        $kpiValue = (string) $rooms['available'];
        $kpiIcon  = 'bi-door-open';
        $kpiColor = 'text-bg-info';
        $kpiHint  = 'of ' . $rooms['total'];
        $kpiHref  = url('/rooms?status=available');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('dashboard.pending_reservations');
        $kpiValue = (string) $reservations['pending'];
        $kpiIcon  = 'bi-hourglass-split';
        $kpiColor = 'text-bg-warning';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/reservations?status=pending');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
</div>

<?php
$remoteOrders = $summary['remote_orders'] ?? [];
include __DIR__ . '/partials/remote_orders_list.php';
?>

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
        <?php
        $pending = $summary['pending'];
        include __DIR__ . '/partials/pending_list.php';
        ?>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
