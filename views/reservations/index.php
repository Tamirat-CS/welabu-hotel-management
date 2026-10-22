<?php

declare(strict_types=1);

/**
 * views/reservations/index.php
 * =========================================================
 * Reservation list with filters, search, and pagination.
 *
 * Expected variables:
 *   $page        (array)  paginated from ReservationService::listReservations
 *   $filters     (array)  current filters
 *   $guestSvc    (\App\Services\GuestService)  for formatName
 *   $canCreate   (bool)
 *   $canEdit     (bool)
 *   $canCancel   (bool)
 *   $canCheckIn  (bool)
 * =========================================================
 */

$statusFilter = (string) ($filters['status'] ?? '');
$isArrivalsView   = ($statusFilter === 'confirmed');
$isDeparturesView = ($statusFilter === 'checked_in');

$viewHeading = match (true) {
    $isArrivalsView   => t('nav.arrivals'),
    $isDeparturesView => t('nav.departures'),
    default           => t('reservations.title'),
};

$activeNav = match (true) {
    $isArrivalsView   => 'checkin',
    $isDeparturesView => 'checkout',
    default           => 'reservations',
};

$pageTitle = $viewHeading;
$bodyClass = 'page-reservations ' . ($isArrivalsView ? 'page-arrivals' : ($isDeparturesView ? 'page-departures' : ''));

$items     = $page['items']     ?? [];
$total     = $page['total']     ?? 0;
$currentP  = $page['page']      ?? 1;
$lastPage  = $page['last_page'] ?? 1;
$from      = $page['from']      ?? 0;
$to        = $page['to']        ?? 0;

