<?php

declare(strict_types=1);

/**
 * views/roles/matrix.php
 * =========================================================
 * Permission matrix for a single role.
 *
 * Expected variables:
 *   $role     (array<string,mixed>)   id, code, name, description,
 *                                     is_system, permission_count
 *   $groups   (array<int,array{
 *                key: string,
 *                label_key: string,
 *                permissions: array<int,array{
 *                  code: string,
 *                  description: string,
 *                  granted: bool
 *                }>
 *              }>)
 *   $canManage (bool)
 * =========================================================
 */

$pageTitle = t('roles.matrix_title') . ' — ' . (string) $role['name'];
$activeNav = 'roles';
$bodyClass = 'page-roles page-roles-matrix';

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e((string) $role['name']) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/roles')) ?>"><?= e(t('roles.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('roles.matrix_title')) ?>
                </li>
            </ol>
        </nav>
    </div>
    <div class="text-end small text-muted">
        <code><?= e((string) $role['code']) ?></code>
        <span class="ms-2">
            <i class="bi bi-shield-check"></i>
            <?= (int) $role['permission_count'] ?> <?= e(t('roles.col_permission_count')) ?>
        </span>
    </div>
</div>

<?php if (!empty($role['is_system'])): ?>
    <div class="alert alert-warning d-flex align-items-center" role="alert">
        <i class="bi bi-info-circle me-2"></i>
        <div><?= e(t('roles.warn_system_role')) ?></div>
    </div>
<?php endif; ?>

<?php if ((string) $role['code'] === 'admin'): ?>
    <div class="alert alert-info d-flex align-items-center" role="alert">
        <i class="bi bi-lightbulb me-2"></i>
        <div><?= e(t('roles.legend_note')) ?></div>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url('/roles/' . $role['id'])) ?>" id="matrix-form">
    <?= csrf_field() ?>

    <div class="d-flex justify-content-end gap-2 mb-3">
        <?php if ($canManage): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-matrix-toggle="all">
                <i class="bi bi-check2-square me-1"></i><?= e(t('roles.select_all')) ?>
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-matrix-toggle="none">
                <i class="bi bi-square me-1"></i><?= e(t('roles.select_none')) ?>
            </button>
        <?php endif; ?>
    </div>

    <div class="row g-3">
        <?php foreach ($groups as $gi => $group): ?>
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h2 class="h6 mb-0">
                            <i class="bi bi-folder2-open me-2"></i><?= e(t($group['label_key'])) ?>
                        </h2>
                        <span class="badge text-bg-light text-muted">
                            <?= count($group['permissions']) ?>
                        </span>
                    </div>
                    <div class="card-body py-2">
                        <?php if ($group['permissions'] === []): ?>
                            <p class="text-muted small mb-0"><?= e(t('roles.no_permissions')) ?></p>
                        <?php else: ?>
                            <ul class="list-unstyled mb-0">
                                <?php foreach ($group['permissions'] as $p): ?>
                                    <li class="py-1 border-bottom last-no-border">
                                        <div class="form-check">
                                            <input class="form-check-input matrix-cb"
                                                   type="checkbox"
                                                   name="permissions[]"
                                                   id="cb-<?= e((string) $p['code']) ?>"
                                                   value="<?= e((string) $p['code']) ?>"
                                                   data-module="<?= e((string) $group['key']) ?>"
                                                   <?= $p['granted'] ? 'checked' : '' ?>
                                                   <?= $canManage ? '' : 'disabled' ?>>
                                            <label class="form-check-label d-flex justify-content-between align-items-center w-100"
                                                   for="cb-<?= e((string) $p['code']) ?>">
                                                <span>
                                                    <code class="small"><?= e((string) $p['code']) ?></code>
                                                    <span class="d-block text-muted small"><?= e((string) $p['description']) ?></span>
                                                </span>
                                            </label>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($canManage): ?>
        <div class="d-flex gap-2 flex-wrap mt-3">
            <button type="submit" class="btn btn-success">
                <i class="bi bi-check2-circle me-1"></i><?= e(t('common.save')) ?>
            </button>
            <a href="<?= e(url('/roles')) ?>" class="btn btn-outline-secondary">
                <?= e(t('common.cancel')) ?>
            </a>
        </div>
    <?php endif; ?>
</form>

<style>
    .last-no-border:last-child { border-bottom: 0 !important; }
</style>

<script>
(function () {
    document.querySelectorAll('[data-matrix-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var mode = btn.getAttribute('data-matrix-toggle');
            document.querySelectorAll('#matrix-form .matrix-cb').forEach(function (cb) {
                if (cb.disabled) return;
                cb.checked = (mode === 'all');
            });
        });
    });
})();
</script>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
