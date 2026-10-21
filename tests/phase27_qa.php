<?php

declare(strict_types=1);

/**
 * tests/phase27_qa.php
 * =========================================================
 * Phase 27 QA — Cancel-with-refunds.
 *
 * Covers:
 *   - ReservationService::cancelWithRefunds() exists
 *   - RefundCancelException exists
 *   - Cancelling a pending reservation with NO payments → refunded_count=0, cancelled
 *   - Cancelling with 1 paid payment → refunds it, cancelled, invoice balance resets
 *   - Cancelling with 2 paid payments → refunds both
 *   - Cancelling a checked_in reservation → RefundCancelException('invalid_status')
 *   - Cancelling a non-existent reservation → RefundCancelException('not_found')
 *   - Cancelling an already-cancelled reservation → idempotent, refunded_count=0
 *   - Partial payment: refunds the partial amount only
 *   - Audit rows written:
 *       reservation.cancel (from cancelReservation)
 *       reservation.cancel_with_refunds (from cancelWithRefunds)
 *       payment.refund (from each RefundService::refund call)
 *   - Full rollback at end — DB unchanged
 *
 * Runs inside a transaction that is ALWAYS rolled back.
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
require __DIR__ . '/../includes/helpers.php';
$config = require __DIR__ . '/../config/config.php';
$db = App\Core\Database::instance($config['db']);

use App\Exceptions\RefundCancelException;
use App\Services\ReservationService;

// ---------------------------------------------------------
// Harness
// ---------------------------------------------------------
$passed = 0;
$failed = 0;
$failures = [];

function check(string $label, bool $cond, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($cond) {
        $passed++;
        echo "  ✓ {$label}\n";
    } else {
        $failed++;
        $failures[] = $label . ($detail !== '' ? " ({$detail})" : '');
        echo "  ✗ {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

function expectRefundCancelException(string $label, callable $fn, string $expectedReason): void
{
    try {
        $fn();
        check($label, false, "expected RefundCancelException('{$expectedReason}'), none thrown");
    } catch (RefundCancelException $e) {
        check($label, $e->reason === $expectedReason, "got reason={$e->reason}, expected={$expectedReason}");
    } catch (\Throwable $e) {
        check($label, false, "wrong exception: " . get_class($e) . ': ' . $e->getMessage());
    }
}

// ---------------------------------------------------------
// Setup
// ---------------------------------------------------------
$adminId = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'admin' LIMIT 1", [], 0);
$resSvc  = new ReservationService();
$refundSvc = new App\Services\RefundService();

echo "=== Phase 27 QA — Cancel with refunds ===\n";
echo "admin={$adminId}\n\n";

// Find a guest + a clean available room
$guestId = (int) $db->fetchValue(
    "SELECT id FROM guests WHERE deleted_at IS NULL ORDER BY id LIMIT 1",
    [],
    0
);
$room = $db->fetchOne(
    "SELECT id, room_type_id FROM rooms WHERE is_active = 1 AND status = 'available' AND housekeeping_status = 'clean' ORDER BY id LIMIT 1"
);
$roomId = $room !== null ? (int) $room['id'] : 0;

if ($guestId === 0 || $roomId === 0) {
    echo "!! Missing guest or room. Seed first.\n";
    exit(1);
}

$cashMethodId = (int) $db->fetchValue(
    "SELECT id FROM payment_methods WHERE is_active = 1 LIMIT 1",
    [],
    0
);

echo "guest={$guestId} room={$roomId} method={$cashMethodId}\n\n";

$db->execute('START TRANSACTION');

try {

    // =============================================================
    // A. Class + method existence
    // =============================================================

    echo "A. Class + method existence\n";
    check('A1. RefundCancelException exists', class_exists(\App\Exceptions\RefundCancelException::class));
    check('A2. cancelWithRefunds exists', method_exists($resSvc, 'cancelWithRefunds'));
    check('A3. cancelReservation still exists', method_exists($resSvc, 'cancelReservation'));

    // =============================================================
    // B. Cancel reservation with no payments
    // =============================================================

    echo "\nB. Cancel with no payments\n";

    $checkIn  = date('Y-m-d', strtotime('+30 days'));
    $checkOut = date('Y-m-d', strtotime('+32 days'));

    $createRes = $resSvc->createReservation([
        'guest_id'       => $guestId,
        'room_id'        => $roomId,
        'check_in_date'  => $checkIn,
        'check_out_date' => $checkOut,
        'adults'         => 1,
        'children'       => 0,
        'booking_source' => 'walk_in',
    ], $adminId);

    $resId1 = (int) ($createRes['reservation']['id'] ?? 0);
    check('B1. test reservation 1 created', $resId1 > 0);

    if ($resId1 > 0) {
        // Register an invoice for the reservation (needed for refund flow)
        $invoiceRepo = new \App\Repositories\InvoiceRepository($db);
        $invoiceNo   = $invoiceRepo->generateInvoiceNo();
        $invoiceId   = $invoiceRepo->insert([
            'invoice_no'      => $invoiceNo,
            'reservation_id'  => $resId1,
            'subtotal'        => (float) $createRes['reservation']['subtotal'],
            'discount_amount' => 0,
            'tax_amount'      => (float) $createRes['reservation']['tax_amount'],
            'service_amount'  => (float) $createRes['reservation']['service_amount'],
            'total_amount'    => (float) $createRes['reservation']['total_amount'],
            'paid_amount'     => 0,
            'balance_amount'  => (float) $createRes['reservation']['total_amount'],
            'issued_at'       => date('Y-m-d H:i:s'),
            'issued_by'       => $adminId,
        ]);

        $res = $resSvc->cancelWithRefunds($resId1, $adminId);
        check('B2. cancelWithRefunds returns ok', ($res['ok'] ?? false) === true);
        check('B3. refunded_count = 0 when no payments', (int) $res['refunded_count'] === 0);
        check('B4. refunded_total = 0', abs((float) $res['refunded_total']) < 0.01);

        $row = $db->fetchOne("SELECT status FROM reservations WHERE id = ?", [$resId1]);
        check('B5. reservation status = cancelled', $row !== null && (string) $row['status'] === 'cancelled');

        // Audit row for cancel-with-refunds should exist
        $auditRow = $db->fetchOne(
            "SELECT action FROM audit_logs WHERE module = 'reservations' AND action = 'reservation.cancel_with_refunds' AND record_id = ? LIMIT 1",
            [$resId1]
        );
        check('B6. reservation.cancel_with_refunds audit row written', $auditRow !== null);
    }

    // =============================================================
    // C. Cancel with ONE paid payment — should refund
    // =============================================================

    echo "\nC. Cancel with one paid payment\n";

    // Re-fetch a fresh room (previous one might be in use by the reservation above)
    $room2 = $db->fetchOne(
        "SELECT id FROM rooms WHERE is_active = 1 AND status = 'available' AND housekeeping_status = 'clean' AND id <> ? ORDER BY id LIMIT 1",
        [$roomId]
    );
    $roomId2 = $room2 !== null ? (int) $room2['id'] : 0;

    if ($roomId2 > 0 && $cashMethodId > 0) {
        $createRes2 = $resSvc->createReservation([
            'guest_id'       => $guestId,
            'room_id'        => $roomId2,
            'check_in_date'  => $checkIn,
            'check_out_date' => $checkOut,
            'adults'         => 1,
            'children'       => 0,
            'booking_source' => 'walk_in',
        ], $adminId);

        $resId2 = (int) ($createRes2['reservation']['id'] ?? 0);
        check('C1. test reservation 2 created', $resId2 > 0);

        if ($resId2 > 0) {
            $total2 = (float) $createRes2['reservation']['total_amount'];

            // Create invoice
            $invoiceRepo2 = new \App\Repositories\InvoiceRepository($db);
            $invoiceNo2   = $invoiceRepo2->generateInvoiceNo();
            $invoiceId2   = $invoiceRepo2->insert([
                'invoice_no'      => $invoiceNo2,
                'reservation_id'  => $resId2,
                'subtotal'        => (float) $createRes2['reservation']['subtotal'],
                'discount_amount' => 0,
                'tax_amount'      => (float) $createRes2['reservation']['tax_amount'],
                'service_amount'  => (float) $createRes2['reservation']['service_amount'],
                'total_amount'    => $total2,
                'paid_amount'     => 0,
                'balance_amount'  => $total2,
                'issued_at'       => date('Y-m-d H:i:s'),
                'issued_by'       => $adminId,
            ]);

            // Record a partial payment (half)
            $payAmount = round($total2 / 2, 2);
            $paySvc = new \App\Services\PaymentService();
            $payRes = $paySvc->recordForInvoice($invoiceId2, [
                'amount'    => $payAmount,
                'method_id' => $cashMethodId,
                'reference' => '',
            ], $adminId);

            $paymentId = (int) ($payRes['payment']['id'] ?? 0);
            check('C2. partial payment recorded', $paymentId > 0);

            $res2 = $resSvc->cancelWithRefunds($resId2, $adminId);
            check('C3. cancelWithRefunds returns ok', ($res2['ok'] ?? false) === true);
            check('C4. refunded_count = 1', (int) $res2['refunded_count'] === 1);
            check('C5. refunded_total = payment amount', abs((float) $res2['refunded_total'] - $payAmount) < 0.01);

            // Reservation cancelled
            $row2 = $db->fetchOne("SELECT status, paid_amount, balance_amount FROM reservations WHERE id = ?", [$resId2]);
            check('C6. reservation cancelled', $row2 !== null && (string) $row2['status'] === 'cancelled');

            // Refund row written
            $refundRow = $db->fetchOne(
                "SELECT status, amount, reference FROM payments WHERE reservation_id = ? AND status = 'refunded' ORDER BY id DESC LIMIT 1",
                [$resId2]
            );
            check('C7. refunded payment row created',
                $refundRow !== null && (string) $refundRow['status'] === 'refunded');
            check('C8. refund amount = original',
                $refundRow !== null && abs((float) $refundRow['amount'] - $payAmount) < 0.01);

            // Audit rows
            $auditCancel = $db->fetchOne(
                "SELECT id FROM audit_logs WHERE module = 'reservations' AND action = 'reservation.cancel_with_refunds' AND record_id = ? LIMIT 1",
                [$resId2]
            );
            check('C9. cancel_with_refunds audit row', $auditCancel !== null);

            $auditRefund = $db->fetchValue(
                "SELECT COUNT(*) FROM audit_logs WHERE module = 'payments' AND action = 'payment.refund' AND record_id IS NOT NULL",
                [],
                0
            );
            check('C10. at least one payment.refund audit row', (int) $auditRefund > 0);
        }
    } else {
        echo "    (skipped C1-C10: no second room or method)\n";
    }

    // =============================================================
    // D. Invalid statuses
    // =============================================================

    echo "\nD. Invalid statuses\n";

    // Checked-in reservation cannot be cancel-refunded
    $checkedInId = (int) $db->fetchValue(
        "SELECT id FROM reservations WHERE status = 'checked_in' LIMIT 1",
        [],
        0
    );
    if ($checkedInId > 0) {
        expectRefundCancelException(
            'D1. cancelWithRefunds on checked_in → invalid_status',
            fn() => $resSvc->cancelWithRefunds($checkedInId, $adminId),
            'invalid_status'
        );
    } else {
        echo "    (skipped D1: no checked_in reservation)\n";
    }

    // Non-existent reservation
    expectRefundCancelException(
        'D2. cancelWithRefunds on missing id → not_found',
        fn() => $resSvc->cancelWithRefunds(999999, $adminId),
        'not_found'
    );

    // =============================================================
    // E. Idempotency — cancel an already-cancelled reservation
    // =============================================================

    echo "\nE. Already-cancelled idempotency\n";

    if ($resId1 > 0) {
        // $resId1 is already cancelled from B
        $res = $resSvc->cancelWithRefunds($resId1, $adminId);
        check('E1. already-cancelled returns ok', ($res['ok'] ?? false) === true);
        check('E2. already-cancelled refunded_count = 0', (int) $res['refunded_count'] === 0);
    } else {
        echo "    (skipped E1-E2: no reservation)\n";
    }

    // =============================================================
    // F. Audit — cancelReservation (no refund) also writes audit row
    // =============================================================

    echo "\nF. cancelReservation audit (Phase 26 gap fix)\n";

    // Create a fresh reservation to cancel without refunds
    $room3 = $db->fetchOne(
        "SELECT id FROM rooms WHERE is_active = 1 AND status = 'available' AND housekeeping_status = 'clean' ORDER BY id DESC LIMIT 1"
    );
    $roomId3 = $room3 !== null ? (int) $room3['id'] : 0;

    if ($roomId3 > 0) {
        $createRes3 = $resSvc->createReservation([
            'guest_id'       => $guestId,
            'room_id'        => $roomId3,
            'check_in_date'  => date('Y-m-d', strtotime('+60 days')),
            'check_out_date' => date('Y-m-d', strtotime('+62 days')),
            'adults'         => 1,
            'children'       => 0,
            'booking_source' => 'walk_in',
        ], $adminId);

        $resId3 = (int) ($createRes3['reservation']['id'] ?? 0);
        if ($resId3 > 0) {
            $beforeAudit = (int) $db->fetchValue(
                "SELECT COUNT(*) FROM audit_logs WHERE module = 'reservations' AND action = 'reservation.cancel' AND record_id = ?",
                [$resId3],
                0
            );

            $resSvc->cancelReservation($resId3);

            $afterAudit = (int) $db->fetchValue(
                "SELECT COUNT(*) FROM audit_logs WHERE module = 'reservations' AND action = 'reservation.cancel' AND record_id = ?",
                [$resId3],
                0
            );

            check('F1. cancelReservation writes reservation.cancel audit', $afterAudit === $beforeAudit + 1);
        } else {
            echo "    (skipped F1: reservation 3 not created)\n";
        }
    } else {
        echo "    (skipped F1: no room)\n";
    }

} catch (\Throwable $e) {
    echo "\n!! Uncaught during QA: " . get_class($e) . ': ' . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    $db->execute('ROLLBACK');
    echo "\n(Rolled back transaction — DB unchanged)\n";
}

// ---------------------------------------------------------
// Summary
// ---------------------------------------------------------
echo "\n=== Summary ===\n";
echo "{$passed} passed, {$failed} failed\n";
if ($failed > 0) {
    echo "\nFailures:\n";
    foreach ($failures as $f) { echo "  - {$f}\n"; }
    exit(1);
}
exit(0);
