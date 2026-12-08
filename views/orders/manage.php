<?php

declare(strict_types=1);

/**
 * views/orders/manage.php
 * =========================================================
 * Staff portal for Remote Orders, CBE/Telebirr Payment
 * Screenshot Verification, and Tulu Bolo / Asgori-Waliso Delivery.
 * =========================================================
 */

$pageTitle = t('nav.remote_orders');
$activeNav = 'remote_orders';
$bodyClass = 'page-remote-orders';

$orders    = $orders    ?? [];
$filters   = $filters   ?? [];
$canManage = $canManage ?? false;

$statusBadge = [
    'pending_verification' => ['warning', 'Pending Screenshot'],
    'verified'             => ['info', 'Verified'],
    'preparing'            => ['primary', 'Preparing'],
    'out_for_delivery'     => ['info', 'Out for Delivery'],
    'delivered'            => ['success', 'Delivered'],
    'rejected'             => ['danger', 'Rejected'],
    'cancelled'            => ['secondary', 'Cancelled'],
];
?>
<?php ob_start(); ?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('nav.remote_orders')) ?></h1>
        <p class="text-muted small mb-0">
            <i class="bi bi-geo-alt-fill text-success me-1"></i>
            Tulu Bolo Town &amp; Asgori &harr; Waliso Delivery &middot; CBE <code>1000371325836</code> &middot; Telebirr <code>0930909214</code>
        </p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('/dashboard')) ?>" class="btn btn-outline-secondary btn-sm fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <a href="<?= e(url('/services/browse')) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm fw-bold">
            <i class="bi bi-images me-1"></i><?= e(t('services.browse_btn')) ?>
        </a>
        <a href="<?= e(url('/order')) ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm fw-bold">
            <i class="bi bi-box-arrow-up-right me-1"></i><?= e(t('orders.open_public_portal')) ?>
        </a>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('/remote-orders')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="ro-q" class="form-label small text-muted mb-1"><?= e(t('common.search')) ?></label>
                <input type="text" name="q" id="ro-q" class="form-control form-control-sm"
                       placeholder="Order #, customer, phone, town..."
                       value="<?= e((string) ($filters['q'] ?? '')) ?>">
            </div>
            <div class="col-md-3">
                <label for="ro-st" class="form-label small text-muted mb-1"><?= e(t('common.status')) ?></label>
                <select name="status" id="ro-st" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <?php foreach ($statusBadge as $k => [$c, $lbl]): ?>
                        <option value="<?= e($k) ?>" <?= ($filters['status'] ?? '') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="ro-pm" class="form-label small text-muted mb-1">Payment</label>
                <select name="payment_method" id="ro-pm" class="form-select form-select-sm">
                    <option value="">All Methods</option>
                    <option value="cbe" <?= ($filters['payment_method'] ?? '') === 'cbe' ? 'selected' : '' ?>>CBE (1000371325836)</option>
                    <option value="telebirr" <?= ($filters['payment_method'] ?? '') === 'telebirr' ? 'selected' : '' ?>>Telebirr (0930909214)</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-fill"><i class="bi bi-funnel"></i></button>
                <a href="<?= e(url('/remote-orders')) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-circle"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm"
     id="remoteOrdersCard"
     data-orders-total="<?= count($orders) ?>"
     data-orders-pending="<?= count(array_filter($orders, static fn ($r): bool => ($r['status'] ?? '') === 'pending_verification')) ?>">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-2">
        <span class="small text-muted">Showing <?= count($orders) ?> order(s)</span>
        <span id="roLiveSyncNotice" class="badge text-bg-danger d-none" style="cursor:pointer;" onclick="window.location.reload()">
            <i class="bi bi-bell-fill me-1"></i>New order — Tap to refresh
        </span>
    </div>
    <div class="card-body p-0">
        <?php if ($orders === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-bag-check text-muted" style="font-size:2.8rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('common.no_results')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Delivery Location</th>
                            <th>Payment &amp; Receipt</th>
                            <th class="text-end">Total</th>
                            <th class="text-center">Status</th>
                            <th class="text-end"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $o):
                            $st = (string) $o['status'];
                            [$bColor, $bLabel] = $statusBadge[$st] ?? ['secondary', $st];
                        ?>
                            <tr>
                                <td>
                                    <a href="<?= e(url('/remote-orders/' . $o['id'])) ?>" class="fw-semibold font-monospace">
                                        <?= e((string) $o['order_no']) ?>
                                    </a>
                                    <div class="small text-muted"><?= e(ago((string) $o['created_at'])) ?></div>
                                    <?php $oItems = is_array($o['items'] ?? null) ? $o['items'] : []; ?>
                                    <?php if ($oItems !== []): ?>
                                        <div class="small text-dark mt-1" style="max-width:220px;">
                                            <?php foreach (array_slice($oItems, 0, 3) as $idx => $it):
                                                if ($idx > 0) echo ', ';
                                            ?>
                                                <strong><?= (int) ($it['quantity'] ?? 1) ?>&times;</strong> <?= e((string) ($it['item_name'] ?? '')) ?>
                                            <?php endforeach; ?>
                                            <?php if (count($oItems) > 3): ?>
                                                <span class="text-muted">+<?= count($oItems) - 3 ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e((string) $o['customer_name']) ?></div>
                                    <div class="small text-muted"><i class="bi bi-telephone me-1"></i><?= e((string) $o['customer_phone']) ?></div>
                                </td>
                                <td>
                                    <div class="small fw-semibold"><?= e((string) ($o['delivery_zone'] ?? '')) ?></div>
                                    <div class="small text-muted">
                                        <?= e((string) ($o['corridor_point'] ?? '')) ?>
                                        <?php if ($o['distance_km'] !== null): ?>
                                            &middot; <?= e((string) $o['distance_km']) ?> km
                                        <?php endif; ?>
                                    </div>
                                    <?php if (($o['customer_lat'] ?? null) !== null && ($o['customer_lng'] ?? null) !== null): ?>
                                        <a href="https://www.google.com/maps?q=<?= e((string) $o['customer_lat']) ?>,<?= e((string) $o['customer_lng']) ?>"
                                           target="_blank" rel="noopener" class="small text-success fw-semibold text-decoration-none">
                                            <i class="bi bi-geo-alt-fill"></i> Map
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $isPdf    = str_ends_with(strtolower((string) ($o['screenshot_path'] ?? '')), '.pdf');
                                    $hasNid   = !empty($o['national_id_path']);
                                    $nidIsPdf = $hasNid && str_ends_with(strtolower((string) $o['national_id_path']), '.pdf');
                                    ?>
                                    <div class="d-flex flex-wrap gap-1 align-items-center">
                                        <span class="badge text-bg-light border text-dark">
                                            <?= e(strtoupper((string) $o['payment_method'])) ?>
                                        </span>
                                        <a href="<?= e(url('/remote-orders/' . $o['id'] . '/screenshot')) ?>" target="_blank" rel="noopener"
                                           class="btn btn-xs <?= $isPdf ? 'btn-outline-danger' : 'btn-outline-success' ?> fw-bold">
                                            <i class="bi <?= $isPdf ? 'bi-file-earmark-pdf-fill' : 'bi-image' ?> me-1"></i><?= $isPdf ? 'PDF' : 'Photo' ?>
                                        </a>
                                        <?php if ($hasNid): ?>
                                            <a href="<?= e(url('/remote-orders/' . $o['id'] . '/national-id')) ?>" target="_blank" rel="noopener"
                                               class="btn btn-xs <?= $nidIsPdf ? 'btn-outline-danger' : 'btn-outline-primary' ?> fw-bold">
                                                <i class="bi bi-person-vcard me-1"></i>ID
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-end fw-semibold">ETB <?= e(number_format((float) $o['total_amount'], 2)) ?></td>
                                <td class="text-center">
                                    <span class="badge text-bg-<?= e($bColor) ?>"><?= e($bLabel) ?></span>
                                    <?php if (!empty($o['customer_ack_at'])): ?>
                                        <div class="mt-1"><span class="badge text-bg-success-subtle text-success border border-success-subtle"><i class="bi bi-heart-fill text-danger me-1"></i>Thank You</span></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?= e(url('/remote-orders/' . $o['id'])) ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-eye me-1"></i><?= e(t('common.view')) ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
