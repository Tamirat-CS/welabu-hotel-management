<?php

declare(strict_types=1);

/**
 * views/services/index.php
 * Admin Service Catalog & Photo Upload Management (/services).
 */

/** @var array<int,array<string,mixed>> $services */
$services  = $services ?? [];
$pageTitle = t('nav.services') . ' & Photos';
$activeNav = 'services';
$bodyClass = 'page-services';

ob_start();
?>

<div class="card border-0 shadow-sm dashboard-hero mb-4">
    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <div class="hero-hotel-tag"><i class="bi bi-images"></i> <?= e(t('services.admin_title')) ?></div>
            <h1 class="h4 mb-1"><?= e(t('services.admin_title')) ?></h1>
            <p class="text-muted mb-0 small"><?= e(t('services.admin_subtitle')) ?></p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="<?= e(url('/dashboard')) ?>" class="btn btn-sm btn-outline-light fw-bold">
                <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
            </a>
            <a href="<?= e(url('/services/browse')) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-warning text-dark fw-bold">
                <i class="bi bi-eye me-1"></i><?= e(t('services.browse_btn')) ?>
            </a>
        </div>
    </div>
</div>

<!-- Service Availability Strip -->
<?php
$svcTotal = count($services);
$svcOn    = count(array_filter($services, static fn (array $r): bool => (int) ($r['is_active'] ?? 0) === 1));
$svcOff   = $svcTotal - $svcOn;
?>
<div class="row g-3 mb-4">
    <div class="col-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold">Total Services</div>
                    <div class="h4 fw-bold mb-0"><?= $svcTotal ?></div>
                </div>
                <i class="bi bi-grid-fill fs-3 text-primary"></i>
            </div>
        </div>
    </div>
    <div class="col-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold">Available Today (ON)</div>
                    <div class="h4 fw-bold mb-0 text-success"><?= $svcOn ?></div>
                </div>
                <i class="bi bi-toggle-on fs-2 text-success"></i>
            </div>
        </div>
    </div>
    <div class="col-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted fw-semibold">Unavailable / Taken (OFF)</div>
                    <div class="h4 fw-bold mb-0 text-danger"><?= $svcOff ?></div>
                </div>
                <i class="bi bi-toggle-off fs-2 text-danger"></i>
            </div>
        </div>
    </div>
</div>

<!-- Add New Service Form -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-dark text-white py-2 px-3">
        <h2 class="h6 text-white fw-bold mb-0"><i class="bi bi-plus-circle-fill text-warning me-2"></i><?= e(t('services.add_new')) ?></h2>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('/services')) ?>" enctype="multipart/form-data" class="row g-3">
            <?= csrf_field() ?>
            <div class="col-md-4">
                <label for="new_svc_name" class="form-label"><?= e(t('services.name')) ?> <span class="text-danger">*</span></label>
                <input type="text" name="name" id="new_svc_name" class="form-control" maxlength="80" placeholder="e.g. Special Beyaynetu" required>
            </div>
            <div class="col-md-2">
                <label for="new_svc_code" class="form-label"><?= e(t('services.code')) ?></label>
                <input type="text" name="code" id="new_svc_code" class="form-control font-monospace" maxlength="30" placeholder="BEYAYNET">
            </div>
            <div class="col-md-2">
                <label for="new_svc_price" class="form-label"><?= e(t('services.price_etb')) ?> <span class="text-danger">*</span></label>
                <input type="number" name="price" id="new_svc_price" class="form-control" step="0.01" min="0" required placeholder="250.00">
            </div>
            <div class="col-md-4">
                <label for="new_svc_photo" class="form-label"><?= e(t('services.photo')) ?></label>
                <input type="file" name="service_photo" id="new_svc_photo" class="form-control" accept="image/png,image/jpeg,image/webp">
            </div>
            <div class="col-md-9">
                <label for="new_svc_desc" class="form-label"><?= e(t('common.description')) ?></label>
                <input type="text" name="description" id="new_svc_desc" class="form-control" placeholder="Short description visible to customers">
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-success w-100 fw-bold">
                    <i class="bi bi-cloud-arrow-up-fill me-1"></i><?= e(t('services.add_new')) ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Existing Services List -->
