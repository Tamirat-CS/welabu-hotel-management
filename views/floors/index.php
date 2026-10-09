<?php

declare(strict_types=1);

/**
 * views/floors/index.php
 * =========================================================
 * Floors list.
 *
 * Expected variables:
 *   $floors     (array<int,array<string,mixed>>)
 *   $canCreate  (bool)
 *   $canEdit    (bool)
 *   $canDelete  (bool)
 * =========================================================
 */

$pageTitle  = t('floors.title');
$activeNav  = 'floors';
$bodyClass  = 'page-floors';

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('floors.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('floors.title')) ?>
                </li>
            </ol>
        </nav>
    </div>

    <?php if ($canCreate): ?>
        <a href="<?= e(url('/floors/new')) ?>" class="btn btn-success">
            <i class="bi bi-plus-circle me-1"></i><?= e(t('floors.add')) ?>
        </a>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if ($floors === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-building text-muted" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('common.no_results')) ?></p>
                <?php if ($canCreate): ?>
                    <a href="<?= e(url('/floors/new')) ?>" class="btn btn-success mt-3">
                        <i class="bi bi-plus-circle me-1"></i><?= e(t('floors.add')) ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 100px;"><?= e(t('floors.number')) ?></th>
                            <th><?= e(t('floors.name')) ?></th>
                            <th class="text-end" style="width: 100px;"><?= e(t('nav.rooms')) ?></th>
                            <th class="text-end" style="width: 200px;"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($floors as $floor): ?>
                            <tr>
                                <td>
                                    <span class="badge text-bg-success fs-6">
                                        <?= e((string) $floor['floor_number']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="fw-semibold">
                                        <?= e((string) ($floor['name'] ?? '')) ?>
                                    </span>
                                    <?php if (empty($floor['name'])): ?>
                                        <span class="text-muted small">(<?= e(t('common.none')) ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <span class="badge text-bg-light border"><?= (int) $floor['room_count'] ?></span>
                                </td>
                                <td class="text-end">
                                    <?php if ($canEdit): ?>
                                        <a href="<?= e(url('/floors/' . $floor['id'] . '/edit')) ?>"
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($canDelete): ?>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteFloorModal"
                                                data-delete-action="<?= e(url('/floors/' . $floor['id'] . '/delete')) ?>"
                                                data-delete-name="<?= e((string) $floor['floor_number']) ?><?= $floor['name'] ? ' — ' . e((string) $floor['name']) : '' ?>"
                                                data-delete-extra="<?= (int) $floor['room_count'] > 0 ? e(t('floors.cannot_delete_has_rooms')) : '' ?>">
                                            <i class="bi bi-trash"></i>
                                        </button>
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

<?php if ($canDelete && $floors !== []): ?>
    <?php require __DIR__ . '/_delete_modal.php'; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
