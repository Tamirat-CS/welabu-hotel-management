<?php

declare(strict_types=1);

/**
 * views/users/index.php
 * =========================================================
 * User list — search + role filter + active filter.
 *
 * Expected variables:
 *   $users    (array<int,array<string,mixed>>)
 *   $roles    (array<int,array<string,mixed>>)   id, code, name
 *   $filters  (array{q:string, role_id:int, is_active:?int})
 *   $canCreate (bool)
 *   $canUpdate (bool)
 *   $canDelete (bool)
 *   $currentUserId (int)
 * =========================================================
 */

$pageTitle = t('users.title');
$activeNav = 'users';
$bodyClass = 'page-users';

$q          = (string) ($filters['q'] ?? '');
$filterRole = (int) ($filters['role_id'] ?? 0);
$filterActive = $filters['is_active'] ?? null;

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('users.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('users.title')) ?>
                </li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('/dashboard')) ?>" class="btn btn-outline-secondary fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <?php if (!empty($canViewAudit)): ?>
            <a href="<?= e(url('/audit')) ?>" class="btn btn-outline-dark fw-bold">
                <i class="bi bi-journal-text me-1"></i><?= e(t('nav.audit')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <a href="<?= e(url('/users/new')) ?>" class="btn btn-success fw-bold">
                <i class="bi bi-person-plus me-1"></i><?= e(t('users.add')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Role Takers Summary Cards -->
<?php $ss = $staffStats ?? ['total' => count($users), 'active' => 0, 'inactive' => 0, 'customers' => count($customers ?? [])]; ?>
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold"><?= e(t('users.stat_staff_total')) ?></div>
                    <div class="h4 fw-bold mb-0"><?= (int) $ss['total'] ?></div>
                </div>
                <i class="bi bi-people-fill fs-3 text-primary"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold"><?= e(t('users.status_active')) ?></div>
                    <div class="h4 fw-bold mb-0 text-success"><?= (int) $ss['active'] ?></div>
                </div>
                <i class="bi bi-person-check-fill fs-3 text-success"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold"><?= e(t('users.stat_inactive_left')) ?></div>
                    <div class="h4 fw-bold mb-0 text-warning"><?= (int) $ss['inactive'] ?></div>
                </div>
                <i class="bi bi-person-dash-fill fs-3 text-warning"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold"><?= e(t('users.stat_customers')) ?></div>
                    <div class="h4 fw-bold mb-0 text-info"><?= (int) $ss['customers'] ?></div>
                </div>
                <i class="bi bi-person-hearts fs-3 text-info"></i>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('/users')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="f-q" class="form-label small text-muted mb-1"><?= e(t('common.search')) ?></label>
                <input type="text" name="q" id="f-q" class="form-control form-control-sm"
                       placeholder="<?= e(t('users.search_placeholder')) ?>"
                       value="<?= e($q) ?>">
            </div>
            <div class="col-md-3">
                <label for="f-role" class="form-label small text-muted mb-1"><?= e(t('users.role')) ?></label>
                <select name="role_id" id="f-role" class="form-select form-select-sm">
                    <option value="0"><?= e(t('users.filter_all_roles')) ?></option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= (int) $r['id'] ?>" <?= $filterRole === (int) $r['id'] ? 'selected' : '' ?>>
                            <?= e((string) $r['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="f-active" class="form-label small text-muted mb-1"><?= e(t('common.status')) ?></label>
                <select name="is_active" id="f-active" class="form-select form-select-sm">
                    <option value=""><?= e(t('users.filter_any_status')) ?></option>
                    <option value="1" <?= (string) $filterActive === '1' ? 'selected' : '' ?>>
                        <?= e(t('users.status_active')) ?>
                    </option>
                    <option value="0" <?= (string) $filterActive === '0' ? 'selected' : '' ?>>
                        <?= e(t('users.status_inactive')) ?>
                    </option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">
                    <i class="bi bi-funnel"></i>
                </button>
                <a href="<?= e(url('/users')) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-circle"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- List -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h2 class="h6 text-white fw-bold mb-0">
            <i class="bi bi-person-badge-fill text-warning me-2"></i><?= e(t('users.staff_directory_title')) ?>
        </h2>
        <span class="badge text-bg-light text-dark fw-semibold"><?= count($users) ?> role holder(s)</span>
    </div>
    <div class="card-body p-0">
        <?php if ($users === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-people text-muted" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('common.no_results')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= e(t('users.col_username')) ?></th>
                            <th><?= e(t('users.col_name')) ?></th>
                            <th><?= e(t('users.email')) ?></th>
                            <th><?= e(t('users.phone')) ?></th>
                            <th style="width: 140px;"><?= e(t('users.role')) ?></th>
                            <th class="text-center" style="width: 105px;"><?= e(t('users.col_status')) ?></th>
                            <th class="text-end" style="width: 150px;"><?= e(t('users.col_last_login')) ?></th>
                            <th class="text-end" style="width: 220px;"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u):
                            $isSelf   = ((int) $u['id'] === $currentUserId);
                            $isActive = ((int) $u['is_active'] === 1);
                            $isLocked = !empty($u['locked_until']) && strtotime((string) $u['locked_until']) > time();
                        ?>
                            <tr>
                                <td>
                                    <span class="fw-semibold font-monospace">@<?= e((string) $u['username']) ?></span>
                                    <?php if ($isSelf): ?>
                                        <span class="badge text-bg-info ms-1"><?= e(t('nav.profile')) ?></span>
                                    <?php endif; ?>
                                    <?php if ($isLocked): ?>
                                        <span class="badge text-bg-danger ms-1">Locked</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) $u['full_name']) ?></td>
                                <td>
                                    <?php if (!empty($u['email'])): ?>
                                        <a href="mailto:<?= e((string) $u['email']) ?>" class="small text-decoration-none d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-envelope text-success"></i>
                                            <span><?= e((string) $u['email']) ?></span>
                                        </a>
                                    <?php else: ?>
                                        <span class="badge text-bg-danger bg-opacity-10 text-danger border border-danger-subtle">
                                            <i class="bi bi-exclamation-triangle me-1"></i><?= e(t('profile.email_missing')) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($u['phone'])): ?>
                                        <a href="tel:<?= e((string) $u['phone']) ?>" class="small text-decoration-none text-dark d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-telephone text-success"></i>
                                            <span><?= e((string) $u['phone']) ?></span>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge text-bg-secondary"><?= e((string) $u['role_name']) ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if ($isActive): ?>
                                        <span class="badge text-bg-success"><?= e(t('users.status_active')) ?></span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary"><?= e(t('users.status_inactive')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end small text-muted">
                                    <?= !empty($u['last_login_at']) ? e(ago((string) $u['last_login_at'])) : '—' ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1 justify-content-end flex-wrap">
                                        <a href="<?= e(url('/users/' . $u['id'] . '/overview')) ?>"
                                           class="btn btn-sm btn-outline-info text-dark" title="<?= e(t('users.overview_title')) ?>">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <?php if ($canUpdate): ?>
                                            <a href="<?= e(url('/users/' . $u['id'] . '/edit')) ?>"
                                               class="btn btn-sm btn-outline-primary" title="<?= e(t('common.edit')) ?>">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <a href="<?= e(url('/users/' . $u['id'] . '/handover')) ?>"
                                               class="btn btn-sm btn-outline-warning text-dark" title="<?= e(t('users.handover_btn')) ?>">
                                                <i class="bi bi-arrow-left-right"></i>
                                            </a>
                                        <?php endif; ?>

                                        <?php if ($canUpdate && !$isSelf): ?>
                                            <form method="post" action="<?= e(url('/users/' . $u['id'] . '/toggle')) ?>" class="d-inline">
                                                <?= csrf_field() ?>
                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-<?= $isActive ? 'warning' : 'success' ?>"
                                                        title="<?= e($isActive ? t('users.mark_left_btn') : t('users.reactivate_btn')) ?>">
                                                    <i class="bi bi-<?= $isActive ? 'pause' : 'play' ?>"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($canDelete && !$isSelf): ?>
                                            <form method="post" action="<?= e(url('/users/' . $u['id'] . '/delete')) ?>" class="d-inline"
                                                  onsubmit="return confirm('<?= e(t('users.confirm_delete')) ?>');">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= e(t('common.delete')) ?>">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Joined Customer Portal Accounts (visible to Admin) -->
<?php $customersList = $customers ?? []; ?>
<div class="card border-0 shadow-sm mt-4">
    <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h2 class="h6 text-white fw-bold mb-0">
            <i class="bi bi-person-hearts text-warning me-2"></i>Registered Customer Accounts
        </h2>
        <span class="badge text-bg-success"><?= count($customersList) ?> customer(s)</span>
    </div>
    <div class="card-body p-0">
        <?php if ($customersList === []): ?>
            <div class="text-center py-4 px-3">
                <p class="text-muted small mb-0">No customers have registered online yet.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= e(t('users.col_username')) ?></th>
                            <th><?= e(t('users.col_name')) ?></th>
                            <th><?= e(t('users.email')) ?></th>
                            <th><?= e(t('users.phone')) ?></th>
                            <th><?= e(t('users.role')) ?></th>
                            <th class="text-center"><?= e(t('users.col_status')) ?></th>
                            <th class="text-center">Orders</th>
                            <th class="text-end"><?= e(t('users.col_last_login')) ?></th>
                            <?php if ($canUpdate): ?>
                                <th class="text-end"><?= e(t('common.actions')) ?></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customersList as $cu):
                            $custActive = ((int) ($cu['is_active'] ?? 1) === 1);
                        ?>
                            <tr>
                                <td class="fw-semibold font-monospace">@<?= e((string) $cu['username']) ?></td>
                                <td><?= e((string) $cu['full_name']) ?></td>
                                <td>
                                    <a href="mailto:<?= e((string) $cu['email']) ?>" class="small text-decoration-none">
                                        <i class="bi bi-envelope text-success me-1"></i><?= e((string) $cu['email']) ?>
                                    </a>
                                </td>
                                <td>
                                    <a href="tel:<?= e((string) $cu['phone']) ?>" class="small text-decoration-none text-dark">
                                        <i class="bi bi-telephone text-success me-1"></i><?= e((string) $cu['phone']) ?>
                                    </a>
                                </td>
                                <td><span class="badge text-bg-success">Customer</span></td>
                                <td class="text-center">
                                    <?php if ($custActive): ?>
                                        <span class="badge text-bg-success"><?= e(t('users.status_active')) ?></span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary"><?= e(t('users.status_inactive')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-info"><?= (int) ($cu['order_count'] ?? 0) ?></span>
                                </td>
                                <td class="text-end small text-muted">
                                    <?= !empty($cu['last_login_at']) ? e(ago((string) $cu['last_login_at'])) : '—' ?>
                                </td>
                                <?php if ($canUpdate): ?>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a href="<?= e(url('/users/customers/' . $cu['id'] . '/edit')) ?>"
                                               class="btn btn-sm btn-outline-primary" title="<?= e(t('common.edit')) ?>">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <form method="post" action="<?= e(url('/users/customers/' . $cu['id'] . '/toggle')) ?>" class="d-inline">
                                                <?= csrf_field() ?>
                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-<?= $custActive ? 'warning' : 'success' ?>"
                                                        title="<?= e($custActive ? t('users.status_inactive') : t('users.status_active')) ?>">
                                                    <i class="bi bi-<?= $custActive ? 'pause' : 'play' ?>"></i>
                                                </button>
                                            </form>
                                        </div>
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
