<?php

declare(strict_types=1);

/**
 * views/reservations/show.php
 * =========================================================
 * Reservation detail page.
 *
 * Expected variables:
 *   $reservation  (array<string,mixed>)
 *   $guestSvc     (\App\Services\GuestService)
 *   $canEdit      (bool)
 *   $canCancel    (bool)
 *   $canCheckIn   (bool)
 *   $canCheckOut  (bool)
 *   $canPay       (bool)
 * =========================================================
 */

$reservation = $reservation ?? [];
$guestSvc    = $guestSvc    ?? new \App\Services\GuestService();

$resId     = (int) ($reservation['id'] ?? 0);
$resNo     = (string) ($reservation['reservation_no'] ?? '');
$guestName = $guestSvc->formatName($reservation);
$status    = (string) ($reservation['status'] ?? 'pending');

$totalAmount = (float) ($reservation['total_amount']   ?? 0);
$paidAmount  = (float) ($reservation['paid_amount']    ?? 0);
$balance     = (float) ($reservation['balance_amount'] ?? 0);
$discount    = (float) ($reservation['discount_amount'] ?? 0);
$subtotal    = (float) ($reservation['subtotal']        ?? 0);
$taxAmount   = (float) ($reservation['tax_amount']      ?? 0);
$svcAmount   = (float) ($reservation['service_amount']  ?? 0);
$nights      = (int)   ($reservation['nights']          ?? 0);
$roomRate    = (float) ($reservation['room_rate']       ?? 0);
$taxPercent  = (float) ($reservation['tax_percent']     ?? 0);
$svcPercent  = (float) ($reservation['service_percent'] ?? 0);

$pageTitle = $resNo . ' — ' . $guestName;
$activeNav = 'reservations';
$bodyClass = 'page-reservations page-reservation-show';

$v = static function (array $row, string $key): string {
    $val = $row[$key] ?? null;
    return ($val === null || $val === '') ? '—' : (string) $val;
};

$d = static function (?string $date): string {
    if ($date === null || $date === '') {
        return '—';
    }
    $ts = strtotime($date);
    return $ts !== false ? date('D, d M Y', $ts) : $date;
};

// Action availability depends on status + permissions
$canEditThis    = $canEdit   && in_array($status, ['pending', 'confirmed'], true);
$canConfirmThis = $canEdit   && $status === 'pending';
$canNoShowThis  = $canEdit   && in_array($status, ['pending', 'confirmed'], true);
$canCancelThis  = $canCancel && in_array($status, ['pending', 'confirmed'], true);
$canCheckInThis = $canCheckIn  && in_array($status, ['pending', 'confirmed'], true);
$canCheckOutThis= $canCheckOut && $status === 'checked_in';
$canPayThis     = $canPay    && !in_array($status, ['cancelled', 'no_show'], true) && $balance > 0.01;
$canTransferThis= $canEdit   && $status === 'checked_in';
$canViewInvoice = !empty($invoice) && \App\Core\Auth::can('invoices.view');

// Pre-flight check-in availability
$canCheckInActually    = false;
$checkInBlockReason    = null;
if ($canCheckInThis) {
    $checkInSvc = new \App\Services\CheckInService();
    $pre = $checkInSvc->canCheckIn($resId);
    $canCheckInActually = !empty($pre['ok']);
    $checkInBlockReason = $canCheckInActually ? null : (string) ($pre['reason'] ?? 'invalid_status');
}
ob_start();
?>

