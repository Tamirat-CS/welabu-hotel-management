<?php

declare(strict_types=1);

/**
 * views/dashboard/customer.php
 * =========================================================
 * Customer Portal Dashboard:
 *   - Explore all Welabu Hotel Tulu Bolo services & rooms
 *   - Track all personal orders & delivery statuses
 *   - Quick online order buttons with CBE 1000371325836 & Telebirr 0930909214
 * =========================================================
 */

/** @var array<string,mixed> $customer */
/** @var array<int,array<string,mixed>> $myOrders */
/** @var array<int,array<string,mixed>> $catalog */
/** @var array<int,array<string,mixed>> $roomTypes */

$pageTitle = t('customer.dashboard_title');
$activeTab = 'dashboard';

$totalOrders   = count($myOrders);
$pendingOrders = 0;
$activeOrders  = 0;
$doneOrders    = 0;
foreach ($myOrders as $o) {
    $s = (string) ($o['status'] ?? '');
    if ($s === 'pending_verification') $pendingOrders++;
    elseif (in_array($s, ['verified', 'preparing', 'out_for_delivery'], true)) $activeOrders++;
    elseif ($s === 'delivered') $doneOrders++;
}

$statusMeta = [
    'pending_verification' => ['warning', 'Pending Verification', 20],
    'verified'             => ['info', 'Payment Verified', 45],
    'preparing'            => ['primary', 'Preparing Service', 65],
    'out_for_delivery'     => ['info', 'Out for Delivery', 85],
    'delivered'            => ['success', 'Delivered / Complete', 100],
    'rejected'             => ['danger', 'Rejected', 100],
    'cancelled'            => ['secondary', 'Cancelled', 100],
];

$cbeAccount  = (string) service_config('payment.cbe_account', '1000371325836');
$telebirrNum = (string) service_config('payment.telebirr_number', '0930909214');

ob_start();
?>

<!-- Hero Card -->
<div class="card border-0 shadow-sm dashboard-hero mb-4">
    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <div class="hero-hotel-tag">
                <i class="bi bi-geo-alt-fill"></i>
                <?= e((string) setting('hotel.name', 'Welabu Motel')) ?> &middot; <?= e((string) setting('hotel.city', 'Tulu Bolo')) ?>
            </div>
            <h1 class="h4 mb-1"><?= e(t('dashboard.welcome', ['name' => (string) ($customer['full_name'] ?? '')])) ?></h1>
            <p class="text-muted mb-2 small">
                <i class="bi bi-truck me-1"></i>Asgori &harr; Tulu Bolo &harr; Waliso Delivery &middot;
                CBE <strong><?= e($cbeAccount) ?></strong> &middot; Telebirr <strong><?= e($telebirrNum) ?></strong>
            </p>
            <div class="d-flex gap-2 flex-wrap">
                <a href="<?= e(url('/order')) ?>" class="btn btn-sm btn-warning text-dark fw-bold">
                    <i class="bi bi-bag-plus-fill me-1"></i><?= e(t('orders.order_now_btn')) ?>
                </a>
                <a href="<?= e(url('/order/track')) ?>" class="btn btn-sm btn-light text-dark fw-bold">
                    <i class="bi bi-search text-success me-1"></i><?= e(t('orders.track_order')) ?>
                </a>
                <a href="<?= e(url('/customer/profile')) ?>" class="btn btn-sm btn-outline-light fw-bold">
                    <i class="bi bi-envelope-at me-1"></i><?= e(t('customer.edit_profile')) ?>
                </a>
            </div>
        </div>
        <div class="d-flex flex-column align-items-start align-items-md-end gap-2">
            <?php $devBrandVariant = 'dark'; require BASE_PATH . '/views/partials/developer_brand.php'; ?>
            <span class="badge text-bg-success"><i class="bi bi-person-check me-1"></i>Customer Account</span>
        </div>
    </div>
</div>

