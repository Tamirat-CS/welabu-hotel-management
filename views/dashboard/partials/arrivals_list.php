<?php

declare(strict_types=1);

/**
 * views/dashboard/partials/arrivals_list.php
 *
 * Expected variables:
 *   $arrivals  (array<int,array<string,mixed>>)
 *   $listTitle (string)  optional heading (defaults to 'Today's Arrivals')
 */

$arrivals  = $arrivals ?? [];
$listTitle = $listTitle ?? t('dashboard.today_arrivals');
?>
<div class="card border-0 shadow-sm h-100">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
        <h3 class="h6 text-uppercase text-white fw-bold mb-0">
            <i class="bi bi-box-arrow-in-right text-warning me-2"></i>
            <?= e($listTitle) ?>
        </h3>
        <span class="badge text-bg-success rounded-pill"><?= count($arrivals) ?></span>
    </div>
    <div class="card-body">

        <?php if ($arrivals === []): ?>
            <div class="text-center py-4">
    <i class="bi bi-calendar-x text-muted" style="font-size:2rem;"></i>
    <p class="text-muted small mb-0 mt-2"><?= e(t('dashboard.no_arrivals')) ?></p>
</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="text-muted small">
                        <tr>
                            <th><?= e(t('reservations.no')) ?></th>
                            <th><?= e(t('guests.title')) ?></th>
                            <th><?= e(t('rooms.room_number')) ?></th>
                            <th class="text-end"><?= e(t('common.status')) ?></th>
                            <th class="text-end"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($arrivals as $a): ?>
                            <tr>
                                <td class="small">
                                    <a class="fw-semibold text-decoration-none text-success" href="<?= e(url('/reservations/' . (int) $a['id'])) ?>">
                                        <?= e((string) $a['reservation_no']) ?>
                                    </a>
                                </td>
                                <td class="small">
                                    <a class="text-dark text-decoration-none" href="<?= e(url('/guests/' . (int) $a['guest_id'])) ?>">
                                        <?= e(trim((string) $a['given_name'] . ' ' . (string) $a['father_name'])) ?>
                                    </a>
                                </td>
                                <td class="small">
                                    <span class="badge text-bg-light border">
                                        <?= e((string) $a['room_number']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <span class="badge text-bg-warning">
                                        <?= e(t('reservations.status.' . $a['status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a class="btn btn-xs btn-outline-success py-0 px-2 small" href="<?= e(url('/reservations/' . (int) $a['id'])) ?>">
                                        <?= e(t('common.view')) ?>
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
