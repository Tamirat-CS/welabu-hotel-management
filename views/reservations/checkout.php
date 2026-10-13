<?php

declare(strict_types=1);

/**
 * views/reservations/checkout.php
 * =========================================================
 * Bill preview before finalizing check-out.
 *
 * Expected:
 *   $reservation  (array)
 *   $guestSvc     (\App\Services\GuestService)
 *   $services     (array)  reservation_services rows (empty until Phase 16)
 *   $payments     (array)  payments rows for this reservation
 *   $canCheckOut  (bool)
 * =========================================================
 */

$reservation = $reservation ?? [];
$services    = $services    ?? [];
$payments    = $payments    ?? [];
$guestSvc    = $guestSvc    ?? new \App\Services\GuestService();

$resId     = (int) ($reservation['id'] ?? 0);
$resNo     = (string) ($reservation['reservation_no'] ?? '');
$guestName = $guestSvc->formatName($reservation);

$totalAmount = (float) ($reservation['total_amount'] ?? 0);
$paidAmount  = (float) ($reservation['paid_amount'] ?? 0);
$balance     = (float) ($reservation['balance_amount'] ?? 0);
$discount    = (float) ($reservation['discount_amount'] ?? 0);
$subtotal    = (float) ($reservation['subtotal'] ?? 0);
$taxAmount   = (float) ($reservation['tax_amount'] ?? 0);
$svcAmount   = (float) ($reservation['service_amount'] ?? 0);
$nights      = (int)   ($reservation['nights'] ?? 0);
$roomRate    = (float) ($reservation['room_rate'] ?? 0);
$taxPercent  = (float) ($reservation['tax_percent'] ?? 0);
$svcPercent  = (float) ($reservation['service_percent'] ?? 0);

$pageTitle = t('checkout.title') . ' — ' . $resNo;
$activeNav = 'reservations';
$bodyClass = 'page-checkout';

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('checkout.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/reservations')) ?>"><?= e(t('reservations.title')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/reservations/' . $resId)) ?>"><?= e($resNo) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e(t('checkout.title')) ?></li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/reservations/' . $resId)) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
    </a>
</div>

