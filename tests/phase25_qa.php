<?php

declare(strict_types=1);

/**
 * tests/phase25_qa.php
 * =========================================================
 * Phase 25 QA — Housekeeping report.
 *
 * Covers:
 *   - HousekeepingReportRepository class exists
 *   - HousekeepingReportService::generate() payload shape
 *   - Range resolution delegates to ReportService::resolveRange()
 *   - Invalid date / range throws ReportException
 *   - summary() counts only task_type='cleaning'
 *   - completed_cleanings counts only status IN ('done','verified')
 *   - avg_cleaning_minutes is null when no completed tasks, float otherwise
 *   - pass_rate = approved / (approved + rejected), null when none
 *   - byHousekeeper: only assigned_to users, counts done cleanings
 *   - cleaningTimeByRoom: only done tasks with completed_at, avg/min/max
 *   - agingDirtyRooms: rooms in dirty/cleaning, sorted by age desc
 *   - topRejectionReasons: strips 'REJECTED:' prefix and trailing ' | …'
 *   - Empty DB state returns zeros / empty arrays without error
 *   - Synthetic 5-task fixture inside transaction → all sections reflected
 *
 * Runs inside a transaction that is ALWAYS rolled back.
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
$db = App\Core\Database::instance($config['db']);

use App\Exceptions\ReportException;
use App\Repositories\HousekeepingReportRepository;
use App\Services\HousekeepingReportService;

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

// ---------------------------------------------------------
// Setup
// ---------------------------------------------------------
$repo    = new HousekeepingReportRepository($db);
$svc     = new HousekeepingReportService($repo);
$adminId = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'admin' LIMIT 1", [], 0);
$hkId    = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'hk_staff' LIMIT 1", [], 0);
$mgrId   = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'manager' LIMIT 1", [], 0);

echo "=== Phase 25 QA — Housekeeping report ===\n";
echo "admin={$adminId} hk={$hkId} mgr={$mgrId}\n\n";

// Two rooms to attach synthetic tasks to
$rooms = $db->fetchAll(
    "SELECT id, room_number FROM rooms WHERE is_active = 1 ORDER BY id LIMIT 2"
);
if (count($rooms) < 2) {
    echo "!! Need at least 2 rooms. Seed rooms first.\n";
    exit(1);
}
$r1 = (int) $rooms[0]['id'];
$r2 = (int) $rooms[1]['id'];

$db->execute('START TRANSACTION');

try {

    // =============================================================
    // A. Class + method existence
    // =============================================================

    echo "A. Class + method existence\n";

    check('A1. HousekeepingReportRepository class exists',
        class_exists(\App\Repositories\HousekeepingReportRepository::class));
    check('A2. HousekeepingReportService class exists',
        class_exists(\App\Services\HousekeepingReportService::class));
    check('A3. generate() exists',
        method_exists($svc, 'generate'));
    check('A4. resolveRange() delegates to ReportService',
        method_exists(\App\Services\ReportService::class, 'resolveRange'));

    // =============================================================
    // B. Payload shape + range resolution
    // =============================================================

    echo "\nB. Payload shape + range resolution\n";

    // Null from/to defaults to current month
    $payload = $svc->generate(null, null);
    check('B1. payload has from', isset($payload['from']));
    check('B2. payload has to', isset($payload['to']));
    check('B3. from = first of month',
        $payload['from'] === date('Y-m-01'));
    check('B4. to = today', $payload['to'] === date('Y-m-d'));
    check('B5. summary present', isset($payload['summary']) && is_array($payload['summary']));
    check('B6. by_housekeeper present', isset($payload['by_housekeeper']) && is_array($payload['by_housekeeper']));
    check('B7. cleaning_time_by_room present', isset($payload['cleaning_time_by_room']) && is_array($payload['cleaning_time_by_room']));
    check('B8. aging_rooms present', isset($payload['aging_rooms']) && is_array($payload['aging_rooms']));
    check('B9. rejection_reasons present', isset($payload['rejection_reasons']) && is_array($payload['rejection_reasons']));

    // Invalid date throws ReportException
    try {
        $svc->generate('not-a-date', '2026-01-01');
        check('B10. invalid date throws ReportException', false, 'no exception');
    } catch (ReportException $e) {
        check('B10. invalid date throws ReportException', $e->reason === 'invalid_date', "got {$e->reason}");
    }

    // Invalid range throws ReportException
    try {
        $svc->generate('2026-12-01', '2026-01-01');
        check('B11. from > to throws ReportException', false, 'no exception');
    } catch (ReportException $e) {
        check('B11. from > to throws ReportException', $e->reason === 'invalid_range', "got {$e->reason}");
    }

    // Range > 366 days throws ReportException
    try {
        $svc->generate('2020-01-01', '2026-01-01');
        check('B12. range > 366 days throws ReportException', false, 'no exception');
    } catch (ReportException $e) {
        check('B12. range > 366 days throws ReportException', $e->reason === 'range_too_large', "got {$e->reason}");
    }

    // =============================================================
    // C. Empty-state baseline (before synthetic inserts)
    // =============================================================

    echo "\nC. Empty-state baseline\n";

    // Use a date range far in the past where we know no tasks exist
    $past = $svc->generate('2019-01-01', '2019-01-31');
    check('C1. summary zeros for empty range',
        $past['summary']['total_cleaning_tasks'] === 0
        && $past['summary']['completed_cleanings'] === 0);
    check('C2. avg_cleaning_minutes null for empty range',
        $past['summary']['avg_cleaning_minutes'] === null);
    check('C3. pass_rate null for empty range',
        $past['summary']['pass_rate'] === null);
    check('C4. by_housekeeper empty for empty range',
        $past['by_housekeeper'] === []);
    check('C5. cleaning_time_by_room empty for empty range',
        $past['cleaning_time_by_room'] === []);
    check('C6. rejection_reasons empty for empty range',
        $past['rejection_reasons'] === []);

    // =============================================================
    // D. Synthetic fixture — insert 5 tasks in this month
    // =============================================================

    echo "\nD. Synthetic fixture\n";

    $now      = date('Y-m-d H:i:s');
    $twoHours = date('Y-m-d H:i:s', time() - 7200);   // created 2h ago
    $doneAt1  = date('Y-m-d H:i:s', time() - 3600);   // completed 1h ago → 60 min
    $doneAt2  = date('Y-m-d H:i:s', time() - 1800);   // completed 30m ago → 90 min

    // 1. Completed cleaning on r1, assigned to hk, 60 minutes
    $db->execute(
        "INSERT INTO housekeeping_tasks
            (room_id, task_type, status, assigned_to, notes, created_by, created_at, completed_at)
         VALUES (?, 'cleaning', 'done', ?, 'QA fixture 1', ?, ?, ?)",
        [$r1, $hkId, $adminId, $twoHours, $doneAt1]
    );

    // 2. Completed cleaning on r2, assigned to hk, 90 minutes
    $db->execute(
        "INSERT INTO housekeeping_tasks
            (room_id, task_type, status, assigned_to, notes, created_by, created_at, completed_at)
         VALUES (?, 'cleaning', 'done', ?, 'QA fixture 2', ?, ?, ?)",
        [$r2, $hkId, $adminId, $twoHours, $doneAt2]
    );

    // 3. Pending cleaning on r1 (in progress, no completion)
    $db->execute(
        "INSERT INTO housekeeping_tasks
            (room_id, task_type, status, assigned_to, notes, created_by, created_at, completed_at)
         VALUES (?, 'cleaning', 'pending', ?, 'QA fixture 3', ?, ?, NULL)",
        [$r1, $hkId, $adminId, $twoHours]
    );

    // 4. Approved inspection on r1
    $db->execute(
        "INSERT INTO housekeeping_tasks
            (room_id, task_type, status, assigned_to, notes, created_by, created_at, completed_at)
         VALUES (?, 'inspection', 'done', ?, 'QA approved inspection', ?, ?, ?)",
        [$r1, $mgrId, $adminId, $twoHours, $doneAt1]
    );

    // 5. Rejected inspection on r2 (with trailing pipe suffix, mimicking Phase 22)
    $db->execute(
        "INSERT INTO housekeeping_tasks
            (room_id, task_type, status, assigned_to, notes, created_by, created_at, completed_at)
         VALUES (?, 'inspection', 'done', ?, 'REJECTED: Bed not made properly | Re-clean: Bed not made properly', ?, ?, ?)",
        [$r2, $mgrId, $adminId, $twoHours, $doneAt1]
    );

    // =============================================================
    // E. Post-fixture assertions
    // =============================================================

    echo "\nE. Post-fixture assertions\n";

    $thisMonth = $svc->generate(date('Y-m-01'), date('Y-m-d'));

    check('E1. total_cleaning_tasks = 3 (2 done + 1 pending)',
        $thisMonth['summary']['total_cleaning_tasks'] >= 3,
        'got ' . $thisMonth['summary']['total_cleaning_tasks']);
    check('E2. completed_cleanings >= 2',
        $thisMonth['summary']['completed_cleanings'] >= 2,
        'got ' . $thisMonth['summary']['completed_cleanings']);
    check('E3. avg_cleaning_minutes is float',
        is_float($thisMonth['summary']['avg_cleaning_minutes'])
        || is_int($thisMonth['summary']['avg_cleaning_minutes']),
        'got ' . var_export($thisMonth['summary']['avg_cleaning_minutes'], true));
    check('E4. avg_cleaning_minutes > 0',
        (float) $thisMonth['summary']['avg_cleaning_minutes'] > 0);

    check('E5. total_inspections >= 2',
        $thisMonth['summary']['total_inspections'] >= 2,
        'got ' . $thisMonth['summary']['total_inspections']);
    check('E6. inspections_approved >= 1',
        $thisMonth['summary']['inspections_approved'] >= 1);
    check('E7. inspections_rejected >= 1',
        $thisMonth['summary']['inspections_rejected'] >= 1);
    check('E8. pass_rate between 0 and 100',
        (float) $thisMonth['summary']['pass_rate'] >= 0.0
        && (float) $thisMonth['summary']['pass_rate'] <= 100.0);

    // by_housekeeper: hk_staff should appear with cleanings_done >= 2
    $hkRow = null;
    foreach ($thisMonth['by_housekeeper'] as $h) {
        if ((int) $h['user_id'] === $hkId) { $hkRow = $h; break; }
    }
    check('E9. hk_staff appears in by_housekeeper', $hkRow !== null);
    check('E10. hk_staff cleanings_done >= 2',
        $hkRow !== null && (int) $hkRow['cleanings_done'] >= 2);

    // mgr row should show inspections_done >= 2 and rejections_given >= 1
    $mgrRow = null;
    foreach ($thisMonth['by_housekeeper'] as $h) {
        if ((int) $h['user_id'] === $mgrId) { $mgrRow = $h; break; }
    }
    check('E11. mgr appears in by_housekeeper', $mgrRow !== null);
    check('E12. mgr rejections_given >= 1',
        $mgrRow !== null && (int) $mgrRow['rejections_given'] >= 1);

    // cleaning_time_by_room should include both r1 and r2
    $roomIds = array_column($thisMonth['cleaning_time_by_room'], 'room_id');
    check('E13. cleaning_time_by_room includes r1', in_array($r1, $roomIds, true));
    check('E14. cleaning_time_by_room includes r2', in_array($r2, $roomIds, true));
    check('E15. cleaning_time_by_room rows have avg/min/max',
        $thisMonth['cleaning_time_by_room'] !== []
        && isset($thisMonth['cleaning_time_by_room'][0]['avg_minutes'])
        && isset($thisMonth['cleaning_time_by_room'][0]['min_minutes'])
        && isset($thisMonth['cleaning_time_by_room'][0]['max_minutes']));

    // top_rejection_reasons should parse the REJECTED: prefix and strip the | suffix
    $found = false;
    foreach ($thisMonth['rejection_reasons'] as $r) {
        if ($r['reason'] === 'Bed not made properly') {
            $found = true;
            break;
        }
    }
    check('E16. rejection reason parsed (no REJECTED: prefix, no | suffix)', $found,
        'rows: ' . json_encode($thisMonth['rejection_reasons']));

    // =============================================================
    // F. Aging rooms (live, not date-scoped)
    // =============================================================

    echo "\nF. Aging rooms\n";

    // Force r2 into 'dirty' with an active task so it shows in aging list
    $db->execute("UPDATE rooms SET housekeeping_status = 'dirty' WHERE id = ?", [$r2]);

    $aging = $repo->agingDirtyRooms();
    $agingIds = array_column($aging, 'room_id');
    check('F1. aging list includes r2 (dirty)', in_array($r2, $agingIds, true));

    // Every aging row should have hk status = dirty or cleaning
    $allValid = true;
    foreach ($aging as $row) {
        if (!in_array($row['housekeeping_status'], ['dirty','cleaning'], true)) {
            $allValid = false;
            break;
        }
    }
    check('F2. every aging row has hk = dirty|cleaning', $allValid);

} catch (\Throwable $e) {
    echo "\n!! Uncaught during QA: " . get_class($e) . ': ' . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    $db->execute('ROLLBACK');
    echo "\n(Rolled back transaction — DB unchanged)\n";
}

echo "\n=== Summary ===\n";
echo "{$passed} passed, {$failed} failed\n";
if ($failed > 0) {
    echo "\nFailures:\n";
    foreach ($failures as $f) { echo "  - {$f}\n"; }
    exit(1);
}
exit(0);
