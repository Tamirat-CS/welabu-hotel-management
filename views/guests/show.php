<?php

declare(strict_types=1);

/**
 * views/guests/show.php
 * =========================================================
 * Guest profile / detail page.
 *
 * Expected variables:
 *   $guest       (array<string,mixed>)
 *   $guestSvc    (\App\Services\GuestService)
 *   $canEdit     (bool)
 *   $canDelete   (bool)
 *   $reservations (array<int,array<string,mixed>>)  optional — Phase 11
 * =========================================================
 */

$guest      = $guest      ?? [];
$reservations = $reservations ?? [];

$guestId   = (int) ($guest['id'] ?? 0);
$fullName  = $guestSvc->formatName($guest);
$pageTitle = $fullName;
$activeNav = 'guests';
$bodyClass = 'page-guests page-guest-show';

/** Read a value or return the em-dash placeholder. */
$v = static function (array $row, string $key): string {
    $val = $row[$key] ?? null;
    if ($val === null || $val === '') {
        return '—';
    }
    return (string) $val;
};

/** Format a date value as "Y-m-d" or em-dash. */
$d = static function (?string $date): string {
    if ($date === null || $date === '') {
        return '—';
    }
    $ts = strtotime($date);
    return $ts !== false ? date('Y-m-d', $ts) : $date;
};

