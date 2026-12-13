<?php

declare(strict_types=1);

/**
 * views/audit/index.php
 * =========================================================
 * Audit log list page with filters + pagination.
 *
 * Expected variables:
 *   $result        (array)  from AuditService::list()
 *                          ['items','total','page','per_page','pages']
 *   $filters       (array)  normalized filter array (user_id, module,
 *                          action, q, date_from, date_to)
 *   $users         (array)  [{id, full_name, username}] for filter dropdown
 *   $modules       (array<int,string>)  distinct modules present in table
 * =========================================================
 */

$result  = $result  ?? ['items'=>[],'total'=>0,'page'=>1,'per_page'=>50,'pages'=>1];
$filters = $filters ?? [];
$users   = $users   ?? [];
$modules = $modules ?? [];

$items  = $result['items'];
$total  = (int) $result['total'];
$page   = (int) $result['page'];
$pages  = (int) $result['pages'];

$pageTitle = t('audit.title');
$activeNav = 'audit';
$bodyClass = 'page-audit';

$selUser   = (int) ($filters['user_id']   ?? 0);
$selModule = (string) ($filters['module'] ?? '');
$selAction = (string) ($filters['action'] ?? '');
$selQ      = (string) ($filters['q']      ?? '');
$selFrom   = (string) ($filters['date_from'] ?? '');
$selTo     = (string) ($filters['date_to']   ?? '');

