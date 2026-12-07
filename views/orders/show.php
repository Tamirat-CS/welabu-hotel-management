<?php

declare(strict_types=1);

/**
 * views/orders/show.php
 * =========================================================
 * Staff Order Inspection: View uploaded CBE/Telebirr payment
 * screenshot, check customer GPS/corridor distance, and update status.
 * =========================================================
 */

/** @var array<string,mixed> $order */
$pageTitle = 'Order ' . (string) ($order['order_no'] ?? '');
$activeNav = 'remote_orders';
$bodyClass = 'page-remote-order-detail';
$canManage = $canManage ?? false;

$st = (string) ($order['status'] ?? 'pending_verification');
$statusBadge = [
    'pending_verification' => ['warning', 'Pending Payment Verification'],
    'verified'             => ['info', 'Payment Verified'],
    'preparing'            => ['primary', 'Preparing Order'],
    'out_for_delivery'     => ['info', 'Out for Delivery'],
    'delivered'            => ['success', 'Delivered'],
    'rejected'             => ['danger', 'Rejected'],
    'cancelled'            => ['secondary', 'Cancelled'],
];
[$bColor, $bLabel] = $statusBadge[$st] ?? ['secondary', $st];

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1 font-monospace"><?= e((string) $order['order_no']) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="<?= e(url('/remote-orders')) ?>"><?= e(t('nav.remote_orders')) ?></a></li>
                <li class="breadcrumb-item active"><?= e((string) $order['order_no']) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <a href="<?= e(url('/remote-orders')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <span class="badge text-bg-<?= e($bColor) ?> fs-6"><?= e($bLabel) ?></span>
    </div>
</div>

<?php if (!empty($order['customer_ack_at'])):
    $ackRec = match ((string) ($order['customer_ack_recipient'] ?? 'both')) {
        'admin'   => 'Admin',
        'manager' => 'Manager',
        default   => 'Admin & Manager',
    };