/** Build a full Ethiopian-style address block. */
$addressParts = array_filter([
    $guest['house_number'] ?? null,
    $guest['kebele']       ?? null,
    $guest['woreda']       ?? null,
    $guest['sub_city']     ?? null,
    $guest['city']         ?? null,
    $guest['region']       ?? null,
    $guest['country']      ?? null,
], static fn ($x): bool => $x !== null && $x !== '');
$addressLine = $addressParts === [] ? '—' : implode(', ', $addressParts);

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e($fullName) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/guests')) ?>"><?= e(t('guests.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($fullName) ?></li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('/guests')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <?php if ($canEdit): ?>
            <a href="<?= e(url('/guests/' . $guestId . '/edit')) ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-pencil me-1"></i><?= e(t('common.edit')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canDelete): ?>
            <button type="button"
                    class="btn btn-outline-danger btn-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#deleteGuestModal"
                    data-delete-action="<?= e(url('/guests/' . $guestId . '/delete')) ?>"
                    data-delete-name="<?= e($fullName) ?> (<?= e((string) ($guest['guest_no'] ?? '')) ?>)">
                <i class="bi bi-trash me-1"></i><?= e(t('common.delete')) ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Header card -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="row g-3 align-items-center">
            <div class="col-auto">
                <div class="guest-avatar-lg">
                    <?= e(mb_strtoupper(mb_substr((string) ($guest['given_name'] ?? '?'), 0, 1))) ?>
                </div>
            </div>
            <div class="col">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge text-bg-dark font-monospace fs-6">
                        <?= e((string) ($guest['guest_no'] ?? '')) ?>
                    </span>
                    <?php if (!empty($guest['nationality'])): ?>
                        <span class="badge text-bg-light border">
                            <i class="bi bi-flag me-1"></i><?= e((string) $guest['nationality']) ?>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($guest['gender'])): ?>
                        <span class="badge text-bg-light border">
                            <?= e(t('guests.gender.' . $guest['gender'])) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="mt-2 text-muted small">
                    <i class="bi bi-calendar-check me-1"></i>
                    <?= e(t('common.created_at')) ?>:
                    <?= e(ago((string) ($guest['created_at'] ?? ''))) ?>
                    <?php if (!empty($guest['created_by_name'])): ?>
                        · <?= e((string) $guest['created_by_name']) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">

    <!-- ==================== Left column ==================== -->
    <div class="col-lg-7">

        <!-- Identity -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-person-badge me-1"></i>
                    <?= e(t('guests.section_identity')) ?>
                </h2>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted"><?= e(t('guests.given_name')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'given_name')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.father_name')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'father_name')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.grandfather_name')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'grandfather_name')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.family_name')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'family_name')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.gender')) ?></dt>
                    <dd class="col-sm-8">
                        <?= !empty($guest['gender'])
                            ? e(t('guests.gender.' . $guest['gender']))
                            : '—' ?>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.dob')) ?></dt>
                    <dd class="col-sm-8"><?= e($d($guest['date_of_birth'] ?? null)) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.nationality')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'nationality')) ?></dd>
                </dl>
            </div>
        </div>

        <!-- Contact -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-telephone me-1"></i>
                    <?= e(t('guests.section_contact')) ?>
                </h2>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted"><?= e(t('guests.phone')) ?></dt>
                    <dd class="col-sm-8">
                        <?php if (!empty($guest['phone'])): ?>
                            <a href="tel:<?= e((string) $guest['phone']) ?>" class="text-decoration-none">
                                <i class="bi bi-telephone me-1"></i><?= e((string) $guest['phone']) ?>
                            </a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.email')) ?></dt>
                    <dd class="col-sm-8">
                        <?php if (!empty($guest['email'])): ?>
                            <a href="mailto:<?= e((string) $guest['email']) ?>" class="text-decoration-none">
                                <i class="bi bi-envelope me-1"></i><?= e((string) $guest['email']) ?>
                            </a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>

        <!-- Address -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-geo-alt me-1"></i>
                    <?= e(t('guests.section_address')) ?>
                </h2>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted"><?= e(t('guests.country')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'country')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.region')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'region')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.city')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'city')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.sub_city')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'sub_city')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.woreda')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'woreda')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.kebele')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'kebele')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.house_number')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'house_number')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.address_line')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'address_line')) ?></dd>

                    <dt class="col-sm-4 text-muted fw-semibold"><?= e(t('guests.full_address')) ?></dt>
                    <dd class="col-sm-8 fw-semibold"><?= e($addressLine) ?></dd>
                </dl>
            </div>
        </div>

    </div>

    <!-- ==================== Right column ==================== -->
    <div class="col-lg-5">

        <!-- Identification -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-card-text me-1"></i>
                    <?= e(t('guests.section_id')) ?>
                </h2>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted"><?= e(t('guests.id_type')) ?></dt>
                    <dd class="col-sm-8">
                        <?= !empty($guest['id_type'])
                            ? e(t('guests.id_type.' . $guest['id_type']))
                            : '—' ?>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.id_number')) ?></dt>
                    <dd class="col-sm-8">
                        <?php if (!empty($guest['id_number'])): ?>
                            <span class="font-monospace"><?= e((string) $guest['id_number']) ?></span>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.id_issued_country')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'id_issued_country')) ?></dd>
                </dl>
                <div class="alert alert-info py-2 mb-0 mt-3 small">
                    <i class="bi bi-shield-lock me-1"></i>
                    <?= e(t('guests.id_visible_hint')) ?>
                </div>
            </div>
        </div>

        <!-- Emergency contact -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h2 class="h6 mb-0 text-uppercase text-muted">
                    <i class="bi bi-life-preserver me-1"></i>
                    <?= e(t('guests.section_emergency')) ?>
                </h2>
            </div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 text-muted"><?= e(t('guests.emergency_name')) ?></dt>
                    <dd class="col-sm-8"><?= e($v($guest, 'emergency_name')) ?></dd>

                    <dt class="col-sm-4 text-muted"><?= e(t('guests.emergency_phone')) ?></dt>
                    <dd class="col-sm-8">
                        <?php if (!empty($guest['emergency_phone'])): ?>
                            <a href="tel:<?= e((string) $guest['emergency_phone']) ?>" class="text-decoration-none">
                                <?= e((string) $guest['emergency_phone']) ?>
                            </a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>

        <!-- Notes -->
        <?php if (!empty($guest['notes'])): ?>
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-chat-left-text me-1"></i>
                        <?= e(t('common.notes')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <p class="small mb-0" style="white-space: pre-wrap;"><?= e((string) $guest['notes']) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Meta -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body small text-muted">
                <div class="d-flex justify-content-between">
                    <span><?= e(t('common.created_at')) ?></span>
                    <span><?= e($d($guest['created_at'] ?? null)) ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span><?= e(t('common.updated_at')) ?></span>
                    <span><?= e($d($guest['updated_at'] ?? null)) ?></span>
                </div>
                <?php if (!empty($guest['created_by_name'])): ?>
                    <div class="d-flex justify-content-between">
                        <span><?= e(t('common.created_by')) ?></span>
                        <span><?= e((string) $guest['created_by_name']) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<!-- Reservation history -->
<div class="card border-0 shadow-sm mt-2">
    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 text-uppercase text-muted">
            <i class="bi bi-calendar-check me-1"></i>
            <?= e(t('guests.reservation_history')) ?>
        </h2>
        <?php if (\App\Core\Auth::can('reservations.create')): ?>
            <a href="<?= e(url('/reservations/new?guest_id=' . (int) $guest['id'])) ?>"
               class="btn btn-sm btn-outline-success">
                <i class="bi bi-plus-lg me-1"></i><?= e(t('reservations.add')) ?>
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body <?= $reservations === [] ? '' : 'p-0' ?>">
        <?php if ($reservations === []): ?>
            <div class="text-center py-4">
                <i class="bi bi-calendar-x text-muted" style="font-size:2.5rem;"></i>
                <p class="text-muted small mb-0 mt-2">
                    <?= e(t('guests.no_reservations')) ?>
                </p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th><?= e(t('reservations.no')) ?></th>
                            <th><?= e(t('reservations.room')) ?></th>
                            <th><?= e(t('reservations.check_in')) ?></th>
                            <th><?= e(t('reservations.check_out')) ?></th>
                            <th class="text-end"><?= e(t('common.total')) ?></th>
                            <th class="text-end"><?= e(t('checkout.remaining')) ?></th>
                            <th class="text-center"><?= e(t('common.status')) ?></th>
                            <th class="text-end"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reservations as $res):
                            $status = (string) ($res['status'] ?? 'pending');
                        ?>
                            <tr>
                                <td class="font-monospace small fw-semibold">
                                    <a href="<?= e(url('/reservations/' . (int) $res['id'])) ?>" class="text-decoration-none">
                                        <?= e((string) $res['reservation_no']) ?>
                                    </a>
                                </td>
                                <td class="small">
                                    <span class="fw-semibold"><?= e((string) $res['room_number']) ?></span>
                                    <span class="text-muted">· <?= e((string) ($res['room_type_name'] ?? '')) ?></span>
                                </td>
                                <td class="small"><?= e((string) $res['check_in_date']) ?></td>
                                <td class="small">
                                    <?= e((string) $res['check_out_date']) ?>
                                    <span class="text-muted">(<?= (int) ($res['nights'] ?? 0) ?>)</span>
                                </td>
                                <td class="text-end small fw-semibold">
                                    ETB <?= e(number_format((float) ($res['total_amount'] ?? 0), 2)) ?>
                                </td>
                                <td class="text-end small <?= ((float) ($res['balance_amount'] ?? 0) > 0.01) ? 'text-danger fw-semibold' : 'text-success' ?>">
                                    ETB <?= e(number_format((float) ($res['balance_amount'] ?? 0), 2)) ?>
                                </td>
                                <td class="text-center">
                                    <?php require BASE_PATH . '/views/reservations/partials/status_badge.php'; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?= e(url('/reservations/' . (int) $res['id'])) ?>"
                                       class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canDelete): ?>
    <?php require __DIR__ . '/_delete_modal.php'; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
