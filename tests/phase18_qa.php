<?php
declare(strict_types=1);

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';

use App\Core\Translator;
use App\Repositories\InvoiceRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ReservationRepository;
use App\Services\CheckInService;
use App\Services\CheckOutService;
use App\Services\PaymentService;
use App\Services\RefundService;

Translator::boot($config);

$pass = 0; $fail = 0; $lines = [];
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail, $lines;
    if ($ok) { $pass++; $lines[] = "  [PASS] $name"; }
    else     { $fail++; $lines[] = "  [FAIL] $name" . ($extra !== '' ? " — $extra" : ""); }
}

$lines[] = "=== Phase 18 QA Suite ===";
$lines[] = "";

// ---------- Class existence ----------
$lines[] = "Class existence:";
check("RefundService", class_exists("App\\Services\\RefundService"));
check("RefundException", class_exists("App\\Exceptions\\RefundException"));
check("RefundService::refund",
    method_exists("App\\Services\\RefundService", "refund"));
check("PaymentRepository::sumPaidByReservation",
    method_exists("App\\Repositories\\PaymentRepository", "sumPaidByReservation"));

// ---------- Translations ----------
$lines[] = "";
$lines[] = "Translations:";
$en = require __DIR__ . "/../translations/en.php";
$am = require __DIR__ . "/../translations/am.php";
$om = require __DIR__ . "/../translations/om.php";

check("en==am key count", count($en) === count($am));
check("en==om key count", count($en) === count($om));

foreach ([
    'payments.not_found',
    'refund.title', 'refund.button', 'refund.reason', 'refund.reason_placeholder',
    'refund.reason_required', 'refund.confirm', 'refund.already_refunded',
    'refund.failed', 'refund.success', 'refund.link_original',
    'refund.payments_title', 'refund.no_payments',
] as $k) {
    check("en has $k", array_key_exists($k, $en));
    check("am has $k", array_key_exists($k, $am));
    check("om has $k", array_key_exists($k, $om));
}

// ---------- Live round-trip ----------
$lines[] = "";
$lines[] = "Live refund round-trip:";

$guestId = (int) db()->fetchValue(
    "SELECT id FROM guests WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1", [], 0);
