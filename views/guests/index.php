<?php

declare(strict_types=1);

/**
 * views/guests/index.php
 * =========================================================
 * Guest list with search, filters, and pagination.
 *
 * Expected variables:
 *   $page       (array{items,total,page,per_page,last_page,from,to})
 *   $filters    (array<string,mixed>)  current filters
 *   $guestSvc   (\App\Services\GuestService)  for formatName + maskId
 *   $canCreate  (bool)
 *   $canEdit    (bool)
 *   $canDelete  (bool)
 * =========================================================
 */

$pageTitle = t('guests.title');
$activeNav = 'guests';
$bodyClass = 'page-guests';

$items     = $page['items']     ?? [];
$total     = $page['total']     ?? 0;
$currentP  = $page['page']      ?? 1;
$lastPage  = $page['last_page'] ?? 1;
$from      = $page['from']      ?? 0;
$to        = $page['to']        ?? 0;

/** Build the query string for pagination links, preserving filters. */
$buildQuery = static function (int $newPage) use ($filters): string {
    $params = array_filter([
        'q'         => $filters['q']         ?? '',
        'country'   => $filters['country']   ?? '',
        'id_type'   => $filters['id_type']   ?? '',
        'page'      => $newPage > 1 ? $newPage : null,
    ], static fn ($v): bool => $v !== '' && $v !== null);

    return $params === [] ? '' : '?' . http_build_query($params);
};

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('guests.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('guests.title')) ?>
                </li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('/dashboard')) ?>" class="btn btn-outline-secondary fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <?php if ($canCreate): ?>
            <a href="<?= e(url('/guests/new')) ?>" class="btn btn-success fw-bold">
                <i class="bi bi-person-plus me-1"></i><?= e(t('guests.add')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Filter / search bar -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('/guests')) ?>" class="row g-2 align-items-end">
            <div class="col-md-6 col-lg-5">
                <label for="f-q" class="form-label small text-muted mb-1">
                    <?= e(t('common.search')) ?>
                </label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input
                        type="text"
                        name="q"
                        id="f-q"
                        class="form-control"
                        value="<?= e((string) ($filters['q'] ?? '')) ?>"
                        placeholder="<?= e(t('guests.search_placeholder')) ?>"
                        autofocus>
                </div>
            </div>

            <div class="col-md-3 col-lg-2">
                <label for="f-country" class="form-label small text-muted mb-1"><?= e(t('guests.country')) ?></label>
                <input type="text" name="country" id="f-country"
                       class="form-control form-control-sm"
                       value="<?= e((string) ($filters['country'] ?? '')) ?>">
            </div>

            <div class="col-md-3 col-lg-3">
                <label for="f-idtype" class="form-label small text-muted mb-1"><?= e(t('guests.id_type')) ?></label>
                <select name="id_type" id="f-idtype" class="form-select form-select-sm">
                    <option value=""><?= e(t('common.select')) ?></option>
                    <?php foreach (['kebele_id', 'passport', 'drivers_license', 'resident_permit', 'other'] as $idType): ?>
                        <option value="<?= e($idType) ?>"
                            <?= ($filters['id_type'] ?? '') === $idType ? 'selected' : '' ?>>
                            <?= e(t('guests.id_type.' . $idType)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-12 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-fill">
                    <i class="bi bi-funnel"></i>
                </button>
                <a href="<?= e(url('/guests')) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-circle"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Result summary -->
<div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
    <div>
        <?php if ($total > 0): ?>
            <?= e(t('common.showing')) ?>
            <strong><?= (int) $from ?>–<?= (int) $to ?></strong>
            <?= e(t('common.of')) ?>
            <strong><?= (int) $total ?></strong>
            <?= e(t('common.entries')) ?>
        <?php else: ?>
            <?= e(t('common.no_results')) ?>
        <?php endif; ?>
    </div>
    <div>
        <?= e(t('common.page')) ?> <?= (int) $currentP ?> / <?= (int) $lastPage ?>
    </div>
</div>

<!-- Table -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if ($items === []): ?>
            <div class="text-center py-5">
                <i class="bi bi-person-x text-muted" style="font-size:3rem;"></i>
                <p class="text-muted mt-3 mb-0"><?= e(t('common.no_results')) ?></p>
                <?php if ($canCreate): ?>
                    <a href="<?= e(url('/guests/new')) ?>" class="btn btn-success mt-3">
                        <i class="bi bi-person-plus me-1"></i><?= e(t('guests.add')) ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 130px;"><?= e(t('guests.guest_no')) ?></th>
                            <th><?= e(t('guests.full_name')) ?></th>
                            <th style="width: 160px;"><?= e(t('guests.phone')) ?></th>
                            <th style="width: 180px;"><?= e(t('guests.id_number')) ?></th>
                            <th style="width: 140px;"><?= e(t('guests.nationality')) ?></th>
                            <th class="text-end" style="width: 140px;"><?= e(t('common.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $g): ?>
                            <tr>
                                <td>
                                    <span class="badge text-bg-dark font-monospace">
                                        <?= e((string) $g['guest_no']) ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="<?= e(url('/guests/' . $g['id'])) ?>"
                                       class="text-decoration-none fw-semibold">
                                        <?= e($guestSvc->formatName($g)) ?>
                                    </a>
                                    <?php if (!empty($g['email'])): ?>
                                        <div class="small text-muted">
                                            <i class="bi bi-envelope me-1"></i><?= e((string) $g['email']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?php if (!empty($g['phone'])): ?>
                                        <a href="tel:<?= e((string) $g['phone']) ?>" class="text-decoration-none">
                                            <?= e((string) $g['phone']) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <span class="text-muted font-monospace">
                                        <?= e($guestSvc->maskId($g['id_number'] ?? null)) ?>
                                    </span>
                                    <?php if (!empty($g['id_type'])): ?>
                                        <div class="text-muted">
                                            <small><?= e(t('guests.id_type.' . $g['id_type'])) ?></small>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?= e((string) ($g['nationality'] ?? '—')) ?>
                                    <?php if (!empty($g['country']) && $g['country'] !== $g['nationality']): ?>
                                        <div class="text-muted"><?= e((string) $g['country']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?= e(url('/guests/' . $g['id'])) ?>"
                                       class="btn btn-sm btn-outline-secondary"
                                       title="<?= e(t('common.view')) ?>">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <?php if ($canEdit): ?>
                                        <a href="<?= e(url('/guests/' . $g['id'] . '/edit')) ?>"
                                           class="btn btn-sm btn-outline-primary"
                                           title="<?= e(t('common.edit')) ?>">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteGuestModal"
                                                data-delete-action="<?= e(url('/guests/' . $g['id'] . '/delete')) ?>"
                                                data-delete-name="<?= e($guestSvc->formatName($g)) ?> (<?= e((string) $g['guest_no']) ?>)">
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

<!-- Pagination -->
<?php if ($lastPage > 1): ?>
    <?php
    $pagination = [
        'current'    => $currentP,
        'last'       => $lastPage,
        'baseUrl'    => url('/guests'),
        'queryBuild' => $buildQuery,
    ];
    require __DIR__ . '/partials/pagination.php';
    ?>
<?php endif; ?>

<?php if ($canDelete && $items !== []): ?>
    <?php require __DIR__ . '/_delete_modal.php'; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
