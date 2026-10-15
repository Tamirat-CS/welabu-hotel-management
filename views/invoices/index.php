<?php
declare(strict_types=1);

/** @var array<string,mixed> $page */
/** @var array<string,mixed> $filters */

$items = $page['items'] ?? [];
$stats = $page['stats'] ?? ['total' => 0, 'paid' => 0, 'partial' => 0, 'unpaid' => 0.0];

$guestSvc = new \App\Services\GuestService();

$pageTitle = t('invoices.title');
$activeNav = 'invoices';
$bodyClass = 'page-invoices page-invoices-index';

ob_start();
?>

<div class="container-fluid py-3">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h3 mb-0">
            <i class="bi bi-receipt me-2"></i><?= e(t('invoices.title')) ?>
        </h1>
        <a href="<?= e(url('/reservations')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
    </div>

    <!-- Stat cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small"><?= e(t('invoices.stat_total')) ?></div>
                    <div class="h4 mb-0"><?= (int) $stats['total'] ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small"><?= e(t('invoices.stat_paid')) ?></div>
                    <div class="h4 mb-0 text-success"><?= (int) $stats['paid'] ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small"><?= e(t('invoices.stat_partial')) ?></div>
                    <div class="h4 mb-0 text-warning"><?= (int) $stats['partial'] ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small"><?= e(t('invoices.stat_outstanding')) ?></div>
                    <div class="h4 mb-0 text-danger"><?= e(number_format((float) $stats['unpaid'], 2)) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <form method="get" action="<?= e(url('/invoices')) ?>" class="card card-body shadow-sm mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small mb-1"><?= e(t('common.search')) ?></label>
                <input type="text" name="q" class="form-control form-control-sm"
                       value="<?= e((string) ($filters['q'] ?? '')) ?>"
                       placeholder="<?= e(t('invoices.search_placeholder')) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1"><?= e(t('invoices.date_from')) ?></label>
                <input type="date" name="date_from" class="form-control form-control-sm"
                       value="<?= e((string) ($filters['date_from'] ?? '')) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1"><?= e(t('invoices.date_to')) ?></label>
                <input type="date" name="date_to" class="form-control form-control-sm"
                       value="<?= e((string) ($filters['date_to'] ?? '')) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1"><?= e(t('common.status')) ?></label>
                <select name="status" class="form-select form-select-sm">
                    <option value=""></option>
                    <option value="paid"    <?= ($filters['status'] ?? '') === 'paid'    ? 'selected' : '' ?>><?= e(t('invoices.status_paid')) ?></option>
                    <option value="partial" <?= ($filters['status'] ?? '') === 'partial' ? 'selected' : '' ?>><?= e(t('invoices.status_partial')) ?></option>
                    <option value="unpaid"  <?= ($filters['status'] ?? '') === 'unpaid'  ? 'selected' : '' ?>><?= e(t('invoices.status_unpaid')) ?></option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-fill">
                    <i class="bi bi-search"></i>
                </button>
                <a href="<?= e(url('/invoices')) ?>" class="btn btn-outline-secondary btn-sm flex-fill">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </div>
    </form>

    <!-- Table -->
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= e(t('invoices.no')) ?></th>
                        <th><?= e(t('invoices.issued_at')) ?></th>
                        <th><?= e(t('reservations.guest')) ?></th>
                        <th><?= e(t('reservations.room')) ?></th>
                        <th class="text-end"><?= e(t('common.total')) ?></th>
                        <th class="text-end"><?= e(t('checkout.amount_paid')) ?></th>
                        <th class="text-end"><?= e(t('checkout.remaining')) ?></th>
                        <th class="text-center"><?= e(t('common.status')) ?></th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($items === []): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">
                        <?= e(t('invoices.empty')) ?>
                    </td></tr>
                <?php else: foreach ($items as $inv): ?>
                    <?php
                        $balance = (float) $inv['balance_amount'];
                        $paid    = (float) $inv['paid_amount'];
                        if ($balance <= 0.01) {
                            $statusKey = 'invoices.status_paid';
                            $statusCls = 'success';
                        } elseif ($paid <= 0.01) {
                            $statusKey = 'invoices.status_unpaid';
                            $statusCls = 'danger';
                        } else {
                            $statusKey = 'invoices.status_partial';
                            $statusCls = 'warning';
                        }
                        $guestName = $guestSvc->formatName($inv);
                    ?>
                    <tr>
                        <td class="font-monospace small"><?= e((string) $inv['invoice_no']) ?></td>
                        <td class="small"><?= e(date('Y-m-d', strtotime((string) $inv['issued_at']))) ?></td>
                        <td><?= e($guestName) ?></td>
                        <td><?= e((string) ($inv['room_number'] ?? '')) ?></td>
                        <td class="text-end"><?= e(number_format((float) $inv['total_amount'], 2)) ?></td>
                        <td class="text-end"><?= e(number_format($paid, 2)) ?></td>
                        <td class="text-end fw-semibold"><?= e(number_format($balance, 2)) ?></td>
                        <td class="text-center">
                            <span class="badge bg-<?= e($statusCls) ?>">
                                <?= e(t($statusKey)) ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <a href="<?= e(url('/invoices/' . (int) $inv['id'])) ?>"
                               class="btn btn-sm btn-outline-primary" title="<?= e(t('common.view')) ?>">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="<?= e(url('/invoices/' . (int) $inv['id'])) ?>#print"
                               class="btn btn-sm btn-outline-secondary" title="<?= e(t('invoices.print')) ?>">
                                <i class="bi bi-printer"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (($page['pages'] ?? 1) > 1): ?>
            <?php
                $qs = $_GET;
                $buildUrl = function (int $p) use ($qs): string {
                    $qs['page'] = $p;
                    return url('/invoices') . '?' . http_build_query($qs);
                };
                $cur  = (int) $page['page'];
                $last = (int) $page['pages'];
            ?>
            <div class="card-footer bg-white">
                <nav>
                    <ul class="pagination pagination-sm mb-0 justify-content-center">
                        <li class="page-item <?= $cur <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e($cur <= 1 ? '#' : $buildUrl($cur - 1)) ?>">&laquo;</a>
                        </li>
                        <?php for ($p = max(1, $cur - 2); $p <= min($last, $cur + 2); $p++): ?>
                            <li class="page-item <?= $p === $cur ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e($buildUrl($p)) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $cur >= $last ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e($cur >= $last ? '#' : $buildUrl($cur + 1)) ?>">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>

</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
