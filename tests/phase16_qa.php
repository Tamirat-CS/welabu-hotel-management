<?php
declare(strict_types=1);

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';

use App\Core\Translator;
use App\Services\CheckInService;
use App\Services\CheckOutService;
use App\Services\PaymentService;

Translator::boot($config);

$pass = 0; $fail = 0; $lines = [];
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail, $lines;
    if ($ok) { $pass++; $lines[] = "  [PASS] $name"; }
    else     { $fail++; $lines[] = "  [FAIL] $name" . ($extra !== '' ? " — $extra" : ""); }
}

$lines[] = "=== Phase 16 QA Suite ===";
$lines[] = "";

// ---------- Class existence ----------
$lines[] = "Class existence:";
check("PaymentRepository", class_exists("App\\Repositories\\PaymentRepository"));
check("PaymentService", class_exists("App\\Services\\PaymentService"));
check("PaymentException", class_exists("App\\Exceptions\\PaymentException"));
check("PaymentRepository::generatePaymentNo",
    method_exists("App\\Repositories\\PaymentRepository", "generatePaymentNo"));
check("PaymentRepository::findByReservationId",
    method_exists("App\\Repositories\\PaymentRepository", "findByReservationId"));
check("PaymentRepository::sumPaidByReservation",
    method_exists("App\\Repositories\\PaymentRepository", "sumPaidByReservation"));
check("PaymentRepository::findByIdWithMeta",
    method_exists("App\\Repositories\\PaymentRepository", "findByIdWithMeta"));

// ---------- Translations ----------
$lines[] = "";
$lines[] = "Translations:";
$en = require __DIR__ . "/../translations/en.php";
$am = require __DIR__ . "/../translations/am.php";
$om = require __DIR__ . "/../translations/om.php";

check("en==am key count", count($en) === count($am));
check("en==om key count", count($en) === count($om));

foreach ([
    'payments.title', 'payments.add', 'payments.amount', 'payments.method',
    'payments.reference', 'payments.paid_at', 'payments.recorded',
    'payments.invalid_amount', 'payments.amount_exceeds_balance',
    'payments.invalid_method', 'payments.already_settled', 'payments.settled',
] as $k) {
    check("en has $k", array_key_exists($k, $en));
    check("am has $k", array_key_exists($k, $am));
    check("om has $k", array_key_exists($k, $om));
}

// ---------- Live round-trip ----------
$lines[] = "";
$lines[] = "Live payment round-trip:";