?>
    <div class="alert alert-success border-success shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <div class="fw-bold"><i class="bi bi-heart-fill text-danger me-1"></i>Customer Delivery Thank-You (Sent to <?= e($ackRec) ?>)</div>
            <div class="small mt-1">&ldquo;<?= e((string) ($order['customer_ack_message'] ?? '')) ?>&rdquo;</div>
        </div>
        <span class="badge text-bg-success"><?= e(ago((string) $order['customer_ack_at'])) ?></span>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white"><h2 class="h6 mb-0"><i class="bi bi-person-lines-fill me-2 text-success"></i>Customer &amp; Delivery Location</h2></div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4">Customer</dt>
                    <dd class="col-sm-8 fw-semibold"><?= e((string) $order['customer_name']) ?></dd>
                    <dt class="col-sm-4">Phone</dt>
                    <dd class="col-sm-8"><a href="tel:<?= e((string) $order['customer_phone']) ?>"><?= e((string) $order['customer_phone']) ?></a></dd>
                    <?php if (!empty($order['customer_email'])): ?>
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8"><?= e((string) $order['customer_email']) ?></dd>
                    <?php endif; ?>
                    <dt class="col-sm-4">Delivery Zone</dt>
                    <dd class="col-sm-8 fw-semibold text-success"><?= e((string) ($order['delivery_zone'] ?? '')) ?></dd>
                    <dt class="col-sm-4">Corridor Point</dt>
                    <dd class="col-sm-8"><?= e((string) ($order['corridor_point'] ?? '')) ?> (<?= e((string) ($order['distance_km'] ?? '0')) ?> km)</dd>
                    <dt class="col-sm-4">Address / Landmark</dt>
                    <dd class="col-sm-8"><?= e((string) ($order['delivery_address'] ?? '')) ?></dd>
                    <?php if ($order['customer_lat'] !== null && $order['customer_lng'] !== null): ?>
                        <dt class="col-sm-4">Map Coordinates</dt>
                        <dd class="col-sm-8">
                            <code><?= e((string) $order['customer_lat']) ?>, <?= e((string) $order['customer_lng']) ?></code>
                            <a class="ms-2 btn btn-sm btn-outline-success py-0 px-2"
                               href="https://www.google.com/maps?q=<?= e((string) $order['customer_lat']) ?>,<?= e((string) $order['customer_lng']) ?>"
                               target="_blank" rel="noopener">
                                <i class="bi bi-geo-alt me-1"></i>Open Map
                            </a>
                        </dd>
                    <?php endif; ?>
                    <?php if (!empty($order['notes'])): ?>
                        <dt class="col-sm-4">Notes</dt>
                        <dd class="col-sm-8"><?= e((string) $order['notes']) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white"><h2 class="h6 mb-0"><i class="bi bi-bag me-2 text-success"></i>Ordered Items</h2></div>
            <div class="card-body p-0">
                <table class="table align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Service / Item</th>
                            <th class="text-end">Unit Price</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (($order['items'] ?? []) as $it): ?>
                            <tr>
                                <td><?= e((string) $it['item_name']) ?></td>
                                <td class="text-end">ETB <?= e(number_format((float) $it['unit_price'], 2)) ?></td>
                                <td class="text-center"><?= (int) $it['quantity'] ?></td>
                                <td class="text-end fw-semibold">ETB <?= e(number_format((float) $it['line_total'], 2)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td colspan="3" class="text-end text-muted">Subtotal</td>
                            <td class="text-end">ETB <?= e(number_format((float) $order['subtotal'], 2)) ?></td>
                        </tr>
                        <tr>
                            <td colspan="3" class="text-end text-muted">Delivery Fee</td>
                            <td class="text-end">ETB <?= e(number_format((float) $order['delivery_fee'], 2)) ?></td>
                        </tr>
                        <tr class="table-light">
                            <td colspan="3" class="text-end fw-bold">Grand Total</td>
                            <td class="text-end fw-bold text-success">ETB <?= e(number_format((float) $order['total_amount'], 2)) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0"><i class="bi bi-receipt-cutoff me-2 text-success"></i>Payment Proof</h2>
                <span class="badge text-bg-dark"><?= e(strtoupper((string) $order['payment_method'])) ?></span>
            </div>
            <div class="card-body text-center">
                <div class="small text-muted mb-2">
                    Paid to Account: <strong class="font-monospace text-dark"><?= e((string) $order['payment_account']) ?></strong>
                    <?php if (!empty($order['payment_reference'])): ?>
                        <br>Ref: <strong class="font-monospace"><?= e((string) $order['payment_reference']) ?></strong>
                    <?php endif; ?>
                </div>
                <?php
                $shotUrl = url('/remote-orders/' . $order['id'] . '/screenshot');
                $isPdf   = str_ends_with(strtolower((string) ($order['screenshot_path'] ?? '')), '.pdf');
                ?>
                <?php if ($isPdf): ?>
                    <div class="border rounded p-3 bg-light mb-3">
                        <i class="bi bi-file-earmark-pdf-fill text-danger" style="font-size:2.4rem;"></i>
                        <div class="small fw-semibold mt-1 mb-2">PDF Payment Receipt</div>
                        <iframe src="<?= e($shotUrl) ?>" title="Payment PDF Receipt"
                                class="w-100 rounded border bg-white mb-2" style="height:300px;"></iframe>
                        <a href="<?= e($shotUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Open Full PDF Receipt
                        </a>
                    </div>
                <?php else: ?>
                    <a href="<?= e($shotUrl) ?>" target="_blank" rel="noopener">
                        <img src="<?= e($shotUrl) ?>"
                             alt="Customer Payment Receipt"
                             class="img-fluid rounded border shadow-sm mb-3"
                             style="max-height:360px;object-fit:contain;">
                    </a>
                <?php endif; ?>

                <?php if ($canManage): ?>
                    <div class="d-grid gap-2 text-start">
                        <?php foreach ([
                            'verified'         => ['success', 'bi-check2-circle', 'Verify Payment'],
                            'preparing'        => ['primary', 'bi-fire', 'Mark Preparing'],
                            'out_for_delivery' => ['info', 'bi-truck', 'Out for Delivery (Tulu Bolo / Asgori-Waliso)'],
                            'delivered'        => ['success', 'bi-bag-check-fill', 'Mark Delivered / Completed'],
                        ] as $nextSt => [$btnCls, $ico, $btnLabel]):
                            if ($st === $nextSt) continue;
                        ?>
                            <form method="post" action="<?= e(url('/remote-orders/' . $order['id'] . '/status')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="status" value="<?= e($nextSt) ?>">
                                <button type="submit" class="btn btn-<?= e($btnCls) ?> btn-sm w-100">
                                    <i class="bi <?= e($ico) ?> me-1"></i><?= e($btnLabel) ?>
                                </button>
                            </form>
                        <?php endforeach; ?>

                        <?php if ($st !== 'rejected' && $st !== 'delivered'): ?>
                            <form method="post" action="<?= e(url('/remote-orders/' . $order['id'] . '/status')) ?>" class="mt-2 border-top pt-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="status" value="rejected">
                                <div class="input-group input-group-sm">
                                    <input type="text" name="reason" class="form-control" placeholder="Rejection reason (optional)">
                                    <button type="submit" class="btn btn-outline-danger">Reject</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($order['national_id_path'])):
            $nidUrl   = url('/remote-orders/' . $order['id'] . '/national-id');
            $nidIsPdf = str_ends_with(strtolower((string) ($order['national_id_path'] ?? '')), '.pdf');
        ?>
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                    <h2 class="h6 text-white fw-bold mb-0"><i class="bi bi-person-vcard-fill text-warning me-2"></i>Customer National ID</h2>
                    <span class="badge text-bg-warning text-dark fw-bold"><?= $nidIsPdf ? 'PDF' : 'Photo' ?></span>
                </div>
                <div class="card-body text-center">
                    <?php if ($nidIsPdf): ?>
                        <iframe src="<?= e($nidUrl) ?>" title="Customer National ID PDF"
                                class="w-100 rounded border bg-white mb-2" style="height:260px;"></iframe>
                        <a href="<?= e($nidUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-danger fw-bold">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Open Full National ID PDF
                        </a>
                    <?php else: ?>
                        <a href="<?= e($nidUrl) ?>" target="_blank" rel="noopener">
                            <img src="<?= e($nidUrl) ?>"
                                 alt="Customer National ID"
                                 class="img-fluid rounded border shadow-sm mb-2"
                                 style="max-height:280px;object-fit:contain;">
                        </a>
                        <div>
                            <a href="<?= e($nidUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success fw-bold">
                                <i class="bi bi-box-arrow-up-right me-1"></i>Open Full National ID
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
