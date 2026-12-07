<?php

declare(strict_types=1);

/**
 * views/dashboard/partials/customer_thank_yous_list.php
 * Displays delivered-order customer thank-you messages addressed to Admin / Manager.
 *
 * Expected variable:
 *   $thankYous (array<int,array<string,mixed>>)
 */

$thankYous = $thankYous ?? [];
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3">
        <h3 class="h6 text-uppercase text-white fw-bold mb-0">
            <i class="bi bi-chat-heart-fill text-warning me-2"></i>
            Customer Delivery Confirmations &amp; Thank-You Notes
        </h3>
        <span class="badge text-bg-warning text-dark fw-bold"><?= count($thankYous) ?> received</span>
    </div>
    <div class="card-body">
        <?php if ($thankYous === []): ?>
            <p class="text-muted small mb-0">
                <i class="bi bi-info-circle me-1"></i>When customers mark delivered orders as met and send a thank-you note to Admin or Manager, it will appear here.
            </p>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($thankYous as $ty):
                    $rec = (string) ($ty['customer_ack_recipient'] ?? 'both');
                    $recLabel = match ($rec) {
                        'admin'   => 'To Admin',
                        'manager' => 'To Manager',
                        default   => 'To Admin & Manager',
                    };
                ?>
                    <div class="col-md-6">
                        <div class="p-3 rounded-3 border border-success-subtle bg-success-subtle h-100 d-flex flex-column justify-content-between gap-2">
                            <div>
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                                    <span class="fw-bold text-dark">
                                        <i class="bi bi-person-check-fill text-success me-1"></i>
                                        <?= e((string) ($ty['customer_name'] ?? '')) ?>
                                    </span>
                                    <span class="badge text-bg-success"><?= e($recLabel) ?></span>
                                </div>
                                <div class="small text-muted mb-2">
                                    <span class="font-monospace fw-semibold text-success"><?= e((string) ($ty['order_no'] ?? '')) ?></span>
                                    &middot; <?= e(ago((string) ($ty['customer_ack_at'] ?? ''))) ?>
                                </div>
                                <div class="p-2 rounded bg-white border small fw-semibold text-dark">
                                    &ldquo;<?= e((string) ($ty['customer_ack_message'] ?? '')) ?>&rdquo;
                                </div>
                            </div>
                            <div class="d-flex justify-content-end">
                                <a href="<?= e(url('/remote-orders/' . (int) ($ty['id'] ?? 0))) ?>" class="btn btn-xs btn-success text-white fw-bold">
                                    <i class="bi bi-eye me-1"></i>View Order
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
