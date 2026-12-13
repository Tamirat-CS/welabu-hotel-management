<?php

declare(strict_types=1);

/**
 * views/dashboard/partials/departures_list.php
 *
 * Expected variables:
 *   $departures  (array<int,array<string,mixed>>)
 *   $listTitle   (string)  optional
 */

$departures = $departures ?? [];
$listTitle  = $listTitle ?? t('dashboard.today_departures');
?>
<div class="card border-0 shadow-sm h-100">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
        <h3 class="h6 text-uppercase text-white fw-bold mb-0">
            <i class="bi bi-box-arrow-right text-warning me-2"></i>
            <?= e($listTitle) ?>
        </h3>
        <span class="badge text-bg-danger rounded-pill"><?= count($departures) ?></span>
    </div>
    <div class="card-body">

        <?php if ($departures === []): ?>
            <div class="text-center py-4">
    <i class="bi bi-calendar-x text-muted" style="font-size:2rem;"></i>
    <p class="text-muted small mb-0 mt-2"><?= e(t('dashboard.no_departures')) ?></p>
</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="text-muted small">
                        <tr>
                            <th><?= e(t('reservations.no')) ?></th>
                            <th><?= e(t('guests.title')) ?></th>
                            <th><?= e(t('rooms.room_number')) ?></th>
                            <th class="text-end"><?= e(t('common.balance')) ?></th>
                            <th class="text-end"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($departures as $d): ?>
                            <tr>
                                <td class="small">
                                    <a class="fw-semibold text-decoration-none text-danger" href="<?= e(url('/reservations/' . (int) $d['id'])) ?>">
                                        <?= e((string) $d['reservation_no']) ?>
                                    </a>
                                </td>
                                <td class="small">
                                    <a class="text-dark text-decoration-none" href="<?= e(url('/guests/' . (int) $d['guest_id'])) ?>">
                                        <?= e(trim((string) $d['given_name'] . ' ' . (string) $d['father_name'])) ?>
                                    </a>
                                </td>
                                <td class="small">
                                    <span class="badge text-bg-light border">
                                        <?= e((string) $d['room_number']) ?>
                                    </span>
                                </td>
                                <td class="small text-end fw-semibold <?= ((float) $d['balance_amount'] > 0.01) ? 'text-danger' : 'text-success' ?>">
                                    <?= e(number_format((float) $d['balance_amount'], 2)) ?>
                                </td>
                                <td class="text-end">
                                    <a class="btn btn-xs btn-outline-danger py-0 px-2 small" href="<?= e(url('/reservations/' . (int) $d['id'])) ?>">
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
