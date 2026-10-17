<?php
declare(strict_types=1);

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';

use App\Core\Translator;
use App\Services\CheckInService;
use App\Services\RoomTransferService;

Translator::boot($config);

$pass = 0; $fail = 0; $lines = [];
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail, $lines;
    if ($ok) { $pass++; $lines[] = "  [PASS] $name"; }
    else     { $fail++; $lines[] = "  [FAIL] $name" . ($extra !== '' ? " — $extra" : ""); }
}

$lines[] = "=== Phase 19 QA Suite ===";
$lines[] = "";

// ---------- Class existence ----------
$lines[] = "Class existence:";
check("RoomTransferException", class_exists("App\\Exceptions\\RoomTransferException"));
check("RoomTransferRepository", class_exists("App\\Repositories\\RoomTransferRepository"));
check("RoomTransferService", class_exists("App\\Services\\RoomTransferService"));
check("RoomTransferService::transfer",
    method_exists("App\\Services\\RoomTransferService", "transfer"));
check("RoomTransferService::availableRoomsFor",
    method_exists("App\\Services\\RoomTransferService", "availableRoomsFor"));
check("RoomTransferRepository::findByReservationId",
    method_exists("App\\Repositories\\RoomTransferRepository", "findByReservationId"));

// ---------- room_transfers table exists ----------
$lines[] = "";
$lines[] = "DB table:";
try {
    $cols = db()->fetchAll("DESCRIBE room_transfers");
    check("room_transfers table exists", count($cols) >= 11);
    $colNames = array_column($cols, 'Field');
    foreach ([
        'id', 'reservation_id', 'from_room_id', 'to_room_id',
        'from_rate', 'to_rate', 'price_delta', 'reason',
        'transferred_by', 'transferred_at', 'created_at',
    ] as $c) {
        check("column: $c", in_array($c, $colNames, true));
    }
} catch (\Throwable $e) {
    check("room_transfers table exists", false, $e->getMessage());
}

// ---------- Translations parity ----------
$lines[] = "";
$lines[] = "Translations:";
$en = require __DIR__ . "/../translations/en.php";
$am = require __DIR__ . "/../translations/am.php";
$om = require __DIR__ . "/../translations/om.php";

check("en==am key count", count($en) === count($am));
check("en==om key count", count($en) === count($om));

foreach ([
    'transfer.title', 'transfer.select_new_room', 'transfer.reason',
    'transfer.reason_placeholder', 'transfer.reason_required',
    'transfer.confirm', 'transfer.success', 'transfer.failed',
    'transfer.invalid_status', 'transfer.room_not_found',
    'transfer.room_not_available', 'transfer.room_dirty',
    'transfer.same_room', 'transfer.overlap', 'transfer.no_rooms',
    'transfer.history', 'transfer.when', 'transfer.from',
    'transfer.to', 'transfer.delta', 'transfer.by',
] as $k) {
    check("en has $k", array_key_exists($k, $en));
    check("am has $k", array_key_exists($k, $am));
    check("om has $k", array_key_exists($k, $om));
}

// ---------- Live round-trip ----------
$lines[] = "";
$lines[] = "Live room-transfer round-trip:";

// Find two clean available rooms (distinct)
$rooms = db()->fetchAll(
    "SELECT r.id, r.room_number, r.room_type_id, rt.base_price
       FROM rooms r
       JOIN room_types rt ON rt.id = r.room_type_id
      WHERE r.is_active = 1
        AND r.status = 'available'
        AND r.housekeeping_status = 'clean'
      ORDER BY r.id ASC
      LIMIT 2"
);
check("at least 2 clean available rooms", count($rooms) >= 2);

$guestId = (int) db()->fetchValue(
    "SELECT id FROM guests WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1", [], 0);
check("guest available", $guestId > 0);

