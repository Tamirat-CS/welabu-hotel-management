<?php

declare(strict_types=1);

/**
 * views/settings/index.php
 * =========================================================
 * Hotel settings form.
 *
 * Expected variables:
 *   $groups        (array)   from SettingsService::grouped()
 *   $errors        (array<string,string>)  field => translated message
 *   $errorGlobal   (?string)  top-level error message
 *   $canUpdate     (bool)     settings.update permission
 * =========================================================
 */

$pageTitle = t('settings.title');
$activeNav = 'settings';
$bodyClass = 'page-settings';

$groups      = $groups      ?? [];
$errors      = $errors      ?? [];
$errorGlobal = $errorGlobal ?? null;
$canUpdate   = $canUpdate   ?? false;

// Which keys map to which input type + icon per field
$fieldTypes = [
    'hotel.name'            => 'text',
    'hotel.logo'            => 'text',
    'hotel.address'         => 'text',
    'hotel.region'          => 'text',
    'hotel.city'            => 'text',
    'hotel.phone'           => 'tel',
    'hotel.email'           => 'email',
    'hotel.tin'             => 'text',
    'hotel.license'         => 'text',
    'currency.code'         => 'text',
    'currency.symbol'       => 'text',
    'tax.vat_percent'       => 'number',
    'tax.service_percent'   => 'number',
    'checkin.time'          => 'time',
    'checkout.time'         => 'time',
    'reservation.prefix'    => 'text',
    'invoice.prefix'        => 'text',
    'payment.prefix'        => 'text',
    'guest.prefix'          => 'text',
];

$fieldLabels = [
    'hotel.name'            => 'settings.field_hotel_name',
    'hotel.logo'            => 'settings.hotel_logo',
    'hotel.address'         => 'settings.field_hotel_address',
    'hotel.region'          => 'settings.field_hotel_region',
    'hotel.city'            => 'settings.field_hotel_city',
    'hotel.phone'           => 'settings.field_hotel_phone',
    'hotel.email'           => 'settings.field_hotel_email',
    'hotel.tin'             => 'settings.hotel_tin',
    'hotel.license'         => 'settings.hotel_license',
    'currency.code'         => 'settings.currency_code',
    'currency.symbol'       => 'settings.currency_symbol',
    'tax.vat_percent'       => 'settings.field_vat',
    'tax.service_percent'   => 'settings.field_service_charge',
    'checkin.time'          => 'settings.checkin_default',
    'checkout.time'         => 'settings.checkout_default',
    'reservation.prefix'    => 'settings.reservation_prefix',
    'invoice.prefix'        => 'settings.invoice_prefix',
    'payment.prefix'        => 'settings.payment_prefix',
    'guest.prefix'          => 'settings.guest_prefix',
];

$groupIcons = [
    'hotel'    => 'bi-building',
    'currency' => 'bi-cash-stack',
    'tax'      => 'bi-percent',
    'booking'  => 'bi-clock',
    'prefixes' => 'bi-hash',
    'other'    => 'bi-gear',
];

$errorClass = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : '';
$errorText  = static function (string $k) use ($errors): string {
    return isset($errors[$k])
        ? '<div class="invalid-feedback">' . e($errors[$k]) . '</div>'
        : '';
};

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1"><?= e(t('settings.title')) ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="<?= e(url('/dashboard')) ?>"><?= e(t('nav.dashboard')) ?></a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= e(t('settings.title')) ?>
                </li>
            </ol>
        </nav>
    </div>
</div>

<?php if ($errorGlobal !== null): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errorGlobal) ?>
    </div>
<?php endif; ?>

<?php if (!$canUpdate): ?>
    <div class="alert alert-info d-flex align-items-center" role="alert">
        <i class="bi bi-info-circle me-2"></i>
        <div><?= e(t('settings.read_only_hint')) ?></div>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url('/settings')) ?>" novalidate>
    <?= csrf_field() ?>

    <?php foreach ($groups as $group): ?>
        <?php
        $groupKey = (string) $group['group_key'];
        $icon     = $groupIcons[$groupKey] ?? 'bi-gear';
        ?>
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white">
                <h2 class="h6 mb-0">
                    <i class="bi <?= e($icon) ?> me-2"></i>
                    <?= e(t((string) $group['label_key'])) ?>
                </h2>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <?php foreach ($group['items'] as $key => $setting): ?>
                        <?php
                        $inputType = $fieldTypes[$key] ?? 'text';
                        $labelKey  = $fieldLabels[$key] ?? $key;
                        $value     = (string) $setting['raw'];
                        $isEmail   = ($inputType === 'email');
                        $isNumber  = ($inputType === 'number');
                        ?>
                        <div class="col-md-6">
                            <label for="s-<?= e(str_replace('.', '-', $key)) ?>" class="form-label">
                                <?= e(t($labelKey)) ?>
                            </label>
                            <?php if ($isNumber): ?>
                                <input
                                    type="number"
                                    name="<?= e($key) ?>"
                                    id="s-<?= e(str_replace('.', '-', $key)) ?>"
                                    class="form-control<?= $errorClass($key) ?>"
                                    value="<?= e($value) ?>"
                                    step="0.01"
                                    min="0"
                                    max="100"
                                    <?= $canUpdate ? '' : 'disabled' ?>>
                            <?php elseif ($inputType === 'time'): ?>
                                <input
                                    type="time"
                                    name="<?= e($key) ?>"
                                    id="s-<?= e(str_replace('.', '-', $key)) ?>"
                                    class="form-control<?= $errorClass($key) ?>"
                                    value="<?= e($value) ?>"
                                    <?= $canUpdate ? '' : 'disabled' ?>>
                            <?php else: ?>
                                <input
                                    type="<?= e($inputType) ?>"
                                    name="<?= e($key) ?>"
                                    id="s-<?= e(str_replace('.', '-', $key)) ?>"
                                    class="form-control<?= $errorClass($key) ?>"
                                    value="<?= e($value) ?>"
                                    maxlength="<?= $isEmail ? '120' : '60' ?>"
                                    <?= $canUpdate ? '' : 'disabled' ?>>
                            <?php endif; ?>
                            <?= $errorText($key) ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($groupKey === 'prefixes'): ?>
                    <div class="form-text mt-2">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= e(t('settings.prefixes_hint')) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if ($canUpdate): ?>
        <div class="d-flex gap-2 flex-wrap">
            <button type="submit" class="btn btn-success">
                <i class="bi bi-check2-circle me-1"></i><?= e(t('settings.save_all')) ?>
            </button>
            <a href="<?= e(url('/dashboard')) ?>" class="btn btn-outline-secondary">
                <?= e(t('common.cancel')) ?>
            </a>
        </div>
    <?php endif; ?>
</form>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
