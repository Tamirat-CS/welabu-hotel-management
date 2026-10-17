<?php
declare(strict_types=1);

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';

use App\Core\Translator;
use App\Services\CheckInService;
use App\Services\CheckOutService;
use App\Services\ServiceChargeService;

Translator::boot($config);

$pass = 0; $fail = 0; $lines = [];
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail, $lines;
    if ($ok) { $pass++; $lines[] = "  [PASS] $name"; }
    else     { $fail++; $lines[] = "  [FAIL] $name" . ($extra !== '' ? " — $extra" : ""); }
}

$lines[] = "=== Phase 17 QA Suite ===";
$lines[] = "";

// ---------- Class existence ----------
$lines[] = "Class existence:";
foreach ([
    'App\\Repositories\\ServiceRepository',
    'App\\Repositories\\ReservationServiceRepository',
    'App\\Services\\ServiceChargeService',
    'App\\Exceptions\\ServiceChargeException',
] as $c) {
    check($c, class_exists($c));
}
check("ServiceChargeService::attach",
    method_exists("App\\Services\\ServiceChargeService", "attach"));
check("ServiceChargeService::detach",
    method_exists("App\\Services\\ServiceChargeService", "detach"));
check("ServiceChargeService::listForReservation",
    method_exists("App\\Services\\ServiceChargeService", "listForReservation"));

// ---------- Translations ----------
$lines[] = "";
$lines[] = "Translations:";
$en = require __DIR__ . "/../translations/en.php";
$am = require __DIR__ . "/../translations/am.php";
$om = require __DIR__ . "/../translations/om.php";

check("en==am key count", count($en) === count($am));
check("en==om key count", count($en) === count($om));

foreach ([
    'services.title', 'services.name', 'services.price', 'services.quantity',
    'services.attach', 'services.attached', 'services.detached',
    'services.attached_list', 'services.service_date', 'services.added_by',
    'services.empty', 'services.no_available', 'services.confirm_remove',
    'services.err_invalid_status', 'services.err_inactive', 'services.err_qty',
    'services.err_line_missing', 'services.err_generic',
] as $k) {
    check("en has $k", array_key_exists($k, $en));
    check("am has $k", array_key_exists($k, $am));
    check("om has $k", array_key_exists($k, $om));
}

// ---------- Live round-trip ----------
$lines[] = "";
$lines[] = "Live service-charge round-trip:";

$guestId = (int) db()->fetchValue(
    "SELECT id FROM guests WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1", [], 0);
