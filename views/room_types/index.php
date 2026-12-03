<?php

declare(strict_types=1);

/**
 * views/room_types/index.php
 * =========================================================
 * Room types list.
 *
 * Expected variables:
 *   $roomTypes  (array<int,array<string,mixed>>)
 *   $canManage  (bool)
 * =========================================================
 */

$pageTitle = t('room_types.title');
$activeNav = 'room_types';
$bodyClass = 'page-room-types';

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('room_types.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('room_types.title')) ?>
                </li>
            </ol>
        </nav>
    </div>

    <?php if ($canManage): ?>
        <a href="<?= e(url('/room-types/new')) ?>" class="btn btn-success">
            <i class="bi bi-plus-circle me-1"></i><?= e(t('room_types.add')) ?>
        </a>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if ($roomTypes === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-grid-3x3-gap text-muted" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('common.no_results')) ?></p>
                <?php if ($canManage): ?>
                    <a href="<?= e(url('/room-types/new')) ?>" class="btn btn-success mt-3">
                        <i class="bi bi-plus-circle me-1"></i><?= e(t('room_types.add')) ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 90px;"><?= e(t('room_types.code')) ?></th>
                            <th><?= e(t('room_types.name')) ?></th>
                            <th class="text-end" style="width: 120px;"><?= e(t('room_types.base_price')) ?></th>
                            <th class="text-center" style="width: 130px;"><?= e(t('room_types.capacity')) ?></th>
                            <th class="text-end" style="width: 90px;"><?= e(t('nav.rooms')) ?></th>
                            <th class="text-center" style="width: 100px;"><?= e(t('common.status')) ?></th>
                            <th class="text-end" style="width: 200px;"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roomTypes as $rt): ?>
                            <tr>
                                <td>
                                    <span class="badge text-bg-dark fs-6 font-monospace">
                                        <?= e((string) $rt['code']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e((string) $rt['name']) ?></div>
                                    <?php if (!empty($rt['description'])): ?>
                                        <div class="text-muted small text-truncate" style="max-width: 400px;">
                                            <?= e((string) $rt['description']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <span class="fw-semibold">
                                        ETB <?= e(number_format((float) $rt['base_price'], 2)) ?>
                                    </span>
                                </td>
                                <td class="text-center small">
                                    <i class="bi bi-person-fill text-muted"></i>
                                    <?= (int) $rt['capacity_adults'] ?>
                                    <?php if ((int) $rt['capacity_children'] > 0): ?>
                                        <span class="text-muted">·</span>
                                        <i class="bi bi-emoji-smile text-muted"></i>
                                        <?= (int) $rt['capacity_children'] ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <span class="badge text-bg-light border"><?= (int) $rt['room_count'] ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if ((int) $rt['is_active'] === 1): ?>
                                        <span class="badge text-bg-success"><?= e(t('room_types.active')) ?></span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary"><?= e(t('room_types.inactive')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($canManage): ?>
                                        <a href="<?= e(url('/room-types/' . $rt['id'] . '/edit')) ?>"
                                           class="btn btn-sm btn-outline-primary"
                                           title="<?= e(t('common.edit')) ?>">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <?php if ((int) $rt['is_active'] === 1): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#deleteRoomTypeModal"
                                                    data-delete-action="<?= e(url('/room-types/' . $rt['id'] . '/delete')) ?>"
                                                    data-delete-name="<?= e((string) $rt['code']) ?> — <?= e((string) $rt['name']) ?>"
                                                    data-delete-extra="<?= (int) $rt['room_count'] > 0 ? e(t('room_types.cannot_delete_has_rooms')) : '' ?>">
                                                <i class="bi bi-slash-circle"></i>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage && $roomTypes !== []): ?>
    <?php require __DIR__ . '/_delete_modal.php'; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
