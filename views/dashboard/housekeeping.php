<?php

declare(strict_types=1);

/**
 * views/dashboard/housekeeping.php
 * =========================================================
 * Housekeeping dashboard: cleaning board grouped by
 * housekeeping status, plus open maintenance.
 *
 * Expected variables:
 *   $summary   (array)  from adminSummary (subset used)
 *   $board     (array)  from housekeepingBoard()
 *   $user      (array)  current user
 * =========================================================
 */

/** @var array<string,mixed> $summary */
/** @var array<string,array<int,array<string,mixed>>> $board */
/** @var array<string,mixed> $user */

$rooms = $summary['rooms'];

ob_start();
?>

<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h2 class="h4 mb-1">
                    <?= e(t('dashboard.welcome', ['name' => (string) ($user['full_name'] ?? '')])) ?>
                </h2>
                <p class="text-muted mb-0">
                    <i class="bi bi-brush me-1"></i>
                    <?= e(t('users.role')) ?>: <?= e((string) ($user['role_name'] ?? '')) ?>
                </p>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('rooms.hk.dirty');
        $kpiValue = (string) count($board['dirty'] ?? []);
        $kpiIcon  = 'bi-exclamation-circle';
        $kpiColor = 'text-bg-danger';
        $kpiHint  = '';
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('rooms.hk.cleaning');
        $kpiValue = (string) count($board['cleaning'] ?? []);
        $kpiIcon  = 'bi-arrow-repeat';
        $kpiColor = 'text-bg-warning';
        $kpiHint  = '';
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('rooms.hk.clean');
        $kpiValue = (string) count($board['clean'] ?? []);
        $kpiIcon  = 'bi-check-circle';
        $kpiColor = 'text-bg-success';
        $kpiHint  = '';
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('rooms.hk.inspected');
        $kpiValue = (string) count($board['inspected'] ?? []);
        $kpiIcon  = 'bi-shield-check';
        $kpiColor = 'text-bg-info';
        $kpiHint  = '';
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
</div>

<div class="row g-3">
    <?php
    $hkStatuses = [
        'dirty'     => ['label' => t('rooms.hk.dirty'),     'color' => 'danger'],
        'cleaning'  => ['label' => t('rooms.hk.cleaning'),  'color' => 'warning'],
        'clean'     => ['label' => t('rooms.hk.clean'),     'color' => 'success'],
        'inspected' => ['label' => t('rooms.hk.inspected'), 'color' => 'info'],
    ];
    foreach ($hkStatuses as $key => $meta):
        $roomsInGroup = $board[$key] ?? [];
        ?>
        <div class="col-lg-3 col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h3 class="h6 text-uppercase text-muted mb-3">
                        <span class="badge text-bg-<?= e($meta['color']) ?> me-1"><?= count($roomsInGroup) ?></span>
                        <?= e($meta['label']) ?>
                    </h3>
                    <?php if ($roomsInGroup === []): ?>
                        <p class="text-muted small mb-0"><?= e(t('common.none')) ?></p>
                    <?php else: ?>
                        <ul class="list-unstyled mb-0">
                            <?php foreach ($roomsInGroup as $room): ?>
                                <li class="d-flex justify-content-between align-items-center py-1 border-bottom small">
                                    <span>
                                        <i class="bi bi-door-closed me-1 text-muted"></i>
                                        <?= e((string) $room['room_number']) ?>
                                    </span>
                                    <span class="text-muted"><?= e(t('rooms.status.' . $room['status'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if (!empty($summary['maintenance'])): ?>
    <div class="row g-3 mt-1">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h3 class="h6 text-uppercase text-muted mb-3">
                        <i class="bi bi-tools me-1"></i>
                        <?= e(t('maintenance.title')) ?>
                    </h3>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($summary['maintenance'] as $m): ?>
                            <li class="py-2 border-bottom small">
                                <strong><?= e(t('rooms.room_number')) ?> <?= e((string) $m['room_number']) ?></strong>
                                <span class="badge text-bg-warning"><?= e((string) $m['priority']) ?></span>
                                — <?= e((string) $m['description']) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
