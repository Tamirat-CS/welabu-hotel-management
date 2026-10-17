<?php
declare(strict_types=1);

/** @var array<string,mixed> $reservation */
/** @var array<int,array<string,mixed>> $lines */
/** @var array<int,array<string,mixed>> $services */
/** @var bool $canAttach */

$guestSvc  = new \App\Services\GuestService();
$resId     = (int) ($reservation['id'] ?? 0);
$resNo     = (string) ($reservation['reservation_no'] ?? '');
$guestName = $guestSvc->formatName($reservation);
$status    = (string) ($reservation['status'] ?? '');

$pageTitle = t('services.attached_list') . ' — ' . $resNo;
$activeNav = 'reservations';
$bodyClass = 'page-reservations page-reservation-services';

ob_start();
?>

<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">
            <i class="bi bi-basket me-1"></i><?= e(t('services.attached_list')) ?>
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/reservations/' . $resId)) ?>"><?= e($resNo) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e(t('services.title')) ?></li>
            </ol>
        </nav>
    </div>
    <a href="<?= e(url('/reservations/' . $resId)) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
    </a>
</div>

<?php if (has_flash('success')): ?>
    <div class="alert alert-success"><?= e((string) flash('success')) ?></div>
<?php endif; ?>
<?php if (has_flash('error')): ?>
    <div class="alert alert-danger"><?= e((string) flash('error')) ?></div>
<?php endif; ?>

<!-- Attach form -->
<?php if ($canAttach): ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white border-bottom">
        <h2 class="h6 mb-0 text-uppercase text-muted">
            <i class="bi bi-plus-circle me-1"></i><?= e(t('services.attach')) ?>
        </h2>
    </div>
    <div class="card-body">
        <?php if ($services === []): ?>
            <div class="alert alert-warning small mb-0">
                <?= e(t('services.no_available')) ?>
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(url('/reservations/' . $resId . '/services')) ?>">
                <?= csrf_field() ?>
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label small mb-1"><?= e(t('services.name')) ?></label>
                        <select name="service_id" class="form-select form-select-sm" required>
                            <option value=""><?= e(t('common.select')) ?></option>
                            <?php foreach ($services as $s): ?>
                                <option value="<?= (int) $s['id'] ?>">
                                    <?= e((string) $s['name']) ?>
                                    — ETB <?= e(number_format((float) $s['price'], 2)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1"><?= e(t('services.quantity')) ?></label>
                        <input type="number" step="0.01" min="0.01" name="quantity"
                               class="form-control form-control-sm" value="1" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1"><?= e(t('services.service_date')) ?></label>
                        <input type="date" name="service_date"
                               class="form-control form-control-sm"
                               value="<?= e(date('Y-m-d')) ?>">
                    </div>
                    <div class="col-md-2 d-grid">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="bi bi-check2 me-1"></i><?= e(t('common.add')) ?>
                        </button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Attached list -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 text-uppercase text-muted"><?= e(t('services.attached_list')) ?></h2>
        <span class="badge text-bg-secondary"><?= count($lines) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= e(t('services.name')) ?></th>
                    <th><?= e(t('services.service_date')) ?></th>
                    <th class="text-end"><?= e(t('services.quantity')) ?></th>
                    <th class="text-end"><?= e(t('services.price')) ?></th>
                    <th class="text-end"><?= e(t('common.amount')) ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($lines === []): ?>
                <tr><td colspan="6" class="text-center text-muted py-3">
                    <?= e(t('services.empty')) ?>
                </td></tr>
            <?php else: foreach ($lines as $ln): ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e((string) $ln['service_name']) ?></div>
                        <?php if (!empty($ln['added_by_name'])): ?>
                            <small class="text-muted">
                                <?= e(t('services.added_by')) ?>: <?= e((string) $ln['added_by_name']) ?>
                            </small>
                        <?php endif; ?>
                    </td>
                    <td class="small"><?= e((string) $ln['service_date']) ?></td>
                    <td class="text-end"><?= e(number_format((float) $ln['quantity'], 2)) ?></td>
                    <td class="text-end"><?= e(number_format((float) $ln['unit_price'], 2)) ?></td>
                    <td class="text-end fw-semibold"><?= e(number_format((float) $ln['amount'], 2)) ?></td>
                    <td class="text-end">
                        <?php if ($canAttach): ?>
                            <form method="post"
                                  action="<?= e(url('/reservations/' . $resId . '/services/' . (int) $ln['id'] . '/delete')) ?>"
                                  onsubmit="return confirm('<?= e(t('services.confirm_remove')) ?>')">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= e(t('common.delete')) ?>">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
