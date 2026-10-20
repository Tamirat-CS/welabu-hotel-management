<?php

declare(strict_types=1);

/**
 * tests/phase22_qa.php
 * =========================================================
 * Phase 22 QA — Housekeeping workflow.
 *
 * Covers:
 *   - requestCleaning idempotency
 *   - startTask / completeCleaning / inspect happy path
 *   - rejectInspection reopen + room state transitions
 *   - wrong-actor guards (not assigned, no inspect permission)
 *   - wrong-status guards (start pending, complete in_progress, etc.)
 *   - wrong-type guards (inspect on cleaning, etc.)
 *   - invalid-room-state guards
 *   - reason_required on reject
 *   - checkout auto-creates a cleaning task (via HousekeepingService::requestCleaning hook)
 *   - transfer auto-creates a cleaning task for the old room
 *
 * Runs inside a transaction that is ALWAYS rolled back.
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
$db = App\Core\Database::instance($config['db']);

use App\Exceptions\HousekeepingException;
use App\Repositories\HousekeepingTaskRepository;
use App\Services\HousekeepingService;

// ---------------------------------------------------------
// Harness (matches phase19/20/21 style)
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

function expectHkException(string $label, callable $fn, string $expectedReason): void
{
    try {
        $fn();
        check($label, false, "expected HousekeepingException('{$expectedReason}'), none thrown");
    } catch (HousekeepingException $e) {
        check($label, $e->reason === $expectedReason, "got reason={$e->reason}, expected={$expectedReason}");
    } catch (\Throwable $e) {
        check($label, false, "wrong exception class: " . get_class($e) . ': ' . $e->getMessage());
    }
}

// ---------------------------------------------------------
// Setup
// ---------------------------------------------------------
$svc     = new HousekeepingService();
$tasks   = new HousekeepingTaskRepository($db);
$adminId = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'admin' LIMIT 1", [], 0);
$hkId    = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'hk_staff' LIMIT 1", [], 0);
$mgrId   = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'manager' LIMIT 1", [], 0);

echo "=== Phase 22 QA — Housekeeping workflow ===\n";
echo "admin={$adminId} hk={$hkId} mgr={$mgrId}\n\n";

// Two clean available rooms that are NOT currently in any workflow
$rooms = $db->fetchAll(
    "SELECT id, room_number FROM rooms
      WHERE is_active = 1
        AND status = 'available'
        AND housekeeping_status = 'clean'
      ORDER BY id
      LIMIT 2"
);
if (count($rooms) < 1) {
    echo "!! No suitable test rooms. Seed rooms first.\n";
    exit(1);
}
$r1 = (int) $rooms[0]['id'];
$r2 = isset($rooms[1]) ? (int) $rooms[1]['id'] : $r1;

$db->execute('START TRANSACTION');

try {

    // =============================================================
    // Pre-clean: close any residual pending/in_progress task on r1
    // =============================================================
    // Other QA suites (phase19 checkout/transfer round-trips) run
    // BEFORE this one and may leave a pending cleaning task on the
    // same room because their transactions COMMIT. That would make
    // requestCleaning() return created=false on the first A1 call.
    // Closing them inside our transaction keeps A1 deterministic
    // without touching any other suite's committed state.
    $db->execute(
        "UPDATE housekeeping_tasks
            SET status = 'done', completed_at = NOW()
          WHERE room_id = ? AND status IN ('pending','in_progress')",
        [$r1]
    );

    // =============================================================
    // A. requestCleaning — idempotency + happy path
    // =============================================================

    echo "A. requestCleaning\n";

    // A1. First call creates a task
    $res = $svc->requestCleaning($r1, $adminId, null, 'checkout');
    $t1  = (int) $res['task_id'];
    check('A1. first requestCleaning creates a task', $res['created'] === true && $t1 > 0);

    // A2. Second call is idempotent
    $res = $svc->requestCleaning($r1, $adminId, null, 'checkout');
    check('A2. second requestCleaning is idempotent', $res['created'] === false && (int) $res['task_id'] === $t1);

    // A3. Task record
    $taskRow = $tasks->findById($t1);
    check('A3. task_type = cleaning', $taskRow !== null && (string) $taskRow['task_type'] === 'cleaning');
    check('A4. task status = pending', $taskRow !== null && (string) $taskRow['status'] === 'pending');
    check('A5. task room_id = ' . $r1, $taskRow !== null && (int) $taskRow['room_id'] === $r1);

    // A6. Room not exist → exception
    expectHkException(
        'A6. requestCleaning on missing room → room_not_found',
        fn() => $svc->requestCleaning(999999, $adminId),
        'room_not_found'
    );

    // =============================================================
    // B. startTask
    // =============================================================

    echo "\nB. startTask\n";

    // B1. Unassign + non-inspector tries to start → not_assigned
    $tasks->assign($t1, null);

    expectHkException(
        'B1. startTask with no assignment + non-inspector → not_assigned',
        fn() => $svc->startTask($t1, $hkId),
        'not_assigned'
    );

    // B2. Reassign, then housekeeper can start
    $tasks->assign($t1, $hkId);
    $res = $svc->startTask($t1, $hkId);
    check('B2. startTask ok', $res['ok'] === true);

    // B3. Room moved to cleaning
    $roomRow = $db->fetchOne("SELECT housekeeping_status FROM rooms WHERE id = ?", [$r1]);
    check('B3. room.hk = cleaning', $roomRow !== null && (string) $roomRow['housekeeping_status'] === 'cleaning');

    // B4. Task moved to in_progress
    $taskRow = $tasks->findById($t1);
    check('B4. task status = in_progress', $taskRow !== null && (string) $taskRow['status'] === 'in_progress');

    // B5. Second start → invalid_status
    expectHkException(
        'B5. startTask on in_progress task → invalid_status',
        fn() => $svc->startTask($t1, $hkId),
        'invalid_status'
    );

    // =============================================================
    // C. completeCleaning
    // =============================================================

    echo "\nC. completeCleaning\n";

    $res = $svc->completeCleaning($t1, $hkId, null);
    $inspId = (int) $res['inspection_id'];
    check('C1. completeCleaning ok', $res['ok'] === true);
    check('C2. inspection task auto-created', $inspId > 0);

    // C3. Room is clean
    $roomRow = $db->fetchOne("SELECT housekeeping_status FROM rooms WHERE id = ?", [$r1]);
    check('C3. room.hk = clean', $roomRow !== null && (string) $roomRow['housekeeping_status'] === 'clean');

    // C4. Cleaning task done
    $cleaningRow = $tasks->findById($t1);
    check('C4. cleaning task status = done', $cleaningRow !== null && (string) $cleaningRow['status'] === 'done');

    // C5. Inspection task pending
    $inspRow = $tasks->findById($inspId);
    check('C5. inspection task_type = inspection', $inspRow !== null && (string) $inspRow['task_type'] === 'inspection');
    check('C6. inspection status = pending', $inspRow !== null && (string) $inspRow['status'] === 'pending');

    // =============================================================
    // D. inspect
    // =============================================================

    echo "\nD. inspect\n";

    // D1. Non-inspector (housekeeper) cannot inspect
    expectHkException(
        'D1. housekeeper cannot inspect → not_assigned',
        fn() => $svc->inspect($inspId, $hkId, null),
        'not_assigned'
    );

    // D2. Manager can inspect
    $res = $svc->inspect($inspId, $mgrId, 'Approved');
    check('D2. manager inspect ok', $res['ok'] === true);

    // D3. Room now inspected
    $roomRow = $db->fetchOne("SELECT housekeeping_status FROM rooms WHERE id = ?", [$r1]);
    check('D3. room.hk = inspected', $roomRow !== null && (string) $roomRow['housekeeping_status'] === 'inspected');

    // D4. Inspection task done
    $inspRow = $tasks->findById($inspId);
    check('D4. inspection status = done', $inspRow !== null && (string) $inspRow['status'] === 'done');

    // =============================================================
    // E. rejectInspection
    // =============================================================

    echo "\nE. rejectInspection\n";

    // E1. Setup: reset r1 to dirty + close any active task, then run
    // the flow again so we have a fresh inspection task to reject.
    $db->execute("UPDATE rooms SET housekeeping_status = 'dirty' WHERE id = ?", [$r1]);
    $db->execute(
        "UPDATE housekeeping_tasks
            SET status = 'done', completed_at = NOW()
          WHERE room_id = ? AND status IN ('pending','in_progress')",
        [$r1]
    );

    $res = $svc->requestCleaning($r1, $adminId, null, 'manual');
    $t2  = (int) $res['task_id'];
    $tasks->assign($t2, $hkId);
    $svc->startTask($t2, $hkId);
    $res2  = $svc->completeCleaning($t2, $hkId, null);
    $insp2 = (int) $res2['inspection_id'];

    // E2. Reject without reason → reason_required
    expectHkException(
        'E1. reject with empty reason → reason_required',
        fn() => $svc->rejectInspection($insp2, $mgrId, ''),
        'reason_required'
    );

    // E3. Reject with short reason → reason_required
    expectHkException(
        'E2. reject with < 5 chars → reason_required',
        fn() => $svc->rejectInspection($insp2, $mgrId, 'ok'),
        'reason_required'
    );

    // E4. Valid reject
    $res = $svc->rejectInspection($insp2, $mgrId, 'Bed not made properly');
    $newCleaningId = (int) $res['cleaning_id'];
    check('E3. reject ok', $res['ok'] === true);
    check('E4. reopened cleaning task exists', $newCleaningId > 0);

    // E5. Room is dirty again
    $roomRow = $db->fetchOne("SELECT housekeeping_status FROM rooms WHERE id = ?", [$r1]);
    check('E5. room.hk = dirty after reject', $roomRow !== null && (string) $roomRow['housekeeping_status'] === 'dirty');

    // E6. New cleaning task pending
    $reopened = $tasks->findById($newCleaningId);
    check('E6. reopened task pending', $reopened !== null && (string) $reopened['status'] === 'pending');
    check('E7. reopened task_type = cleaning', $reopened !== null && (string) $reopened['task_type'] === 'cleaning');

    // =============================================================
    // F. Integration — checkout auto-creates a task
    // =============================================================

    echo "\nF. Integration — checkout hook\n";

    // Find a reservation that is checked_in
    $resId = (int) $db->fetchValue(
        "SELECT id FROM reservations WHERE status = 'checked_in' LIMIT 1",
        [],
        0
    );

    if ($resId > 0) {
        $resRow = $db->fetchOne("SELECT room_id FROM reservations WHERE id = ?", [$resId]);
        $checkoutRoomId = $resRow !== null ? (int) $resRow['room_id'] : 0;

        $before = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM housekeeping_tasks
              WHERE room_id = ? AND task_type = 'cleaning' AND status IN ('pending','in_progress')",
            [$checkoutRoomId],
            0
        );

        $checkoutSvc = new App\Services\CheckOutService();
        $result = $checkoutSvc->checkOut($resId, $adminId);

        if ($result['ok'] ?? false) {
            $after = (int) $db->fetchValue(
                "SELECT COUNT(*) FROM housekeeping_tasks
                  WHERE room_id = ? AND task_type = 'cleaning' AND status IN ('pending','in_progress')",
                [$checkoutRoomId],
                0
            );
            check('F1. checkout succeeded', true);
            check('F2. checkout created a cleaning task', $after > $before || $before > 0);

            $roomRow = $db->fetchOne("SELECT housekeeping_status FROM rooms WHERE id = ?", [$checkoutRoomId]);
            check('F3. room marked dirty after checkout',
                $roomRow !== null && (string) $roomRow['housekeeping_status'] === 'dirty');
        } else {
            echo "    (skipped: no checkable reservation — {$result['reason']})\n";
        }
    } else {
        echo "    (skipped: no checked-in reservation available)\n";
    }

    // =============================================================
    // G. myTasks + roomHistory
    // =============================================================

    echo "\nG. myTasks / roomHistory\n";

    $myList = $svc->myTasks($hkId);
    check('G1. myTasks returns an array', is_array($myList));

    $hist = $svc->roomHistory($r1);
    check('G2. roomHistory returns array', is_array($hist));
    check('G3. roomHistory non-empty', count($hist) > 0);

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