$guestId = (int) db()->fetchValue(
    "SELECT id FROM guests WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1",
    [], 0
);
$roomId = (int) db()->fetchValue(
    "SELECT id FROM rooms WHERE is_active = 1
        AND status NOT IN ('maintenance','out_of_service')
        AND housekeeping_status = 'clean'
       ORDER BY id ASC LIMIT 1",
    [], 0
);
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
        ['RES-QA16-001', $in, $out, $roomId, $guestId]
    );
    $resId = (int) db()->lastInsertId();
    check("reservation created", $resId > 0);

    $inSvc = new CheckInService();
    $inSvc->checkIn($resId, 1);

    $outSvc = new CheckOutService();
    $o      = $outSvc->checkOut($resId, 1);
    check("checkout ok", !empty($o['ok']));

    $invId = (int) ($o['invoice']['id'] ?? 0);
    check("invoice id returned", $invId > 0);

    if ($invId > 0) {
        $invRepo = new \App\Repositories\InvoiceRepository(db());
        $inv0    = $invRepo->findByIdWithMeta($invId);
        $total0  = (float) $inv0['total_amount'];
        $bal0    = (float) $inv0['balance_amount'];

        check("invoice total > 0", $total0 > 0);
        check("invoice balance == total", abs($bal0 - $total0) < 0.01);

        $methodId = (int) db()->fetchValue(
            "SELECT id FROM payment_methods WHERE code = 'cash' LIMIT 1",
            [], 0
        );
        check("cash method available", $methodId > 0);

        $svc = new PaymentService();

        // --- Test 1: amount = 0 ---
        $r1 = $svc->recordForInvoice($invId, ['amount' => 0, 'method_id' => $methodId], 1);
        check("reject amount=0",
            empty($r1['ok']) && ($r1['reason'] ?? '') === 'invalid_amount');

        // --- Test 2: negative amount ---
        $r2 = $svc->recordForInvoice($invId, ['amount' => -10, 'method_id' => $methodId], 1);
        check("reject negative amount",
            empty($r2['ok']) && ($r2['reason'] ?? '') === 'invalid_amount');

        // --- Test 3: amount > balance ---
        $r3 = $svc->recordForInvoice($invId,
            ['amount' => $total0 + 100, 'method_id' => $methodId], 1);
        check("reject amount > balance",
            empty($r3['ok']) && ($r3['reason'] ?? '') === 'exceeds_balance');

        // --- Test 4: invalid method ---
        $r4 = $svc->recordForInvoice($invId,
            ['amount' => 100, 'method_id' => 99999], 1);
        check("reject invalid method",
            empty($r4['ok']) && ($r4['reason'] ?? '') === 'invalid_method');

        // --- Test 5: invoice not found ---
        $r5 = $svc->recordForInvoice(99999999,
            ['amount' => 100, 'method_id' => $methodId], 1);
        check("reject invoice not found",
            empty($r5['ok']) && ($r5['reason'] ?? '') === 'invoice_not_found');

        // --- Test 6: partial payment (half) ---
        $partial = round($total0 / 2, 2);
        $ok6 = $svc->recordForInvoice($invId,
            ['amount' => $partial, 'method_id' => $methodId], 1);
        check("partial payment ok", !empty($ok6['ok']));
        check("payment_no starts PAY-",
            str_starts_with((string) ($ok6['payment']['payment_no'] ?? ''), 'PAY-'));
        check("payment status = paid",
            ($ok6['payment']['status'] ?? '') === 'paid');
        check("payment received_by = actor",
            (int) ($ok6['payment']['received_by'] ?? 0) === 1);

        $invAfterPartial = $invRepo->findByIdWithMeta($invId);
        check("invoice paid == partial",
            abs((float) $invAfterPartial['paid_amount'] - $partial) < 0.01);
        check("invoice balance == total - partial",
            abs((float) $invAfterPartial['balance_amount'] - ($total0 - $partial)) < 0.01);

        // --- Test 7: exceeds remaining balance ---
        $r7 = $svc->recordForInvoice($invId,
            ['amount' => (float) $invAfterPartial['balance_amount'] + 1,
             'method_id' => $methodId], 1);
        check("reject exceeds remaining",
            empty($r7['ok']) && ($r7['reason'] ?? '') === 'exceeds_balance');

        // --- Test 8: settle the invoice ---
        $remain = (float) $invAfterPartial['balance_amount'];
        $ok8 = $svc->recordForInvoice($invId,
            ['amount' => $remain, 'method_id' => $methodId], 1);
        check("final payment ok", !empty($ok8['ok']));

        $invFinal = $invRepo->findByIdWithMeta($invId);
        check("invoice balance == 0",
            abs((float) $invFinal['balance_amount']) < 0.01);
        check("invoice paid == total",
            abs((float) $invFinal['paid_amount'] - $total0) < 0.01);

        // --- Test 9: list payments ---
        $list = $svc->listForReservation($resId);
        check("list returns 2 payments", count($list) === 2);

        // --- Test 10: sumPaidByReservation ---
        $sum = $svc->listForReservation($resId);
        $sumPaid = 0.0;
        foreach ($sum as $row) {
            if (in_array((string) $row['status'], ['paid', 'partially_paid'], true)) {
                $sumPaid += (float) $row['amount'];
            }
        }
        check("sum paid == total", abs($sumPaid - $total0) < 0.01);

        // --- Test 11: reservation money mirrors invoice ---
        $resRepo = new \App\Repositories\ReservationRepository(db());
        $resRow  = $resRepo->findById($resId);
        check("reservation paid == total",
            abs((float) ($resRow['paid_amount'] ?? 0) - $total0) < 0.01);
        check("reservation balance == 0",
            abs((float) ($resRow['balance_amount'] ?? 0)) < 0.01);
    }

    // ---------- Cleanup ----------
    db()->execute("DELETE FROM payments WHERE reservation_id = ?", [$resId]);
    $invId = (int) db()->fetchValue("SELECT id FROM invoices WHERE reservation_id = ?", [$resId], 0);
    if ($invId > 0) {
        db()->execute("DELETE FROM invoices WHERE id = ?", [$invId]);
    }
    db()->execute("DELETE FROM reservations WHERE id = ?", [$resId]);
    db()->execute("UPDATE rooms SET status='available', housekeeping_status='clean' WHERE id=?", [$roomId]);
}

$lines[] = "";
$lines[] = "=== Summary ===";
$lines[] = "$pass passed, $fail failed";

echo implode(PHP_EOL, $lines) . PHP_EOL;
