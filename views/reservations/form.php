<?php

declare(strict_types=1);

/**
 * views/reservations/form.php
 * =========================================================
 * Reservation create / edit form.
 *
 * Expected variables:
 *   $mode         (string)  'create' | 'edit'
 *   $reservation  (array|null)
 *   $errors       (array<string,string>)
 *   $guests       (array<int,array<string,mixed>>)
 *   $rooms        (array<int,array<string,mixed>>)
 *   $guestSvc     (\App\Services\GuestService)
 *   $taxPercent   (float)
 *   $servicePct   (float)
 *   $action       (string)
 *   $roomLocked   (bool)  if true, room + dates + guest cannot be changed
 * =========================================================
 */

$mode        = $mode        ?? 'create';
$reservation = $reservation ?? null;
$errors      = $errors      ?? [];
$guests      = $guests      ?? [];
$rooms       = $rooms       ?? [];
$taxPercent  = $taxPercent  ?? 15.0;
$servicePct  = $servicePct  ?? 10.0;
$action      = $action      ?? url('/reservations');
$roomLocked  = $roomLocked  ?? false;

$isEdit = $mode === 'edit';
$pageTitle = $isEdit ? t('reservations.edit') : t('reservations.add');
$activeNav = 'reservations';
$bodyClass = 'page-reservations page-reservation-' . $mode . ($roomLocked ? ' is-locked' : '');

// Defaults for create
$defaultCheckIn  = $reservation['check_in_date']  ?? date('Y-m-d', strtotime('+1 day'));
$defaultCheckOut = $reservation['check_out_date'] ?? date('Y-m-d', strtotime('+2 day'));

$valueGuestId   = (int) old('guest_id',       $reservation['guest_id']      ?? 0);
$valueRoomId    = (int) old('room_id',        $reservation['room_id']       ?? 0);
$valueCheckIn   = (string) old('check_in_date',  $defaultCheckIn);
$valueCheckOut  = (string) old('check_out_date', $defaultCheckOut);
$valueAdults    = (int) old('adults',         $reservation['adults']        ?? 1);
$valueChildren  = (int) old('children',       $reservation['children']      ?? 0);
$valueSource    = (string) old('booking_source', $reservation['booking_source'] ?? 'walk_in');
$valueDiscount  = (string) old('discount_amount', $reservation['discount_amount'] ?? '0');
$valueNotes     = (string) old('notes',          $reservation['notes']        ?? '');

$errorClass = static fn (string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$errorText  = static function (string $f) use ($errors): string {
    return isset($errors[$f])
        ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>'
        : '';
};

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e($pageTitle) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/reservations')) ?>"><?= e(t('reservations.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($pageTitle) ?></li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('/reservations')) ?>" class="btn btn-outline-secondary btn-sm fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <?php if ($isEdit && !empty($reservation['id'])): ?>
            <a href="<?= e(url('/reservations/' . $reservation['id'])) ?>" class="btn btn-outline-primary btn-sm fw-bold">
                <i class="bi bi-eye me-1"></i><?= e(t('common.view')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errors['_global']) ?>
    </div>
<?php endif; ?>

