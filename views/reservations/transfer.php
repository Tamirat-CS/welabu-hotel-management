<?php
declare(strict_types=1);

/** @var array<string,mixed> $reservation */
/** @var array<int,array<string,mixed>> $availableRooms */
/** @var array<int,array<string,mixed>> $history */
/** @var array<string,mixed> $old */

$guestSvc  = new \App\Services\GuestService();
$resId     = (int) ($reservation['id'] ?? 0);
$resNo     = (string) ($reservation['reservation_no'] ?? '');
$guestName = $guestSvc->formatName($reservation);
$old       = $old ?? [];

$pageTitle = t('transfer.title') . ' — ' . $resNo;
$activeNav = 'reservations';
$bodyClass = 'page-reservations page-reservation-transfer';

ob_start();
?>

<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">
            <i class="bi bi-arrow-left-right me-1"></i><?= e(t('transfer.title')) ?>
        </h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/reservations/' . $resId)) ?>"><?= e($resNo) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e(t('transfer.title')) ?></li>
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

<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white border-bottom">
        <h2 class="h6 mb-0 text-uppercase text-muted"><?= e(t('reservations.section_room_dates')) ?></h2>
    </div>
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-md-3">
                <div class="text-muted"><?= e(t('reservations.guest')) ?></div>
                <div class="fw-semibold"><?= e($guestName) ?></div>
            </div>
            <div class="col-md-2">
                <div class="text-muted"><?= e(t('reservations.room')) ?></div>
                <div class="fw-semibold font-monospace"><?= e((string) ($reservation['room_number'] ?? '')) ?></div>
            </div>
            <div class="col-md-2">
                <div class="text-muted"><?= e(t('reservations.check_in')) ?></div>
                <div class="fw-semibold"><?= e((string) ($reservation['check_in_date'] ?? '')) ?></div>
            </div>
            <div class="col-md-2">
                <div class="text-muted"><?= e(t('reservations.check_out')) ?></div>
                <div class="fw-semibold"><?= e((string) ($reservation['check_out_date'] ?? '')) ?></div>
            </div>
            <div class="col-md-3">
                <div class="text-muted"><?= e(t('reservations.rate')) ?></div>
                <div class="fw-semibold">
                    ETB <?= e(number_format((float) ($reservation['room_rate'] ?? 0), 2)) ?> ×
                    <?= (int) ($reservation['nights'] ?? 0) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($availableRooms === []): ?>
    <div class="alert alert-warning"><?= e(t('transfer.no_rooms')) ?></div>
<?php else: ?>
    <form method="post" action="<?= e(url('/reservations/' . $resId . '/transfer')) ?>" class="card shadow-sm mb-3">
        <?= csrf_field() ?>
        <div class="card-header bg-white border-bottom">
            <h2 class="h6 mb-0 text-uppercase text-muted"><?= e(t('transfer.select_new_room')) ?></h2>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-5">
                    <label for="new_room_id" class="form-label">
                        <?= e(t('reservations.room')) ?> <span class="text-danger">*</span>
                    </label>
                    <select name="new_room_id" id="new_room_id" class="form-select" required>
                        <option value=""><?= e(t('common.select')) ?></option>
                        <?php foreach ($availableRooms as $r): ?>
                            <option value="<?= (int) $r['id'] ?>"
                                <?= ((int) ($old['new_room_id'] ?? 0) === (int) $r['id']) ? 'selected' : '' ?>>
                                <?= e((string) $r['room_number']) ?>
                                — <?= e((string) $r['room_type_name']) ?>
                                (ETB <?= e(number_format((float) $r['base_price'], 2)) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-7">
                    <label for="reason" class="form-label">
                        <?= e(t('transfer.reason')) ?> <span class="text-danger">*</span>
                    </label>
                    <input type="text" name="reason" id="reason" class="form-control"
                           required maxlength="255"
                           placeholder="<?= e(t('transfer.reason_placeholder')) ?>"
                           value="<?= e((string) ($old['reason'] ?? '')) ?>">
                </div>
            </div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end gap-2">
            <a href="<?= e(url('/reservations/' . $resId)) ?>" class="btn btn-outline-secondary">
                <?= e(t('common.cancel')) ?>
            </a>
            <button type="submit" class="btn btn-warning">
                <i class="bi bi-arrow-left-right me-1"></i><?= e(t('transfer.confirm')) ?>
            </button>
        </div>
    </form>
<?php endif; ?>

<?php if ($history !== []): ?>
<div class="card shadow-sm">
    <div class="card-header bg-white border-bottom">
        <h2 class="h6 mb-0 text-uppercase text-muted"><?= e(t('transfer.history')) ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= e(t('transfer.when')) ?></th>
                    <th><?= e(t('transfer.from')) ?></th>
                    <th><?= e(t('transfer.to')) ?></th>
                    <th class="text-end"><?= e(t('transfer.delta')) ?></th>
                    <th><?= e(t('transfer.reason')) ?></th>
                    <th><?= e(t('transfer.by')) ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td class="small"><?= e((string) $h['transferred_at']) ?></td>
                    <td class="font-monospace small"><?= e((string) $h['from_room_number']) ?></td>
                    <td class="font-monospace small"><?= e((string) $h['to_room_number']) ?></td>
                    <td class="text-end small <?= (float) $h['price_delta'] > 0 ? 'text-warning' : ((float) $h['price_delta'] < 0 ? 'text-success' : 'text-muted') ?>">
                        <?= (float) $h['price_delta'] >= 0 ? '+' : '' ?><?= e(number_format((float) $h['price_delta'], 2)) ?>
                    </td>
                    <td class="small"><?= e((string) $h['reason']) ?></td>
                    <td class="small"><?= e((string) ($h['transferred_by_name'] ?? '—')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
