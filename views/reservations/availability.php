<?php

declare(strict_types=1);

/**
 * views/reservations/availability.php
 * =========================================================
 * Availability search: dates + guests → list of free rooms.
 *
 * Expected variables:
 *   $checkIn      (string)  Y-m-d or ''
 *   $checkOut     (string)  Y-m-d or ''
 *   $adults       (int)
 *   $children     (int)
 *   $filters      (array)  room_type_id, floor_id
 *   $available    (array<int,array<string,mixed>>)  result rows
 *   $nights       (int)
 *   $searched     (bool)   true when the form has been submitted
 *   $summary      (array)  total / available / blocked / occupancy_pct
 *   $roomTypes    (array)  for the filter dropdown
 *   $floors       (array)  for the filter dropdown
 *   $canCreate    (bool)
 * =========================================================
 */

$pageTitle = t('reservations.find_availability');
$activeNav = 'reservations';
$bodyClass = 'page-availability';

$today = date('Y-m-d');

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('reservations.find_availability')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/reservations')) ?>"><?= e(t('reservations.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('reservations.find_availability')) ?>
                </li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/reservations')) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
    </a>
</div>

<!-- Search card -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('/reservations/availability')) ?>" class="row g-3 align-items-end">

            <div class="col-md-3">
                <label for="f-checkin" class="form-label small text-muted mb-1">
                    <?= e(t('reservations.check_in')) ?>
                </label>
                <input
                    type="date"
                    id="f-checkin"
                    name="check_in"
                    class="form-control"
                    value="<?= e($checkIn ?: date('Y-m-d', strtotime('+1 day'))) ?>"
                    min="<?= e($today) ?>"
                    required>
            </div>

            <div class="col-md-3">
                <label for="f-checkout" class="form-label small text-muted mb-1">
                    <?= e(t('reservations.check_out')) ?>
                </label>
                <input
                    type="date"
                    id="f-checkout"
                    name="check_out"
                    class="form-control"
                    value="<?= e($checkOut ?: date('Y-m-d', strtotime('+2 days'))) ?>"
                    min="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>"
                    required>
            </div>

            <div class="col-md-2">
                <label for="f-adults" class="form-label small text-muted mb-1">
                    <?= e(t('reservations.adults')) ?>
                </label>
                <input
                    type="number"
                    id="f-adults"
                    name="adults"
                    class="form-control"
                    value="<?= (int) ($adults > 0 ? $adults : 1) ?>"
                    min="1"
                    max="20">
            </div>

            <div class="col-md-2">
                <label for="f-children" class="form-label small text-muted mb-1">
                    <?= e(t('reservations.children')) ?>
                </label>
                <input
                    type="number"
                    id="f-children"
                    name="children"
                    class="form-control"
                    value="<?= (int) $children ?>"
                    min="0"
                    max="20">
            </div>

            <div class="col-md-2">
                <button type="submit" class="btn btn-success w-100">
                    <i class="bi bi-search me-1"></i><?= e(t('common.search')) ?>
                </button>
            </div>

            <!-- Secondary filters -->
            <div class="col-md-3">
                <label for="f-type" class="form-label small text-muted mb-1">
                    <?= e(t('rooms.room_type')) ?>
                    <span class="text-muted">(<?= e(t('common.optional')) ?>)</span>
                </label>
                <select name="room_type_id" id="f-type" class="form-select">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach ($roomTypes as $rt): ?>
                        <option value="<?= (int) $rt['id'] ?>"
                            <?= (int) ($filters['room_type_id'] ?? 0) === (int) $rt['id'] ? 'selected' : '' ?>>
                            <?= e((string) $rt['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label for="f-floor" class="form-label small text-muted mb-1">
                    <?= e(t('rooms.floor')) ?>
                    <span class="text-muted">(<?= e(t('common.optional')) ?>)</span>
                </label>
                <select name="floor_id" id="f-floor" class="form-select">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach ($floors as $f): ?>
                        <option value="<?= (int) $f['id'] ?>"
                            <?= (int) ($filters['floor_id'] ?? 0) === (int) $f['id'] ? 'selected' : '' ?>>
                            <?= e((string) $f['floor_number']) ?>
                            <?php if (!empty($f['name'])): ?> — <?= e((string) $f['name']) ?><?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <a href="<?= e(url('/reservations/availability')) ?>" class="btn btn-outline-secondary w-100">
                    <i class="bi bi-x-circle me-1"></i><?= e(t('common.reset')) ?>
                </a>
            </div>

        </form>
    </div>
</div>

<?php if (!$searched): ?>

    <!-- Empty-state: user hasn't searched yet -->
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5">
            <i class="bi bi-calendar-week text-muted" style="font-size:3rem;"></i>
            <h5 class="mt-3 mb-2"><?= e(t('reservations.availability_prompt')) ?></h5>
            <p class="text-muted mb-0"><?= e(t('reservations.availability_prompt_hint')) ?></p>
        </div>
    </div>

<?php else: ?>

    <!-- Summary -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2">
                    <div class="text-muted small"><?= e(t('nav.rooms')) ?> <?= e(t('common.total')) ?></div>
                    <div class="fs-4 fw-semibold"><?= (int) ($summary['total'] ?? 0) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2">
                    <div class="text-muted small"><?= e(t('dashboard.available_rooms')) ?></div>
                    <div class="fs-4 fw-semibold text-success"><?= (int) ($summary['available'] ?? 0) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2">
                    <div class="text-muted small"><?= e(t('reservations.nights')) ?></div>
                    <div class="fs-4 fw-semibold"><?= (int) $nights ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2">
                    <div class="text-muted small"><?= e(t('dashboard.occupancy_rate')) ?></div>
                    <div class="fs-4 fw-semibold"><?= e((string) ($summary['occupancy_pct'] ?? 0)) ?>%</div>
                </div>
            </div>
        </div>
    </div>

    <div class="small text-muted mb-2">
        <?= e(t('reservations.available_summary', [
            'count' => (string) count($available),
            'from'  => (string) $checkIn,
            'to'    => (string) $checkOut,
        ])) ?>
    </div>

    <?php if ($available === []): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5">
                <i class="bi bi-emoji-frown text-muted" style="font-size:3rem;"></i>
                <h5 class="mt-3 mb-2"><?= e(t('reservations.no_rooms_available')) ?></h5>
                <p class="text-muted mb-3"><?= e(t('reservations.try_different_dates')) ?></p>
                <a href="<?= e(url('/reservations/availability')) ?>" class="btn btn-outline-primary">
                    <i class="bi bi-arrow-counterclockwise me-1"></i><?= e(t('common.reset')) ?>
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-2">
            <?php foreach ($available as $r):
                $bookUrl = url('/reservations/new?' . http_build_query([
                    'room_id'    => (int) $r['id'],
                    'check_in'   => $checkIn,
                    'check_out'  => $checkOut,
                    'adults'     => $adults,
                    'children'   => $children,
                ]));
            ?>
                <div class="col-md-6 col-lg-4 col-xl-3">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div class="fs-5 fw-bold"><?= e((string) $r['room_number']) ?></div>
                                <span class="badge text-bg-light border small">
                                    <i class="bi bi-layers me-1"></i><?= e((string) $r['floor_number']) ?>
                                </span>
                            </div>
                            <div class="small text-muted mb-2">
                                <i class="bi bi-grid-3x3-gap me-1"></i><?= e((string) $r['room_type_name']) ?>
                            </div>
                            <div class="small mb-3">
                                <i class="bi bi-people me-1 text-muted"></i>
                                <?= (int) $r['capacity_adults'] ?> <?= e(t('reservations.adults')) ?>
                                <?php if ((int) $r['capacity_children'] > 0): ?>
                                    · <?= (int) $r['capacity_children'] ?> <?= e(t('reservations.children')) ?>
                                <?php endif; ?>
                            </div>

                            <hr class="my-2">

                            <div class="d-flex justify-content-between small">
                                <span class="text-muted"><?= e(t('reservations.rate')) ?> / <?= e(t('reservations.nights')) ?></span>
                                <span>ETB <?= e(number_format((float) $r['base_price'], 2)) ?></span>
                            </div>
                            <div class="d-flex justify-content-between small">
                                <span class="text-muted"><?= e(t('reservations.nights')) ?></span>
                                <span><?= (int) $r['nights'] ?></span>
                            </div>
                            <div class="d-flex justify-content-between fw-semibold">
                                <span><?= e(t('common.total')) ?></span>
                                <span class="text-success">
                                    ETB <?= e(number_format((float) $r['total_price'], 2)) ?>
                                </span>
                            </div>

                            <div class="mt-3">
                                <?php if ($canCreate): ?>
                                    <a href="<?= e($bookUrl) ?>" class="btn btn-success btn-sm w-100">
                                        <i class="bi bi-plus-circle me-1"></i><?= e(t('reservations.book_this')) ?>
                                    </a>
                                <?php else: ?>
                                    <button class="btn btn-outline-secondary btn-sm w-100" disabled>
                                        <?= e(t('auth.unauthorized')) ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