$roomId = (int) db()->fetchValue(
    "SELECT id FROM rooms WHERE is_active = 1
        AND status NOT IN ('maintenance','out_of_service')
        AND housekeeping_status = 'clean'
       ORDER BY id ASC LIMIT 1", [], 0);
$methodId = (int) db()->fetchValue(
    "SELECT id FROM payment_methods WHERE code = 'cash' LIMIT 1", [], 0);

check("guest available", $guestId > 0);
check("room available", $roomId > 0);
check("cash method available", $methodId > 0);

if ($guestId > 0 && $roomId > 0 && $methodId > 0) {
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
        ['RES-QA18-001', $in, $out, $roomId, $guestId]
    );
    $resId = (int) db()->lastInsertId();
    check("reservation created", $resId > 0);

    // Check-in, then checkout to create invoice
    (new CheckInService())->checkIn($resId, 1);
    $outResult = (new CheckOutService())->checkOut($resId, 1);
    check("checkout ok", !empty($outResult['ok']));

    $invId = (int) ($outResult['invoice']['id'] ?? 0);
    check("invoice id returned", $invId > 0);

    $invRepo = new InvoiceRepository(db());
    $payRepo = new PaymentRepository(db());
    $resRepo = new ReservationRepository(db());

    $inv0 = $invRepo->findByIdWithMeta($invId);
    $total0 = (float) $inv0['total_amount'];
    check("invoice balance == total", abs((float) $inv0['balance_amount'] - $total0) < 0.01);

    // --- Record a partial payment ---
    $paySvc = new PaymentService();
    $partial = round($total0 / 2, 2);
    $payResult = $paySvc->recordForInvoice($invId,
        ['amount' => $partial, 'method_id' => $methodId], 1);
    check("payment recorded", !empty($payResult['ok']));
    $payId = (int) ($payResult['payment']['id'] ?? 0);
    check("payment id returned", $payId > 0);

    $invAfterPay = $invRepo->findByIdWithMeta($invId);
    check("invoice paid after payment",
        abs((float) $invAfterPay['paid_amount'] - $partial) < 0.01);

    // --- Refund Service ---
    $refundSvc = new RefundService();

    // Test A: not_found
    $rA = $refundSvc->refund(99999999, 'test', 1);
    check("reject missing payment",
        empty($rA['ok']) && ($rA['reason'] ?? '') === 'not_found');

    // Test B: invalid reason
    $rB = $refundSvc->refund($payId, '   ', 1);
    check("reject empty reason",
        empty($rB['ok']) && ($rB['reason'] ?? '') === 'invalid_reason');

    // Test C: refund succeeds
    $rC = $refundSvc->refund($payId, 'Guest disputed charge', 1);
    check("refund ok", !empty($rC['ok']));
    check("refund payment_no starts PAY-",
        str_starts_with((string) ($rC['refund']['payment_no'] ?? ''), 'PAY-'));
    check("refund status = refunded",
        ($rC['refund']['status'] ?? '') === 'refunded');
    check("refund amount matches original",
        abs((float) ($rC['refund']['amount'] ?? 0) - $partial) < 0.01);
    check("refund reference = original payment_no",
        (string) ($rC['refund']['reference'] ?? '') === (string) ($payResult['payment']['payment_no'] ?? ''));
    check("refund notes = reason",
        (string) ($rC['refund']['notes'] ?? '') === 'Guest disputed charge');
    check("refund received_by = actor",
        (int) ($rC['refund']['received_by'] ?? 0) === 1);

    // --- Invoice after refund ---
    $invAfterRefund = $invRepo->findByIdWithMeta($invId);
    check("invoice paid back to 0",
        abs((float) $invAfterRefund['paid_amount']) < 0.01);
    check("invoice balance back to total",
        abs((float) $invAfterRefund['balance_amount'] - $total0) < 0.01);

    // --- Reservation after refund ---
    $resAfterRefund = $resRepo->findById($resId);
    check("reservation paid back to 0",
        abs((float) ($resAfterRefund['paid_amount'] ?? 0)) < 0.01);
    check("reservation balance back to total",
        abs((float) ($resAfterRefund['balance_amount'] ?? 0) - $total0) < 0.01);

    // Test D: already_refunded
    $rD = $refundSvc->refund($payId, 'double refund attempt', 1);
    check("reject double refund",
        empty($rD['ok']) && ($rD['reason'] ?? '') === 'already_refunded');

    // Test E: original payment still shows paid (audit trail)
    $origRow = $payRepo->findByIdWithMeta($payId);
    check("original row still paid",
        ($origRow['status'] ?? '') === 'paid');

    // Test F: net sum now 0
    $netSum = $payRepo->sumPaidByReservation($resId);
    check("net sum after refund = 0", abs($netSum) < 0.01);

    // --- Re-pay and refund again (multiple cycles) ---
    $pay2 = $paySvc->recordForInvoice($invId,
        ['amount' => $total0, 'method_id' => $methodId], 1);
    check("re-payment ok", !empty($pay2['ok']));
    $pay2Id = (int) ($pay2['payment']['id'] ?? 0);

    $rF = $refundSvc->refund($pay2Id, 'Second refund cycle', 1);
    check("second refund ok", !empty($rF['ok']));

    $netSum2 = $payRepo->sumPaidByReservation($resId);
    check("net sum after double refund = 0", abs($netSum2) < 0.01);

    // --- Cleanup ---
    db()->execute("DELETE FROM payments WHERE reservation_id = ?", [$resId]);
    db()->execute("DELETE FROM reservation_services WHERE reservation_id = ?", [$resId]);
    $invId2 = (int) db()->fetchValue(
        "SELECT id FROM invoices WHERE reservation_id = ?", [$resId], 0);
    if ($invId2 > 0) { db()->execute("DELETE FROM invoices WHERE id = ?", [$invId2]); }
    db()->execute("DELETE FROM reservations WHERE id = ?", [$resId]);
    db()->execute("UPDATE rooms SET status='available', housekeeping_status='clean' WHERE id=?", [$roomId]);
}

$lines[] = "";
$lines[] = "=== Summary ===";
$lines[] = "$pass passed, $fail failed";

echo implode(PHP_EOL, $lines) . PHP_EOL;
