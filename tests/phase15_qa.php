<?php
declare(strict_types=1);

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';

use App\Core\Translator;
use App\Services\CheckInService;
use App\Services\CheckOutService;
use App\Services\InvoiceService;

Translator::boot($config);

$pass = 0; $fail = 0; $lines = [];
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail, $lines;
    if ($ok) { $pass++; $lines[] = "  [PASS] $name"; }
    else     { $fail++; $lines[] = "  [FAIL] $name" . ($extra !== '' ? " — $extra" : ""); }
}

$lines[] = "=== Phase 15 QA Suite ===";
$lines[] = "";

// ---------- Class / method existence ----------
$lines[] = "Class existence:";
check("InvoiceService", class_exists("App\\Services\\InvoiceService"));
check("InvoiceRepository::listInvoices",
    method_exists("App\\Repositories\\InvoiceRepository", "listInvoices"));
check("InvoiceRepository::statusCounts",
    method_exists("App\\Repositories\\InvoiceRepository", "statusCounts"));

// ---------- Translations parity ----------
$lines[] = "";
$lines[] = "Translations:";
$en = require __DIR__ . "/../translations/en.php";
$am = require __DIR__ . "/../translations/am.php";
$om = require __DIR__ . "/../translations/om.php";

check("en==am key count", count($en) === count($am));
check("en==om key count", count($en) === count($om));

$required = [
    // existing invoices.* keys
    'invoices.title', 'invoices.no', 'invoices.issued_at', 'invoices.issued_by',
    'invoices.print', 'invoices.not_found', 'invoices.thank_you',

    // new for list page
    'invoices.col_status',
    'invoices.status_paid', 'invoices.status_partial', 'invoices.status_unpaid',
    'invoices.stat_total', 'invoices.stat_paid', 'invoices.stat_partial',
    'invoices.stat_outstanding',
    'invoices.empty', 'invoices.search_placeholder',
    'invoices.date_from', 'invoices.date_to',

    // reusable keys that the list view uses
    'common.back', 'common.search', 'common.status', 'common.total', 'common.view',
    'checkout.amount_paid', 'checkout.remaining',
    'reservations.guest', 'reservations.room',
];
foreach ($required as $k) {
    check("en has $k", array_key_exists($k, $en));
    check("am has $k", array_key_exists($k, $am));
    check("om has $k", array_key_exists($k, $om));
}

// ---------- Service behaviour ----------
$lines[] = "";
$lines[] = "Service behaviour:";
$svc = new InvoiceService();

$list = $svc->listInvoices([], 1, 20);
check("list returns items array", is_array($list['items'] ?? null));
check("list returns total int", is_int($list['total'] ?? null));
check("list returns stats array", is_array($list['stats'] ?? null));
check("stats has 4 keys",
    isset($list['stats']['total'], $list['stats']['paid'],
          $list['stats']['partial'], $list['stats']['unpaid']));

// ---------- Live invoice round-trip ----------
$lines[] = "";
$lines[] = "Live invoice round-trip:";
$guestId = (int) db()->fetchValue("SELECT id FROM guests WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1", [], 0);
$roomId  = (int) db()->fetchValue(
    "SELECT id FROM rooms WHERE is_active = 1
        AND status NOT IN ('maintenance','out_of_service')
        AND housekeeping_status = 'clean'
       ORDER BY id ASC LIMIT 1", [], 0);
check("guest available", $guestId > 0);
check("clean room available", $roomId > 0);

if ($guestId > 0 && $roomId > 0) {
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
        ['RES-QA15-001', $in, $out, $roomId, $guestId]
    );
    $resId = (int) db()->lastInsertId();

    $inSvc = new CheckInService();
    $inSvc->checkIn($resId, 1);

    $outSvc = new CheckOutService();
    $o      = $outSvc->checkOut($resId, 1);
    check("checkout ok", !empty($o['ok']));

    $invId = (int) ($o['invoice']['id'] ?? 0);
    check("invoice id returned", $invId > 0);

    if ($invId > 0) {
        $data = $svc->getInvoiceWithServices($invId);
        check("getInvoiceWithServices not null", $data !== null);
        check("invoice has invoice_no", !empty($data['invoice']['invoice_no'] ?? null));
        check("invoice has reservation_no", !empty($data['invoice']['reservation_no'] ?? null));
        check("invoice has room_number", !empty($data['invoice']['room_number'] ?? null));
        check("services is array", is_array($data['services'] ?? null));

        $after = $svc->listInvoices(['q' => (string) $data['invoice']['invoice_no']], 1, 20);
        check("list filter by invoice_no finds it", (int) ($after['total'] ?? 0) >= 1);

        $unpaid = $svc->listInvoices(['status' => 'unpaid'], 1, 200);
        $found  = false;
        foreach (($unpaid['items'] ?? []) as $row) {
            if ((int) $row['id'] === $invId) { $found = true; break; }
        }
        check("status=unpaid includes new invoice", $found);
    }

    $invId = (int) db()->fetchValue("SELECT id FROM invoices WHERE reservation_id = ?", [$resId], 0);
    if ($invId > 0) {
        db()->execute("DELETE FROM invoices WHERE id = ?", [$invId]);
    }
    db()->execute("DELETE FROM payments WHERE reservation_id = ?", [$resId]);
    db()->execute("DELETE FROM reservations WHERE id = ?", [$resId]);
    db()->execute("UPDATE rooms SET status='available', housekeeping_status='clean' WHERE id=?", [$roomId]);
}

$lines[] = "";
$lines[] = "=== Summary ===";
$lines[] = "$pass passed, $fail failed";

echo implode(PHP_EOL, $lines) . PHP_EOL;
