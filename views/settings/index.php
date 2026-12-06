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
                        $value     = (string) old($key, $setting['raw']);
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
                            <?php else:
                                $maxLen = match ($key) {
                                    'hotel.name'      => 60,
                                    'hotel.email'     => 120,
                                    'hotel.phone'     => 20,
                                    'currency.code'   => 3,
                                    'currency.symbol' => 5,
                                    'reservation.prefix', 'invoice.prefix', 'payment.prefix', 'guest.prefix' => 10,
                                    default           => 255,
                                };
                            ?>
                                <input
                                    type="<?= e($inputType) ?>"
                                    name="<?= e($key) ?>"
                                    id="s-<?= e(str_replace('.', '-', $key)) ?>"
                                    class="form-control<?= $errorClass($key) ?>"
                                    value="<?= e($value) ?>"
                                    maxlength="<?= $maxLen ?>"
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
        <div class="d-flex gap-2 flex-wrap mb-4">
            <button type="submit" class="btn btn-success">
                <i class="bi bi-check2-circle me-1"></i><?= e(t('settings.save_all')) ?>
            </button>
            <a href="<?= e(url('/dashboard')) ?>" class="btn btn-outline-secondary">
                <?= e(t('common.cancel')) ?>
            </a>
        </div>
    <?php endif; ?>
</form>

<!-- Extended Service Configuration: Email OTP Delivery, Location GPS & Payment Accounts -->
<?php
$mailDriver      = (string) service_config('mail.driver', config('mail.driver', 'log'));
$mailFromAddress = (string) service_config('mail.from_address', config('mail.from_address', 'noreply@welabuhotel.et'));
$mailFromName    = (string) service_config('mail.from_name', config('mail.from_name', 'Welabu Motel'));
$brevoSet        = trim((string) service_config('mail.brevo_api_key', config('mail.brevo_api_key', ''))) !== '';
$webhookUrl      = (string) service_config('mail.webhook_url', config('mail.webhook_url', ''));
$smtpHost        = (string) service_config('mail.smtp_host', config('mail.host', 'smtp.gmail.com'));
$smtpPort        = (string) service_config('mail.smtp_port', (string) config('mail.port', 587));
$smtpUser        = (string) service_config('mail.smtp_username', config('mail.username', ''));
$smtpPassSet     = trim((string) service_config('mail.smtp_password', config('mail.password', ''))) !== '';
$smtpEnc         = (string) service_config('mail.smtp_encryption', config('mail.encryption', 'tls'));

