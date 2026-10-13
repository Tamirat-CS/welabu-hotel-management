<?php
declare(strict_types=1);

require __DIR__ . "/../includes/autoload.php";
$config = require __DIR__ . "/../config/config.php";
require __DIR__ . "/../includes/helpers.php";

use App\Core\Translator;
use App\Services\CheckInService;
use App\Services\CheckOutService;

Translator::boot($config);

$pass = 0; $fail = 0; $lines = [];
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail, $lines;
    if ($ok) { $pass++; $lines[] = "  [PASS] $name"; }
    else     { $fail++; $lines[] = "  [FAIL] $name" . ($extra !== '' ? " — $extra" : ""); }
}

$lines[] = "=== Phase 14 QA Suite ===";
$lines[] = "";

$lines[] = "Class existence:";
check("CheckOutException", class_exists("App\\Exceptions\\CheckOutException"));
check("InvoiceRepository", class_exists("App\\Repositories\\InvoiceRepository"));
check("CheckOutService", class_exists("App\\Services\\CheckOutService"));

$lines[] = "";
$lines[] = "Setup:";
$guestId = (int) db()->fetchValue("SELECT id FROM guests WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1", [], 0);
$roomId  = (int) db()->fetchValue(
    "SELECT id FROM rooms WHERE is_active = 1
        AND status NOT IN ('maintenance','out_of_service')
        AND housekeeping_status = 'clean'
       ORDER BY id ASC LIMIT 1", [], 0);
check("guest available", $guestId > 0);
check("clean room available", $roomId > 0);

$in  = date('Y-m-d');
$out = date('Y-m-d', strtotime('+3 days'));

db()->execute(
    "INSERT INTO reservations
        (reservation_no, guest_id, room_id, room_type_id,
         check_in_date, check_out_date, adults, children, nights,
         room_rate, discount_amount, tax_percent, service_percent,
         subtotal, tax_amount, service_amount, total_amount,
         paid_amount, balance_amount, status, booking_source, created_by)
     SELECT ?, g.id, r.id, r.room_type_id,
            ?, ?, 1, 0, 3,
            1000.00, 0, 15.00, 10.00,
            3000.00, 450.00, 300.00, 3750.00,
            0, 3750.00, 'confirmed', 'walk_in', 1
       FROM rooms r, guests g WHERE r.id = ? AND g.id = ? LIMIT 1",
    ['RES-QA14-001', $in, $out, $roomId, $guestId]
);
$resId = (int) db()->lastInsertId();
check("test reservation created", $resId > 0);

db()->execute(
    "INSERT INTO payments (payment_no, reservation_id, amount, method_id, status, paid_at, received_by)
     SELECT 'PAY-QA14-001', ?, 1000.00, pm.id, 'paid', NOW(), 1
       FROM payment_methods pm WHERE pm.code = 'cash' LIMIT 1",
    [$resId]
);
$paidBefore = (float) db()->fetchValue(
    "SELECT COALESCE(SUM(amount),0) FROM payments WHERE reservation_id = ? AND status IN ('paid','partially_paid')",
    [$resId], 0
);
check("partial payment recorded (1000)", abs($paidBefore - 1000.00) < 0.01);

$lines[] = "";
$lines[] = "Check-in:";
$inSvc = new CheckInService();
$r = $inSvc->checkIn($resId, 1);
check("check-in OK", !empty($r["ok"]));

$lines[] = "";
$lines[] = "canCheckOut:";
$outSvc = new CheckOutService();
$can = $outSvc->canCheckOut($resId);
check("returns ok", !empty($can["ok"]));

$lines[] = "";
$lines[] = "Check-out:";
$o = $outSvc->checkOut($resId, 1);
check("checkOut ok", !empty($o["ok"]));
check("status = checked_out", ($o["reservation"]["status"] ?? '') === 'checked_out');
check("actual_check_out_at set", !empty($o["reservation"]["actual_check_out_at"]));
check("checked_out_by = actor", (int) ($o["reservation"]["checked_out_by"] ?? 0) === 1);
check("room = available", ($o["room"]["status"] ?? '') === 'available');
check("room hk = dirty", ($o["room"]["housekeeping_status"] ?? '') === 'dirty');

$inv = $o["invoice"] ?? [];
check("invoice created", !empty($inv["invoice_no"]));
check("invoice no starts INV-", str_starts_with((string)($inv["invoice_no"] ?? ''), 'INV-'));
check("invoice subtotal = 3000", abs((float)($inv["subtotal"] ?? 0) - 3000.00) < 0.01);
check("invoice tax = 450", abs((float)($inv["tax_amount"] ?? 0) - 450.00) < 0.01);
check("invoice service = 300", abs((float)($inv["service_amount"] ?? 0) - 300.00) < 0.01);
check("invoice total = 3750", abs((float)($inv["total_amount"] ?? 0) - 3750.00) < 0.01);
check("invoice paid = 1000", abs((float)($inv["paid_amount"] ?? 0) - 1000.00) < 0.01);
check("invoice balance = 2750", abs((float)($inv["balance_amount"] ?? 0) - 2750.00) < 0.01);

$res = db()->fetchOne("SELECT paid_amount, balance_amount, total_amount FROM reservations WHERE id = ?", [$resId]);
check("reservation paid = 1000", abs((float)($res["paid_amount"] ?? 0) - 1000.00) < 0.01);
check("reservation balance = 2750", abs((float)($res["balance_amount"] ?? 0) - 2750.00) < 0.01);

$lines[] = "";
$lines[] = "Rejections:";
$o2 = $outSvc->checkOut($resId, 1);
check("second check-out rejected", empty($o2["ok"]) && ($o2["reason"] ?? '') === 'already_checked_out');

$lines[] = "";
$lines[] = "Translations:";
$en = require __DIR__ . "/../translations/en.php";
$am = require __DIR__ . "/../translations/am.php";
$om = require __DIR__ . "/../translations/om.php";

check("en==am key count", count($en) === count($am));
check("en==om key count", count($en) === count($om));

foreach (['checkout.success', 'checkout.balance_warning', 'checkout.not_checked_in'] as $k) {
    check("en has $k", array_key_exists($k, $en));
    check("am has $k", array_key_exists($k, $am));
    check("om has $k", array_key_exists($k, $om));
}

$invId = (int) db()->fetchValue("SELECT id FROM invoices WHERE reservation_id = ?", [$resId], 0);
if ($invId > 0) {
    db()->execute("DELETE FROM invoices WHERE id = ?", [$invId]);
}
db()->execute("DELETE FROM payments WHERE reservation_id = ?", [$resId]);
db()->execute("DELETE FROM reservations WHERE id = ?", [$resId]);
db()->execute("UPDATE rooms SET status='available', housekeeping_status='clean' WHERE id=?", [$roomId]);

$lines[] = "";
$lines[] = "=== Summary ===";
$lines[] = "$pass passed, $fail failed";

echo implode(PHP_EOL, $lines) . PHP_EOL;