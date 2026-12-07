<?php

declare(strict_types=1);

/**
 * views/orders/partials/thank_you_box.php
 * Renders the customer "Thank you — services are met & delivered" form or confirmation
 * STRICTLY when $tyOrder['status'] === 'delivered'.
 *
 * Expected variables:
 *   $tyOrder    (array<string,mixed>)
 *   $tyReturnTo (string) '/customer/dashboard' or '/order/track'
 *   $tyPhone    (string) optional phone for unauthenticated tracker verification
 *   $tyCompact  (bool)   compact mode for table rows
 */

$tyOrder    = $tyOrder ?? [];
$tyReturnTo = $tyReturnTo ?? '/order/track';
$tyPhone    = (string) ($tyPhone ?? ($tyOrder['customer_phone'] ?? ''));
$tyCompact  = (bool) ($tyCompact ?? false);

if ((string) ($tyOrder['status'] ?? '') !== 'delivered') {
    return;
}

$ackAt        = (string) ($tyOrder['customer_ack_at'] ?? '');
$ackRecipient = (string) ($tyOrder['customer_ack_recipient'] ?? 'both');
$ackMessage   = (string) ($tyOrder['customer_ack_message'] ?? '');
$recLabel     = match ($ackRecipient) {
    'admin'   => 'Admin',
    'manager' => 'Manager',
    default   => 'Admin & Manager',
};
?>
<div class="<?= $tyCompact ? 'mt-2 p-2' : 'mt-3 p-3' ?> rounded-3 border border-success bg-success-subtle text-start">
    <?php if ($ackAt !== ''): ?>
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-1 mb-1">
            <span class="badge text-bg-success fw-bold">
                <i class="bi bi-heart-fill me-1"></i>Sent to <?= e($recLabel) ?>
            </span>
            <span class="small text-muted fw-semibold"><?= e(ago($ackAt)) ?></span>
        </div>
        <div class="small fw-semibold text-dark">
            &ldquo;<?= e($ackMessage !== '' ? $ackMessage : t('orders.thank_you_default')) ?>&rdquo;
        </div>
    <?php else: ?>
        <div class="small fw-bold text-success mb-2">
            <i class="bi bi-check-circle-fill me-1"></i><?= e(t('orders.thank_you_title')) ?>
        </div>
        <form method="post" action="<?= e(url('/order/thank-you')) ?>" class="d-grid gap-2">
            <?= csrf_field() ?>
            <input type="hidden" name="order_id" value="<?= (int) ($tyOrder['id'] ?? 0) ?>">
            <input type="hidden" name="order_no" value="<?= e((string) ($tyOrder['order_no'] ?? '')) ?>">
            <input type="hidden" name="phone" value="<?= e($tyPhone) ?>">
            <input type="hidden" name="return_to" value="<?= e($tyReturnTo) ?>">

            <div class="row g-2 align-items-center">
                <div class="<?= $tyCompact ? 'col-12' : 'col-sm-5' ?>">
                    <select name="recipient" class="form-select form-select-sm" aria-label="<?= e(t('orders.thank_you_recipient')) ?>">
                        <option value="both" selected><?= e(t('orders.thank_you_admin_manager')) ?></option>
                        <option value="admin">Admin</option>
                        <option value="manager">Manager</option>
                    </select>
                </div>
                <div class="<?= $tyCompact ? 'col-12' : 'col-sm-7' ?>">
                    <input type="text"
                           name="message"
                           class="form-control form-control-sm fw-semibold"
                           maxlength="400"
                           value="<?= e(t('orders.thank_you_default')) ?>"
                           required>
                </div>
            </div>

            <button type="submit" class="btn btn-sm btn-success fw-bold">
                <i class="bi bi-send-check-fill me-1"></i><?= e(t('orders.thank_you_send')) ?>
            </button>
        </form>
    <?php endif; ?>
</div>
