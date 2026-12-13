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
/** @var array<int,array<string,mixed>> $myTasks */
/** @var array<string,mixed> $user */

$rooms   = $summary['rooms'];
$myTasks = $myTasks ?? [];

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
                        <i class="bi bi-brush me-1"></i>
                        <?= e(t('users.role')) ?>: <?= e((string) ($user['role_name'] ?? '')) ?>
                    </p>
                </div>
                <div class="d-flex flex-column align-items-start align-items-md-end gap-2">
                    <?php $devBrandVariant = 'dark'; require BASE_PATH . '/views/partials/developer_brand.php'; ?>
                    <div class="d-flex gap-2 flex-wrap">
                        <a class="btn btn-warning text-dark btn-sm fw-bold" href="<?= e(url('/housekeeping')) ?>">
                            <i class="bi bi-kanban-fill me-1"></i><?= e(t('dashboard.open_board')) ?>
                        </a>
                        <a class="btn btn-light text-dark btn-sm fw-bold" href="<?= e(url('/housekeeping/my')) ?>">
                            <i class="bi bi-person-check-fill text-success me-1"></i><?= e(t('nav.my_tasks')) ?>
                        </a>
                        <?php $roPendingCount = (int) ($summary['remote_orders']['pending'] ?? 0); ?>
                        <a class="btn btn-outline-light btn-sm fw-bold" href="<?= e(url('/remote-orders')) ?>">
                            <i class="bi bi-bag-heart-fill me-1"></i><?= e(t('nav.remote_orders')) ?>
                            <?php if ($roPendingCount > 0): ?>
                                <span class="badge text-bg-danger ms-1"><?= $roPendingCount ?></span>
                            <?php endif; ?>
                        </a>
                        <?php if (\App\Core\Auth::can('maintenance.create')): ?>
                            <a class="btn btn-outline-light btn-sm fw-bold" href="<?= e(url('/maintenance/new')) ?>">
                                <i class="bi bi-tools me-1"></i><?= e(t('dashboard.new_report')) ?>
                            </a>
                        <?php endif; ?>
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
        $kpiLabel = t('rooms.hk.dirty');
        $kpiValue = (string) count($board['dirty'] ?? []);
        $kpiIcon  = 'bi-exclamation-circle';
        $kpiColor = 'text-bg-danger';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/housekeeping');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('rooms.hk.cleaning');
        $kpiValue = (string) count($board['cleaning'] ?? []);
        $kpiIcon  = 'bi-arrow-repeat';
        $kpiColor = 'text-bg-warning';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/housekeeping');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('rooms.hk.clean');
        $kpiValue = (string) count($board['clean'] ?? []);
        $kpiIcon  = 'bi-check-circle';
        $kpiColor = 'text-bg-success';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/housekeeping');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
    <div class="col-6 col-md-3">
        <?php
        $kpiLabel = t('rooms.hk.inspected');
        $kpiValue = (string) count($board['inspected'] ?? []);
        $kpiIcon  = 'bi-shield-check';
        $kpiColor = 'text-bg-info';
        $kpiHint  = t('dashboard.view_all');
        $kpiHref  = url('/housekeeping');
        include __DIR__ . '/partials/kpi_card.php';
        ?>
    </div>
</div>

<?php if ($myTasks !== []): ?>
    <div class="row g-3 mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm border-start border-4 border-success">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3 class="h6 text-uppercase text-muted mb-0">
                            <i class="bi bi-person-check me-1 text-success"></i>
                            <?= e(t('dashboard.my_tasks')) ?>
                        </h3>
                        <a href="<?= e(url('/housekeeping/my')) ?>" class="btn btn-sm btn-outline-success">
                            <?= e(t('dashboard.view_all')) ?> (<?= count($myTasks) ?>)
                        </a>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="text-muted small">
                                <tr>
                                    <th><?= e(t('rooms.room_number')) ?></th>
                                    <th><?= e(t('common.status')) ?></th>
                                    <th><?= e(t('common.created_at')) ?></th>
                                    <th class="text-end"><?= e(t('common.actions')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myTasks as $task): ?>
                                    <tr>
                                        <td>
                                            <a class="fw-semibold text-decoration-none text-dark" href="<?= e(url('/rooms/' . (int) $task['room_id'])) ?>">
                                                <i class="bi bi-door-closed me-1 text-muted"></i>
                                                <?= e((string) $task['room_number']) ?>
                                            </a>
                                        </td>
                                        <td>
                                            <span class="badge text-bg-<?= (string) $task['status'] === 'in_progress' ? 'warning' : 'secondary' ?>">
                                                <?= e((string) $task['status']) ?>
                                            </span>
                                        </td>
                                        <td class="small text-muted">
                                            <?= e((string) $task['created_at']) ?>
                                        </td>
                                        <td class="text-end">
                                            <a class="btn btn-xs btn-success text-white fw-bold" href="<?= e(url('/housekeeping/my')) ?>">
                                                <i class="bi bi-eye me-1"></i><?= e(t('common.view')) ?>
                                            </a>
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
<?php endif; ?>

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
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
                    <span class="h6 text-uppercase text-white fw-bold mb-0"><?= e($meta['label']) ?></span>
                    <span class="badge text-bg-<?= e($meta['color']) ?>"><?= count($roomsInGroup) ?></span>
                </div>
                <div class="card-body">
                    <?php if ($roomsInGroup === []): ?>
                        <p class="text-muted small mb-0"><?= e(t('common.none')) ?></p>
                    <?php else: ?>
                        <div class="d-grid gap-2">
                            <?php foreach ($roomsInGroup as $room): ?>
                                <a href="<?= e(url('/rooms/' . (int) $room['id'])) ?>"
                                   class="btn btn-sm btn-outline-<?= e($meta['color']) ?> wb-hk-room-btn d-flex justify-content-between align-items-center text-start">
                                    <span>
                                        <i class="bi bi-door-closed-fill me-1"></i>
                                        <?= e((string) $room['room_number']) ?>
                                    </span>
                                    <span class="badge text-bg-<?= e($meta['color']) ?>"><?= e(t('rooms.status.' . $room['status'])) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if (!empty($summary['maintenance'])): ?>
    <div class="row g-3 mt-1 mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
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
$remoteOrders = $summary['remote_orders'] ?? [];
include __DIR__ . '/partials/remote_orders_list.php';
?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
