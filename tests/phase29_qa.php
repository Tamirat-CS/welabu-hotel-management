<?php

declare(strict_types=1);

/**
 * tests/phase29_qa.php
 * =========================================================
 * Phase 29 QA — Maintenance Lifecycle & Audit Trail.
 *
 * Covers:
 *   - MaintenanceService & MaintenanceRepository
 *   - Filing maintenance report:
 *       - Sets available room to 'maintenance'
 *       - Audited: maintenance.create
 *       - Leaves occupied room status as occupied
 *   - Moving report to in_progress (startProgress):
 *       - Validates open status
 *       - Audited: maintenance.start with actorId
 *   - Resolving maintenance report:
 *       - Reevaluates room status: returns to 'available' when last report resolved
 *       - Audited: maintenance.resolve
 *   - Cancelling maintenance report:
 *       - Validates required reason
 *       - Appends reason to description
 *       - Reevaluates room status
 *       - Audited: maintenance.cancel
 *   - Validation & error handling:
 *       - Invalid room_id, missing description, invalid priority
 *       - Invalid transitions (e.g. start on resolved)
 *   - KPI stats check
 *   - Full rollback at end — DB unchanged
 *
 * Runs inside a transaction that is ALWAYS rolled back.
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
require __DIR__ . '/../includes/helpers.php';
$config = require __DIR__ . '/../config/config.php';
$db = App\Core\Database::instance($config['db']);

use App\Repositories\MaintenanceRepository;
use App\Repositories\RoomRepository;
use App\Services\MaintenanceService;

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

echo "=== Phase 29 QA — Maintenance Lifecycle & Audit ===\n";

$db->execute('START TRANSACTION');

try {
    $adminId = (int) $db->fetchValue("SELECT id FROM users WHERE role_id = 1 AND is_active = 1 LIMIT 1", [], 1);
    $reporterId = $adminId;

    // Pick an active room
    $room = $db->fetchOne("SELECT * FROM rooms WHERE is_active = 1 LIMIT 1");
    if (!$room) {
        throw new RuntimeException("No active rooms found in DB");
    }
    $roomId = (int) $room['id'];

    $svc = new MaintenanceService();

    // ---------------------------------------------------------
    // A. Class + method existence
    // ---------------------------------------------------------
    echo "\nA. Class + method existence\n";
    check('A1. MaintenanceService exists', class_exists(MaintenanceService::class));
    check('A2. MaintenanceRepository exists', class_exists(MaintenanceRepository::class));
    check('A3. fileReport exists', method_exists($svc, 'fileReport'));
    check('A4. startProgress exists', method_exists($svc, 'startProgress'));
    check('A5. resolve exists', method_exists($svc, 'resolve'));
    check('A6. cancel exists', method_exists($svc, 'cancel'));
    check('A7. stats exists', method_exists($svc, 'stats'));

    // ---------------------------------------------------------
    // B. Validation on fileReport
    // ---------------------------------------------------------
    echo "\nB. Validation on fileReport\n";
    $bad1 = $svc->fileReport(['room_id' => 999999, 'description' => 'Valid description here', 'priority' => 'normal'], $reporterId);
    check('B1. Non-existent room rejected', !$bad1['ok']);

    $bad2 = $svc->fileReport(['room_id' => $roomId, 'description' => 'bad', 'priority' => 'normal'], $reporterId);
    check('B2. Short description rejected', !$bad2['ok']);

    $bad3 = $svc->fileReport(['room_id' => $roomId, 'description' => 'Valid description here', 'priority' => 'invalid_pri'], $reporterId);
    check('B3. Invalid priority rejected', !$bad3['ok']);

    // ---------------------------------------------------------
    // C. Happy path: fileReport on available room
    // ---------------------------------------------------------
    echo "\nC. File report & room status transition\n";
    // Set room to available first
    $db->execute("UPDATE rooms SET status = 'available' WHERE id = ?", [$roomId]);

    $res1 = $svc->fileReport([
        'room_id'     => $roomId,
        'description' => 'AC unit leaking water onto floor',
        'priority'    => 'high',
    ], $reporterId);

    check('C1. fileReport succeeds', $res1['ok'] && !empty($res1['id']));
    $report1Id = (int) $res1['id'];

    $rStatus = $db->fetchValue("SELECT status FROM rooms WHERE id = ?", [$roomId]);
    check('C2. Room status moved to maintenance', $rStatus === 'maintenance');

    // Audit check
    $audit1 = $db->fetchOne(
        "SELECT * FROM audit_logs WHERE module = 'maintenance' AND action = 'maintenance.create' AND record_id = ? ORDER BY id DESC LIMIT 1",
        [$report1Id]
    );
    check('C3. maintenance.create audit logged', $audit1 !== null);
    check('C4. Audit user_id matches reporter', (int) ($audit1['user_id'] ?? 0) === $reporterId);

    // ---------------------------------------------------------
    // D. Lifecycle: startProgress
    // ---------------------------------------------------------
    echo "\nD. Lifecycle: startProgress\n";
    $startRes = $svc->startProgress($report1Id, $reporterId);
    check('D1. startProgress succeeds', $startRes['ok']);

    $repStatus = $db->fetchValue("SELECT status FROM maintenance_reports WHERE id = ?", [$report1Id]);
    check('D2. Report status moved to in_progress', $repStatus === 'in_progress');

    $audit2 = $db->fetchOne(
        "SELECT * FROM audit_logs WHERE module = 'maintenance' AND action = 'maintenance.start' AND record_id = ? ORDER BY id DESC LIMIT 1",
        [$report1Id]
    );
    check('D3. maintenance.start audit logged', $audit2 !== null);
    check('D4. Audit user_id matches actor', (int) ($audit2['user_id'] ?? 0) === $reporterId);

    // Cannot start again
    $badStart = $svc->startProgress($report1Id, $reporterId);
    check('D5. Double start rejected as invalid transition', !$badStart['ok']);

    // ---------------------------------------------------------
    // E. Lifecycle: resolve & room status reevaluation
    // ---------------------------------------------------------
    echo "\nE. Lifecycle: resolve\n";
    $resolveRes = $svc->resolve($report1Id, $reporterId);
    check('E1. resolve succeeds', $resolveRes['ok']);

    $repStatus2 = $db->fetchValue("SELECT status FROM maintenance_reports WHERE id = ?", [$report1Id]);
    check('E2. Report status moved to resolved', $repStatus2 === 'resolved');

    $rStatus2 = $db->fetchValue("SELECT status FROM rooms WHERE id = ?", [$roomId]);
    check('E3. Room status returned to available', $rStatus2 === 'available');

    $audit3 = $db->fetchOne(
        "SELECT * FROM audit_logs WHERE module = 'maintenance' AND action = 'maintenance.resolve' AND record_id = ? ORDER BY id DESC LIMIT 1",
        [$report1Id]
    );
    check('E4. maintenance.resolve audit logged', $audit3 !== null);

    // ---------------------------------------------------------
    // F. Lifecycle: cancel with reason
    // ---------------------------------------------------------
    echo "\nF. Lifecycle: cancel\n";
    // File report 2
    $res2 = $svc->fileReport([
        'room_id'     => $roomId,
        'description' => 'Light bulb flickering in bathroom',
        'priority'    => 'low',
    ], $reporterId);
    $report2Id = (int) $res2['id'];

    $emptyCancel = $svc->cancel($report2Id, $reporterId, '   ');
    check('F1. Empty cancel reason rejected', !$emptyCancel['ok']);

    $cancelRes = $svc->cancel($report2Id, $reporterId, 'Turned out guest had switch halfway');
    check('F2. cancel succeeds with reason', $cancelRes['ok']);

    $repStatus3 = $db->fetchValue("SELECT status FROM maintenance_reports WHERE id = ?", [$report2Id]);
    check('F3. Report status moved to cancelled', $repStatus3 === 'cancelled');

    $desc = (string) $db->fetchValue("SELECT description FROM maintenance_reports WHERE id = ?", [$report2Id]);
    check('F4. Cancel reason appended to description', str_contains($desc, '[Cancelled by'));

    $audit4 = $db->fetchOne(
        "SELECT * FROM audit_logs WHERE module = 'maintenance' AND action = 'maintenance.cancel' AND record_id = ? ORDER BY id DESC LIMIT 1",
        [$report2Id]
    );
    check('F5. maintenance.cancel audit logged', $audit4 !== null);
    check('F6. Audit description contains cancel reason', str_contains((string) ($audit4['description'] ?? ''), 'guest had switch'));

    // Room should be available again
    $rStatus3 = $db->fetchValue("SELECT status FROM rooms WHERE id = ?", [$roomId]);
    check('F7. Room status returned to available after cancel', $rStatus3 === 'available');

    // ---------------------------------------------------------
    // G. Stats
    // ---------------------------------------------------------
    echo "\nG. Stats\n";
    $stats = $svc->stats();
    check('G1. stats has open key', array_key_exists('open', $stats));
    check('G2. stats has in_progress key', array_key_exists('in_progress', $stats));
    check('G3. stats has resolved key', array_key_exists('resolved', $stats));
    check('G4. stats has cancelled key', array_key_exists('cancelled', $stats));

} finally {
    $db->execute('ROLLBACK');
    echo "\n(Rolled back transaction — DB unchanged)\n\n";
}

// ---------------------------------------------------------
// Summary
// ---------------------------------------------------------
echo "=== Summary ===\n";
echo "{$passed} passed, {$failed} failed\n";

if ($failed > 0) {
    echo "\nFailures:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
}

exit(0);
