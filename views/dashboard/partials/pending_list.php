<?php

declare(strict_types=1);

/**
 * views/dashboard/partials/pending_list.php
 *
 * Expected variables:
 *   $pending  (array<int,array<string,mixed>>)
 */

$pending = $pending ?? [];
?>
<div class="card border-0 shadow-sm h-100">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
        <h3 class="h6 text-uppercase text-white fw-bold mb-0">
            <i class="bi bi-hourglass-split text-warning me-2"></i>
            <?= e(t('dashboard.pending_reservations')) ?>
        </h3>
        <span class="badge text-bg-warning text-dark rounded-pill fw-bold"><?= count($pending) ?></span>
    </div>
    <div class="card-body">

        <?php if ($pending === []): ?>
           <div class="text-center py-4">
    <i class="bi bi-hourglass text-muted" style="font-size:2rem;"></i>
    <p class="text-muted small mb-0 mt-2"><?= e(t('dashboard.no_pending')) ?></p>
</div>
        <?php else: ?>
            <ul class="list-unstyled mb-0">
                <?php foreach ($pending as $p): ?>
                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <div class="small">
                            <div class="fw-semibold">
                                <a class="text-dark text-decoration-none" href="<?= e(url('/reservations/' . (int) $p['id'])) ?>">
                                    <?= e(trim((string) $p['given_name'] . ' ' . (string) $p['father_name'])) ?>
                                </a>
                            </div>
                            <div class="text-muted">
                                <a class="text-decoration-none text-muted" href="<?= e(url('/reservations/' . (int) $p['id'])) ?>">
                                    <?= e((string) $p['reservation_no']) ?>
                                </a>
                                &middot;
                                <?= e(t('rooms.room_number')) ?> <?= e((string) $p['room_number']) ?>
                            </div>
                        </div>
                        <div class="small text-end">
                            <div class="fw-semibold"><?= e((string) $p['check_in_date']) ?></div>
                            <div class="text-muted mb-1"><?= e(number_format((float) $p['total_amount'], 2)) ?> ETB</div>
                            <a class="btn btn-xs btn-warning text-dark fw-bold" href="<?= e(url('/reservations/' . (int) $p['id'])) ?>">
                                <i class="bi bi-eye-fill me-1"></i><?= e(t('common.view')) ?>
                            </a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
