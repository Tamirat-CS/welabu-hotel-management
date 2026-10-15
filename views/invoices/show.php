<?php

declare(strict_types=1);

/**
 * views/invoices/show.php
 * =========================================================
 * Printable invoice.
 *
 * Expected:
 *   $invoice    (array)   from InvoiceRepository::findByIdWithMeta
 *   $guestSvc   (\App\Services\GuestService)
 *   $services   (array)   (empty until Phase 16)
 * =========================================================
 */

$invoice  = $invoice  ?? [];
$services = $services ?? [];
$guestSvc = $guestSvc ?? new \App\Services\GuestService();

$invId     = (int) ($invoice['id'] ?? 0);
$invNo     = (string) ($invoice['invoice_no'] ?? '');
$guestName = $guestSvc->formatName($invoice);

$pageTitle = t('invoices.title') . ' — ' . $invNo;
$activeNav = 'invoices';
$bodyClass = 'page-invoice page-invoice-print';

$canPayNow = \App\Core\Auth::can('payments.create')
          && (float) ($invoice['balance_amount'] ?? 0) > 0.01;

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
