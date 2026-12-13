<?php

declare(strict_types=1);

/**
 * views/roles/index.php
 * =========================================================
 * Role list with permission counts.
 *
 * Expected variables:
 *   $roles      (array<int,array<string,mixed>>)  id, code, name,
 *                                                 description, is_system,
 *                                                 permission_count
 *   $canManage  (bool)   can edit permission matrices
 * =========================================================
 */

$pageTitle = t('roles.title');
$activeNav = 'roles';
$bodyClass = 'page-roles';

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('roles.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('roles.title')) ?>
                </li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('/users')) ?>" class="btn btn-sm btn-outline-primary fw-bold">
            <i class="bi bi-people me-1"></i><?= e(t('nav.users')) ?>
        </a>
        <a href="<?= e(url('/dashboard')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-dark text-white py-2 px-3">
        <h2 class="h6 text-white fw-bold mb-0">
            <i class="bi bi-shield-lock-fill text-warning me-2"></i><?= e(t('roles.title')) ?>
        </h2>
    </div>
    <div class="card-body p-0">
        <?php if ($roles === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-shield-lock text-muted" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('common.no_results')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 60px;">#</th>
                            <th style="width: 180px;"><?= e(t('roles.code')) ?></th>
                            <th><?= e(t('roles.name')) ?></th>
                            <th class="text-center" style="width: 160px;"><?= e(t('roles.col_permission_count')) ?></th>
                            <?php if ($canManage): ?>
                                <th class="text-end" style="width: 140px;"><?= e(t('common.actions')) ?></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roles as $r): ?>
                            <tr>
                                <td class="text-muted small"><?= (int) $r['id'] ?></td>
                                <td>
                                    <code class="small"><?= e((string) $r['code']) ?></code>
                                    <?php if (!empty($r['is_system'])): ?>
                                        <span class="badge text-bg-secondary ms-1" title="<?= e(t('roles.warn_system_role')) ?>">
                                            <i class="bi bi-lock-fill"></i>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e((string) $r['name']) ?></div>
                                    <?php if (!empty($r['description'])): ?>
                                        <div class="small text-muted"><?= e((string) $r['description']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-primary">
                                        <?= (int) $r['permission_count'] ?>
                                    </span>
                                </td>
                                <?php if ($canManage): ?>
                                    <td class="text-end">
                                        <a href="<?= e(url('/roles/' . $r['id'])) ?>"
                                           class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-list-check me-1"></i><?= e(t('roles.permissions')) ?>
                                        </a>
                                    </td>
                                <?php endif; ?>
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