<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">
            <span class="font-monospace text-muted"><?= e($resNo) ?></span>
            <span class="mx-1">·</span>
            <?= e($guestName) ?>
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/reservations')) ?>"><?= e(t('reservations.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($resNo) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('/reservations')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <?php if ($canEditThis): ?>
            <a href="<?= e(url('/reservations/' . $resId . '/edit')) ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-pencil me-1"></i><?= e(t('common.edit')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canCancelThis): ?>
            <button type="button"
                    class="btn btn-outline-danger btn-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#cancelReservationModal"
                    data-cancel-action="<?= e(url('/reservations/' . $resId . '/cancel')) ?>"
                    data-cancel-name="<?= e($resNo) ?> — <?= e($guestName) ?>">
                <i class="bi bi-x-circle me-1"></i><?= e(t('reservations.cancel')) ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Status header -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="res-status-avatar">
                    <i class="bi bi-calendar-check"></i>
                </div>
                <div>
                    <div class="small text-muted"><?= e(t('common.status')) ?></div>
                    <div class="d-flex align-items-center gap-2">
                        <?php
                        $status = $status;
                        require __DIR__ . '/partials/status_badge.php';
                        ?>
                        <span class="small text-muted">
                            <?= e(t('common.created_at')) ?>: <?= e(ago((string) ($reservation['created_at'] ?? ''))) ?>
                            <?php if (!empty($reservation['created_by_name'])): ?>
                                · <?= e((string) $reservation['created_by_name']) ?>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="text-end">
                <div class="small text-muted"><?= e(t('reservations.nights')) ?></div>
                <div class="fs-3 fw-bold"><?= (int) $nights ?></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">

    <!-- ==================== LEFT COLUMN ==================== -->
    <div class="col-lg-7">

        <!-- Guest summary -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-person me-1"></i><?= e(t('reservations.guest')) ?>
                </h2>
                <a href="<?= e(url('/guests/' . ($reservation['guest_id'] ?? 0))) ?>"
                   class="small text-decoration-none">
                    <?= e(t('guests.view')) ?> <i class="bi bi-arrow-right"></i>
                </a>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted"><?= e(t('guests.guest_no')) ?></dt>
                    <dd class="col-sm-8">
                        <span class="badge text-bg-dark font-monospace">
                            <?= e($v($reservation, 'guest_no')) ?>
                        </span>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.full_name')) ?></dt>
                    <dd class="col-sm-8"><?= e($guestName) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.phone')) ?></dt>
                    <dd class="col-sm-8">
                        <?php if (!empty($reservation['guest_phone'])): ?>
                            <a href="tel:<?= e((string) $reservation['guest_phone']) ?>" class="text-decoration-none">
                                <?= e((string) $reservation['guest_phone']) ?>
                            </a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.email')) ?></dt>
                    <dd class="col-sm-8">
                        <?php if (!empty($reservation['guest_email'])): ?>
                            <a href="mailto:<?= e((string) $reservation['guest_email']) ?>" class="text-decoration-none">
                                <?= e((string) $reservation['guest_email']) ?>
                            </a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.nationality')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($reservation, 'guest_nationality')) ?></dd>
                </dl>
            </div>
        </div>

        <!-- Room and dates -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-door-closed me-1"></i><?= e(t('reservations.section_room_dates')) ?>
                </h2>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.room')) ?></dt>
                    <dd class="col-sm-8">
                        <span class="badge text-bg-dark fs-6 font-monospace">
                            <?= e($v($reservation, 'room_number')) ?>
                        </span>
                        <span class="ms-2"><?= e($v($reservation, 'room_type_name')) ?></span>
                        <div class="text-muted">
                            <i class="bi bi-layers me-1"></i><?= e($v($reservation, 'floor_number')) ?>
                        </div>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.check_in')) ?></dt>
                    <dd class="col-sm-8"><?= e($d($reservation['check_in_date'] ?? null)) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.check_out')) ?></dt>
                    <dd class="col-sm-8"><?= e($d($reservation['check_out_date'] ?? null)) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.guest')) ?> <?= e(t('reservations.adults')) ?></dt>
                    <dd class="col-sm-8">
                        <?= (int) ($reservation['adults'] ?? 0) ?>
                        <?php if ((int) ($reservation['children'] ?? 0) > 0): ?>
                            · <?= (int) $reservation['children'] ?> <?= e(t('reservations.children')) ?>
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.source')) ?></dt>
                    <dd class="col-sm-8">
                        <?= e(t('reservations.source.' . ($reservation['booking_source'] ?? 'other'))) ?>
                    </dd>

                    <?php if (!empty($reservation['actual_check_in_at'])): ?>
                        <dt class="col-sm-4 text-muted"><?= e(t('checkin.title')) ?></dt>
                        <dd class="col-sm-8"><?= e($d($reservation['actual_check_in_at'])) ?></dd>
                    <?php endif; ?>

                    <?php if (!empty($reservation['actual_check_out_at'])): ?>
                        <dt class="col-sm-4 text-muted"><?= e(t('checkout.title')) ?></dt>
                        <dd class="col-sm-8"><?= e($d($reservation['actual_check_out_at'])) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <!-- Notes -->
        <?php if (!empty($reservation['notes'])): ?>
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-chat-left-text me-1"></i><?= e(t('common.notes')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <p class="small mb-0" style="white-space: pre-wrap;"><?= e((string) $reservation['notes']) ?></p>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <!-- ==================== RIGHT COLUMN ==================== -->
    <div class="col-lg-5">

        <!-- Pricing -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-receipt me-1"></i><?= e(t('reservations.pricing_summary')) ?>
                </h2>
            </div>
            <div class="card-body">
                <dl class="row small mb-0">
                    <dt class="col-7 text-muted"><?= e(t('reservations.rate')) ?> × <?= e(t('reservations.nights')) ?></dt>
                    <dd class="col-5 text-end">
                        ETB <?= e(number_format($roomRate, 2)) ?> × <?= (int) $nights ?>
                    </dd>

                    <dt class="col-7 text-muted"><?= e(t('common.subtotal')) ?></dt>
                    <dd class="col-5 text-end">ETB <?= e(number_format($subtotal, 2)) ?></dd>

                    <?php if ($discount > 0.01): ?>
                        <dt class="col-7 text-muted"><?= e(t('common.discount')) ?></dt>
                        <dd class="col-5 text-end text-danger">–ETB <?= e(number_format($discount, 2)) ?></dd>
                    <?php endif; ?>

                    <dt class="col-7 text-muted">
                        <?= e(t('common.tax')) ?> (<?= e((string) $taxPercent) ?>%)
                    </dt>
                    <dd class="col-5 text-end">ETB <?= e(number_format($taxAmount, 2)) ?></dd>

                    <dt class="col-7 text-muted">
                        <?= e(t('common.service_charge')) ?> (<?= e((string) $svcPercent) ?>%)
                    </dt>
                    <dd class="col-5 text-end">ETB <?= e(number_format($svcAmount, 2)) ?></dd>

                    <div class="col-12 border-top my-2"></div>

                    <dt class="col-7 fw-semibold"><?= e(t('common.total')) ?></dt>
                    <dd class="col-5 text-end fw-semibold text-success">
                        ETB <?= e(number_format($totalAmount, 2)) ?>
                    </dd>

                    <dt class="col-7 text-muted"><?= e(t('payments.status.paid')) ?></dt>
                    <dd class="col-5 text-end">ETB <?= e(number_format($paidAmount, 2)) ?></dd>

                    <dt class="col-7 fw-semibold"><?= e(t('common.balance')) ?></dt>
                    <dd class="col-5 text-end fw-semibold <?= $balance > 0.01 ? 'text-danger' : 'text-success' ?>">
                        ETB <?= e(number_format($balance, 2)) ?>
                    </dd>
                </dl>

                <?php if ($balance <= 0.01 && $totalAmount > 0): ?>
                    <div class="alert alert-success small mt-3 mb-0 py-2">
                        <i class="bi bi-check2-circle me-1"></i><?= e(t('payments.status.paid')) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Actions -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-lightning-charge me-1"></i><?= e(t('common.actions')) ?>
                </h2>
            </div>
            <div class="card-body d-grid gap-2">
                <?php if ($canConfirmThis): ?>
                    <form method="post" action="<?= e(url('/reservations/' . $resId . '/confirm')) ?>" class="d-grid">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="bi bi-check2-circle me-1"></i><?= e(t('reservations.confirm')) ?>
                        </button>
                    </form>
                <?php endif; ?>

                <?php if ($canCheckInThis && $canCheckInActually): ?>
                    <form method="post" action="<?= e(url('/reservations/' . $resId . '/checkin')) ?>" class="d-grid">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-box-arrow-in-right me-1"></i><?= e(t('checkin.title')) ?>
                        </button>
                    </form>
                <?php elseif ($canCheckInThis && $checkInBlockReason): ?>
                    <button type="button" class="btn btn-outline-secondary" disabled
                            title="<?= e(t('checkin.' . $checkInBlockReason)) ?>">
                        <i class="bi bi-lock me-1"></i><?= e(t('checkin.' . $checkInBlockReason)) ?>
                    </button>
                <?php endif; ?>

                <?php if ($canCheckOutThis): ?>
                    <a href="<?= e(url('/reservations/' . $resId . '/checkout')) ?>"
                       class="btn btn-warning">
                        <i class="bi bi-box-arrow-right me-1"></i><?= e(t('checkout.title')) ?>
                    </a>
                <?php endif; ?>

                <?php if ($canTransferThis): ?>
                    <a href="<?= e(url('/reservations/' . $resId . '/transfer')) ?>"
                       class="btn btn-outline-warning">
                        <i class="bi bi-arrow-left-right me-1"></i><?= e(t('transfer.title')) ?>
                    </a>
                <?php endif; ?>

                <?php if ($canPayThis): ?>
                    <a href="<?= e(url($canViewInvoice ? ('/invoices/' . (int) $invoice['id'] . '/payments/new') : ('/reservations/' . $resId . '/payments/new'))) ?>"
                       class="btn btn-outline-primary">
                        <i class="bi bi-cash-coin me-1"></i><?= e(t('payments.add')) ?>
                    </a>
                <?php endif; ?>

                <?php if ($canViewInvoice): ?>
                    <a href="<?= e(url('/invoices/' . (int) $invoice['id'])) ?>"
                       class="btn btn-outline-success">
                        <i class="bi bi-receipt me-1"></i><?= e(t('invoices.view')) ?> (<?= e((string) $invoice['invoice_no']) ?>)
                    </a>
                <?php endif; ?>

                <a href="<?= e(url('/reservations/' . $resId . '/services')) ?>"
                   class="btn btn-outline-secondary">
                    <i class="bi bi-basket me-1"></i><?= e(t('services.attached_list')) ?>
                </a>

                <?php if ($canNoShowThis): ?>
                    <form method="post" action="<?= e(url('/reservations/' . $resId . '/no-show')) ?>" class="d-grid"
                          data-confirm="<?= e(t('reservations.mark_no_show')) ?>?">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-dark btn-sm">
                            <i class="bi bi-person-slash me-1"></i><?= e(t('reservations.mark_no_show')) ?>
                        </button>
                    </form>
                <?php endif; ?>

                <?php if (!$canCheckInThis && !$canCheckOutThis && !$canPayThis && $status === 'pending'): ?>
                    <div class="alert alert-warning small mb-0 py-2">
                        <i class="bi bi-info-circle me-1"></i><?= e(t('reservations.status.pending')) ?>
                    </div>
                <?php elseif ($status === 'cancelled'): ?>
                    <div class="alert alert-secondary small mb-0 py-2">
                        <i class="bi bi-x-circle me-1"></i><?= e(t('reservations.status.cancelled')) ?>
                    </div>
                <?php elseif ($status === 'no_show'): ?>
                    <div class="alert alert-dark small mb-0 py-2">
                        <i class="bi bi-slash-circle me-1"></i><?= e(t('reservations.status.no_show')) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Meta -->
        <div class="card border-0 shadow-sm">
            <div class="card-body small text-muted">
                <div class="d-flex justify-content-between">
                    <span><?= e(t('common.created_at')) ?></span>
                    <span><?= e($d($reservation['created_at'] ?? null)) ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span><?= e(t('common.updated_at')) ?></span>
                    <span><?= e($d($reservation['updated_at'] ?? null)) ?></span>
                </div>
                <?php if (!empty($reservation['created_by_name'])): ?>
                    <div class="d-flex justify-content-between">
                        <span><?= e(t('common.created_by')) ?></span>
                        <span><?= e((string) $reservation['created_by_name']) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<?php if ($canCancelThis): ?>
    <?php require __DIR__ . '/_cancel_modal.php'; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