<!-- 4 Colored KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-body">
                <div class="kpi-label">My Total Orders</div>
                <div class="kpi-value"><?= $totalOrders ?></div>
                <div class="kpi-hint">All time orders</div>
            </div>
            <span class="kpi-badge text-bg-primary"><i class="bi bi-bag-check"></i></span>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-body">
                <div class="kpi-label">Pending Check</div>
                <div class="kpi-value"><?= $pendingOrders ?></div>
                <div class="kpi-hint">Receipt verification</div>
            </div>
            <span class="kpi-badge text-bg-warning"><i class="bi bi-hourglass-split"></i></span>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-body">
                <div class="kpi-label">Preparing / On Way</div>
                <div class="kpi-value"><?= $activeOrders ?></div>
                <div class="kpi-hint">Tulu Bolo &amp; corridor</div>
            </div>
            <span class="kpi-badge text-bg-info"><i class="bi bi-truck"></i></span>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-body">
                <div class="kpi-label">Completed</div>
                <div class="kpi-value"><?= $doneOrders ?></div>
                <div class="kpi-hint">Delivered services</div>
            </div>
            <span class="kpi-badge text-bg-success"><i class="bi bi-check2-all"></i></span>
        </div>
    </div>
</div>

<!-- My Orders Live Tracker -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3">
        <h2 class="h6 text-white fw-bold mb-0">
            <i class="bi bi-list-check text-warning me-2"></i><?= e(t('customer.my_orders_heading')) ?>
        </h2>
        <a href="<?= e(url('/order')) ?>" class="btn btn-xs btn-warning text-dark fw-bold">
            <i class="bi bi-plus-circle me-1"></i><?= e(t('orders.new_order')) ?>
        </a>
    </div>
    <div class="card-body p-0">
        <?php if ($myOrders === []): ?>
            <div class="text-center py-5 px-3">
                <i class="bi bi-bag-heart text-success" style="font-size:2.6rem;opacity:.65;"></i>
                <p class="text-muted mt-2 mb-3">You haven't placed an order yet. Order food, room service, or delivery anywhere in Tulu Bolo &amp; Asgori&ndash;Waliso!</p>
                <a href="<?= e(url('/order')) ?>" class="btn btn-success btn-sm">
                    <i class="bi bi-bag-plus me-1"></i><?= e(t('orders.order_now_btn')) ?>
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Order #</th>
                            <th>Ordered Services</th>
                            <th>Delivery / Location</th>
                            <th>Payment</th>
                            <th class="text-end">Total</th>
                            <th>Progress &amp; Status</th>
                            <th class="text-end">Track</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($myOrders as $o):
                            $st = (string) ($o['status'] ?? 'pending_verification');
                            [$bColor, $bLabel, $pct] = $statusMeta[$st] ?? ['secondary', $st, 25];
                        ?>
                            <tr>
                                <td>
                                    <div class="fw-bold font-monospace text-success"><?= e((string) $o['order_no']) ?></div>
                                    <div class="small text-muted"><?= e(ago((string) $o['created_at'])) ?></div>
                                </td>
                                <td class="small">
                                    <?php foreach (($o['items'] ?? []) as $idx => $it):
                                        if ($idx > 0) echo '<br>';
                                    ?>
                                        <strong><?= (int) $it['quantity'] ?>&times;</strong> <?= e((string) $it['item_name']) ?>
                                    <?php endforeach; ?>
                                </td>
                                <td class="small">
                                    <div class="fw-semibold"><?= e((string) ($o['delivery_zone'] ?? '')) ?></div>
                                    <div class="text-muted"><?= e((string) ($o['corridor_point'] ?? '')) ?></div>
                                </td>
                                <td class="small">
                                    <span class="badge text-bg-light border"><?= e(strtoupper((string) $o['payment_method'])) ?></span>
                                    <?php if (!empty($o['national_id_path'])): ?>
                                        <span class="badge text-bg-success-subtle text-success border border-success-subtle">National ID</span>
                                    <?php endif; ?>
                                    <div class="text-muted font-monospace" style="font-size:.75rem;"><?= e((string) $o['payment_account']) ?></div>
                                </td>
                                <td class="text-end fw-bold">ETB <?= e(number_format((float) $o['total_amount'], 2)) ?></td>
                                <td style="min-width:220px;">
                                    <span class="badge text-bg-<?= e($bColor) ?> mb-1"><?= e($bLabel) ?></span>
                                    <div class="progress" style="height:6px;">
                                        <div class="progress-bar bg-<?= e($bColor) ?>" style="width: <?= (int) $pct ?>%;"></div>
                                    </div>
                                    <?php if ($st === 'rejected' && !empty($o['rejection_reason'])): ?>
                                        <div class="small text-danger mt-1"><?= e((string) $o['rejection_reason']) ?></div>
                                    <?php endif; ?>
                                    <?php
                                    $tyOrder    = $o;
                                    $tyReturnTo = '/customer/dashboard';
                                    $tyPhone    = (string) ($customer['phone'] ?? '');
                                    $tyCompact  = true;
                                    require BASE_PATH . '/views/orders/partials/thank_you_box.php';
                                    ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?= e(url('/order/track?order_no=' . urlencode((string) $o['order_no']) . '&phone=' . urlencode((string) $o['customer_phone']))) ?>"
                                       class="btn btn-sm btn-primary fw-bold">
                                        <i class="bi bi-search me-1"></i>Track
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

