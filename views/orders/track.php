<?php

declare(strict_types=1);

/**
 * views/orders/track.php
 * =========================================================
 * Public order status tracker for Welabu Hotel Remote Orders.
 * =========================================================
 */

$appName   = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
$pageTitle = t('orders.track_order');
$bodyClass = 'page-remote-order';
$customer  = $loggedCustomer ?? null;
$activeTab = 'track';

$orderNo   = (string) ($orderNo ?? '');
$phone     = (string) ($phone ?? '');
$order     = $order     ?? null;
$searched  = $searched  ?? false;

$statusBadge = [
    'pending_verification' => ['warning', 'Pending Payment Verification'],
    'verified'             => ['info', 'Payment Verified'],
    'preparing'            => ['primary', 'Preparing Order'],
    'out_for_delivery'     => ['info', 'Out for Delivery'],
    'delivered'            => ['success', 'Delivered / Completed'],
    'rejected'             => ['danger', 'Payment Rejected'],
    'cancelled'            => ['secondary', 'Cancelled'],
];

ob_start();
?>

<div class="order-portal" style="max-width:680px;">
    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div class="d-flex align-items-center gap-2">
                    <span class="brand-mark-sm"><?php $wmSize = 24; require BASE_PATH . '/views/partials/wm_logo.php'; ?></span>
                    <div>
                        <h1 class="h5 mb-0"><?= e(t('orders.track_order')) ?></h1>
                        <div class="small text-muted"><?= e($appName) ?> &middot; Tulu Bolo</div>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="<?= e(url($customer !== null ? '/customer/dashboard' : '/services/browse')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
                        <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
                    </a>
                    <a href="<?= e(url('/services/browse')) ?>" class="btn btn-sm btn-outline-primary fw-bold">
                        <i class="bi bi-images me-1"></i><?= e(t('services.browse_btn')) ?>
                    </a>
                    <a href="<?= e(url('/order')) ?>" class="btn btn-sm btn-success fw-bold">
                        <i class="bi bi-bag-plus me-1"></i><?= e(t('orders.new_order')) ?>
                    </a>
                </div>
            </div>

            <?php if (has_flash('success')): ?>
                <div class="alert alert-success" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?= e((string) flash('success')) ?>
                </div>
            <?php endif; ?>

            <form method="get" action="<?= e(url('/order/track')) ?>" class="row g-2 mb-4">
                <div class="col-sm-5">
                    <label for="t_order" class="form-label small fw-semibold"><?= e(t('orders.order_no')) ?></label>
                    <input type="text" name="order_no" id="t_order" class="form-control font-monospace"
                           placeholder="WH-ORD-20261201-0001" value="<?= e($orderNo) ?>" required>
                </div>
                <div class="col-sm-4">
                    <label for="t_phone" class="form-label small fw-semibold"><?= e(t('orders.customer_phone')) ?></label>
                    <input type="text" name="phone" id="t_phone" class="form-control"
                           placeholder="09XXXXXXXX" value="<?= e($phone) ?>" required>
                </div>
                <div class="col-sm-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-success w-100">
                        <i class="bi bi-search me-1"></i><?= e(t('common.search')) ?>
                    </button>
                </div>
            </form>

            <?php if ($searched && $order === null): ?>
                <div class="alert alert-warning mb-0">
                    <i class="bi bi-info-circle me-2"></i>No matching order found. Please check your Order Number and Phone Number.
                </div>
            <?php elseif ($order !== null):
                $st = (string) ($order['status'] ?? 'pending_verification');
                [$badgeColor, $badgeLabel] = $statusBadge[$st] ?? ['secondary', $st];
            ?>
                <div class="border rounded p-3 bg-light">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <div>
                            <div class="small text-muted">Order Number</div>
                            <div class="h5 font-monospace fw-bold mb-0"><?= e((string) $order['order_no']) ?></div>
                        </div>
                        <span class="badge text-bg-<?= e($badgeColor) ?> fs-6"><?= e($badgeLabel) ?></span>
                    </div>

                    <?php if ($st === 'rejected' && !empty($order['rejection_reason'])): ?>
                        <div class="alert alert-danger small py-2 mb-3">
                            <strong>Reason:</strong> <?= e((string) $order['rejection_reason']) ?>
                        </div>
                    <?php endif; ?>

                    <div class="row g-2 small mb-3">
                        <div class="col-sm-6"><strong>Customer:</strong> <?= e((string) $order['customer_name']) ?></div>
                        <div class="col-sm-6"><strong>Delivery Zone:</strong> <?= e((string) ($order['delivery_zone'] ?? '')) ?></div>
                        <div class="col-sm-6"><strong>Payment:</strong> <?= e(strtoupper((string) $order['payment_method'])) ?> (<?= e((string) $order['payment_account']) ?>)</div>
                        <div class="col-sm-6"><strong>Total Paid:</strong> ETB <?= e(number_format((float) $order['total_amount'], 2)) ?></div>
                    </div>

                    <?php if (has_flash('error')): ?>
                        <div class="alert alert-danger" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e((string) flash('error')) ?>
                        </div>
                    <?php endif; ?>

                    <h2 class="h6 mb-2">Items Ordered</h2>
                    <ul class="list-group list-group-flush small mb-0">
                        <?php foreach (($order['items'] ?? []) as $it): ?>
                            <li class="list-group-item d-flex justify-content-between bg-transparent px-0">
                                <span><?= (int) $it['quantity'] ?> &times; <?= e((string) $it['item_name']) ?></span>
                                <span class="fw-semibold">ETB <?= e(number_format((float) $it['line_total'], 2)) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <?php
                    $tyOrder    = $order;
                    $tyReturnTo = '/order/track';
                    $tyPhone    = $phone;
                    $tyCompact  = false;
                    require BASE_PATH . '/views/orders/partials/thank_you_box.php';
                    ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
if ($customer !== null) {
    require BASE_PATH . '/views/layouts/customer.php';
} else {
    require BASE_PATH . '/views/layouts/minimal.php';
}
