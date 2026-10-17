<?php

declare(strict_types=1);

/**
 * views/invoices/show.php
 * =========================================================
 * Printable invoice with payment history + refund actions.
 *
 * Expected:
 *   $invoice    (array)   from InvoiceRepository::findByIdWithMeta
 *   $guestSvc   (\App\Services\GuestService)
 *   $services   (array)   attached services
 *   $payments   (array)   payment rows for this reservation
 * =========================================================
 */

$invoice  = $invoice  ?? [];
$services = $services ?? [];
$payments = $payments ?? [];
$guestSvc = $guestSvc ?? new \App\Services\GuestService();

$invId     = (int) ($invoice['id'] ?? 0);
$invNo     = (string) ($invoice['invoice_no'] ?? '');
$guestName = $guestSvc->formatName($invoice);

$pageTitle = t('invoices.title') . ' — ' . $invNo;
$activeNav = 'invoices';
$bodyClass = 'page-invoice page-invoice-print';

$canPayNow = \App\Core\Auth::can('payments.create')
          && (float) ($invoice['balance_amount'] ?? 0) > 0.01;
$canRefund = \App\Core\Auth::can('payments.refund');

ob_start();
?>

<div class="d-print-none mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <a href="<?= e(url('/reservations/' . ($invoice['reservation_id'] ?? 0))) ?>"
       class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
    </a>
    <div class="d-flex gap-2">
        <?php if ($canPayNow): ?>
            <a href="<?= e(url('/invoices/' . $invId . '/payments/new')) ?>"
               class="btn btn-primary btn-sm">
                <i class="bi bi-cash-coin me-1"></i><?= e(t('payments.add')) ?>
            </a>
        <?php endif; ?>
        <button type="button" class="btn btn-success btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i><?= e(t('invoices.print')) ?>
        </button>
    </div>
</div>