if (count($rooms) >= 2 && $guestId > 0) {
    $roomA = $rooms[0];
    $roomB = $rooms[1];

    // Create reservation for room A, checked in
    $in  = date('Y-m-d');
    $out = date('Y-m-d', strtotime('+3 days'));

    $rateA = (float) $roomA['base_price'];
    $subtotal = round($rateA * 3, 2);
    $tax = round($subtotal * 0.15, 2);
    $svc = round($subtotal * 0.10, 2);
    $total = round($subtotal + $tax + $svc, 2);

    db()->execute(
        "INSERT INTO reservations
            (reservation_no, guest_id, room_id, room_type_id,
             check_in_date, check_out_date, adults, children, nights,
             room_rate, discount_amount, tax_percent, service_percent,
             subtotal, tax_amount, service_amount, total_amount,
             paid_amount, balance_amount, status, booking_source, created_by)
         VALUES (?, ?, ?, ?, ?, ?, 1, 0, 3,
                 ?, 0, 15.00, 10.00,
                 ?, ?, ?, ?,
                 0, ?, 'confirmed', 'walk_in', 1)",
        [
            'RES-QA19-001', $guestId, (int) $roomA['id'], (int) $roomA['room_type_id'],
            $in, $out,
            $rateA, $subtotal, $tax, $svc, $total, $total,
        ]
    );
    $resId = (int) db()->lastInsertId();
    check("test reservation created", $resId > 0);

    // Check in
    $inSvc = new CheckInService();
    $inResult = $inSvc->checkIn($resId, 1);
    check("check-in ok", !empty($inResult['ok']));

    $svc = new RoomTransferService();

    // --- Test: cannot transfer with same room ---
    $r1 = $svc->transfer($resId, (int) $roomA['id'], 'same room test', 1);
    check("reject same room",
        empty($r1['ok']) && ($r1['reason'] ?? '') === 'same_room');

    // --- Test: cannot transfer with empty reason ---
    $r2 = $svc->transfer($resId, (int) $roomB['id'], '   ', 1);
    check("reject empty reason",
        empty($r2['ok']) && ($r2['reason'] ?? '') === 'invalid_reason');

    // --- Test: cannot transfer with non-existent room ---
    $r3 = $svc->transfer($resId, 99999999, 'missing room', 1);
    check("reject missing room",
        empty($r3['ok']) && ($r3['reason'] ?? '') === 'room_not_found');

    // --- Test: successful transfer ---
    $r4 = $svc->transfer($resId, (int) $roomB['id'], 'Guest upgrade requested', 1);
    check("transfer ok", !empty($r4['ok']));
    check("reservation room_id updated",
        (int) ($r4['reservation']['room_id'] ?? 0) === (int) $roomB['id']);

    // --- Old room state ---
    $oldRoom = db()->fetchOne("SELECT status, housekeeping_status FROM rooms WHERE id = ?", [(int) $roomA['id']]);
    check("old room status = available",
        (string) $oldRoom['status'] === 'available');
    check("old room hk = dirty",
        (string) $oldRoom['housekeeping_status'] === 'dirty');

    // --- New room state ---
    $newRoom = db()->fetchOne("SELECT status FROM rooms WHERE id = ?", [(int) $roomB['id']]);
    check("new room status = occupied",
        (string) $newRoom['status'] === 'occupied');

    // --- Audit row written ---
    $audit = db()->fetchOne(
        "SELECT * FROM room_transfers WHERE reservation_id = ? ORDER BY id DESC LIMIT 1",
        [$resId]
    );
    check("audit row exists", $audit !== null);
    if ($audit !== null) {
        check("audit from_room_id",
            (int) $audit['from_room_id'] === (int) $roomA['id']);
        check("audit to_room_id",
            (int) $audit['to_room_id'] === (int) $roomB['id']);
        check("audit reason",
            (string) $audit['reason'] === 'Guest upgrade requested');
        check("audit transferred_by = actor",
            (int) $audit['transferred_by'] === 1);
    }

    // --- Reservation money recomputed with new rate ---
    $rateB = (float) $roomB['base_price'];
    $expectedSubtotal = round($rateB * 3, 2);
    $expectedTax = round($expectedSubtotal * 0.15, 2);
    $expectedSvc = round($expectedSubtotal * 0.10, 2);
    $expectedTotal = round($expectedSubtotal + $expectedTax + $expectedSvc, 2);

    $resRow = db()->fetchOne(
        "SELECT room_rate, subtotal, total_amount FROM reservations WHERE id = ?",
        [$resId]
    );
    check("room_rate = new rate",
        abs((float) $resRow['room_rate'] - $rateB) < 0.01);
    check("subtotal recomputed",
        abs((float) $resRow['subtotal'] - $expectedSubtotal) < 0.01);
    check("total_amount recomputed",
        abs((float) $resRow['total_amount'] - $expectedTotal) < 0.01);

    // --- availableRoomsFor excludes the current room ---
    $candidates = $svc->availableRoomsFor($resId);
    $foundCurrent = false;
    foreach ($candidates as $c) {
        if ((int) $c['id'] === (int) $roomB['id']) { $foundCurrent = true; break; }
    }
    check("availableRoomsFor excludes current room", !$foundCurrent);

    // --- Cannot transfer a checked-out reservation ---
    db()->execute("UPDATE reservations SET status = 'checked_out' WHERE id = ?", [$resId]);
    $r5 = $svc->transfer($resId, (int) $roomA['id'], 'attempt after checkout', 1);
    check("reject transfer after checkout",
        empty($r5['ok']) && ($r5['reason'] ?? '') === 'invalid_status');

    // --- Cleanup ---
    db()->execute("DELETE FROM room_transfers WHERE reservation_id = ?", [$resId]);
    db()->execute("DELETE FROM payments WHERE reservation_id = ?", [$resId]);
    db()->execute("DELETE FROM reservation_services WHERE reservation_id = ?", [$resId]);
    $invId = (int) db()->fetchValue(
        "SELECT id FROM invoices WHERE reservation_id = ?", [$resId], 0);
    if ($invId > 0) { db()->execute("DELETE FROM invoices WHERE id = ?", [$invId]); }
    db()->execute("DELETE FROM reservations WHERE id = ?", [$resId]);

    // Restore both rooms
    db()->execute("UPDATE rooms SET status='available', housekeeping_status='clean' WHERE id IN (?, ?)",
        [(int) $roomA['id'], (int) $roomB['id']]);
}

$lines[] = "";
$lines[] = "=== Summary ===";
$lines[] = "$pass passed, $fail failed";

echo implode(PHP_EOL, $lines) . PHP_EOL;