// Keep filter state when paginating
$paginationQuery = $_GET;
unset($paginationQuery['page']);
$paginationBase  = url('/audit') . '?' . http_build_query($paginationQuery);
if ($paginationQuery !== []) {
    $paginationBase .= '&';
} else {
    $paginationBase = url('/audit') . '?';
}

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('audit.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('audit.title')) ?>
                </li>
            </ol>
        </nav>
        <div class="text-muted small mt-1">
            <i class="bi bi-journal-text me-1"></i>
            <?= e(t('audit.subtitle')) ?>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <span class="badge text-bg-secondary">
            <?= e(t('audit.total')) ?>: <?= (int) $total ?>
        </span>
        <?php if (!empty($canViewAuthAudit)): ?>
            <a href="<?= e(url('/audit?module=auth')) ?>" class="btn btn-sm <?= $selModule === 'auth' ? 'btn-warning text-dark' : 'btn-outline-warning text-dark' ?> fw-bold">
                <i class="bi bi-shield-lock-fill me-1"></i>Login &amp; Logout Audit
            </a>
        <?php endif; ?>
        <a href="<?= e(url('/users')) ?>" class="btn btn-sm btn-outline-primary fw-bold">
            <i class="bi bi-people me-1"></i><?= e(t('nav.users')) ?>
        </a>
        <a href="<?= e(url('/dashboard')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
    </div>
</div>

<?php if (empty($canViewAuthAudit)): ?>
    <div class="alert alert-info py-2 small d-flex align-items-center mb-3" role="note">
        <i class="bi bi-shield-lock-fill me-2"></i>
        <span>Showing operational logs only. Login &amp; logout security audit events are restricted to <strong>System Admin</strong> and <strong>Manager</strong>.</span>
    </div>
<?php endif; ?>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('/audit')) ?>" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label for="f-user" class="form-label small text-muted mb-1"><?= e(t('audit.filter_user')) ?></label>
                <select name="user_id" id="f-user" class="form-select form-select-sm">
                    <option value="0"><?= e(t('audit.filter_all_users')) ?></option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= $selUser === (int) $u['id'] ? 'selected' : '' ?>>
                            <?= e((string) $u['full_name']) ?>
                            (<?= e((string) $u['username']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="f-module" class="form-label small text-muted mb-1"><?= e(t('audit.filter_module')) ?></label>
                <select name="module" id="f-module" class="form-select form-select-sm">
                    <option value=""><?= e(t('audit.filter_all_modules')) ?></option>
                    <?php foreach ($modules as $m): ?>
                        <?php $mLabel = 'audit.module.' . $m; ?>
                        <option value="<?= e($m) ?>" <?= $selModule === $m ? 'selected' : '' ?>>
                            <?= e(t($mLabel) !== $mLabel ? t($mLabel) : $m) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="f-action" class="form-label small text-muted mb-1"><?= e(t('audit.filter_action')) ?></label>
                <input type="text" name="action" id="f-action" class="form-control form-control-sm"
                       placeholder="user.create"
                       value="<?= e($selAction) ?>">
            </div>
            <div class="col-md-2">
                <label for="f-q" class="form-label small text-muted mb-1"><?= e(t('audit.filter_q')) ?></label>
                <input type="text" name="q" id="f-q" class="form-control form-control-sm"
                       value="<?= e($selQ) ?>">
            </div>
            <div class="col-md-2">
                <label for="f-from" class="form-label small text-muted mb-1"><?= e(t('audit.filter_date_from')) ?></label>
                <input type="date" name="date_from" id="f-from" class="form-control form-control-sm"
                       value="<?= e($selFrom) ?>">
            </div>
            <div class="col-md-2">
                <label for="f-to" class="form-label small text-muted mb-1"><?= e(t('audit.filter_date_to')) ?></label>
                <input type="date" name="date_to" id="f-to" class="form-control form-control-sm"
                       value="<?= e($selTo) ?>">
            </div>
            <div class="col-12 d-flex gap-2 justify-content-end">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="bi bi-funnel me-1"></i><?= e(t('common.filter')) ?>
                </button>
                <a href="<?= e(url('/audit')) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-circle me-1"></i><?= e(t('common.reset')) ?>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Table -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if ($items === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-journal-x text-muted" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('audit.no_entries')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 160px;"><?= e(t('audit.col_time')) ?></th>
                            <th style="width: 160px;"><?= e(t('audit.col_user')) ?></th>
                            <th style="width: 130px;"><?= e(t('audit.col_module')) ?></th>
                            <th style="width: 180px;"><?= e(t('audit.col_action')) ?></th>
                            <th style="width: 90px;"><?= e(t('audit.col_record')) ?></th>
                            <th><?= e(t('audit.col_description')) ?></th>
                            <th style="width: 120px;"><?= e(t('audit.col_ip')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $row):
                            $module  = (string) $row['module'];
                            $action  = (string) $row['action'];
                            $recId   = $row['record_id'] !== null ? (int) $row['record_id'] : null;
                            $userNm  = $row['user_name'] ?? null;
                            $desc    = (string) ($row['description'] ?? '');
                            $ip      = (string) ($row['ip_address'] ?? '');
                            $mLabel  = 'audit.module.' . $module;
                            $moduleDisplay = t($mLabel) !== $mLabel ? t($mLabel) : $module;
                        ?>
                            <tr>
                                <td class="small text-muted">
                                    <?= e((string) $row['created_at']) ?>
                                </td>
                                <td class="small">
                                    <?php if ($userNm !== null && $userNm !== ''): ?>
                                        <i class="bi bi-person-circle me-1 text-muted"></i><?= e((string) $userNm) ?>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic"><?= e(t('audit.no_user')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <span class="badge text-bg-secondary">
                                        <?= e($moduleDisplay) ?>
                                    </span>
                                </td>
                                <td class="small font-monospace">
                                    <?= e($action) ?>
                                </td>
                                <td class="small text-muted">
                                    <?= $recId !== null ? '#' . $recId : '—' ?>
                                </td>
                                <td class="small" title="<?= e($desc) ?>">
                                    <?= e(mb_strimwidth($desc, 0, 90, '…')) ?>
                                </td>
                                <td class="small text-muted font-monospace">
                                    <?= e($ip !== '' ? $ip : '—') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Pagination -->
<?php if ($pages > 1): ?>
    <nav class="mt-3" aria-label="Audit pagination">
        <ul class="pagination pagination-sm justify-content-center mb-0">
            <?php
            $prevDisabled = $page <= 1;
            $nextDisabled = $page >= $pages;
            $prevUrl = $paginationBase . 'page=' . max(1, $page - 1);
            $nextUrl = $paginationBase . 'page=' . min($pages, $page + 1);
            ?>
            <li class="page-item <?= $prevDisabled ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= e($prevUrl) ?>" aria-label="Previous">
                    <i class="bi bi-chevron-left"></i>
                </a>
            </li>

            <?php
            // Show at most 7 page numbers, with ellipses
            $range = 2;
            $start = max(1, $page - $range);
            $end   = min($pages, $page + $range);

            if ($start > 1) {
                $firstUrl = $paginationBase . 'page=1';
                echo '<li class="page-item"><a class="page-link" href="' . e($firstUrl) . '">1</a></li>';
                if ($start > 2) {
                    echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                }
            }
            for ($i = $start; $i <= $end; $i++) {
                $url = $paginationBase . 'page=' . $i;
                $active = $i === $page;
                echo '<li class="page-item ' . ($active ? 'active' : '') . '">'
                   . '<a class="page-link" href="' . e($url) . '">' . $i . '</a></li>';
            }
            if ($end < $pages) {
                if ($end < $pages - 1) {
                    echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                }
                $lastUrl = $paginationBase . 'page=' . $pages;
                echo '<li class="page-item"><a class="page-link" href="' . e($lastUrl) . '">' . $pages . '</a></li>';
            }
            ?>

            <li class="page-item <?= $nextDisabled ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= e($nextUrl) ?>" aria-label="Next">
                    <i class="bi bi-chevron-right"></i>
                </a>
            </li>
        </ul>
    </nav>

    <div class="text-center text-muted small mt-2">
        <?= e(t('audit.page_of', ['page' => (string) $page, 'total' => (string) $pages])) ?>
    </div>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
