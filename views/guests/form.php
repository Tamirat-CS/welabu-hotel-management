<?php

declare(strict_types=1);

/**
 * views/guests/form.php
 * =========================================================
 * Create / edit guest form.
 *
 * Expected variables:
 *   $mode    (string)  'create' | 'edit'
 *   $guest   (array<string,mixed>|null)
 *   $errors  (array<string,string>)
 *   $warning (?string)  duplicate-phone warning from a previous attempt
 *   $action  (string)
 * =========================================================
 */

$mode     = $mode     ?? 'create';
$guest    = $guest    ?? null;
$errors   = $errors   ?? [];
$warning  = $warning  ?? null;
$action   = $action   ?? url('/guests');

$isEdit = $mode === 'edit';
$pageTitle = $isEdit ? t('guests.edit') : t('guests.add');
$activeNav = 'guests';
$bodyClass = 'page-guests page-guest-' . $mode;

// Sticky values: old() > existing guest > default
$val = static function (string $key, mixed $default = '') use ($guest): mixed {
    return old($key, $guest[$key] ?? $default);
};

$valueGivenName       = $val('given_name');
$valueFatherName      = $val('father_name');
$valueGrandfatherName = $val('grandfather_name');
$valueFamilyName      = $val('family_name');
$valueGender          = $val('gender');
$valueDob             = $val('date_of_birth');
$valueNationality     = $val('nationality');
$valueCountry         = $val('country');
$valuePhone           = $val('phone');
$valueEmail           = $val('email');
$valueRegion          = $val('region');
$valueCity            = $val('city');
$valueSubCity         = $val('sub_city');
$valueWoreda          = $val('woreda');
$valueKebele          = $val('kebele');
$valueHouseNumber     = $val('house_number');
$valueAddressLine     = $val('address_line');
$valueIdType          = $val('id_type');
$valueIdNumber        = $val('id_number');
$valueIdIssuedCountry = $val('id_issued_country');
$valueEmergencyName   = $val('emergency_name');
$valueEmergencyPhone  = $val('emergency_phone');
$valueNotes           = $val('notes');