<div class="row g-3">

    <!-- Left: bill details -->
    <div class="col-lg-7">

        <!-- Reservation summary -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-clipboard-check me-1"></i><?= e(t('reservations.title')) ?>
                </h2>
            </div>
            <div class="card-body">
                <dl class="row small mb-0">
                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.no')) ?></dt>
                    <dd class="col-sm-8">
                        <span class="badge text-bg-dark font-monospace"><?= e($resNo) ?></span>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.guest')) ?></dt>
                    <dd class="col-sm-8"><?= e($guestName) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.room')) ?></dt>
                    <dd class="col-sm-8">
                        <span class="badge text-bg-dark"><?= e((string) ($reservation['room_number'] ?? '')) ?></span>
                        <?= e((string) ($reservation['room_type_name'] ?? '')) ?>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.check_in')) ?></dt>
                    <dd class="col-sm-8"><?= e((string) ($reservation['check_in_date'] ?? '')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.check_out')) ?></dt>
                    <dd class="col-sm-8"><?= e(date('Y-m-d')) ?> <span class="text-muted">(today)</span></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('reservations.nights')) ?></dt>
                    <dd class="col-sm-8"><?= (int) $nights ?></dd>
                </dl>
            </div>
        </div>

        <!-- Services (empty until Phase 16) -->
        <?php if ($services !== []): ?>
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-basket me-1"></i><?= e(t('services.attached_list')) ?>
                    </h2>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= e(t('services.name')) ?></th>
                                <th class="text-end"><?= e(t('services.quantity')) ?></th>
                                <th class="text-end"><?= e(t('common.amount')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($services as $s): ?>
                                <tr>
                                    <td class="small"><?= e((string) $s['service_name']) ?></td>
                                    <td class="small text-end"><?= (float) $s['quantity'] ?></td>
                                    <td class="small text-end">ETB <?= e(number_format((float) $s['amount'], 2)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- Payments already made -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-cash-coin me-1"></i><?= e(t('payments.title')) ?>
                </h2>
            </div>
            <div class="card-body p-0">
                <?php if ($payments === []): ?>
                    <div class="text-center py-3 text-muted small">
                        <?= e(t('common.no_results')) ?>
                    </div>
                <?php else: ?>
                    <table class="table table-sm mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= e(t('payments.paid_at')) ?></th>
                                <th><?= e(t('payments.method')) ?></th>
                                <th class="text-end"><?= e(t('common.amount')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p): ?>
                                <tr>
                                    <td class="small"><?= e((string) $p['paid_at']) ?></td>
                                    <td class="small"><?= e((string) ($p['method_name'] ?? '')) ?></td>
                                    <td class="small text-end">ETB <?= e(number_format((float) $p['amount'], 2)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- Right: final bill -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm sticky-top" style="top: 80px;">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-receipt me-1"></i><?= e(t('checkout.summary')) ?>
                </h2>
            </div>
            <div class="card-body">

                <dl class="row small mb-0">
                    <dt class="col-7 text-muted"><?= e(t('checkout.room_charges')) ?></dt>
                    <dd class="col-5 text-end">
                        ETB <?= e(number_format($roomRate * $nights, 2)) ?>
                        <div class="text-muted">(<?= (int) $nights ?> × <?= e(number_format($roomRate, 2)) ?>)</div>
                    </dd>

                    <?php if ($services !== []): ?>
                        <dt class="col-7 text-muted"><?= e(t('checkout.service_charges')) ?></dt>
                        <dd class="col-5 text-end">ETB <?= e(number_format(array_sum(array_column($services, 'amount')), 2)) ?></dd>
                    <?php endif; ?>

                    <dt class="col-7 text-muted"><?= e(t('common.subtotal')) ?></dt>
                    <dd class="col-5 text-end">ETB <?= e(number_format($subtotal, 2)) ?></dd>

                    <?php if ($discount > 0.01): ?>
                        <dt class="col-7 text-muted"><?= e(t('common.discount')) ?></dt>
                        <dd class="col-5 text-end text-danger">–ETB <?= e(number_format($discount, 2)) ?></dd>
                    <?php endif; ?>

                    <dt class="col-7 text-muted">
                        <?= e(t('checkout.tax', ['percent' => (string) $taxPercent])) ?>
                    </dt>
                    <dd class="col-5 text-end">ETB <?= e(number_format($taxAmount, 2)) ?></dd>

                    <dt class="col-7 text-muted">
                        <?= e(t('checkout.service_charge', ['percent' => (string) $svcPercent])) ?>
                    </dt>
                    <dd class="col-5 text-end">ETB <?= e(number_format($svcAmount, 2)) ?></dd>

                    <div class="col-12 border-top my-2"></div>

                    <dt class="col-7 fw-semibold"><?= e(t('checkout.grand_total')) ?></dt>
                    <dd class="col-5 text-end fw-semibold text-success">
                        ETB <?= e(number_format($totalAmount, 2)) ?>
                    </dd>

                    <dt class="col-7 text-muted"><?= e(t('checkout.amount_paid')) ?></dt>
                    <dd class="col-5 text-end">ETB <?= e(number_format($paidAmount, 2)) ?></dd>

                    <dt class="col-7 fw-semibold"><?= e(t('checkout.remaining')) ?></dt>
                    <dd class="col-5 text-end fw-semibold <?= $balance > 0.01 ? 'text-danger' : 'text-success' ?>">
                        ETB <?= e(number_format($balance, 2)) ?>
                    </dd>
                </dl>

                <?php if ($balance > 0.01): ?>
                    <div class="alert alert-warning small mt-3 mb-0 py-2">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <?= e(t('checkout.balance_warning')) ?>
                    </div>
                <?php endif; ?>

            </div>

            <?php if ($canCheckOut): ?>
                <div class="card-footer bg-white border-top">
                    <form method="post" action="<?= e(url('/reservations/' . $resId . '/checkout')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-warning w-100">
                            <i class="bi bi-box-arrow-right me-1"></i>
                            <?= e(t('checkout.confirm')) ?>
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