<!-- Hotel Services & Rooms Explorer -->
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
                <h2 class="h6 text-white fw-bold mb-0"><i class="bi bi-stars text-warning me-2"></i><?= e(t('customer.all_services_catalog')) ?></h2>
                <a href="<?= e(url('/order')) ?>" class="btn btn-xs btn-warning text-dark fw-bold">Order Any Service</a>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <?php foreach ($catalog as $svc): ?>
                        <div class="col-md-6">
                            <div class="service-catalog-card">
                                <?php if (!empty($svc['image_path'])): ?>
                                    <img src="<?= e(url('/services/' . (int) $svc['id'] . '/image')) ?>"
                                         alt="<?= e((string) $svc['name']) ?>"
                                         class="w-100 rounded mb-2"
                                         style="height:110px;object-fit:cover;">
                                <?php endif; ?>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div class="fw-bold text-dark"><?= e((string) $svc['name']) ?></div>
                                    <span class="badge text-bg-success flex-shrink-0">ETB <?= e(number_format((float) $svc['price'], 2)) ?></span>
                                </div>
                                <p class="small text-muted mb-2"><?= e((string) ($svc['description'] ?? '')) ?></p>
                                <a href="<?= e(url('/order?service=' . (int) $svc['id'])) ?>" class="btn btn-xs btn-success text-white fw-bold mt-auto">
                                    <i class="bi bi-cart-plus me-1"></i>Order Service
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white py-2 px-3">
                <h2 class="h6 text-white fw-bold mb-0"><i class="bi bi-door-open-fill text-warning me-2"></i><?= e(t('customer.rooms_rates_title')) ?></h2>
            </div>
            <div class="card-body">
                <ul class="list-unstyled mb-0">
                    <?php foreach ($roomTypes as $rt): ?>
                        <li class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <div>
                                <div class="fw-semibold"><?= e((string) $rt['name']) ?></div>
                                <div class="small text-muted">
                                    <?= (int) $rt['capacity_adults'] ?> Adults &middot; <?= (int) $rt['capacity_children'] ?> Children
                                </div>
                            </div>
                            <div class="text-end">
                                <div class="fw-bold text-success">ETB <?= e(number_format((float) $rt['base_price'], 2)) ?>/night</div>
                                <span class="badge text-bg-<?= (int) $rt['available_count'] > 0 ? 'info' : 'secondary' ?>">
                                    <?= (int) $rt['available_count'] ?> available
                                </span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/customer.php';