$roomId = (int) db()->fetchValue(
    "SELECT id FROM rooms WHERE is_active = 1
        AND status NOT IN ('maintenance','out_of_service')
        AND housekeeping_status = 'clean'
       ORDER BY id ASC LIMIT 1", [], 0);
$serviceId = (int) db()->fetchValue(
    "SELECT id FROM services WHERE is_active = 1 ORDER BY id ASC LIMIT 1", [], 0);
$servicePrice = (float) db()->fetchValue(
    "SELECT price FROM services WHERE id = ?", [$serviceId], 0.0);

check("guest available", $guestId > 0);
check("room available", $roomId > 0);
check("service available", $serviceId > 0);
check("service price > 0", $servicePrice > 0);

if ($guestId > 0 && $roomId > 0 && $serviceId > 0) {
    $in  = date('Y-m-d');
    $out = date('Y-m-d', strtotime('+2 days'));

    db()->execute(
        "INSERT INTO reservations
            (reservation_no, guest_id, room_id, room_type_id,
             check_in_date, check_out_date, adults, children, nights,
             room_rate, discount_amount, tax_percent, service_percent,
             subtotal, tax_amount, service_amount, total_amount,
             paid_amount, balance_amount, status, booking_source, created_by)
         SELECT ?, g.id, r.id, r.room_type_id,
                ?, ?, 1, 0, 2,
                1000.00, 0, 15.00, 10.00,
                2000.00, 300.00, 200.00, 2500.00,
                0, 2500.00, 'confirmed', 'walk_in', 1
           FROM rooms r, guests g WHERE r.id = ? AND g.id = ? LIMIT 1",
        ['RES-QA17-001', $in, $out, $roomId, $guestId]
    );
    $resId = (int) db()->lastInsertId();
    check("reservation created", $resId > 0);

    $svc = new ServiceChargeService();

    // --- Test 1: invalid reservation ---
    $r1 = $svc->attach(99999999, $serviceId, 1, null, 1);
    check("reject missing reservation",
        empty($r1['ok']) && ($r1['reason'] ?? '') === 'not_found');

    // --- Test 2: invalid service ---
    $r2 = $svc->attach($resId, 99999999, 1, null, 1);
    check("reject missing service",
        empty($r2['ok']) && ($r2['reason'] ?? '') === 'service_inactive');

    // --- Test 3: quantity 0 ---
    $r3 = $svc->attach($resId, $serviceId, 0, null, 1);
    check("reject qty=0",
        empty($r3['ok']) && ($r3['reason'] ?? '') === 'invalid_quantity');

    // --- Test 4: attach qty 2 ---
    $before = db()->fetchOne("SELECT subtotal, total_amount FROM reservations WHERE id = ?", [$resId]);
    $okAttach = $svc->attach($resId, $serviceId, 2, null, 1);
    check("attach ok", !empty($okAttach['ok']));
    check("line amount == 2 * price",
        abs((float) ($okAttach['line']['amount'] ?? 0) - ($servicePrice * 2)) < 0.01);

    $after = db()->fetchOne("SELECT subtotal, total_amount FROM reservations WHERE id = ?", [$resId]);
    check("subtotal grew by service amount",
        abs((float) $after['subtotal'] - ((float) $before['subtotal'] + $servicePrice * 2)) < 0.01);
    check("total_amount grew",
        (float) $after['total_amount'] > (float) $before['total_amount']);

    // --- Test 5: list ---
    $linesList = $svc->listForReservation($resId);
    check("list has 1 line", count($linesList) === 1);

    // --- Test 6: attach again qty 1 ---
    $okAttach2 = $svc->attach($resId, $serviceId, 1, null, 1);
    check("second attach ok", !empty($okAttach2['ok']));
    $linesList2 = $svc->listForReservation($resId);
    check("list has 2 lines", count($linesList2) === 2);

    // --- Test 7: detach first line ---
    $lineId = (int) $linesList2[0]['id'];
    $okDetach = $svc->detach($resId, $lineId, 1);
    check("detach ok", !empty($okDetach['ok']));
    $linesList3 = $svc->listForReservation($resId);
    check("list back to 1 line", count($linesList3) === 1);

    // --- Test 8: cannot attach after check-out ---
    $inSvc = new CheckInService();
    $inSvc->checkIn($resId, 1);
    $outSvc = new CheckOutService();
    $out = $outSvc->checkOut($resId, 1);
    check("checkout ok", !empty($out['ok']));

    $r8 = $svc->attach($resId, $serviceId, 1, null, 1);
    check("reject attach after checkout",
        empty($r8['ok']) && ($r8['reason'] ?? '') === 'invalid_status');

    // --- Test 9: detach after checkout rejected ---
    $lineId = (int) ($linesList3[0]['id'] ?? 0);
    if ($lineId > 0) {
        $r9 = $svc->detach($resId, $lineId, 1);
        check("reject detach after checkout",
            empty($r9['ok']) && ($r9['reason'] ?? '') === 'invalid_status');
    }

    // --- Test 10: invoice reflects service amount ---
    $invRow = db()->fetchOne("SELECT subtotal, total_amount, balance_amount FROM invoices WHERE reservation_id = ?", [$resId]);
    if ($invRow !== null) {
        check("invoice total > 2500", (float) $invRow['total_amount'] > 2500.00);
    }

    // --- Cleanup ---
    db()->execute("DELETE FROM payments WHERE reservation_id = ?", [$resId]);
    db()->execute("DELETE FROM reservation_services WHERE reservation_id = ?", [$resId]);
    $invId = (int) db()->fetchValue("SELECT id FROM invoices WHERE reservation_id = ?", [$resId], 0);
    if ($invId > 0) { db()->execute("DELETE FROM invoices WHERE id = ?", [$invId]); }
    db()->execute("DELETE FROM reservations WHERE id = ?", [$resId]);
    db()->execute("UPDATE rooms SET status='available', housekeeping_status='clean' WHERE id=?", [$roomId]);
}

$lines[] = "";
$lines[] = "=== Summary ===";
$lines[] = "$pass passed, $fail failed";

echo implode(PHP_EOL, $lines) . PHP_EOL;