<div class="invoice-sheet">

    <!-- Header -->
    <div class="d-flex justify-content-between align-items-start mb-4">
        <div>
            <h1 class="h3 mb-1"><?= e(config('app.name')) ?></h1>
            <div class="text-muted small">
                <?= e((string) setting('hotel.address', '')) ?><br>
                <?= e((string) setting('hotel.phone', '')) ?>
                &middot;
                <?= e((string) setting('hotel.email', '')) ?>
            </div>
        </div>
        <div class="text-end">
            <div class="text-uppercase text-muted small"><?= e(t('invoices.title')) ?></div>
            <div class="h4 font-monospace mb-0"><?= e($invNo) ?></div>
            <div class="text-muted small mt-2">
                <?= e(t('invoices.issued_at')) ?>: <?= e((string) ($invoice['issued_at'] ?? '')) ?><br>
                <?= e(t('invoices.issued_by')) ?>: <?= e((string) ($invoice['issued_by_name'] ?? '—')) ?>
            </div>
        </div>
    </div>

    <!-- Guest + stay -->
    <div class="row mb-4">
        <div class="col-6">
            <div class="text-uppercase text-muted small mb-1"><?= e(t('reservations.guest')) ?></div>
            <div class="fw-semibold"><?= e($guestName) ?></div>
            <div class="text-muted small">
                <?= e((string) ($invoice['guest_no'] ?? '')) ?>
                <?php if (!empty($invoice['guest_phone'])): ?>
                    &middot; <?= e((string) $invoice['guest_phone']) ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-6 text-end">
            <div class="text-uppercase text-muted small mb-1"><?= e(t('reservations.title')) ?></div>
            <div class="fw-semibold font-monospace"><?= e((string) ($invoice['reservation_no'] ?? '')) ?></div>
            <div class="text-muted small">
                <?= e(t('reservations.room')) ?>: <strong><?= e((string) ($invoice['room_number'] ?? '')) ?></strong>
                (<?= e((string) ($invoice['room_type_name'] ?? '')) ?>)
            </div>
            <div class="text-muted small">
                <?= e((string) ($invoice['check_in_date'] ?? '')) ?> → <?= e((string) ($invoice['check_out_date'] ?? '')) ?>
                (<?= (int) ($invoice['nights'] ?? 0) ?> <?= e(t('reservations.nights')) ?>)
            </div>
        </div>
    </div>

    <!-- Line items -->
    <table class="table table-sm">
        <thead class="table-light">
            <tr>
                <th><?= e(t('common.description') ?? 'Description') ?></th>
                <th class="text-end" style="width: 100px;"><?= e(t('services.quantity')) ?></th>
                <th class="text-end" style="width: 140px;"><?= e(t('common.amount')) ?></th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <?= e(t('rooms.room_number')) ?> <?= e((string) ($invoice['room_number'] ?? '')) ?>
                    × <?= (int) ($invoice['nights'] ?? 0) ?> <?= e(t('reservations.nights')) ?>
                </td>
                <td class="text-end"><?= (int) ($invoice['nights'] ?? 0) ?></td>
                <td class="text-end">
                    ETB <?= e(number_format((float) ($invoice['room_rate'] ?? 0) * (int) ($invoice['nights'] ?? 0), 2)) ?>
                </td>
            </tr>
            <?php foreach ($services as $s): ?>
                <tr>
                    <td><?= e((string) $s['service_name']) ?></td>
                    <td class="text-end"><?= (float) $s['quantity'] ?></td>
                    <td class="text-end">ETB <?= e(number_format((float) $s['amount'], 2)) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Totals -->
    <div class="row justify-content-end">
        <div class="col-md-6">
            <table class="table table-sm mb-0">
                <tr>
                    <td class="text-muted"><?= e(t('common.subtotal')) ?></td>
                    <td class="text-end">ETB <?= e(number_format((float) ($invoice['subtotal'] ?? 0), 2)) ?></td>
                </tr>
                <?php if ((float) ($invoice['discount_amount'] ?? 0) > 0.01): ?>
                    <tr>
                        <td class="text-muted"><?= e(t('common.discount')) ?></td>
                        <td class="text-end text-danger">
                            –ETB <?= e(number_format((float) $invoice['discount_amount'], 2)) ?>
                        </td>
                    </tr>
                <?php endif; ?>
                <tr>
                    <td class="text-muted"><?= e(t('common.tax')) ?></td>
                    <td class="text-end">ETB <?= e(number_format((float) ($invoice['tax_amount'] ?? 0), 2)) ?></td>
                </tr>
                <tr>
                    <td class="text-muted"><?= e(t('common.service_charge')) ?></td>
                    <td class="text-end">ETB <?= e(number_format((float) ($invoice['service_amount'] ?? 0), 2)) ?></td>
                </tr>
                <tr class="border-top">
                    <td class="fw-semibold"><?= e(t('common.total')) ?></td>
                    <td class="text-end fw-semibold">ETB <?= e(number_format((float) ($invoice['total_amount'] ?? 0), 2)) ?></td>
                </tr>
                <tr>
                    <td class="text-muted"><?= e(t('checkout.amount_paid')) ?></td>
                    <td class="text-end">ETB <?= e(number_format((float) ($invoice['paid_amount'] ?? 0), 2)) ?></td>
                </tr>
                <tr class="border-top">
                    <td class="fw-semibold"><?= e(t('checkout.remaining')) ?></td>
                    <td class="text-end fw-semibold <?= (float) ($invoice['balance_amount'] ?? 0) > 0.01 ? 'text-danger' : 'text-success' ?>">
                        ETB <?= e(number_format((float) ($invoice['balance_amount'] ?? 0), 2)) ?>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <!-- Payments history -->
    <div class="mt-4 d-print-none">
        <h2 class="h6 text-uppercase text-muted border-bottom pb-2 mb-3">
            <i class="bi bi-list-ul me-1"></i><?= e(t('refund.payments_title')) ?>
        </h2>

        <?php if ($payments === []): ?>
            <p class="text-muted small mb-0"><?= e(t('refund.no_payments')) ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= e(t('payments.paid_at')) ?></th>
                            <th><?= e(t('payments.no')) ?></th>
                            <th><?= e(t('payments.method')) ?></th>
                            <th class="text-end"><?= e(t('common.amount')) ?></th>
                            <th><?= e(t('common.status')) ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($payments as $p): ?>
                        <?php
                        $pStatus = (string) ($p['status'] ?? '');
                        $pAmount = (float) ($p['amount'] ?? 0);
                        $pIsRefund = $pStatus === 'refunded';
                        $pBadge = match ($pStatus) {
                            'paid'           => 'success',
                            'partially_paid' => 'warning',
                            'refunded'       => 'secondary',
                            default          => 'secondary',
                        };
                        $pStatusLabel = match ($pStatus) {
                            'paid'           => t('payments.status.paid'),
                            'partially_paid' => t('payments.status.partially_paid'),
                            'refunded'       => t('payments.status.refunded'),
                            default          => $pStatus,
                        };
                        ?>
                        <tr>
                            <td class="small"><?= e(date('Y-m-d H:i', strtotime((string) $p['paid_at']))) ?></td>
                            <td class="font-monospace small"><?= e((string) $p['payment_no']) ?></td>
                            <td class="small"><?= e((string) ($p['method_name'] ?? '—')) ?></td>
                            <td class="text-end <?= $pIsRefund ? 'text-decoration-line-through text-muted' : '' ?>">
                                ETB <?= e(number_format($pAmount, 2)) ?>
                            </td>
                            <td>
                                <span class="badge bg-<?= e($pBadge) ?>"><?= e($pStatusLabel) ?></span>
                                <?php if ($pIsRefund && !empty($p['reference'])): ?>
                                    <div class="small text-muted">
                                        <?= e(t('refund.link_original', ['original' => (string) $p['reference']])) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canRefund && $pStatus === 'paid'): ?>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger"
                                            data-bs-toggle="modal"
                                            data-bs-target="#refundModal<?= (int) $p['id'] ?>">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i><?= e(t('refund.button')) ?>
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>

                        <?php if ($canRefund && $pStatus === 'paid'): ?>
                            <!-- Refund modal for payment #<?= (int) $p['id'] ?> -->
                            <tr class="d-none">
                                <td colspan="6" class="p-0 border-0">
                                    <div class="modal fade" id="refundModal<?= (int) $p['id'] ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <form method="post"
                                                      action="<?= e(url('/payments/' . (int) $p['id'] . '/refund')) ?>">
                                                    <?= csrf_field() ?>
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">
                                                            <i class="bi bi-arrow-counterclockwise me-1"></i><?= e(t('refund.title')) ?>
                                                        </h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <p class="small text-muted mb-3">
                                                            <strong><?= e((string) $p['payment_no']) ?></strong>
                                                            &middot;
                                                            ETB <?= e(number_format($pAmount, 2)) ?>
                                                            &middot;
                                                            <?= e((string) ($p['method_name'] ?? '—')) ?>
                                                        </p>
                                                        <label for="refundReason<?= (int) $p['id'] ?>" class="form-label small">
                                                            <?= e(t('refund.reason')) ?> <span class="text-danger">*</span>
                                                        </label>
                                                        <textarea name="reason" id="refundReason<?= (int) $p['id'] ?>"
                                                                  class="form-control" rows="3" required maxlength="255"
                                                                  placeholder="<?= e(t('refund.reason_placeholder')) ?>"></textarea>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-outline-secondary"
                                                                data-bs-dismiss="modal">
                                                            <?= e(t('common.cancel')) ?>
                                                        </button>
                                                        <button type="submit" class="btn btn-danger">
                                                            <i class="bi bi-check2 me-1"></i><?= e(t('refund.confirm')) ?>
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Footer -->
    <div class="text-center text-muted small mt-5">
        <?= e(t('invoices.thank_you')) ?>
        <br>
        <?= e((string) setting('hotel.name', '')) ?>
    </div>

</div>

<style>
@media print {
    body { background: #fff; }
    .app-sidebar, .app-topbar, .app-footer, .sidebar-backdrop { display: none !important; }
    .app-content { padding: 0 !important; }
    .invoice-sheet { box-shadow: none !important; padding: 0 !important; }
}
.invoice-sheet {
    background: #fff;
    padding: 2rem;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
    max-width: 900px;
    margin: 0 auto;
}
</style>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
