<?php

declare(strict_types=1);

/**
 * views/dashboard/partials/remote_orders_list.php
 * =========================================================
 * Live incoming customer remote orders & service delivery
 * tracker for Manager, Admin, and Receptionist dashboards.
 * =========================================================
 */

$roSummary  = $remoteOrders ?? ['total' => 0, 'pending' => 0, 'active_delivery' => 0, 'delivered' => 0, 'recent' => []];
$roRecent   = $roSummary['recent'] ?? [];
$canManage  = \App\Core\Auth::can('remote_orders.manage');

$statusBadge = [
    'pending_verification' => ['warning', 'Pending Receipt'],
    'verified'             => ['info', 'Verified'],
    'preparing'            => ['primary', 'Preparing'],
    'out_for_delivery'     => ['info', 'Out for Delivery'],
    'delivered'            => ['success', 'Delivered'],
    'rejected'             => ['danger', 'Rejected'],
    'cancelled'            => ['secondary', 'Cancelled'],
];
?>
<div class="card border-0 shadow-sm mb-4 remote-orders-dashboard-card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h3 class="h6 text-uppercase mb-0">
                <i class="bi bi-bag-heart-fill text-success me-1"></i>
                Incoming Customer Service Orders (Tulu Bolo &amp; Asgori&ndash;Waliso)
            </h3>
            <span class="badge text-bg-warning"><?= (int) ($roSummary['pending'] ?? 0) ?> pending verification</span>
            <span class="badge text-bg-info"><?= (int) ($roSummary['active_delivery'] ?? 0) ?> in progress</span>
            <span class="badge text-bg-success"><?= (int) ($roSummary['delivered'] ?? 0) ?> delivered</span>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= e(url('/remote-orders')) ?>" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-grid me-1"></i><?= e(t('dashboard.view_all')) ?> (<?= (int) ($roSummary['total'] ?? 0) ?>)
            </a>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if ($roRecent === []): ?>
            <div class="text-center py-4 px-3">
                <i class="bi bi-bag-check text-muted" style="font-size:2rem;"></i>
                <p class="text-muted small mb-0 mt-2">No remote customer orders yet.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Order #</th>
                            <th>Customer &amp; Contact</th>
                            <th>Location (Corridor)</th>
                            <th>Payment &amp; Receipt</th>
                            <th class="text-end">Total</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Quick Track &amp; Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roRecent as $o):
                            $st   = (string) ($o['status'] ?? 'pending_verification');
                            $isPdf = str_ends_with(strtolower((string) ($o['screenshot_path'] ?? '')), '.pdf');
                            [$bColor, $bLabel] = $statusBadge[$st] ?? ['secondary', $st];
                        ?>
                            <tr>
                                <td>
                                    <a href="<?= e(url('/remote-orders/' . (int) $o['id'])) ?>" class="fw-bold font-monospace text-success">
                                        <?= e((string) $o['order_no']) ?>
                                    </a>
                                    <div class="small text-muted"><?= e(ago((string) $o['created_at'])) ?> &middot; <?= (int) ($o['item_count'] ?? 1) ?> item(s)</div>
                                </td>
                                <td class="small">
                                    <div class="fw-semibold"><?= e((string) $o['customer_name']) ?></div>
                                    <div class="text-muted"><i class="bi bi-telephone me-1"></i><?= e((string) $o['customer_phone']) ?></div>
                                    <?php if (!empty($o['customer_email'])): ?>
                                        <div class="text-muted" style="font-size:.75rem;"><i class="bi bi-envelope me-1"></i><?= e((string) $o['customer_email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <div class="fw-semibold"><?= e((string) ($o['delivery_zone'] ?? '')) ?></div>
                                    <div class="text-muted"><?= e((string) ($o['corridor_point'] ?? '')) ?><?= $o['distance_km'] !== null ? ' &middot; ' . e((string) $o['distance_km']) . ' km' : '' ?></div>
                                </td>
                                <td class="small">
                                    <span class="badge text-bg-light border"><?= e(strtoupper((string) $o['payment_method'])) ?></span>
                                    <a href="<?= e(url('/remote-orders/' . (int) $o['id'] . '/screenshot')) ?>" target="_blank" rel="noopener"
                                       class="ms-1 fw-semibold <?= $isPdf ? 'text-danger' : 'text-success' ?>">
                                        <i class="bi <?= $isPdf ? 'bi-file-earmark-pdf-fill' : 'bi-image' ?> me-1"></i><?= $isPdf ? 'PDF' : 'Photo' ?>
                                    </a>
                                </td>
                                <td class="text-end fw-bold">ETB <?= e(number_format((float) $o['total_amount'], 2)) ?></td>
                                <td class="text-center"><span class="badge text-bg-<?= e($bColor) ?>"><?= e($bLabel) ?></span></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                        <?php if ($canManage && $st === 'pending_verification'): ?>
                                            <form method="post" action="<?= e(url('/remote-orders/' . (int) $o['id'] . '/status')) ?>" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="status" value="verified">
                                                <input type="hidden" name="return_to" value="/dashboard">
                                                <button type="submit" class="btn btn-xs btn-success" title="Verify Payment">
                                                    <i class="bi bi-check2-circle"></i> Verify
                                                </button>
                                            </form>
                                        <?php elseif ($canManage && $st === 'verified'): ?>
                                            <form method="post" action="<?= e(url('/remote-orders/' . (int) $o['id'] . '/status')) ?>" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="status" value="preparing">
                                                <input type="hidden" name="return_to" value="/dashboard">
                                                <button type="submit" class="btn btn-xs btn-primary" title="Prepare Service">
                                                    <i class="bi bi-fire"></i> Prepare
                                                </button>
                                            </form>
                                        <?php elseif ($canManage && in_array($st, ['preparing', 'out_for_delivery'], true)): ?>
                                            <form method="post" action="<?= e(url('/remote-orders/' . (int) $o['id'] . '/status')) ?>" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="status" value="<?= $st === 'preparing' ? 'out_for_delivery' : 'delivered' ?>">
                                                <input type="hidden" name="return_to" value="/dashboard">
                                                <button type="submit" class="btn btn-xs btn-<?= $st === 'preparing' ? 'info' : 'success' ?>">
                                                    <i class="bi bi-truck"></i> <?= $st === 'preparing' ? 'Dispatch' : 'Deliver' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <a href="<?= e(url('/remote-orders/' . (int) $o['id'])) ?>" class="btn btn-xs btn-outline-primary">
                                            <i class="bi bi-eye"></i> Inspect
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