$hotelLat        = (string) service_config('hotel.lat', '8.6667');
$hotelLng        = (string) service_config('hotel.lng', '38.2167');
$cbeAccount      = (string) service_config('payment.cbe_account', '1000371325836');
$telebirrNum     = (string) service_config('payment.telebirr_number', '0930909214');
$tuluBoloFee     = (string) service_config('delivery.tulu_bolo_fee', '50.00');
$corridorFee     = (string) service_config('delivery.corridor_fee', '150.00');
?>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h2 class="h6 mb-0">
            <i class="bi bi-envelope-at me-2 text-success"></i><?= e(t('settings.otp_location_section')) ?>
        </h2>
        <span class="badge text-bg-<?= $mailDriver === 'log' ? 'warning' : 'success' ?>">
            <?= e(strtoupper($mailDriver)) ?>
        </span>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('/settings/service-config')) ?>" novalidate>
            <?= csrf_field() ?>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label for="sc-mail-driver" class="form-label fw-semibold"><?= e(t('settings.mail_driver')) ?></label>
                    <select name="mail_driver" id="sc-mail-driver" class="form-select" <?= $canUpdate ? '' : 'disabled' ?>>
                        <option value="brevo" <?= $mailDriver === 'brevo' ? 'selected' : '' ?>>Brevo Free API (300/day, Easiest)</option>
                        <option value="webhook" <?= $mailDriver === 'webhook' ? 'selected' : '' ?>>Google Apps Script Webhook (Free Gmail)</option>
                        <option value="smtp" <?= $mailDriver === 'smtp' ? 'selected' : '' ?>>SMTP (Gmail / Custom Host)</option>
                        <option value="mail" <?= $mailDriver === 'mail' ? 'selected' : '' ?>>Server PHP mail()</option>
                        <option value="log" <?= $mailDriver === 'log' ? 'selected' : '' ?>>Local Dev Log (shows OTP on screen)</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="sc-mail-from" class="form-label"><?= e(t('settings.mail_from_address')) ?></label>
                    <input type="email" name="mail_from_address" id="sc-mail-from" class="form-control"
                           value="<?= e($mailFromAddress) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
                <div class="col-md-4">
                    <label for="sc-mail-name" class="form-label"><?= e(t('settings.mail_from_name')) ?></label>
                    <input type="text" name="mail_from_name" id="sc-mail-name" class="form-control"
                           value="<?= e($mailFromName) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>

                <div class="col-md-6">
                    <label for="sc-brevo-key" class="form-label">
                        Brevo API Key
                        <?php if ($brevoSet): ?>
                            <span class="badge text-bg-success ms-1">Configured</span>
                        <?php endif; ?>
                    </label>
                    <input type="password" name="mail_brevo_api_key" id="sc-brevo-key" class="form-control"
                           placeholder="<?= $brevoSet ? '•••••••• (leave blank to keep current)' : 'xkeysib-...' ?>"
                           autocomplete="new-password" <?= $canUpdate ? '' : 'disabled' ?>>
                    <div class="form-text small">Free account at <a href="https://app.brevo.com" target="_blank" rel="noopener">app.brevo.com</a> &rarr; SMTP &amp; API &rarr; API Keys.</div>
                </div>
                <div class="col-md-6">
                    <label for="sc-webhook-url" class="form-label">Google Apps Script / Relay Webhook URL</label>
                    <input type="url" name="mail_webhook_url" id="sc-webhook-url" class="form-control"
                           value="<?= e($webhookUrl) ?>" placeholder="https://script.google.com/macros/s/.../exec"
                           <?= $canUpdate ? '' : 'disabled' ?>>
                    <div class="form-text small">Free Gmail relay without App Passwords.</div>
                </div>

                <div class="col-md-3">
                    <label for="sc-smtp-host" class="form-label">SMTP Host</label>
                    <input type="text" name="mail_smtp_host" id="sc-smtp-host" class="form-control"
                           value="<?= e($smtpHost) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
                <div class="col-md-2">
                    <label for="sc-smtp-port" class="form-label">SMTP Port</label>
                    <input type="number" name="mail_smtp_port" id="sc-smtp-port" class="form-control"
                           value="<?= e($smtpPort) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
                <div class="col-md-2">
                    <label for="sc-smtp-enc" class="form-label">Encryption</label>
                    <select name="mail_smtp_encryption" id="sc-smtp-enc" class="form-select" <?= $canUpdate ? '' : 'disabled' ?>>
                        <option value="tls" <?= $smtpEnc === 'tls' ? 'selected' : '' ?>>TLS (587)</option>
                        <option value="ssl" <?= $smtpEnc === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
                        <option value="none" <?= $smtpEnc === 'none' ? 'selected' : '' ?>>None</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="sc-smtp-user" class="form-label">SMTP Username / Gmail</label>
                    <input type="text" name="mail_smtp_username" id="sc-smtp-user" class="form-control"
                           value="<?= e($smtpUser) ?>" placeholder="hotel@gmail.com" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
                <div class="col-md-2">
                    <label for="sc-smtp-pass" class="form-label">
                        SMTP Password
                        <?php if ($smtpPassSet): ?><span class="badge text-bg-success ms-1">Set</span><?php endif; ?>
                    </label>
                    <input type="password" name="mail_smtp_password" id="sc-smtp-pass" class="form-control"
                           placeholder="<?= $smtpPassSet ? '••••' : 'App Password' ?>"
                           autocomplete="new-password" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
            </div>

            <hr class="my-3">
            <h3 class="h6 mb-3"><i class="bi bi-geo-alt-fill text-success me-1"></i><?= e(t('settings.location_payment_title')) ?></h3>
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label for="sc-lat" class="form-label">Hotel Latitude (Tulu Bolo)</label>
                    <input type="text" name="hotel_lat" id="sc-lat" class="form-control"
                           value="<?= e($hotelLat) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
                <div class="col-md-3">
                    <label for="sc-lng" class="form-label">Hotel Longitude (Tulu Bolo)</label>
                    <input type="text" name="hotel_lng" id="sc-lng" class="form-control"
                           value="<?= e($hotelLng) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
                <div class="col-md-3">
                    <label for="sc-cbe" class="form-label">CBE Account Number</label>
                    <input type="text" name="payment_cbe_account" id="sc-cbe" class="form-control font-monospace"
                           value="<?= e($cbeAccount) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
                <div class="col-md-3">
                    <label for="sc-telebirr" class="form-label">Telebirr Number</label>
                    <input type="text" name="payment_telebirr_number" id="sc-telebirr" class="form-control font-monospace"
                           value="<?= e($telebirrNum) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
                <div class="col-md-3">
                    <label for="sc-tb-fee" class="form-label">Tulu Bolo Delivery Fee (ETB)</label>
                    <input type="number" step="0.01" min="0" name="delivery_tulu_bolo_fee" id="sc-tb-fee" class="form-control"
                           value="<?= e($tuluBoloFee) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
                <div class="col-md-3">
                    <label for="sc-cor-fee" class="form-label">Asgori&ndash;Waliso Delivery Fee (ETB)</label>
                    <input type="number" step="0.01" min="0" name="delivery_corridor_fee" id="sc-cor-fee" class="form-control"
                           value="<?= e($corridorFee) ?>" <?= $canUpdate ? '' : 'disabled' ?>>
                </div>
            </div>

            <?php if ($canUpdate): ?>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i><?= e(t('settings.save_service_config')) ?>
                </button>
            <?php endif; ?>
        </form>

        <?php if ($canUpdate): ?>
            <hr class="my-4">
            <form method="post" action="<?= e(url('/settings/test-email')) ?>" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <div class="col-md-5">
                    <label for="test_email_to" class="form-label small fw-semibold"><?= e(t('settings.test_email_label')) ?></label>
                    <input type="email" name="test_email" id="test_email_to" class="form-control form-control-sm"
                           placeholder="recipient@gmail.com" required>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-sm btn-outline-success">
                        <i class="bi bi-send-check me-1"></i><?= e(t('settings.test_email_btn')) ?>
                    </button>
                </div>
            </form>

            <details class="mt-3 p-3 rounded border bg-light-subtle">
                <summary class="fw-semibold text-success cursor-pointer">
                    <i class="bi bi-google me-1"></i>Free Gmail OTP Relay Setup (Send real OTPs to any phone Gmail inbox &mdash; No App Password needed)
                </summary>
                <div class="mt-2 small text-muted">
                    <ol class="mb-2 ps-3">
                        <li>Open <a href="https://script.google.com" target="_blank" rel="noopener">script.google.com</a> with any normal Gmail account and create a <strong>New project</strong>.</li>
                        <li>Paste the code below, click <strong>Deploy &rarr; New deployment &rarr; Web app</strong>, set <em>Who has access</em> to <strong>Anyone</strong>, and authorize Gmail sending.</li>
                        <li>Copy the Web App <code>/exec</code> URL into <strong>Google Apps Script / Relay Webhook URL</strong> above, pick driver <strong>webhook</strong>, save, and test.</li>
                    </ol>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-semibold text-dark">Apps Script Code (<code>Code.gs</code>)</span>
                        <button type="button" class="btn btn-xs btn-outline-secondary"
                                onclick="navigator.clipboard?.writeText(document.getElementById('gasOtpSnippet').textContent).then(()=>{this.textContent='Copied!';setTimeout(()=>{this.textContent='Copy Code';},2000);});">
                            Copy Code
                        </button>
                    </div>
                    <pre id="gasOtpSnippet" class="bg-dark text-light p-2 rounded small mb-0 overflow-auto">function doPost(e) {
  try {
    var d = JSON.parse(e.postData.contents);
    GmailApp.sendEmail(d.to, d.subject, d.text || '', {
      htmlBody: d.html || '',
      name: d.fromName || 'Welabu Motel'
    });
    return ContentService.createTextOutput(JSON.stringify({ ok: true }))
      .setMimeType(ContentService.MimeType.JSON);
  } catch (err) {
    return ContentService.createTextOutput(JSON.stringify({ ok: false, error: err.toString() }))
      .setMimeType(ContentService.MimeType.JSON);
  }
}</pre>
                </div>
            </details>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/app.php';
