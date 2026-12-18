<?php

declare(strict_types=1);

/**
 * tests/phase32_qa.php
 * =========================================================
 * Phase 32 QA — Tulu Bolo Location, Remote Ordering & CBE/Telebirr
 * Screenshot Verification, Admin Staff Directory, Public DB/Env,
 * and Mailer Drivers.
 * =========================================================
 */

define('BASE_PATH', dirname(__DIR__));
define('STORAGE_PATH', BASE_PATH . '/storage');
define('LOG_PATH', STORAGE_PATH . '/logs');

require_once BASE_PATH . '/includes/autoload.php';
$config = require BASE_PATH . '/config/config.php';
require_once BASE_PATH . '/includes/helpers.php';

$db = \App\Core\Database::instance($config['db']);
\App\Core\SchemaBootstrap::ensureReady($db, $config['db']);
\App\Core\Translator::boot($config);

use App\Core\Mailer;
use App\Repositories\RemoteOrderRepository;
use App\Repositories\UserRepository;
use App\Services\LocationService;
use App\Services\RemoteOrderService;

$pass = 0;
$fail = 0;

function check(string $label, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  ✓ {$label}\n";
    } else {
        $fail++;
        echo "  ✗ {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

echo "=== Phase 32 QA — Welabu Hotel (Tulu Bolo) & Remote Ordering ===\n\n";

// 1. Hotel identity & location
echo "1. Welabu Motel Tulu Bolo settings & service_config\n";
check("hotel.name = 'Welabu Motel'", setting('hotel.name') === 'Welabu Motel');
check("hotel_initials('Welabu Motel') = 'WM'", hotel_initials('Welabu Motel') === 'WM');
check("hotel.city = 'Tulu Bolo'", setting('hotel.city') === 'Tulu Bolo');
check("CBE account = '1000371325836'", service_config('payment.cbe_account') === '1000371325836');
check("Telebirr number = '0930909214'", service_config('payment.telebirr_number') === '0930909214');

// 2. LocationService corridor evaluation
echo "\n2. LocationService corridor & Haversine distance\n";
$locSvc = new LocationService();
$evalTB = $locSvc->evaluateDelivery('tulu_bolo_delivery', 'tulu_bolo_center');
check('Tulu Bolo delivery ok', $evalTB['ok'] === true && $evalTB['delivery_zone'] === 'Tulu Bolo Town');
check('Tulu Bolo distance = 0 km', $evalTB['distance_km'] === 0.0);

$evalAsgori = $locSvc->evaluateDelivery('corridor_delivery', 'asgori');
check('Asgori corridor ok', $evalAsgori['ok'] === true && str_contains($evalAsgori['delivery_zone'], 'Asgori'));
check('Asgori distance within 10-25 km', $evalAsgori['distance_km'] > 10.0 && $evalAsgori['distance_km'] < 25.0);

$evalWaliso = $locSvc->evaluateDelivery('corridor_delivery', 'waliso');
check('Waliso corridor ok', $evalWaliso['ok'] === true && str_contains($evalWaliso['delivery_zone'], 'Waliso'));
check('Waliso distance within 20-40 km', $evalWaliso['distance_km'] > 20.0 && $evalWaliso['distance_km'] < 40.0);

$evalFar = $locSvc->evaluateDelivery('corridor_delivery', 'tulu_bolo_center', 7.0621, 38.4763); // Hawassa
check('Outside >45km corridor rejected', $evalFar['ok'] === false && $evalFar['reason'] === 'outside_corridor');

$evalPickup = $locSvc->evaluateDelivery('pickup', 'tulu_bolo_center');
check('Pickup has 0 delivery fee', $evalPickup['ok'] === true && $evalPickup['delivery_fee'] === 0.0);

// 3. RemoteOrderService end-to-end with test PNG screenshot (cleaned up afterwards)
echo "\n3. RemoteOrderService order creation, screenshot & status workflow\n";
$orderSvc  = new RemoteOrderService(null, $locSvc, $db);
$orderRepo = new RemoteOrderRepository($db);
$catalog   = $orderSvc->catalog();
check('Catalog has active items >= 6', count($catalog) >= 6);

$firstSvcId = (int) ($catalog[0]['id'] ?? 0);
$tmpPng     = tempnam(sys_get_temp_dir(), 'ro_png_') . '.png';
$tmpNidPng  = tempnam(sys_get_temp_dir(), 'ro_nid_') . '.png';
// Minimal valid 1x1 PNG binary
$pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
file_put_contents($tmpPng, $pngBytes);
file_put_contents($tmpNidPng, $pngBytes);

$missingNidRes = $orderSvc->submitOrder([
    'customer_name'     => 'Missing NID Customer',
    'customer_phone'    => '0930001122',
    'customer_email'    => 'qa@example.com',
    'service_mode'      => 'pickup',
    'payment_method'    => 'cbe',
    'qty'               => [$firstSvcId => 1],
], [
    'payment_screenshot' => [
        'name'     => 'receipt.png',
        'type'     => 'image/png',
        'tmp_name' => $tmpPng,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($pngBytes),
    ],
]);
check('Missing National ID upload rejected on remote order', $missingNidRes['ok'] === false);

$submitRes = $orderSvc->submitOrder([
    'customer_name'     => 'QA Test Customer',
    'customer_phone'    => '0930001122',
    'customer_email'    => 'qa@example.com',
    'service_mode'      => 'corridor_delivery',
    'corridor_point'    => 'asgori',
    'delivery_address'  => 'Near Asgori Bus Stop',
    'payment_method'    => 'cbe',
    'payment_reference' => 'FT26000QA',
    'qty'               => [$firstSvcId => 2],
], [
    'payment_screenshot' => [
        'name'     => 'receipt.png',
        'type'     => 'image/png',
        'tmp_name' => $tmpPng,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($pngBytes),
    ],
    'national_id_file' => [
        'name'     => 'national_id.png',
        'type'     => 'image/png',
        'tmp_name' => $tmpNidPng,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($pngBytes),
    ],
]);
@unlink($tmpPng);
@unlink($tmpNidPng);

check('submitOrder succeeded', $submitRes['ok'] === true && !empty($submitRes['order_id']));
$createdId = (int) ($submitRes['order_id'] ?? 0);
$createdNo = (string) ($submitRes['order_no'] ?? '');

if ($createdId > 0) {
    $loaded = $orderRepo->findWithItems($createdId);
    check('Order loaded with items', $loaded !== null && count($loaded['items'] ?? []) === 1);
    check('CBE account stored = 1000371325836', ($loaded['payment_account'] ?? '') === '1000371325836');

    $tracked = $orderRepo->findByOrderNoAndPhone($createdNo, '0930001122');
    check('Public tracker finds order by order_no + phone', $tracked !== null && (int) $tracked['id'] === $createdId);

    $wrongTracked = $orderRepo->findByOrderNoAndPhone($createdNo, '0999999999');
    check('Public tracker rejects mismatched phone', $wrongTracked === null);

    $shot = $orderSvc->screenshotFile($createdId);
    check('Screenshot file stored safely on disk', $shot !== null && is_file($shot['path']));

    // Verify DB-persisted receipt fallback (cloud ephemeral container safe)
    $dbReceipt = $orderRepo->findReceipt($createdId);
    check('Payment receipt stored in database (receipt_mime & receipt_data)',
        $dbReceipt !== null && ($dbReceipt['receipt_mime'] ?? '') === 'image/png' && !empty($dbReceipt['receipt_data'])
    );
    if ($shot !== null && is_file($shot['path'])) {
        @unlink($shot['path']);
    }
    $shotFromDb = $orderSvc->screenshotFile($createdId);
    check('Screenshot streams cleanly from DB when disk file missing',
        $shotFromDb !== null && ($shotFromDb['mime'] ?? '') === 'image/png' && ($shotFromDb['bytes'] ?? '') === $pngBytes
    );

    // Verify all 5 staff role dashboards see the order and its items
    $roleDashTmp = new \App\Repositories\DashboardRepository($db);
    $allRolesSeeOrder = true;
    foreach (['admin', 'manager', 'receptionist', 'accountant', 'housekeeping'] as $rc) {
        $rSum  = $roleDashTmp->summaryForRole($rc);
        $found = false;
        foreach (($rSum['remote_orders']['recent'] ?? []) as $roRow) {
            if ((int) ($roRow['id'] ?? 0) === $createdId && !empty($roRow['items'])) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            $allRolesSeeOrder = false;
        }
    }
    check('All 5 staff role dashboards see incoming order + items', $allRolesSeeOrder);

    $adminId = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'admin' LIMIT 1", [], 1);
    $updRes  = $orderSvc->updateStatus($createdId, 'verified', $adminId);
    check('Staff verified payment status', $updRes['ok'] === true);

    $nidFile = $orderSvc->nationalIdFile($createdId);
    check('National ID file stored safely on disk', $nidFile !== null && is_file($nidFile['path']));
    if ($nidFile !== null && is_file($nidFile['path'])) {
        @unlink($nidFile['path']);
    }
    $nidFromDb = $orderSvc->nationalIdFile($createdId);
    check('National ID streams cleanly from DB when disk file missing',
        $nidFromDb !== null && ($nidFromDb['mime'] ?? '') === 'image/png' && ($nidFromDb['bytes'] ?? '') === $pngBytes
    );

    $tyBlocked = $orderSvc->submitDeliveryThankYou($createdId, 'admin', 'Thank you!', null, '0930001122');
    check('Customer thank-you blocked before order is delivered', $tyBlocked['ok'] === false);

    $delivRes = $orderSvc->updateStatus($createdId, 'delivered', $adminId);
    check('Staff marked order delivered', $delivRes['ok'] === true);

    $tyAllowed = $orderSvc->submitDeliveryThankYou(
        $createdId,
        'both',
        'Thank you! Your services are met and delivered to me. Thank you!',
        null,
        '0930001122'
    );
    check('Customer thank-you succeeds after delivery', $tyAllowed['ok'] === true);

    $adminSummaryCheck   = $roleDashTmp->summaryForRole('admin');
    $managerSummaryCheck = $roleDashTmp->summaryForRole('manager');
    $hkSummaryCheck      = $roleDashTmp->summaryForRole('housekeeping');
    $adminHasAck = false;
    foreach (($adminSummaryCheck['customer_thank_yous'] ?? []) as $ackRow) {
        if ((int) ($ackRow['id'] ?? 0) === $createdId) {
            $adminHasAck = true;
            break;
        }
    }
    $mgrHasAck = false;
    foreach (($managerSummaryCheck['customer_thank_yous'] ?? []) as $ackRow) {
        if ((int) ($ackRow['id'] ?? 0) === $createdId) {
            $mgrHasAck = true;
            break;
        }
    }
    check('Admin & Manager dashboards receive delivered thank-you (Housekeeping excluded)',
        $adminHasAck && $mgrHasAck && !isset($hkSummaryCheck['customer_thank_yous'])
    );

    // Clean up created test order
    $db->execute('DELETE FROM remote_orders WHERE id = ?', [$createdId]);
}

// 4. UserRepository phone search + fields
echo "\n4. UserRepository admin directory fields & phone search\n";
$userRepo = new UserRepository($db);
$allUsers = $userRepo->listFiltered([]);
check('Users found', count($allUsers) >= 5);
if ($allUsers !== []) {
    $u0 = $allUsers[0];
    check('User row includes username, email, phone, role_name',
        array_key_exists('username', $u0)
        && array_key_exists('email', $u0)
        && array_key_exists('phone', $u0)
        && array_key_exists('role_name', $u0)
    );
}
$samplePhone = '';
foreach ($allUsers as $rowU) {
    if (!empty($rowU['phone'])) {
        $samplePhone = (string) $rowU['phone'];
        break;
    }
}
$byPhone = $samplePhone !== '' ? $userRepo->listFiltered(['q' => $samplePhone]) : [];
check('UserRepository search matches phone number', $samplePhone !== '' && count($byPhone) >= 1);

// 5. Mailer drivers
echo "\n5. Mailer drivers (log, brevo validation, webhook validation, DB service_config override)\n";
$mLog = new Mailer(['driver' => 'log']);
check("Log driver resolved", $mLog->driver() === 'log');
$origDriver = service_config('mail.driver', 'log');
$origWebhook = service_config('mail.webhook_url', '');
try {
    $db->execute("UPDATE hotel_service_configs SET config_value = 'webhook' WHERE config_key = 'mail.driver'");
    $db->execute("UPDATE hotel_service_configs SET config_value = 'https://script.google.com/macros/s/demo/exec' WHERE config_key = 'mail.webhook_url'");
    $mDb = new Mailer();
    check("Mailer reads mail.driver from hotel_service_configs via service_config()", $mDb->driver() === 'webhook');
} finally {
    $db->execute("UPDATE hotel_service_configs SET config_value = ? WHERE config_key = 'mail.driver'", [(string) $origDriver]);
    $db->execute("UPDATE hotel_service_configs SET config_value = ? WHERE config_key = 'mail.webhook_url'", [(string) $origWebhook]);
    service_config('mail.driver', null, true);
}
$mBrevoEmpty = new Mailer(['driver' => 'brevo', 'brevo_api_key' => '']);
$rBrevo = $mBrevoEmpty->send('test@example.com', 'Test', 'Subj', '<p>Hi</p>');
check('Brevo reports missing API key cleanly', $rBrevo['ok'] === false && $rBrevo['driver'] === 'brevo');
$mWebhookEmpty = new Mailer(['driver' => 'webhook', 'webhook_url' => '']);
$rWebhook = $mWebhookEmpty->send('test@example.com', 'Test', 'Subj', '<p>Hi</p>');
check('Webhook reports missing URL cleanly', $rWebhook['ok'] === false && $rWebhook['driver'] === 'webhook');

// 6. PDF Receipt Upload & Required Email Validation
echo "\n6. PDF payment receipt upload & required email validation\n";
$badRes = $orderSvc->submitOrder([
    'customer_name'  => 'No Email Customer',
    'customer_phone' => '0930001199',
    'customer_email' => '',
    'service_mode'   => 'pickup',
    'payment_method' => 'telebirr',
    'qty'            => [$firstSvcId => 1],
], []);
check('Blank email rejected on remote order', $badRes['ok'] === false && in_array('Please enter a valid email address.', $badRes['errors'] ?? [], true));

$tmpPdf    = tempnam(sys_get_temp_dir(), 'ro_pdf_') . '.pdf';
$tmpNidPdf = tempnam(sys_get_temp_dir(), 'ro_nid_pdf_') . '.pdf';
$pdfBytes  = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
file_put_contents($tmpPdf, $pdfBytes);
file_put_contents($tmpNidPdf, $pdfBytes);
$pdfRes = $orderSvc->submitOrder([
    'customer_name'     => 'QA PDF Customer',
    'customer_phone'    => '0930002233',
    'customer_email'    => 'pdfqa@example.com',
    'service_mode'      => 'tulu_bolo_delivery',
    'corridor_point'    => 'tulu_bolo_center',
    'delivery_address'  => 'Tulu Bolo Center',
    'payment_method'    => 'telebirr',
    'payment_reference' => 'TB26000QA',
    'qty'               => [$firstSvcId => 1],
], [
    'payment_screenshot' => [
        'name'     => 'receipt.pdf',
        'type'     => 'application/pdf',
        'tmp_name' => $tmpPdf,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($pdfBytes),
    ],
    'national_id_file' => [
        'name'     => 'national_id.pdf',
        'type'     => 'application/pdf',
        'tmp_name' => $tmpNidPdf,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($pdfBytes),
    ],
]);
@unlink($tmpPdf);
@unlink($tmpNidPdf);
check('PDF receipt order succeeded', $pdfRes['ok'] === true && !empty($pdfRes['order_id']));
$pdfOrderId = (int) ($pdfRes['order_id'] ?? 0);
if ($pdfOrderId > 0) {
    $pdfShot = $orderSvc->screenshotFile($pdfOrderId);
    check('PDF receipt MIME resolved as application/pdf', $pdfShot !== null && ($pdfShot['mime'] ?? '') === 'application/pdf' && is_file($pdfShot['path']));
    if ($pdfShot !== null && is_file($pdfShot['path'])) {
        @unlink($pdfShot['path']);
    }
    $pdfNid = $orderSvc->nationalIdFile($pdfOrderId);
    check('PDF National ID MIME resolved as application/pdf', $pdfNid !== null && ($pdfNid['mime'] ?? '') === 'application/pdf' && is_file($pdfNid['path']));
    if ($pdfNid !== null && is_file($pdfNid['path'])) {
        @unlink($pdfNid['path']);
    }
    $db->execute('DELETE FROM remote_orders WHERE id = ?', [$pdfOrderId]);
}

// 7. CustomerAuthService registration, profile, login selector & OTP reset
echo "\n7. CustomerAuthService & Unified Login Selector Accounts\n";
$custRepo = new \App\Repositories\CustomerRepository($db);
$custAuth = new \App\Services\CustomerAuthService($custRepo, $userRepo, $mLog, $db);
$uniq     = substr(bin2hex(random_bytes(4)), 0, 8);
$testUser = 'qa_cust_' . $uniq;
$testMail = 'qa_cust_' . $uniq . '@example.com';

$regRes = $custAuth->register([
    'full_name'        => 'QA Customer',
    'username'         => $testUser,
    'email'            => $testMail,
    'phone'            => '0930005566',
    'password'         => 'CustomerPass!9',
    'password_confirm' => 'CustomerPass!9',
]);
check('Customer registration succeeds', $regRes['ok'] === true && !empty($regRes['customer_id']));
$newCustId = (int) ($regRes['customer_id'] ?? 0);

if ($newCustId > 0) {
    $loginOk = $custAuth->attemptLogin($testUser, 'CustomerPass!9');
    check('Customer login succeeds with username', $loginOk['ok'] === true);

    $updProf = $custAuth->updateProfile($newCustId, [
        'username'       => $testUser . '_v2',
        'full_name'      => 'QA Customer Updated',
        'email'          => $testMail,
        'phone'          => '0930005577',
        'preferred_lang' => 'am',
    ]);
    check('Customer updateProfile succeeds with username change', $updProf['ok'] === true);
    $dupStaffUser = $custAuth->updateProfile($newCustId, [
        'username'       => 'admin',
        'full_name'      => 'QA Customer Updated',
        'email'          => $testMail,
        'phone'          => '0930005577',
        'preferred_lang' => 'am',
    ]);
    check('Customer updateProfile rejects collision with staff username', $dupStaffUser['ok'] === false);
    $custOptsBeforeDel = array_column($custRepo->listActiveLoginAccounts(), 'username');
    check('Updated customer username reflected cleanly', in_array($testUser . '_v2', $custOptsBeforeDel, true));
    $testUser = $testUser . '_v2';

    $otpReq = $custAuth->requestPasswordResetOtp($testMail, '127.0.0.1');
    check('Customer OTP request succeeded', $otpReq['ok'] === true && $otpReq['dispatched'] === true);
    $otpCode = (string) ($otpReq['dev_otp'] ?? '');
    if (config('app.debug', false) === false) {
        check('Production mode hides dev_otp from return payload', $otpReq['dev_otp'] === null);
        $mailLogPath = STORAGE_PATH . '/logs/mail.log';
        if (is_file($mailLogPath)) {
            $tail = implode('', array_slice(file($mailLogPath) ?: [], -25));
            if (preg_match('/reset OTP is:\s*(\d{6})/', $tail, $m)) {
                $otpCode = $m[1];
            }
        }
    } else {
        check('Debug mode returns 6-digit dev_otp', strlen($otpCode) === 6);
    }

    if ($otpCode !== '') {
        $verRes = $custAuth->verifyOtp($testMail, $otpCode);
        check('Customer verifyOtp succeeds', $verRes['ok'] === true && !empty($verRes['otp_id']));
        $otpReset = $custAuth->completePasswordResetOtp(
            (int) ($verRes['otp_id'] ?? 0),
            (int) ($verRes['customer_id'] ?? 0),
            'NewCustomer!99',
            'NewCustomer!99'
        );
        check('Customer OTP password reset succeeds', $otpReset['ok'] === true);
        $reLogin = $custAuth->attemptLogin($testMail, 'NewCustomer!99');
        check('Customer can log in with reset password via email', $reLogin['ok'] === true);
    } else {
        check('OTP code available for verifyOtp verification', false);
    }

    $custOpts = array_column($custRepo->listActiveLoginAccounts(), 'username');
    check('Login selector includes default & new customer', in_array('customer', $custOpts, true) && in_array($testUser, $custOpts, true));

    \App\Services\CustomerAuthService::logout();
    $db->execute('DELETE FROM customers WHERE id = ?', [$newCustId]);
}

$staffUsernames = array_column($userRepo->listFiltered(['is_active' => 1]), 'username');
check('Login selector includes admin, manager, accountant, reception, hk_staff',
    in_array('admin', $staffUsernames, true)
    && in_array('manager', $staffUsernames, true)
    && in_array('accountant', $staffUsernames, true)
    && in_array('reception', $staffUsernames, true)
    && in_array('hk_staff', $staffUsernames, true)
);
check('Staff roles count remains strictly 5', (int) $db->fetchValue('SELECT COUNT(*) FROM roles', [], 0) === 5);

// 8. DashboardRepository customer catalog & live remote orders summary
echo "\n8. DashboardRepository room catalog & remote order summary\n";
$dashRepo = new \App\Repositories\DashboardRepository($db);
$adminSum = $dashRepo->adminSummary();
check('adminSummary has remote_orders metrics',
    isset($adminSum['remote_orders']['total'], $adminSum['remote_orders']['pending'], $adminSum['remote_orders']['recent'])
);
$roomCatalog = $dashRepo->availableRoomTypesCatalog();
check('availableRoomTypesCatalog returns room types', count($roomCatalog) >= 1 && isset($roomCatalog[0]['name'], $roomCatalog[0]['base_price']));

// 9. Translations check
echo "\n9. Translation completeness across en, am, om\n";
$en = require BASE_PATH . '/translations/en.php';
$am = require BASE_PATH . '/translations/am.php';
$om = require BASE_PATH . '/translations/om.php';
$newKeys = [
    'nav.remote_orders', 'orders.portal_title', 'orders.place_order',
    'orders.upload_national_id', 'orders.thank_you_send', 'orders.thank_you_only_delivered',
    'orders.registration_required', 'auth.role_mismatch', 'auth.role_required',
    'auth.customer_portal_badge', 'auth.private_credentials',
    'profile.username_invalid', 'profile.username_taken', 'profile.full_name_invalid',
    'services.browse_btn', 'services.add_new',
    'settings.otp_location_section', 'profile.saved',
    'auth.quick_select_account', 'customer.register_title', 'customer.dashboard_title',
    'otp.confirm_password_short',
];
foreach ($newKeys as $k) {
    check("EN has {$k}", !empty($en[$k]));
    check("AM has {$k}", !empty($am[$k]));
    check("OM has {$k}", !empty($om[$k]));
}

// 10. OOP Domain Models (App\Models\*) & PWA App Assets
echo "\n10. App OOP Domain Models & PWA App Icons/Controller\n";
$uModel = \App\Models\User::fromRow([
    'id' => 1, 'username' => 'admin', 'full_name' => 'Admin', 'email' => 'a@b.c',
    'phone' => '0911', 'role_code' => 'admin', 'role_name' => 'Administrator',
    'password_hash' => 'secret_hash', 'is_active' => 1,
]);
$uPub = $uModel->toPublicArray();
check('User model strips password_hash', !array_key_exists('password_hash', $uPub) && $uPub['account_type'] === 'staff');

$cModel = \App\Models\Customer::fromRow([
    'id' => 2, 'username' => 'customer', 'full_name' => 'Guest', 'email' => 'c@b.c',
    'phone' => '0922', 'password_hash' => 'secret_hash', 'is_active' => 1,
]);
$cPub = $cModel->toPublicArray();
check('Customer model strips password_hash', !array_key_exists('password_hash', $cPub) && $cPub['account_type'] === 'customer');

$rModel = \App\Models\Room::fromRow([
    'id' => 10, 'room_number' => '101', 'floor_id' => 1, 'room_type_name' => 'Single',
    'base_price' => 1200, 'status' => 'available', 'housekeeping_status' => 'clean',
]);
check('Room model isBookable works', $rModel->isBookable() === true && $rModel->toPublicArray()['room_number'] === '101');

$resModel = \App\Models\Reservation::fromRow([
    'id' => 5, 'reservation_no' => 'RES-1', 'guest_name' => 'Abebe', 'room_number' => '101',
    'check_in_date' => '2026-12-10', 'check_out_date' => '2026-12-12', 'status' => 'confirmed', 'total_amount' => 2400,
]);
check('Reservation model serializes cleanly', $resModel->toPublicArray()['reservation_no'] === 'RES-1');

$roModel = \App\Models\RemoteOrder::fromRow([
    'id' => 7, 'order_no' => 'ORD-1', 'status' => 'out_for_delivery', 'screenshot_path' => 'pay.pdf',
]);
check('RemoteOrder model progress & receipt_type', $roModel->progressPercent() === 85 && $roModel->toPublicArray()['receipt_type'] === 'pdf');

$svcModel = \App\Models\HotelServiceItem::fromRow(['id' => 3, 'code' => 'TIBS', 'name' => 'Tibs', 'price' => 480, 'is_active' => 1]);
check('HotelServiceItem model serializes cleanly', $svcModel->toPublicArray()['code'] === 'TIBS');

check('ApiController class autoloadable', class_exists(\App\Controllers\ApiController::class));
check('PWA icon-192.png & icon-512.png & app-icon.svg exist',
    is_file(BASE_PATH . '/public/assets/images/icon-192.png')
    && is_file(BASE_PATH . '/public/assets/images/icon-512.png')
    && is_file(BASE_PATH . '/public/assets/images/app-icon.svg')
);
check('Offline view file exists', is_file(BASE_PATH . '/views/errors/offline.php'));

$custApiRow = $custRepo->findByUsernameOrEmail('customer');
if ($custApiRow !== null) {
    $custApiModel  = \App\Models\Customer::fromRow($custApiRow);
    $roRepoApi     = new \App\Repositories\RemoteOrderRepository(db());
    $custApiOrders = $roRepoApi->listForCustomer($custApiModel->id(), $custApiModel->phone(), $custApiModel->email());
    check('listForCustomer works with Customer model phone & email', is_array($custApiOrders));
}

// 11. Cloud DB hardening & role permissions verification
echo "\n11. Cloud DB hardening, Env leading-zero safety, and role permissions\n";
putenv('WELABU_QA_ZERO=009876');
check('Env preserves leading-zero strings like phones/passwords', \App\Core\Env::get('WELABU_QA_ZERO') === '009876');
putenv('WELABU_QA_ZERO');

$hkViewPerm = (int) $db->fetchValue(
    "SELECT COUNT(*) FROM role_permissions rp
       JOIN roles r ON r.id = rp.role_id
       JOIN permissions p ON p.id = rp.permission_id
      WHERE r.code = 'housekeeping' AND p.code = 'remote_orders.view'",
    [],
    0
);
check('Housekeeping role has remote_orders.view permission', $hkViewPerm > 0);
check('Database::connectionDiagnostic returns non-empty diagnostic string', \App\Core\Database::connectionDiagnostic() !== '');
check('React 18 vendor & app component scripts exist',
    is_file(BASE_PATH . '/public/assets/js/vendor/react.production.min.js')
    && is_file(BASE_PATH . '/public/assets/js/vendor/react-dom.production.min.js')
    && is_file(BASE_PATH . '/public/assets/js/welabu-react.js')
);

// Verify Admin catalog service creation + photo persistence
$tmpSvcPng = tempnam(sys_get_temp_dir(), 'svc_png_') . '.png';
file_put_contents($tmpSvcPng, $pngBytes);
$svcSave = $orderSvc->saveCatalogService([
    'name'        => 'QA Special Lunch',
    'code'        => 'QA_LUNCH_' . substr(bin2hex(random_bytes(2)), 0, 4),
    'description' => 'Fresh QA dish',
    'price'       => '390.00',
    'is_active'   => '1',
], [
    'name'     => 'dish.png',
    'type'     => 'image/png',
    'tmp_name' => $tmpSvcPng,
    'error'    => UPLOAD_ERR_OK,
    'size'     => strlen($pngBytes),
], null, 1);
@unlink($tmpSvcPng);
check('Admin saveCatalogService with photo succeeded', $svcSave['ok'] === true && !empty($svcSave['service_id']));
$savedSvcId = (int) ($svcSave['service_id'] ?? 0);
if ($savedSvcId > 0) {
    $svcImg = $orderSvc->serviceImageFile($savedSvcId);
    check('Service photo stored on disk', $svcImg !== null && is_file($svcImg['path']));
    if ($svcImg !== null && is_file($svcImg['path'])) {
        @unlink($svcImg['path']);
    }
    $svcImgDb = $orderSvc->serviceImageFile($savedSvcId);
    check('Service photo streams cleanly from DB fallback', $svcImgDb !== null && ($svcImgDb['bytes'] ?? '') === $pngBytes);
    $db->execute('DELETE FROM services WHERE id = ?', [$savedSvcId]);
}

// 12. Unified login + Forgot Password OTP flow for Staff & Customer roles + i18n parity check
echo "\n12. Forgot Password OTP (Staff + Customer) & Unified Login Translation Checks\n";
check("Translation key 'auth.welcome_login' renders cleanly", str_contains(t('auth.welcome_login', ['hotel' => 'Welabu Motel']), 'Welabu Motel'));

$mailLogPath  = LOG_PATH . '/mail.log';
$logMailerQa  = new Mailer(['driver' => 'log']);
$authSvcQa    = new \App\Services\AuthService(new UserRepository($db), null, null, $logMailerQa);
$extractLastOtp = static function (string $logFile, int $offsetBefore): string {
    if (!is_file($logFile)) {
        return '';
    }
    $raw = (string) file_get_contents($logFile, false, null, max(0, $offsetBefore));
    if (preg_match('/\b(\d{6})\b/', $raw, $m)) {
        return $m[1];
    }
    return '';
};

$mgrRow = $db->fetchOne("SELECT id, email, password_hash FROM users WHERE username = 'manager' LIMIT 1");
if ($mgrRow !== null && !empty($mgrRow['email'])) {
    $mgrEmail   = (string) $mgrRow['email'];
    $mgrOldHash = (string) $mgrRow['password_hash'];
    $offBefore  = is_file($mailLogPath) ? (int) filesize($mailLogPath) : 0;
    $reqStaff   = $authSvcQa->requestPasswordResetOtp($mgrEmail, '127.0.0.1');
    $staffOtp   = (string) ($reqStaff['dev_otp'] ?? '');
    if ($staffOtp === '') {
        $staffOtp = $extractLastOtp($mailLogPath, $offBefore);
    }
    check('Staff (manager) OTP request dispatched (log/dev OTP)', $reqStaff['ok'] === true && ($reqStaff['dispatched'] ?? false) === true && preg_match('/^\d{6}$/', $staffOtp) === 1);
    if ($staffOtp !== '') {
        $verStaff = $authSvcQa->verifyPasswordResetOtp($mgrEmail, $staffOtp);
        check('Staff (manager) OTP verify succeeds', $verStaff['ok'] === true && !empty($verStaff['otp_id']));
        if ($verStaff['ok']) {
            $compStaff = $authSvcQa->completePasswordResetOtp((int) $verStaff['otp_id'], (int) $verStaff['user_id'], 'QaReset#2026', 'QaReset#2026');
            check('Staff (manager) OTP completes password reset', $compStaff['ok'] === true);
            $newMgrHash = (string) $db->fetchValue('SELECT password_hash FROM users WHERE id = ?', [(int) $mgrRow['id']], '');
            check('Staff (manager) new password hash verifies', password_verify('QaReset#2026', $newMgrHash));
        }
    }
    $db->execute('UPDATE users SET password_hash = ? WHERE id = ?', [$mgrOldHash, (int) $mgrRow['id']]);
    $db->execute('DELETE FROM password_reset_otps WHERE user_id = ?', [(int) $mgrRow['id']]);
}

$custQaRow = $custRepo->findByUsernameOrEmail('customer');
if ($custQaRow !== null && !empty($custQaRow['email'])) {
    $custEmail   = (string) $custQaRow['email'];
    $custOldHash = (string) $custQaRow['password_hash'];
    $custAuthQa  = new \App\Services\CustomerAuthService(null, null, $logMailerQa, $db);
    $offBefore   = is_file($mailLogPath) ? (int) filesize($mailLogPath) : 0;
    $reqCust     = $custAuthQa->requestPasswordResetOtp($custEmail, '127.0.0.1');
    $custOtp     = (string) ($reqCust['dev_otp'] ?? '');
    if ($custOtp === '') {
        $custOtp = $extractLastOtp($mailLogPath, $offBefore);
    }
    check('Customer OTP request dispatched (log/dev OTP)', $reqCust['ok'] === true && ($reqCust['dispatched'] ?? false) === true && preg_match('/^\d{6}$/', $custOtp) === 1);
    if ($custOtp !== '') {
        $verCust = $custAuthQa->verifyOtp($custEmail, $custOtp);
        check('Customer OTP verify succeeds', $verCust['ok'] === true && !empty($verCust['otp_id']));
        if ($verCust['ok']) {
            $compCust = $custAuthQa->completePasswordResetOtp((int) $verCust['otp_id'], (int) $verCust['customer_id'], 'CustReset#2026', 'CustReset#2026');
            check('Customer OTP completes password reset', $compCust['ok'] === true);
            $newCustHash = (string) $db->fetchValue('SELECT password_hash FROM customers WHERE id = ?', [(int) $custQaRow['id']], '');
            check('Customer new password hash verifies', password_verify('CustReset#2026', $newCustHash));
        }
    }
    $db->execute('UPDATE customers SET password_hash = ? WHERE id = ?', [$custOldHash, (int) $custQaRow['id']]);
    $db->execute('DELETE FROM customer_password_reset_otps WHERE customer_id = ?', [(int) $custQaRow['id']]);
}

// 13. System Admin Role Handover, Overview Inspector & Customer Account Management
echo "\n13. System Admin Staff Handover, Overview Inspector & Customer Edit\n";
$userSvcQa  = new \App\Services\UserService(null, null, $db);
$adminUidQa = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'admin' LIMIT 1", [], 1);
$recRoleId  = (int) $db->fetchValue("SELECT id FROM roles WHERE code = 'receptionist' LIMIT 1", [], 4);
$tmpStaffU  = 'qa_departing_' . substr(bin2hex(random_bytes(3)), 0, 5);
$tmpNewU    = 'qa_incoming_' . substr(bin2hex(random_bytes(3)), 0, 5);

$createdTmp = $userSvcQa->create([
    'username'       => $tmpStaffU,
    'full_name'      => 'Departing Staff QA',
    'email'          => $tmpStaffU . '@example.com',
    'phone'          => '0930112233',
    'password'       => 'OldSecret#2026',
    'role_id'        => $recRoleId,
    'preferred_lang' => 'en',
    'is_active'      => 1,
], $adminUidQa);
$tmpId = (int) ($createdTmp['id'] ?? 0);
check('Temporary staff role taker created', $tmpId > 0);

// Simulate lockout on departing staff account, then run handover replacement
$db->execute("UPDATE users SET failed_attempts = 5, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?", [$tmpId]);
$hoRes = $userSvcQa->handover($tmpId, [
    'full_name'  => 'Incoming Replacement QA',
    'username'   => $tmpNewU,
    'email'      => $tmpNewU . '@example.com',
    'phone'      => '0930445566',
    'password'   => 'NewSecret#2026',
    'reason'     => 'Previous worker resigned',
    'reactivate' => '1',
], $adminUidQa);
check('Admin handover replacement succeeded', ($hoRes['ok'] ?? false) === true);

$afterHo = $userSvcQa->find($tmpId);
check('Handover updated full_name and username cleanly',
    $afterHo !== null
    && $afterHo['full_name'] === 'Incoming Replacement QA'
    && $afterHo['username'] === $tmpNewU
    && (int) $afterHo['failed_attempts'] === 0
    && $afterHo['locked_until'] === null
);

$ovQa = $userSvcQa->overview($tmpId);
check('Overview returns permissions, stats, and handover audit history',
    $ovQa !== null
    && !empty($ovQa['permissions'])
    && isset($ovQa['stats']['reservations_created'])
    && !empty($ovQa['account_changes'])
    && str_contains((string) ($ovQa['account_changes'][0]['description'] ?? ''), '-> Incoming Replacement QA')
);

// Verify cross-account collision check blocks giving a staff user customer's username
$crossDupCaught = false;
try {
    $userSvcQa->update($tmpId, [
        'username'       => 'customer',
        'full_name'      => 'Collision Test',
        'email'          => $tmpNewU . '@example.com',
        'phone'          => '0930445566',
        'role_id'        => $recRoleId,
        'preferred_lang' => 'en',
        'is_active'      => 1,
    ], $adminUidQa);
} catch (\App\Exceptions\UserException $e) {
    $crossDupCaught = ($e->reason === 'duplicate_username');
}
check('Cross-account duplicate username blocked between staff & customers', $crossDupCaught);

// Test Admin editing a customer account name & username, then restore cleanly
if ($custQaRow !== null) {
    $origCustName = (string) $custQaRow['full_name'];
    $origCustUser = (string) $custQaRow['username'];
    $origCustMail = (string) $custQaRow['email'];
    $origCustTel  = (string) $custQaRow['phone'];
    $cidQa        = (int) $custQaRow['id'];
    $cuEditRes    = $userSvcQa->updateCustomerAccount($cidQa, [
        'username'       => $origCustUser . '_edited',
        'full_name'      => 'Edited Customer Name QA',
        'email'          => $origCustMail,
        'phone'          => $origCustTel,
        'preferred_lang' => 'en',
        'is_active'      => '1',
    ], $adminUidQa);
    $reloadedCust = $userSvcQa->findCustomer($cidQa);
    check('Admin updateCustomerAccount updated customer name & username',
        ($cuEditRes['ok'] ?? false) === true
        && ($reloadedCust['username'] ?? '') === ($origCustUser . '_edited')
        && ($reloadedCust['full_name'] ?? '') === 'Edited Customer Name QA'
    );
    // Restore original customer fields + clean audit log
    $db->execute('UPDATE customers SET username = ?, full_name = ? WHERE id = ?', [$origCustUser, $origCustName, $cidQa]);
    $db->execute("DELETE FROM audit_logs WHERE module = 'users' AND action = 'user.customer_update' AND record_id = ?", [$cidQa]);
}

// Clean up temporary QA staff user & audit trail
$db->execute("DELETE FROM audit_logs WHERE module = 'users' AND record_id = ?", [$tmpId]);
$db->execute('DELETE FROM users WHERE id = ?', [$tmpId]);

// 14. Default catalog service photographs exist and stream via RemoteOrderService
echo "\n14. Curated Catalog Service Photos Verification\n";
\App\Core\SchemaBootstrap::seedDefaultServiceImages($db);
$activeCatalogQa = $orderSvc->catalog();
check('Catalog has at least 10 active services with images populated', count($activeCatalogQa) >= 10);
$allImgsResolve = true;
foreach ($activeCatalogQa as $svcItem) {
    $imgRec = $orderSvc->serviceImageFile((int) $svcItem['id']);
    if ($imgRec === null || (($imgRec['path'] === '' || !is_file($imgRec['path'])) && empty($imgRec['bytes']))) {
        $allImgsResolve = false;
        break;
    }
}
check('All catalog services resolve valid photo files', $allImgsResolve);

// 15. Admin ON/OFF Service Availability, Same-Day Exclusive Guard & Login/Logout Audit RBAC
echo "\n15. Service Availability Toggle, Exclusive Today Guard & Login/Logout Audit RBAC\n";
$laundryRow = $db->fetchOne("SELECT id, is_active FROM services WHERE code = 'LAUNDRY' LIMIT 1");
if ($laundryRow !== null) {
    $lId   = (int) $laundryRow['id'];
    $origA = (int) $laundryRow['is_active'];
    $tOff  = $orderSvc->toggleServiceActive($lId, $adminUidQa);
    check('Admin toggleServiceActive turned LAUNDRY OFF (0)', ($tOff['ok'] ?? false) === true && ($tOff['is_active'] ?? -1) === 0);

    $availMap = [];
    foreach ($orderSvc->catalogWithAvailability(true) as $rowAv) {
        $availMap[(int) $rowAv['id']] = $rowAv;
    }
    check('catalogWithAvailability shows LAUNDRY as unavailable when OFF', isset($availMap[$lId]) && $availMap[$lId]['is_available'] === false);

    file_put_contents($tmpPng, $pngBytes);
    file_put_contents($tmpNidPng, $pngBytes);
    $rejOffOrder = $orderSvc->submitOrder([
        'customer_name'  => 'Blocked OFF Customer',
        'customer_phone' => '0930998877',
        'customer_email' => 'blocked_off@example.com',
        'service_mode'   => 'pickup',
        'payment_method' => 'cbe',
        'qty'            => [$lId => 1],
    ], [
        'payment_screenshot' => ['name' => 'pay.png', 'type' => 'image/png', 'tmp_name' => $tmpPng, 'error' => UPLOAD_ERR_OK, 'size' => strlen($pngBytes)],
        'national_id_file'   => ['name' => 'id.png', 'type' => 'image/png', 'tmp_name' => $tmpNidPng, 'error' => UPLOAD_ERR_OK, 'size' => strlen($pngBytes)],
    ], null);
    check('submitOrder rejects OFF/unavailable service clearly',
        $rejOffOrder['ok'] === false && str_contains(implode(' ', $rejOffOrder['errors']), 'not available')
    );

    // Restore LAUNDRY active state & remove toggle audit entry
    if ($origA === 1) {
        $orderSvc->toggleServiceActive($lId, $adminUidQa);
    }
    $db->execute("DELETE FROM audit_logs WHERE module = 'services' AND action = 'service.toggle' AND record_id = ?", [$lId]);
}

// Test Conference Room (`CONF`) same-day exclusive booking protection
$confRow = $db->fetchOne("SELECT id FROM services WHERE code = 'CONF' LIMIT 1");
if ($confRow !== null) {
    $confId = (int) $confRow['id'];
    file_put_contents($tmpPng, $pngBytes);
    file_put_contents($tmpNidPng, $pngBytes);
    $confFirst = $orderSvc->submitOrder([
        'customer_name'  => 'Conference Booker 1',
        'customer_phone' => '0930554433',
        'customer_email' => 'conf1@example.com',
        'service_mode'   => 'pickup',
        'payment_method' => 'cbe',
        'qty'            => [$confId => 1],
    ], [
        'payment_screenshot' => ['name' => 'pay.png', 'type' => 'image/png', 'tmp_name' => $tmpPng, 'error' => UPLOAD_ERR_OK, 'size' => strlen($pngBytes)],
        'national_id_file'   => ['name' => 'id.png', 'type' => 'image/png', 'tmp_name' => $tmpNidPng, 'error' => UPLOAD_ERR_OK, 'size' => strlen($pngBytes)],
    ], null);
    check('First CONF booking today succeeds', $confFirst['ok'] === true);

    $confSecond = $orderSvc->submitOrder([
        'customer_name'  => 'Conference Booker 2',
        'customer_phone' => '0930554499',
        'customer_email' => 'conf2@example.com',
        'service_mode'   => 'pickup',
        'payment_method' => 'telebirr',
        'qty'            => [$confId => 1],
    ], [
        'payment_screenshot' => ['name' => 'pay.png', 'type' => 'image/png', 'tmp_name' => $tmpPng, 'error' => UPLOAD_ERR_OK, 'size' => strlen($pngBytes)],
        'national_id_file'   => ['name' => 'id.png', 'type' => 'image/png', 'tmp_name' => $tmpNidPng, 'error' => UPLOAD_ERR_OK, 'size' => strlen($pngBytes)],
    ], null);
    check('Second CONF booking today rejected because already taken today',
        $confSecond['ok'] === false && str_contains(implode(' ', $confSecond['errors']), 'Already booked today')
    );
    if (!empty($confFirst['order_id'])) {
        $db->execute('DELETE FROM remote_orders WHERE id = ?', [(int) $confFirst['order_id']]);
    }
}

// Verify AuditService hides auth login/logout records when includeAuth=false
$auditSvcQa = new \App\Services\AuditService(null, $db);
$auditSvcQa->log($adminUidQa, 'auth', 'login', $adminUidQa, 'QA Login Audit Isolation Check');
$adminAuthRes = $auditSvcQa->list(['module' => 'auth'], 1, 20, true);
$nonAdminRes  = $auditSvcQa->list(['module' => 'auth'], 1, 20, false);
$nonAdminMods = $auditSvcQa->distinctModules(false);
check('Admin/Manager audit query sees login/auth events while non-Admin/non-Manager cannot',
    ($adminAuthRes['total'] ?? 0) > 0
    && ($nonAdminRes['total'] ?? -1) === 0
    && !in_array('auth', $nonAdminMods, true)
);
$db->execute("DELETE FROM audit_logs WHERE description = 'QA Login Audit Isolation Check'");
@unlink($tmpPng);
@unlink($tmpNidPng);

// 16. Offline-first vendored Bootstrap/Icons & zero blocking CDN dependencies
echo "\n16. Offline-First Vendored Assets & Layout Check\n";
check('Vendored Bootstrap CSS & JS exist locally',
    is_file(BASE_PATH . '/public/assets/vendor/bootstrap/css/bootstrap.min.css')
    && is_file(BASE_PATH . '/public/assets/vendor/bootstrap/js/bootstrap.bundle.min.js')
);
check('Vendored Bootstrap Icons CSS & WOFF2 font exist locally',
    is_file(BASE_PATH . '/public/assets/vendor/bootstrap-icons/bootstrap-icons.min.css')
    && is_file(BASE_PATH . '/public/assets/vendor/bootstrap-icons/fonts/bootstrap-icons.woff2')
);
$noExternalCdns = true;
foreach (['/views/layouts/app.php', '/views/layouts/customer.php', '/views/layouts/minimal.php'] as $layoutRel) {
    $src = (string) file_get_contents(BASE_PATH . $layoutRel);
    if (str_contains($src, 'cdn.jsdelivr.net') || str_contains($src, 'fonts.googleapis.com')) {
        $noExternalCdns = false;
        break;
    }
}
check('All layouts load zero external blocking CDNs', $noExternalCdns);

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