$buildQuery = static function (int $newPage) use ($filters): string {
    $params = array_filter([
        'q'         => $filters['q']         ?? '',
        'status'    => $filters['status']    ?? '',
        'date_from' => $filters['date_from'] ?? '',
        'date_to'   => $filters['date_to']   ?? '',
        'page'      => $newPage > 1 ? $newPage : null,
    ], static fn ($v): bool => $v !== '' && $v !== null);

    return $params === [] ? '' : '?' . http_build_query($params);
};

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">
            <?php if ($isArrivalsView): ?>
                <i class="bi bi-box-arrow-in-right text-success me-2"></i><?= e($viewHeading) ?>
            <?php elseif ($isDeparturesView): ?>
                <i class="bi bi-box-arrow-right text-danger me-2"></i><?= e($viewHeading) ?>
            <?php else: ?>
                <i class="bi bi-calendar-check text-primary me-2"></i><?= e($viewHeading) ?>
            <?php endif; ?>
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <?php if ($isArrivalsView || $isDeparturesView): ?>
                    <li class="breadcrumb-item">
                        <a href="<?= e(url('/reservations')) ?>"><?= e(t('reservations.title')) ?></a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">
                        <?= e($viewHeading) ?>
                    </li>
                <?php else: ?>
                    <li class="breadcrumb-item active" aria-current="page">
                        <?= e(t('reservations.title')) ?>
                    </li>
                <?php endif; ?>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <?php if ($isArrivalsView): ?>
            <a href="<?= e(url('/reservations?status=checked_in')) ?>" class="btn btn-outline-danger">
                <i class="bi bi-box-arrow-right me-1"></i><?= e(t('nav.departures')) ?>
            </a>
        <?php elseif ($isDeparturesView): ?>
            <a href="<?= e(url('/reservations?status=confirmed')) ?>" class="btn btn-outline-success">
                <i class="bi bi-box-arrow-in-right me-1"></i><?= e(t('nav.arrivals')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <a href="<?= e(url('/reservations/availability')) ?>" class="btn btn-outline-secondary">
                <i class="bi bi-search me-1"></i><?= e(t('reservations.find_availability')) ?>
            </a>
            <a href="<?= e(url('/reservations/new')) ?>" class="btn btn-success">
                <i class="bi bi-plus-circle me-1"></i><?= e(t('reservations.add')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('/reservations')) ?>" class="row g-2 align-items-end">

            <div class="col-md-5 col-lg-4">
                <label for="f-q" class="form-label small text-muted mb-1"><?= e(t('common.search')) ?></label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input
                        type="text"
                        name="q"
                        id="f-q"
                        class="form-control"
                        value="<?= e((string) ($filters['q'] ?? '')) ?>"
                        placeholder="<?= e(t('reservations.search_placeholder')) ?>"
                        autofocus>
                </div>
            </div>

            <div class="col-md-3 col-lg-2">
                <label for="f-status" class="form-label small text-muted mb-1"><?= e(t('common.status')) ?></label>
                <select name="status" id="f-status" class="form-select form-select-sm">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach (App\Repositories\ReservationRepository::STATUSES as $s): ?>
                        <option value="<?= e($s) ?>" <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>>
                            <?= e(t('reservations.status.' . $s)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3 col-lg-2">
                <label for="f-from" class="form-label small text-muted mb-1"><?= e(t('reservations.check_in')) ?></label>
                <input type="date" name="date_from" id="f-from" class="form-control form-control-sm"
                       value="<?= e((string) ($filters['date_from'] ?? '')) ?>">
            </div>

            <div class="col-md-3 col-lg-2">
                <label for="f-to" class="form-label small text-muted mb-1"><?= e(t('reservations.check_out')) ?></label>
                <input type="date" name="date_to" id="f-to" class="form-control form-control-sm"
                       value="<?= e((string) ($filters['date_to'] ?? '')) ?>">
            </div>

            <div class="col-md-12 col-lg-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">
                    <i class="bi bi-funnel"></i>
                </button>
                <a href="<?= e(url('/reservations')) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-circle"></i>
                </a>
            </div>

        </form>
    </div>
</div>

<!-- Summary -->
<div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
    <div>
        <?php if ($total > 0): ?>
            <?= e(t('common.showing')) ?>
            <strong><?= (int) $from ?>–<?= (int) $to ?></strong>
            <?= e(t('common.of')) ?>
            <strong><?= (int) $total ?></strong>
            <?= e(t('common.entries')) ?>
        <?php else: ?>
            <?= e(t('common.no_results')) ?>
        <?php endif; ?>
    </div>
    <div>
        <?= e(t('common.page')) ?> <?= (int) $currentP ?> / <?= (int) $lastPage ?>
    </div>
</div>

<!-- Table -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if ($items === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-calendar-x text-muted" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('reservations.no_reservations')) ?></p>
                <?php if ($canCreate): ?>
                    <a href="<?= e(url('/reservations/new')) ?>" class="btn btn-success mt-3">
                        <i class="bi bi-plus-circle me-1"></i><?= e(t('reservations.add')) ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 140px;"><?= e(t('reservations.no')) ?></th>
                            <th><?= e(t('reservations.guest')) ?></th>
                            <th style="width: 130px;"><?= e(t('reservations.room')) ?></th>
                            <th style="width: 200px;"><?= e(t('reservations.check_in')) ?> / <?= e(t('reservations.check_out')) ?></th>
                            <th class="text-center" style="width: 110px;"><?= e(t('common.status')) ?></th>
                            <th class="text-end" style="width: 120px;"><?= e(t('common.total')) ?></th>
                            <th class="text-end" style="width: 200px;"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $r):
                            $status   = (string) $r['status'];
                            $balance  = (float) ($r['balance_amount'] ?? 0);
                            $totalAmt = (float) ($r['total_amount'] ?? 0);
                            $canEditThis    = $canEdit && in_array($status, ['pending', 'confirmed'], true);
                            $canCancelThis  = $canCancel && !in_array($status, ['checked_in', 'checked_out', 'cancelled', 'no_show'], true);
                            $canCheckInThis = $canCheckIn && $status === 'confirmed';
                            $canCheckOutThis = $canCheckOut && $status === 'checked_in';
                        ?>
                            <tr>
                                <td>
                                    <span class="badge text-bg-dark font-monospace">
                                        <?= e((string) $r['reservation_no']) ?>
                                    </span>
                                </td>

                                <td>
                                    <a href="<?= e(url('/reservations/' . $r['id'])) ?>"
                                       class="text-decoration-none fw-semibold">
                                        <?= e($guestSvc->formatName($r)) ?>
                                    </a>
                                    <?php if (!empty($r['guest_phone'])): ?>
                                        <div class="small text-muted">
                                            <i class="bi bi-telephone me-1"></i><?= e((string) $r['guest_phone']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td class="small">
                                    <span class="fw-semibold"><?= e((string) $r['room_number']) ?></span>
                                    <div class="text-muted">
                                        <?= e((string) ($r['room_type_code'] ?? '')) ?>
                                    </div>
                                </td>

                                <td class="small">
                                    <div>
                                        <i class="bi bi-box-arrow-in-right text-success me-1"></i>
                                        <?= e((string) $r['check_in_date']) ?>
                                    </div>
                                    <div>
                                        <i class="bi bi-box-arrow-right text-danger me-1"></i>
                                        <?= e((string) $r['check_out_date']) ?>
                                    </div>
                                    <div class="text-muted small">
                                        <?= (int) $r['nights'] ?> <?= e(t('reservations.nights')) ?>
                                    </div>
                                </td>

                                <td class="text-center">
                                    <?php
                                    $status = $status;
                                    require __DIR__ . '/partials/status_badge.php';
                                    ?>
                                </td>

                                <td class="text-end small">
                                    <div class="fw-semibold">
                                        ETB <?= e(number_format($totalAmt, 2)) ?>
                                    </div>
                                    <?php if ($balance > 0.01): ?>
                                        <div class="text-danger small">
                                            <?= e(t('common.balance')) ?>: <?= e(number_format($balance, 2)) ?>
                                        </div>
                                    <?php elseif ($totalAmt > 0): ?>
                                        <div class="text-success small">
                                            <i class="bi bi-check2-circle"></i> <?= e(t('payments.status.paid')) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td class="text-end">
                                    <a href="<?= e(url('/reservations/' . $r['id'])) ?>"
                                       class="btn btn-sm btn-outline-secondary"
                                       title="<?= e(t('common.view')) ?>">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <?php if ($canEditThis): ?>
                                        <a href="<?= e(url('/reservations/' . $r['id'] . '/edit')) ?>"
                                           class="btn btn-sm btn-outline-primary"
                                           title="<?= e(t('common.edit')) ?>">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($canCancelThis): ?>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#cancelReservationModal"
                                                data-cancel-action="<?= e(url('/reservations/' . $r['id'] . '/cancel')) ?>"
                                                data-cancel-name="<?= e((string) $r['reservation_no']) ?> — <?= e($guestSvc->formatName($r)) ?>">
                                            <i class="bi bi-x-circle"></i>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canCheckInThis): ?>
                                        <form method="post" action="<?= e(url('/reservations/' . $r['id'] . '/checkin')) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-success" title="<?= e(t('checkin.title')) ?>">
                                                <i class="bi bi-box-arrow-in-right"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canCheckOutThis): ?>
                                        <a href="<?= e(url('/reservations/' . $r['id'] . '/checkout')) ?>" class="btn btn-sm btn-danger" title="<?= e(t('checkout.title')) ?>">
                                            <i class="bi bi-box-arrow-right"></i>
                                        </a>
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

<!-- Pagination -->
<?php if ($lastPage > 1): ?>
    <?php
    $pagination = [
        'current'    => $currentP,
        'last'       => $lastPage,
        'baseUrl'    => url('/reservations'),
        'queryBuild' => $buildQuery,
    ];
    require BASE_PATH . '/views/guests/partials/pagination.php';
    ?>
<?php endif; ?>

<?php if ($canCancel && $items !== []): ?>
    <?php require __DIR__ . '/_cancel_modal.php'; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
