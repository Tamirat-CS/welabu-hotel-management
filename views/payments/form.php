<?php
declare(strict_types=1);

/** @var array<string,mixed> $invoice */
/** @var array<string,mixed> $reservation */
/** @var array<int,array<string,mixed>> $methods */
/** @var array<string,mixed> $old */

$invNo     = (string) ($invoice['invoice_no'] ?? '');
$guestSvc  = new \App\Services\GuestService();
$guestName = $guestSvc->formatName($invoice);
$resId     = (int) ($invoice['reservation_id'] ?? 0);

$total     = (float) ($invoice['total_amount'] ?? 0);
$paid      = (float) ($invoice['paid_amount'] ?? 0);
$balance   = (float) ($invoice['balance_amount'] ?? 0);

$pageTitle = t('payments.add');
$activeNav = 'invoices';
$bodyClass = 'page-payments page-payments-form';

ob_start();
?>

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">
            <i class="bi bi-cash-coin me-2"></i><?= e(t('payments.add')) ?>
        </h1>
        <a href="<?= e(url('/invoices/' . (int) $invoice['id'])) ?>"
           class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
    </div>

    <!-- Invoice summary -->
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <div class="text-muted small"><?= e(t('invoices.no')) ?></div>
                    <div class="font-monospace fw-semibold"><?= e($invNo) ?></div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small"><?= e(t('reservations.guest')) ?></div>
                    <div class="fw-semibold"><?= e($guestName) ?></div>
                </div>
                <div class="col-md-2 text-end">
                    <div class="text-muted small"><?= e(t('common.total')) ?></div>
                    <div class="fw-semibold"><?= e(number_format($total, 2)) ?></div>
                </div>
                <div class="col-md-2 text-end">
                    <div class="text-muted small"><?= e(t('checkout.amount_paid')) ?></div>
                    <div class="fw-semibold text-success"><?= e(number_format($paid, 2)) ?></div>
                </div>
                <div class="col-md-2 text-end">
                    <div class="text-muted small"><?= e(t('checkout.remaining')) ?></div>
                    <div class="fw-semibold text-danger"><?= e(number_format($balance, 2)) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Form -->
    <form method="post"
          action="<?= e(url('/invoices/' . (int) $invoice['id'] . '/payments')) ?>"
          class="card shadow-sm">
        <?= csrf_field() ?>

        <div class="card-body">
            <div class="row g-3">

                <div class="col-md-4">
                    <label for="amount" class="form-label">
                        <?= e(t('payments.amount')) ?> <span class="text-danger">*</span>
                    </label>
                    <input type="number" step="0.01" min="0.01"
                           max="<?= e(number_format($balance, 2, '.', '')) ?>"
                           name="amount" id="amount"
                           class="form-control" required
                           value="<?= e((string) ($old['amount'] ?? number_format($balance, 2, '.', ''))) ?>">
                    <div class="form-text">
                        <?= e(t('checkout.remaining')) ?>: <?= e(number_format($balance, 2)) ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <label for="method_id" class="form-label">
                        <?= e(t('payments.method')) ?> <span class="text-danger">*</span>
                    </label>
                    <select name="method_id" id="method_id" class="form-select" required>
                        <option value=""><?= e(t('common.select')) ?></option>
                        <?php foreach ($methods as $m): ?>
                            <option value="<?= (int) $m['id'] ?>"
                                <?= ((int) ($old['method_id'] ?? 0) === (int) $m['id']) ? 'selected' : '' ?>>
                                <?= e((string) $m['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label for="paid_at" class="form-label"><?= e(t('payments.paid_at')) ?></label>
                    <input type="datetime-local" name="paid_at" id="paid_at"
                           class="form-control"
                           value="<?= e((string) ($old['paid_at'] ?? date('Y-m-d\TH:i'))) ?>">
                </div>

                <div class="col-md-6">
                    <label for="reference" class="form-label"><?= e(t('payments.reference')) ?></label>
                    <input type="text" name="reference" id="reference"
                           class="form-control" maxlength="80"
                           value="<?= e((string) ($old['reference'] ?? '')) ?>">
                </div>

                <div class="col-md-6">
                    <label for="notes" class="form-label"><?= e(t('common.notes')) ?></label>
                    <input type="text" name="notes" id="notes"
                           class="form-control" maxlength="255"
                           value="<?= e((string) ($old['notes'] ?? '')) ?>">
                </div>

            </div>
        </div>

        <div class="card-footer bg-white d-flex justify-content-end gap-2">
            <a href="<?= e(url('/invoices/' . (int) $invoice['id'])) ?>"
               class="btn btn-outline-secondary">
                <?= e(t('common.cancel')) ?>
            </a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check2 me-1"></i><?= e(t('common.save')) ?>
            </button>
        </div>
    </form>

</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