<?php if ($roomLocked): ?>
    <div class="alert alert-warning" role="alert">
        <i class="bi bi-lock-fill me-2"></i><?= e(t('reservations.locked_hint')) ?>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" novalidate id="reservation-form">
    <?= csrf_field() ?>

    <div class="row g-3">

        <!-- ==================== LEFT: Booking ==================== -->
        <div class="col-lg-7">

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-person-badge me-1"></i><?= e(t('reservations.section_guest')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <label for="guest_id" class="form-label">
                        <?= e(t('reservations.guest')) ?>
                        <span class="text-danger">*</span>
                    </label>
                    <select name="guest_id" id="guest_id"
                            class="form-select<?= $errorClass('guest_id') ?>"
                            <?= $roomLocked ? 'disabled' : 'required' ?>>
                        <option value=""><?= e(t('reservations.select_guest')) ?></option>
                        <?php foreach ($guests as $g): ?>
                            <option value="<?= (int) $g['id'] ?>"
                                <?= $valueGuestId === (int) $g['id'] ? 'selected' : '' ?>>
                                <?= e($guestSvc->formatName($g)) ?>
                                (<?= e((string) $g['guest_no']) ?>
                                <?php if (!empty($g['phone'])): ?> · <?= e((string) $g['phone']) ?><?php endif; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($roomLocked): ?>
                        <input type="hidden" name="guest_id" value="<?= (int) $valueGuestId ?>">
                    <?php endif; ?>
                    <?= $errorText('guest_id') ?>

                    <?php if (!$roomLocked): ?>
                        <div class="mt-2">
                            <a href="<?= e(url('/guests/new')) ?>" class="small text-decoration-none">
                                <i class="bi bi-person-plus me-1"></i><?= e(t('guests.save_new')) ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-door-closed me-1"></i><?= e(t('reservations.section_room_dates')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label for="room_id" class="form-label">
                                <?= e(t('reservations.room')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <select name="room_id" id="room_id"
                                    class="form-select<?= $errorClass('room_id') ?>"
                                    <?= $roomLocked ? 'disabled' : 'required' ?>>
                                <option value=""><?= e(t('reservations.select_room')) ?></option>
                                <?php foreach ($rooms as $r):
                                    $sel = $valueRoomId === (int) $r['id'];
                                ?>
                                    <option value="<?= (int) $r['id'] ?>"
                                            data-rate="<?= e((string) $r['room_type_price']) ?>"
                                            data-type="<?= e((string) $r['room_type_name']) ?>"
                                            <?= $sel ? 'selected' : '' ?>>
                                        <?= e((string) $r['room_number']) ?>
                                        — <?= e((string) $r['room_type_name']) ?>
                                        (ETB <?= e(number_format((float) $r['room_type_price'], 2)) ?>)
                                        <?php if ((string) $r['status'] !== 'available'): ?>
                                            · <?= e(t('rooms.status.' . $r['status'])) ?>
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($roomLocked): ?>
                                <input type="hidden" name="room_id" value="<?= (int) $valueRoomId ?>">
                            <?php endif; ?>
                            <?= $errorText('room_id') ?>
                            <div class="form-text">
                                <?= e(t('reservations.room_hint')) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="check_in_date" class="form-label">
                                <?= e(t('reservations.check_in')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                type="date"
                                name="check_in_date"
                                id="check_in_date"
                                class="form-control<?= $errorClass('check_in_date') ?>"
                                value="<?= e($valueCheckIn) ?>"
                                <?= $roomLocked ? 'disabled' : 'required' ?>>
                            <?php if ($roomLocked): ?>
                                <input type="hidden" name="check_in_date" value="<?= e($valueCheckIn) ?>">
                            <?php endif; ?>
                            <?= $errorText('check_in_date') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="check_out_date" class="form-label">
                                <?= e(t('reservations.check_out')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                type="date"
                                name="check_out_date"
                                id="check_out_date"
                                class="form-control<?= $errorClass('check_out_date') ?>"
                                value="<?= e($valueCheckOut) ?>"
                                <?= $roomLocked ? 'disabled' : 'required' ?>>
                            <?php if ($roomLocked): ?>
                                <input type="hidden" name="check_out_date" value="<?= e($valueCheckOut) ?>">
                            <?php endif; ?>
                            <?= $errorText('check_out_date') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="adults" class="form-label">
                                <?= e(t('reservations.adults')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                type="number"
                                name="adults"
                                id="adults"
                                class="form-control<?= $errorClass('adults') ?>"
                                value="<?= (int) $valueAdults ?>"
                                min="1"
                                max="20"
                                required>
                            <?= $errorText('adults') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="children" class="form-label">
                                <?= e(t('reservations.children')) ?>
                            </label>
                            <input
                                type="number"
                                name="children"
                                id="children"
                                class="form-control<?= $errorClass('children') ?>"
                                value="<?= (int) $valueChildren ?>"
                                min="0"
                                max="20">
                            <?= $errorText('children') ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-info-circle me-1"></i><?= e(t('reservations.section_booking_details')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="booking_source" class="form-label">
                                <?= e(t('reservations.source')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <select name="booking_source" id="booking_source"
                                    class="form-select<?= $errorClass('booking_source') ?>" required>
                                <?php foreach (App\Repositories\ReservationRepository::SOURCES as $s): ?>
                                    <option value="<?= e($s) ?>" <?= $valueSource === $s ? 'selected' : '' ?>>
                                        <?= e(t('reservations.source.' . $s)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= $errorText('booking_source') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="discount_amount" class="form-label">
                                <?= e(t('common.discount')) ?> (ETB)
                            </label>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                name="discount_amount"
                                id="discount_amount"
                                class="form-control<?= $errorClass('discount_amount') ?>"
                                value="<?= e($valueDiscount) ?>">
                            <?= $errorText('discount_amount') ?>
                            <div class="form-text">
                                <?= e(t('reservations.discount_hint')) ?>
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="notes" class="form-label">
                                <?= e(t('common.notes')) ?>
                                <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <textarea
                                name="notes"
                                id="notes"
                                class="form-control<?= $errorClass('notes') ?>"
                                rows="2"
                                maxlength="2000"><?= e($valueNotes) ?></textarea>
                            <?= $errorText('notes') ?>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- ==================== RIGHT: Pricing summary ==================== -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm sticky-top" style="top: 80px;">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-calculator me-1"></i><?= e(t('reservations.pricing_summary')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-7 text-muted"><?= e(t('reservations.rate')) ?></dt>
                        <dd class="col-5 text-end" id="pv-rate">ETB 0.00</dd>

                        <dt class="col-7 text-muted"><?= e(t('reservations.nights')) ?></dt>
                        <dd class="col-5 text-end" id="pv-nights">0</dd>

                        <dt class="col-7 text-muted"><?= e(t('common.subtotal')) ?></dt>
                        <dd class="col-5 text-end" id="pv-subtotal">ETB 0.00</dd>

                        <dt class="col-7 text-muted"><?= e(t('common.discount')) ?></dt>
                        <dd class="col-5 text-end" id="pv-discount">–</dd>

                        <dt class="col-7 text-muted">
                            <?= e(t('common.tax')) ?> (<span id="pv-tax-pct"><?= e((string) $taxPercent) ?></span>%)
                        </dt>
                        <dd class="col-5 text-end" id="pv-tax">ETB 0.00</dd>

                        <dt class="col-7 text-muted">
                            <?= e(t('common.service_charge')) ?> (<span id="pv-svc-pct"><?= e((string) $servicePct) ?></span>%)
                        </dt>
                        <dd class="col-5 text-end" id="pv-service">ETB 0.00</dd>

                        <div class="col-12 border-top my-2"></div>

                        <dt class="col-7 fw-semibold"><?= e(t('common.total')) ?></dt>
                        <dd class="col-5 text-end fw-semibold text-success" id="pv-total">ETB 0.00</dd>
                    </dl>

                    <div class="alert alert-info small mt-3 mb-0 py-2">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= e(t('reservations.pricing_hint')) ?>
                    </div>
                </div>

                <div class="card-footer bg-white border-top d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-success flex-fill">
                        <i class="bi bi-check2-circle me-1"></i>
                        <?= e($isEdit ? t('common.save_changes') : t('reservations.save_new')) ?>
                    </button>
                    <a href="<?= e(url('/reservations')) ?>" class="btn btn-outline-secondary">
                        <?= e(t('common.cancel')) ?>
                    </a>
                </div>
            </div>
        </div>

    </div>
</form>

<script>
(function () {
    'use strict';

    var form         = document.getElementById('reservation-form');
    var roomSelect   = document.getElementById('room_id');
    var checkIn      = document.getElementById('check_in_date');
    var checkOut     = document.getElementById('check_out_date');
    var discount     = document.getElementById('discount_amount');

    var taxPct       = <?= (float) $taxPercent ?>;
    var servicePct   = <?= (float) $servicePct ?>;

    function fmt(n) {
        return 'ETB ' + n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function nightsBetween(a, b) {
        if (!a || !b) return 0;
        var da = new Date(a + 'T00:00:00');
        var db = new Date(b + 'T00:00:00');
        var diff = Math.round((db - da) / 86400000);
        return diff > 0 ? diff : 0;
    }

    function calculate() {
        var rate        = 0;
        var nights      = nightsBetween(checkIn && checkIn.value, checkOut && checkOut.value);
        var discountAmt = parseFloat((discount && discount.value) || '0');

        if (!isNaN(discountAmt) && discountAmt < 0) discountAmt = 0;

        if (roomSelect) {
            var opt = roomSelect.options[roomSelect.selectedIndex];
            rate = parseFloat((opt && opt.getAttribute('data-rate')) || '0');
            if (isNaN(rate)) rate = 0;
        }

        var subtotal  = rate * nights;
        if (discountAmt > subtotal) discountAmt = subtotal;

        var taxable   = subtotal - discountAmt;
        var tax       = taxable * (taxPct / 100);
        var service   = taxable * (servicePct / 100);
        var total     = taxable + tax + service;

        document.getElementById('pv-rate').textContent     = fmt(rate);
        document.getElementById('pv-nights').textContent   = nights;
        document.getElementById('pv-subtotal').textContent = fmt(subtotal);
        document.getElementById('pv-discount').textContent = discountAmt > 0 ? '–' + fmt(discountAmt) : '–';
        document.getElementById('pv-tax').textContent      = fmt(tax);
        document.getElementById('pv-service').textContent  = fmt(service);
        document.getElementById('pv-total').textContent    = fmt(total);
    }

    [roomSelect, checkIn, checkOut, discount].forEach(function (el) {
        if (!el) return;
        el.addEventListener('change', calculate);
        el.addEventListener('input', calculate);
    });

    calculate();
})();
</script>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