$errorClass = static fn (string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$errorText  = static function (string $f) use ($errors): string {
    return isset($errors[$f])
        ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>'
        : '';
};

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e($pageTitle) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/guests')) ?>"><?= e(t('guests.title')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($pageTitle) ?></li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('/guests')) ?>" class="btn btn-sm btn-outline-secondary fw-bold">
            <i class="bi bi-arrow-left me-1"></i><?= e(t('common.back')) ?>
        </a>
        <?php if ($isEdit && !empty($guest['id'])): ?>
            <a href="<?= e(url('/guests/' . $guest['id'])) ?>" class="btn btn-sm btn-outline-primary fw-bold">
                <i class="bi bi-eye me-1"></i><?= e(t('common.view')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errors['_global']) ?>
    </div>
<?php endif; ?>

<?php if ($warning !== null && $warning !== ''): ?>
    <div class="alert alert-warning" role="alert">
        <i class="bi bi-exclamation-circle-fill me-2"></i><?= e($warning) ?>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" novalidate>
    <?= csrf_field() ?>

    <div class="row">
        <div class="col-lg-10 col-xl-9">

            <!-- ============ Identity ============ -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-person-badge me-1"></i>
                        <?= e(t('guests.section_identity')) ?>
                    </h2>
                </div>
                <div class="card-body">

                    <?php if ($isEdit && !empty($guest['guest_no'])): ?>
                        <div class="mb-3">
                            <label class="form-label small text-muted"><?= e(t('guests.guest_no')) ?></label>
                            <div>
                                <span class="badge text-bg-dark font-monospace fs-6">
                                    <?= e((string) $guest['guest_no']) ?>
                                </span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="given_name" class="form-label">
                                <?= e(t('guests.given_name')) ?>
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                id="given_name"
                                name="given_name"
                                class="form-control<?= $errorClass('given_name') ?>"
                                value="<?= e((string) $valueGivenName) ?>"
                                maxlength="80"
                                required
                                autofocus>
                            <?= $errorText('given_name') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="father_name" class="form-label">
                                <?= e(t('guests.father_name')) ?>
                                <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <input
                                type="text"
                                id="father_name"
                                name="father_name"
                                class="form-control<?= $errorClass('father_name') ?>"
                                value="<?= e((string) $valueFatherName) ?>"
                                maxlength="80">
                            <?= $errorText('father_name') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="grandfather_name" class="form-label">
                                <?= e(t('guests.grandfather_name')) ?>
                                <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <input
                                type="text"
                                id="grandfather_name"
                                name="grandfather_name"
                                class="form-control<?= $errorClass('grandfather_name') ?>"
                                value="<?= e((string) $valueGrandfatherName) ?>"
                                maxlength="80">
                            <?= $errorText('grandfather_name') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="family_name" class="form-label">
                                <?= e(t('guests.family_name')) ?>
                                <span class="text-muted small">(<?= e(t('guests.family_name_hint')) ?>)</span>
                            </label>
                            <input
                                type="text"
                                id="family_name"
                                name="family_name"
                                class="form-control<?= $errorClass('family_name') ?>"
                                value="<?= e((string) $valueFamilyName) ?>"
                                maxlength="80">
                            <?= $errorText('family_name') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="gender" class="form-label"><?= e(t('guests.gender')) ?></label>
                            <select name="gender" id="gender" class="form-select<?= $errorClass('gender') ?>">
                                <option value=""><?= e(t('common.select')) ?></option>
                                <?php foreach (['male', 'female', 'other', 'undisclosed'] as $g): ?>
                                    <option value="<?= e($g) ?>" <?= $valueGender === $g ? 'selected' : '' ?>>
                                        <?= e(t('guests.gender.' . $g)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= $errorText('gender') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="date_of_birth" class="form-label"><?= e(t('guests.dob')) ?></label>
                            <input
                                type="date"
                                id="date_of_birth"
                                name="date_of_birth"
                                class="form-control<?= $errorClass('date_of_birth') ?>"
                                value="<?= e((string) $valueDob) ?>">
                            <?= $errorText('date_of_birth') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="nationality" class="form-label"><?= e(t('guests.nationality')) ?></label>
                            <input
                                type="text"
                                id="nationality"
                                name="nationality"
                                class="form-control<?= $errorClass('nationality') ?>"
                                value="<?= e((string) $valueNationality) ?>"
                                maxlength="60">
                            <?= $errorText('nationality') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============ Contact ============ -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-telephone me-1"></i>
                        <?= e(t('guests.section_contact')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="phone" class="form-label"><?= e(t('guests.phone')) ?></label>
                            <input
                                type="text"
                                id="phone"
                                name="phone"
                                class="form-control<?= $errorClass('phone') ?>"
                                value="<?= e((string) $valuePhone) ?>"
                                maxlength="20"
                                placeholder="+251 9XX XXX XXX">
                            <?= $errorText('phone') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label"><?= e(t('guests.email')) ?></label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                class="form-control<?= $errorClass('email') ?>"
                                value="<?= e((string) $valueEmail) ?>"
                                maxlength="120">
                            <?= $errorText('email') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============ Address ============ -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-geo-alt me-1"></i>
                        <?= e(t('guests.section_address')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="country" class="form-label"><?= e(t('guests.country')) ?></label>
                            <input
                                type="text"
                                id="country"
                                name="country"
                                class="form-control<?= $errorClass('country') ?>"
                                value="<?= e((string) $valueCountry) ?>"
                                maxlength="60">
                            <?= $errorText('country') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="region" class="form-label"><?= e(t('guests.region')) ?></label>
                            <input
                                type="text"
                                id="region"
                                name="region"
                                class="form-control<?= $errorClass('region') ?>"
                                value="<?= e((string) $valueRegion) ?>"
                                maxlength="60">
                            <?= $errorText('region') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="city" class="form-label"><?= e(t('guests.city')) ?></label>
                            <input
                                type="text"
                                id="city"
                                name="city"
                                class="form-control<?= $errorClass('city') ?>"
                                value="<?= e((string) $valueCity) ?>"
                                maxlength="60">
                            <?= $errorText('city') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="sub_city" class="form-label"><?= e(t('guests.sub_city')) ?></label>
                            <input
                                type="text"
                                id="sub_city"
                                name="sub_city"
                                class="form-control<?= $errorClass('sub_city') ?>"
                                value="<?= e((string) $valueSubCity) ?>"
                                maxlength="60">
                            <?= $errorText('sub_city') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="woreda" class="form-label"><?= e(t('guests.woreda')) ?></label>
                            <input
                                type="text"
                                id="woreda"
                                name="woreda"
                                class="form-control<?= $errorClass('woreda') ?>"
                                value="<?= e((string) $valueWoreda) ?>"
                                maxlength="60">
                            <?= $errorText('woreda') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="kebele" class="form-label"><?= e(t('guests.kebele')) ?></label>
                            <input
                                type="text"
                                id="kebele"
                                name="kebele"
                                class="form-control<?= $errorClass('kebele') ?>"
                                value="<?= e((string) $valueKebele) ?>"
                                maxlength="60">
                            <?= $errorText('kebele') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="house_number" class="form-label"><?= e(t('guests.house_number')) ?></label>
                            <input
                                type="text"
                                id="house_number"
                                name="house_number"
                                class="form-control<?= $errorClass('house_number') ?>"
                                value="<?= e((string) $valueHouseNumber) ?>"
                                maxlength="30">
                            <?= $errorText('house_number') ?>
                        </div>

                        <div class="col-md-8">
                            <label for="address_line" class="form-label"><?= e(t('guests.address_line')) ?></label>
                            <input
                                type="text"
                                id="address_line"
                                name="address_line"
                                class="form-control<?= $errorClass('address_line') ?>"
                                value="<?= e((string) $valueAddressLine) ?>"
                                maxlength="255"
                                placeholder="<?= e(t('guests.address_line_hint')) ?>">
                            <?= $errorText('address_line') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============ Identification ============ -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-card-text me-1"></i>
                        <?= e(t('guests.section_id')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="id_type" class="form-label"><?= e(t('guests.id_type')) ?></label>
                            <select name="id_type" id="id_type" class="form-select<?= $errorClass('id_type') ?>">
                                <option value=""><?= e(t('common.select')) ?></option>
                                <?php foreach (['kebele_id', 'passport', 'drivers_license', 'resident_permit', 'other'] as $idType): ?>
                                    <option value="<?= e($idType) ?>" <?= $valueIdType === $idType ? 'selected' : '' ?>>
                                        <?= e(t('guests.id_type.' . $idType)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= $errorText('id_type') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="id_number" class="form-label"><?= e(t('guests.id_number')) ?></label>
                            <input
                                type="text"
                                id="id_number"
                                name="id_number"
                                class="form-control font-monospace<?= $errorClass('id_number') ?>"
                                value="<?= e((string) $valueIdNumber) ?>"
                                maxlength="60">
                            <?= $errorText('id_number') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="id_issued_country" class="form-label">
                                <?= e(t('guests.id_issued_country')) ?>
                            </label>
                            <input
                                type="text"
                                id="id_issued_country"
                                name="id_issued_country"
                                class="form-control<?= $errorClass('id_issued_country') ?>"
                                value="<?= e((string) $valueIdIssuedCountry) ?>"
                                maxlength="60">
                            <?= $errorText('id_issued_country') ?>
                        </div>

                        <div class="col-12">
                            <div class="alert alert-info py-2 mb-0 small">
                                <i class="bi bi-shield-lock me-1"></i>
                                <?= e(t('guests.id_privacy_hint')) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============ Emergency & Notes ============ -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-bottom">
                    <h2 class="h6 mb-0 text-uppercase text-muted">
                        <i class="bi bi-chat-left-text me-1"></i>
                        <?= e(t('guests.section_emergency')) ?>
                    </h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="emergency_name" class="form-label">
                                <?= e(t('guests.emergency_name')) ?>
                            </label>
                            <input
                                type="text"
                                id="emergency_name"
                                name="emergency_name"
                                class="form-control<?= $errorClass('emergency_name') ?>"
                                value="<?= e((string) $valueEmergencyName) ?>"
                                maxlength="120">
                            <?= $errorText('emergency_name') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="emergency_phone" class="form-label">
                                <?= e(t('guests.emergency_phone')) ?>
                            </label>
                            <input
                                type="text"
                                id="emergency_phone"
                                name="emergency_phone"
                                class="form-control<?= $errorClass('emergency_phone') ?>"
                                value="<?= e((string) $valueEmergencyPhone) ?>"
                                maxlength="20">
                            <?= $errorText('emergency_phone') ?>
                        </div>

                        <div class="col-12">
                            <label for="notes" class="form-label">
                                <?= e(t('common.notes')) ?>
                                <span class="text-muted small">(<?= e(t('common.optional')) ?>)</span>
                            </label>
                            <textarea
                                id="notes"
                                name="notes"
                                class="form-control<?= $errorClass('notes') ?>"
                                rows="3"
                                maxlength="1000"><?= e((string) $valueNotes) ?></textarea>
                            <?= $errorText('notes') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============ Buttons ============ -->
            <div class="d-flex gap-2 flex-wrap mb-4">
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-check2-circle me-1"></i>
                    <?= e($isEdit ? t('common.save_changes') : t('guests.save_new')) ?>
                </button>
                <a href="<?= e(url('/guests')) ?>" class="btn btn-outline-secondary">
                    <?= e(t('common.cancel')) ?>
                </a>
            </div>

        </div>
    </div>
</form>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
