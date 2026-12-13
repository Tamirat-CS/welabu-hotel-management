<?php

declare(strict_types=1);

/**
 * views/users/overview.php
 * =========================================================
 * System Admin Inspector: view full account state, role permissions,
 * operational metrics, handover/name-change history, staff activity,
 * and recent login attempts for any role taker.
 *
 * Expected variables:
 *   $overview      (array<string,mixed>)
 *   $canUpdate     (bool)
 *   $currentUserId (int)
 * =========================================================
 */

$u              = $overview['user'] ?? [];
$permissions    = $overview['permissions'] ?? [];
$stats          = $overview['stats'] ?? [];
$accountChanges = $overview['account_changes'] ?? [];
$userActivity   = $overview['user_activity'] ?? [];
$loginAttempts  = $overview['login_attempts'] ?? [];

$uid      = (int) ($u['id'] ?? 0);
$isActive = ((int) ($u['is_active'] ?? 0) === 1);
$isSelf   = ($uid === (int) ($currentUserId ?? 0));
$isLocked = !empty($u['locked_until']) && strtotime((string) $u['locked_until']) > time();

$pageTitle = t('users.overview_title') . ' — ' . (string) ($u['full_name'] ?? '');
$activeNav = 'users';
$bodyClass = 'page-users page-users-overview';

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">
            <i class="bi bi-person-lines-fill text-success me-2"></i><?= e((string) ($u['full_name'] ?? '')) ?>
            <span class="badge text-bg-dark ms-2 font-monospace small">@<?= e((string) ($u['username'] ?? '')) ?></span>
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a></li>
                <li class="breadcrumb-item"><a href="<?= e(url('/users')) ?>"><?= e(t('users.title')) ?></a></li>
                <li class="breadcrumb-item active" aria-current="page"><?= e(t('users.overview_title')) ?></li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('/users')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <?php if (!empty($canUpdate)): ?>
            <a href="<?= e(url('/users/' . $uid . '/edit')) ?>" class="btn btn-sm btn-primary fw-bold">
                <i class="bi bi-pencil-square me-1"></i><?= e(t('users.edit_title')) ?>
            </a>
            <a href="<?= e(url('/users/' . $uid . '/handover')) ?>" class="btn btn-sm btn-warning text-dark fw-bold">
                <i class="bi bi-arrow-left-right me-1"></i><?= e(t('users.handover_btn')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Operational footprint KPIs -->
<div class="row g-3 mb-4">
    <?php
    $kpiCards = [
        ['reservations_created',   t('users.stat_reservations'),  'bi-calendar2-check', 'primary'],
        ['check_ins',              t('users.stat_check_ins'),     'bi-door-open',       'success'],
        ['invoices_issued',        t('users.stat_invoices'),      'bi-receipt',         'info'],
        ['payments_received',      t('users.stat_payments'),      'bi-cash-coin',       'warning'],
        ['remote_orders_verified', t('users.stat_remote_orders'), 'bi-bag-check',       'success'],
        ['audit_actions_total',    t('users.stat_audit_actions'), 'bi-journal-text',    'dark'],
    ];
    foreach ($kpiCards as [$k, $label, $ico, $clr]): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small text-muted fw-semibold"><?= e($label) ?></span>
                        <i class="bi <?= e($ico) ?> text-<?= e($clr) ?>"></i>
                    </div>
                    <div class="h4 fw-bold mb-0"><?= (int) ($stats[$k] ?? 0) ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
    <!-- Identity & Security State -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 text-white fw-bold mb-0">
                    <i class="bi bi-shield-check text-warning me-2"></i><?= e(t('users.section_identity')) ?> &amp; <?= e(t('users.section_security')) ?>
                </h2>
                <span class="badge text-bg-<?= $isActive ? 'success' : 'secondary' ?>">
                    <?= e($isActive ? t('users.status_active') : t('users.status_inactive')) ?>
                </span>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted"><?= e(t('users.col_name')) ?></dt>
                    <dd class="col-7 fw-bold"><?= e((string) ($u['full_name'] ?? '')) ?></dd>

                    <dt class="col-5 text-muted"><?= e(t('users.col_username')) ?></dt>
                    <dd class="col-7 font-monospace">@<?= e((string) ($u['username'] ?? '')) ?></dd>

                    <dt class="col-5 text-muted"><?= e(t('users.role')) ?></dt>
                    <dd class="col-7">
                        <span class="badge text-bg-primary"><?= e((string) ($u['role_name'] ?? '')) ?></span>
                        <code class="ms-1 text-muted"><?= e((string) ($u['role_code'] ?? '')) ?></code>
                    </dd>

                    <dt class="col-5 text-muted"><?= e(t('users.email')) ?></dt>
                    <dd class="col-7">
                        <?php if (!empty($u['email'])): ?>
                            <?= e((string) $u['email']) ?>
                            <span class="badge text-bg-success-subtle text-success-emphasis ms-1">OTP Ready</span>
                        <?php else: ?>
                            <span class="text-danger fw-semibold"><?= e(t('profile.email_missing')) ?></span>
                        <?php endif; ?>
                    </dd>

                    <dt class="col-5 text-muted"><?= e(t('users.phone')) ?></dt>
                    <dd class="col-7"><?= !empty($u['phone']) ? e((string) $u['phone']) : '—' ?></dd>

                    <dt class="col-5 text-muted"><?= e(t('users.preferred_lang')) ?></dt>
                    <dd class="col-7 text-uppercase"><?= e((string) ($u['preferred_lang'] ?? 'en')) ?></dd>

                    <dt class="col-5 text-muted"><?= e(t('users.col_last_login')) ?></dt>
                    <dd class="col-7"><?= !empty($u['last_login_at']) ? e((string) $u['last_login_at']) : '—' ?></dd>

                    <dt class="col-5 text-muted"><?= e(t('users.failed_attempts_label')) ?></dt>
                    <dd class="col-7">
                        <?= (int) ($u['failed_attempts'] ?? 0) ?>
                        <?php if ($isLocked): ?>
                            <span class="badge text-bg-danger ms-1">Locked until <?= e((string) $u['locked_until']) ?></span>
                        <?php endif; ?>
                    </dd>

                    <dt class="col-5 text-muted"><?= e(t('common.created_at')) ?></dt>
                    <dd class="col-7 mb-0"><?= !empty($u['created_at']) ? e((string) $u['created_at']) : '—' ?></dd>
                </dl>

                <?php if (!empty($canUpdate) && !$isSelf): ?>
                    <hr>
                    <div class="d-flex gap-2 flex-wrap">
                        <form method="post" action="<?= e(url('/users/' . $uid . '/toggle')) ?>" class="d-inline">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-<?= $isActive ? 'warning' : 'success' ?> fw-bold">
                                <i class="bi bi-<?= $isActive ? 'pause-circle' : 'play-circle' ?> me-1"></i>
                                <?= e($isActive ? t('users.mark_left_btn') : t('users.reactivate_btn')) ?>
                            </button>
                        </form>
                        <a href="<?= e(url('/users/' . $uid . '/handover')) ?>" class="btn btn-sm btn-warning text-dark fw-bold">
                            <i class="bi bi-person-badge me-1"></i><?= e(t('users.handover_btn')) ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Account Handover & Identity Change History -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 text-white fw-bold mb-0">
                    <i class="bi bi-arrow-left-right text-warning me-2"></i><?= e(t('users.handover_history_title')) ?>
                </h2>
                <span class="badge text-bg-secondary"><?= count($accountChanges) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if ($accountChanges === []): ?>
                    <div class="text-center py-4 text-muted small">
                        <i class="bi bi-clock-history d-block fs-4 mb-1"></i>
                        <?= e(t('users.no_account_changes')) ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('common.date')) ?></th>
                                    <th><?= e(t('audit.col_action')) ?></th>
                                    <th><?= e(t('audit.col_description')) ?></th>
                                    <th><?= e(t('audit.col_user')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($accountChanges as $ch): ?>
                                    <tr>
                                        <td class="small text-muted text-nowrap"><?= e((string) ($ch['created_at'] ?? '')) ?></td>
                                        <td><code class="small"><?= e((string) ($ch['action'] ?? '')) ?></code></td>
                                        <td class="small"><?= e((string) ($ch['description'] ?? '')) ?></td>
                                        <td class="small text-nowrap"><?= e((string) ($ch['actor_name'] ?? 'System')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Role Permissions + Recent Staff Activity + Login Attempts -->
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 text-white fw-bold mb-0">
                    <i class="bi bi-journal-check text-warning me-2"></i><?= e(t('users.recent_activity_title')) ?>
                </h2>
                <span class="badge text-bg-info text-dark"><?= count($userActivity) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if ($userActivity === []): ?>
                    <div class="text-center py-4 text-muted small"><?= e(t('common.no_results')) ?></div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('common.date')) ?></th>
                                    <th><?= e(t('audit.col_module')) ?></th>
                                    <th><?= e(t('audit.col_action')) ?></th>
                                    <th><?= e(t('audit.col_description')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($userActivity as $act): ?>
                                    <tr>
                                        <td class="small text-muted text-nowrap"><?= e((string) ($act['created_at'] ?? '')) ?></td>
                                        <td><span class="badge text-bg-light border text-dark"><?= e((string) ($act['module'] ?? '')) ?></span></td>
                                        <td><code class="small"><?= e((string) ($act['action'] ?? '')) ?></code></td>
                                        <td class="small"><?= e((string) ($act['description'] ?? '')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 text-white fw-bold mb-0">
                    <i class="bi bi-door-closed text-warning me-2"></i><?= e(t('users.recent_logins_title')) ?>
                </h2>
                <span class="badge text-bg-secondary"><?= count($loginAttempts) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if ($loginAttempts === []): ?>
                    <div class="text-center py-3 text-muted small"><?= e(t('common.no_results')) ?></div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('common.date')) ?></th>
                                    <th>IP</th>
                                    <th class="text-end"><?= e(t('common.status')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($loginAttempts as $la): ?>
                                    <tr>
                                        <td class="small text-muted"><?= e((string) ($la['attempted_at'] ?? '')) ?></td>
                                        <td class="small font-monospace"><?= e((string) ($la['ip_address'] ?? '')) ?></td>
                                        <td class="text-end">
                                            <?php if ((int) ($la['succeeded'] ?? 0) === 1): ?>
                                                <span class="badge text-bg-success">OK</span>
                                            <?php else: ?>
                                                <span class="badge text-bg-danger">Failed</span>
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

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 text-white fw-bold mb-0">
                    <i class="bi bi-key-fill text-warning me-2"></i><?= e(t('roles.permissions')) ?>
                </h2>
                <span class="badge text-bg-primary"><?= count($permissions) ?></span>
            </div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-1">
                    <?php foreach ($permissions as $perm): ?>
                        <span class="badge text-bg-light border text-dark fw-semibold" title="<?= e((string) ($perm['description'] ?? '')) ?>">
                            <?= e((string) ($perm['code'] ?? '')) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