<div class="row g-3">
    <?php foreach ($services as $svc):
        $sid    = (int) $svc['id'];
        $hasImg = !empty($svc['image_path']);
        $isOn   = ((int) ($svc['is_active'] ?? 1) === 1);
        $availNow = (bool) ($svc['is_available'] ?? $isOn);
        $availReason = (string) ($svc['availability_reason'] ?? '');
    ?>
        <div class="col-md-6 col-lg-4">
            <div class="card border-0 shadow-sm h-100 overflow-hidden <?= $availNow ? '' : 'border border-danger-subtle' ?>">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3 gap-2">
                    <span class="badge text-bg-light text-dark font-monospace fw-bold"><?= e((string) $svc['code']) ?></span>
                    <div class="d-flex align-items-center gap-2">
                        <?php if ($availNow): ?>
                            <span class="badge text-bg-success fw-bold"><i class="bi bi-check-circle-fill me-1"></i>ON &middot; Available</span>
                        <?php elseif (!$isOn): ?>
                            <span class="badge text-bg-danger fw-bold"><i class="bi bi-slash-circle-fill me-1"></i>OFF &middot; Unavailable</span>
                        <?php else: ?>
                            <span class="badge text-bg-warning text-dark fw-bold"><i class="bi bi-calendar-x-fill me-1"></i>Taken Today</span>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('/services/' . $sid . '/toggle')) ?>" class="d-inline">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-xs <?= $isOn ? 'btn-outline-danger text-white border-danger' : 'btn-success text-white' ?> fw-bold">
                                <i class="bi bi-toggle-<?= $isOn ? 'off' : 'on' ?> me-1"></i><?= $isOn ? 'Turn OFF' : 'Turn ON' ?>
                            </button>
                        </form>
                    </div>
                </div>
                <?php if ($hasImg): ?>
                    <img src="<?= e(url('/services/' . $sid . '/image')) ?>"
                         alt="<?= e((string) $svc['name']) ?>"
                         class="card-img-top"
                         style="height:160px;object-fit:cover;<?= $availNow ? '' : 'filter:grayscale(45%);opacity:.75;' ?>">
                <?php else: ?>
                    <div class="d-flex flex-column align-items-center justify-content-center text-white"
                         style="height:120px;background:linear-gradient(135deg,#074825 0%,#0b6e3a 100%);">
                        <i class="bi bi-image text-warning fs-2"></i>
                        <span class="small opacity-75">No photo uploaded yet</span>
                    </div>
                <?php endif; ?>
                <?php if (!$availNow && $availReason !== ''): ?>
                    <div class="px-3 py-1 bg-danger-subtle text-danger-emphasis small fw-semibold border-bottom">
                        <i class="bi bi-info-circle-fill me-1"></i><?= e($availReason) ?>
                    </div>
                <?php endif; ?>
                <div class="card-body">
                    <form method="post" action="<?= e(url('/services/' . $sid . '/update')) ?>" enctype="multipart/form-data" class="d-grid gap-2">
                        <?= csrf_field() ?>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small text-muted fw-bold">#<?= $sid ?></span>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="act_<?= $sid ?>" <?= $isOn ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-bold" for="act_<?= $sid ?>">Available (ON)</label>
                            </div>
                        </div>
                        <input type="hidden" name="code" value="<?= e((string) $svc['code']) ?>">
                        <div>
                            <label class="form-label small mb-1"><?= e(t('services.name')) ?></label>
                            <input type="text" name="name" class="form-control form-control-sm fw-bold" value="<?= e((string) $svc['name']) ?>" required>
                        </div>
                        <div>
                            <label class="form-label small mb-1"><?= e(t('services.price_etb')) ?></label>
                            <input type="number" name="price" step="0.01" min="0" class="form-control form-control-sm fw-bold" value="<?= e(number_format((float) $svc['price'], 2, '.', '')) ?>" required>
                        </div>
                        <div>
                            <label class="form-label small mb-1"><?= e(t('common.description')) ?></label>
                            <input type="text" name="description" class="form-control form-control-sm" value="<?= e((string) ($svc['description'] ?? '')) ?>">
                        </div>
                        <div>
                            <label class="form-label small mb-1"><?= e(t('services.upload_replace_photo')) ?></label>
                            <input type="file" name="service_photo" class="form-control form-control-sm" accept="image/png,image/jpeg,image/webp">
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary fw-bold mt-1">
                            <i class="bi bi-save2 me-1"></i><?= e(t('common.save_changes')) ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
