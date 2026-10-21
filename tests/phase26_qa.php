<?php

declare(strict_types=1);

/**
 * tests/phase26_qa.php
 * =========================================================
 * Phase 26 QA — Audit log.
 *
 * Covers:
 *   - AuditService::log() writes rows with correct fields
 *   - Description truncation to 255 chars
 *   - Auto IP/UA from $_SERVER
 *   - AuditRepository::listFiltered() — filter by user / module / action / date / search / combined
 *   - Pagination (page 1 vs page 2)
 *   - Wiring: each audited service method writes the expected audit row
 *   - Negative wiring: failed operations do NOT write audit rows
 *
 * Note: AuthService::login() and ::logout() are NOT tested here because
 * they call session_regenerate_id(), which throws in CLI. Manual
 * verification required for those two.
 *
 * Runs inside a transaction that is ALWAYS rolled back.
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
$db = App\Core\Database::instance($config['db']);

use App\Repositories\AuditRepository;
use App\Services\AuditService;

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
$audit   = new AuditService();
$repo    = new AuditRepository($db);
$adminId = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'admin' LIMIT 1", [], 0);
$hkId    = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'hk_staff' LIMIT 1", [], 0);

echo "=== Phase 26 QA — Audit log ===\n";
echo "admin={$adminId} hk={$hkId}\n\n";

if ($adminId === 0) {
    echo "!! admin user not found\n";
    exit(1);
}

// Snapshot baseline counts (used for delta assertions)
$baselineAuditCount = (int) $db->fetchValue("SELECT COUNT(*) FROM audit_logs", [], 0);

$db->execute('START TRANSACTION');

try {

    // =============================================================
    // A. AuditService::log() — basic write
    // =============================================================

    echo "A. AuditService::log()\n";

    // A1. Basic log
    $countBefore = (int) $db->fetchValue("SELECT COUNT(*) FROM audit_logs", [], 0);
    $audit->log($adminId, 'qa', 'qa.test', 999, 'Phase 26 QA test entry');
    $countAfter = (int) $db->fetchValue("SELECT COUNT(*) FROM audit_logs", [], 0);
    check('A1. log() writes one row', $countAfter === $countBefore + 1);

    // A2. Fetch the row back
    $row = $db->fetchOne(
        "SELECT * FROM audit_logs WHERE module = 'qa' AND action = 'qa.test' ORDER BY id DESC LIMIT 1"
    );
    check('A2. row has correct user_id', $row !== null && (int) $row['user_id'] === $adminId);
    check('A3. row has correct module', $row !== null && (string) $row['module'] === 'qa');
    check('A4. row has correct action', $row !== null && (string) $row['action'] === 'qa.test');
    check('A5. row has correct record_id', $row !== null && (int) $row['record_id'] === 999);
    check('A6. row has correct description', $row !== null && (string) $row['description'] === 'Phase 26 QA test entry');

    // A7. Description truncation
    $longDesc = str_repeat('X', 400);
    $audit->log($adminId, 'qa', 'qa.trunc', null, $longDesc);
    $trunc = $db->fetchOne(
        "SELECT description FROM audit_logs WHERE action = 'qa.trunc' ORDER BY id DESC LIMIT 1"
    );
    check('A7. description truncated to 255', $trunc !== null && mb_strlen((string) $trunc['description']) === 255);

    // A8. Empty description
    $audit->log($adminId, 'qa', 'qa.nodesc', null, '');
    $nodesc = $db->fetchOne(
        "SELECT description FROM audit_logs WHERE action = 'qa.nodesc' ORDER BY id DESC LIMIT 1"
    );
    check('A8. empty description stored as null', $nodesc !== null && $nodesc['description'] === null);

    // A9. IP auto-fill (from $_SERVER)
    $ipRow = $db->fetchOne(
        "SELECT ip_address FROM audit_logs WHERE action = 'qa.test' ORDER BY id DESC LIMIT 1"
    );
    $expectedIp = $_SERVER['REMOTE_ADDR'] ?? null;
    check('A9. ip_address auto-filled (or null in CLI)',
        $ipRow !== null && ($expectedIp === null || (string) $ipRow['ip_address'] === (string) $expectedIp));

    // =============================================================
    // B. AuditRepository filters
    // =============================================================

    echo "\nB. AuditRepository filters\n";

    // B1. Filter by module
    $listQa = $repo->listFiltered(['module' => 'qa'], 1, 50);
    check('B1. module filter returns only qa rows', $listQa !== [] && count(array_filter($listQa, fn($r) => $r['module'] !== 'qa')) === 0);

    // B2. Filter by user
    $listAdmin = $repo->listFiltered(['user_id' => $adminId], 1, 50);
    check('B2. user filter returns only admin rows', $listAdmin !== [] && count(array_filter($listAdmin, fn($r) => (int) $r['user_id'] !== $adminId)) === 0);

    // B3. Filter by action
    $listAction = $repo->listFiltered(['action' => 'qa.test'], 1, 50);
    check('B3. action filter returns only qa.test', $listAction !== [] && count(array_filter($listAction, fn($r) => $r['action'] !== 'qa.test')) === 0);

    // B4. Filter by description search
    $listSearch = $repo->listFiltered(['q' => 'Phase 26 QA test'], 1, 50);
    check('B4. description search works', $listSearch !== [] && count(array_filter($listSearch, fn($r) => str_contains((string) $r['description'], 'Phase 26 QA test'))) > 0);

    // B5. Combined filters
    $listCombo = $repo->listFiltered(['module' => 'qa', 'action' => 'qa.test', 'user_id' => $adminId], 1, 50);
    check('B5. combined filters work', count($listCombo) >= 1);

    // B6. Date filter (today)
    $today = date('Y-m-d');
    $listToday = $repo->listFiltered(['date_from' => $today, 'date_to' => $today], 1, 200);
    check('B6. date filter includes today', count($listToday) > 0);

    // B7. Empty result
    $listNone = $repo->listFiltered(['action' => 'qa.nonexistent.action'], 1, 50);
    check('B7. unmatched filter returns empty', $listNone === []);

    // B8. Count filter
    $qaCount = $repo->countFiltered(['module' => 'qa']);
    check('B8. countFiltered matches list size', $qaCount === count($repo->listFiltered(['module' => 'qa'], 1, 100)));

    // B9. Pagination — page 1 vs page 2
    $allQa = $repo->countFiltered(['module' => 'qa']);
    $page1 = $repo->listFiltered(['module' => 'qa'], 1, 2);
    $page2 = $repo->listFiltered(['module' => 'qa'], 2, 2);
    check('B9. pagination works (or only 1 page)', $allQa <= 2 || count($page1) !== count($page2) || $page1 !== $page2);

    // B10. distinctModules returns array containing 'qa'
    $modules = $repo->distinctModules();
    check('B10. distinctModules includes qa', in_array('qa', $modules, true));

    // =============================================================
    // C. Wiring — UserService
    // =============================================================

    echo "\nC. Wiring — UserService\n";

    $userSvc = new App\Services\UserService();
    $receptId = (int) $db->fetchValue("SELECT id FROM roles WHERE code = 'receptionist' LIMIT 1", [], 0);

    // C1. Create user → user.create audit row
    $newUserId = 0;
    try {
        $r = $userSvc->create([
            'username'   => 'qa26_' . time(),
            'full_name'  => 'QA 26 User',
            'role_id'    => $receptId,
            'password'   => 'QaPass26!',
            'is_active'  => 1,
        ], $adminId);
        $newUserId = (int) $r['id'];
        $auditRow = $db->fetchOne(
            "SELECT action FROM audit_logs WHERE module = 'users' AND action = 'user.create' AND record_id = ? LIMIT 1",
            [$newUserId]
        );
        check('C1. UserService::create writes user.create audit', $auditRow !== null);
    } catch (\Throwable $e) {
        check('C1. UserService::create writes user.create audit', false, $e->getMessage());
    }

    // C2. Update user → user.update audit row
    if ($newUserId > 0) {
        try {
            $userSvc->update($newUserId, [
                'username'   => 'qa26_' . time(),
                'full_name'  => 'QA 26 User Renamed',
                'role_id'    => $receptId,
                'password'   => '',
                'is_active'  => 1,
            ], $adminId);
            $auditRow = $db->fetchOne(
                "SELECT action FROM audit_logs WHERE module = 'users' AND action = 'user.update' AND record_id = ? LIMIT 1",
                [$newUserId]
            );
            check('C2. UserService::update writes user.update audit', $auditRow !== null);
        } catch (\Throwable $e) {
            check('C2. UserService::update writes user.update audit', false, $e->getMessage());
        }
    } else {
        check('C2. UserService::update writes user.update audit', false, 'no user to update');
    }

    // C3. Toggle user → user.toggle audit row
    if ($newUserId > 0) {
        try {
            $userSvc->toggleActive($newUserId, $adminId);
            $auditRow = $db->fetchOne(
                "SELECT action FROM audit_logs WHERE module = 'users' AND action = 'user.toggle' AND record_id = ? LIMIT 1",
                [$newUserId]
            );
            check('C3. UserService::toggleActive writes user.toggle audit', $auditRow !== null);
        } catch (\Throwable $e) {
            check('C3. UserService::toggleActive writes user.toggle audit', false, $e->getMessage());
        }
    } else {
        check('C3. UserService::toggleActive writes user.toggle audit', false, 'no user');
    }

    // C4. Delete user → user.delete audit row
    if ($newUserId > 0) {
        try {
            $userSvc->delete($newUserId, $adminId);
            $auditRow = $db->fetchOne(
                "SELECT action FROM audit_logs WHERE module = 'users' AND action = 'user.delete' AND record_id = ? LIMIT 1",
                [$newUserId]
            );
            check('C4. UserService::delete writes user.delete audit', $auditRow !== null);
        } catch (\Throwable $e) {
            check('C4. UserService::delete writes user.delete audit', false, $e->getMessage());
        }
    } else {
        check('C4. UserService::delete writes user.delete audit', false, 'no user');
    }

    // C5. Failed create (duplicate) → NO audit row
    try {
        $userSvc->create([
            'username'   => 'admin',
            'full_name'  => 'Duplicate',
            'role_id'    => $receptId,
            'password'   => 'QaPass26!',
            'is_active'  => 1,
        ], $adminId);
        check('C5. failed user.create does NOT write audit', false, 'create should have thrown');
    } catch (\App\Exceptions\UserException) {
        $dupAudit = $db->fetchValue(
            "SELECT COUNT(*) FROM audit_logs WHERE module = 'users' AND action = 'user.create' AND description LIKE '%Duplicate%'",
            [],
            0
        );
        check('C5. failed user.create does NOT write audit', (int) $dupAudit === 0);
    }

    // =============================================================
    // D. Wiring — RoleService
    // =============================================================

    echo "\nD. Wiring — RoleService\n";

    $roleSvc = new App\Services\RoleService();
    $mgrRoleId = (int) $db->fetchValue("SELECT id FROM roles WHERE code = 'manager' LIMIT 1", [], 0);

    try {
        // Snapshot current manager permissions, then save the same set back
        $currentPerms = $db->fetchAll(
            "SELECT p.code FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = ?",
            [$mgrRoleId]
        );
        $currentCodes = array_column($currentPerms, 'code');
        $roleSvc->syncPermissions($mgrRoleId, $currentCodes, $adminId);
        $auditRow = $db->fetchOne(
            "SELECT action FROM audit_logs WHERE module = 'roles' AND action = 'role.permissions_update' AND record_id = ? LIMIT 1",
            [$mgrRoleId]
        );
        check('D1. RoleService::syncPermissions writes role.permissions_update audit', $auditRow !== null);
    } catch (\Throwable $e) {
        check('D1. RoleService::syncPermissions writes role.permissions_update audit', false, $e->getMessage());
    }

    // =============================================================
    // E. Wiring — SettingsService
    // =============================================================

    echo "\nE. Wiring — SettingsService\n";

    $settingsSvc = new App\Services\SettingsService();

    try {
        $currentHotel = (string) $db->fetchValue(
            "SELECT setting_value FROM settings WHERE setting_key = 'hotel.name' LIMIT 1",
            [],
            ''
        );
        $settingsSvc->save(['hotel.name' => $currentHotel . ' QA26'], $adminId);
        $auditRow = $db->fetchOne(
            "SELECT action FROM audit_logs WHERE module = 'settings' AND action = 'settings.update' ORDER BY id DESC LIMIT 1"
        );
        check('E1. SettingsService::save writes settings.update audit', $auditRow !== null);

        // Restore the setting
        $db->execute(
            "UPDATE settings SET setting_value = ? WHERE setting_key = 'hotel.name'",
            [$currentHotel]
        );
    } catch (\Throwable $e) {
        check('E1. SettingsService::save writes settings.update audit', false, $e->getMessage());
    }

    // =============================================================
    // F. Wiring — AuthService::changePassword
    // =============================================================

    echo "\nF. Wiring — AuthService::changePassword\n";

    $authSvc = new App\Services\AuthService();

    try {
        // Note: admin's current password is unknown. Set a known hash, change it, then restore.
        $users = new App\Repositories\UserRepository($db);
        $adminRow = $users->findByIdWithRole($adminId);
        $originalHash = (string) ($adminRow['password_hash'] ?? '');

        $db->execute(
            "UPDATE users SET password_hash = ? WHERE id = ?",
            [$users->hashPassword('QA26Known!'), $adminId]
        );

        $before = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM audit_logs WHERE module = 'auth' AND action = 'user.password_change' AND record_id = ?",
            [$adminId],
            0
        );

        $res = $authSvc->changePassword($adminId, 'QA26Known!', 'QA26NewPass!');
        check('F1. AuthService::changePassword returns ok', ($res['ok'] ?? false) === true);

        $after = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM audit_logs WHERE module = 'auth' AND action = 'user.password_change' AND record_id = ?",
            [$adminId],
            0
        );
        check('F2. changePassword writes user.password_change audit', $after === $before + 1);

        // Restore
        $db->execute(
            "UPDATE users SET password_hash = ? WHERE id = ?",
            [$originalHash, $adminId]
        );
    } catch (\Throwable $e) {
        check('F1. AuthService::changePassword returns ok', false, $e->getMessage());
        check('F2. changePassword writes user.password_change audit', false, $e->getMessage());
    }

    // F3. Failed changePassword (wrong current) → NO audit row
    try {
        $before = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM audit_logs WHERE module = 'auth' AND action = 'user.password_change'",
            [],
            0
        );
        $authSvc->changePassword($adminId, 'WrongPassword!', 'QaNewPass26!');
        $after = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM audit_logs WHERE module = 'auth' AND action = 'user.password_change'",
            [],
            0
        );
        check('F3. failed changePassword does NOT write audit', $after === $before);
    } catch (\Throwable $e) {
        check('F3. failed changePassword does NOT write audit', false, $e->getMessage());
    }

    // =============================================================
    // G. Wiring — HK workflow (4 audit types)
    // =============================================================

    echo "\nG. Wiring — HousekeepingService workflow\n";

    $hkSvc = new App\Services\HousekeepingService();
    $tasksRepo = new App\Repositories\HousekeepingTaskRepository($db);

    // Find a clean available room
    $rooms = $db->fetchAll(
        "SELECT id FROM rooms WHERE is_active = 1 AND status = 'available' AND housekeeping_status = 'clean' ORDER BY id LIMIT 1"
    );

    if ($rooms !== []) {
        $r1 = (int) $rooms[0]['id'];

        // Pre-clean any residual task
        $db->execute(
            "UPDATE housekeeping_tasks SET status = 'done', completed_at = NOW() WHERE room_id = ? AND status IN ('pending','in_progress')",
            [$r1]
        );

        try {
            // Request → start → complete → inspect flow
            $res = $hkSvc->requestCleaning($r1, $adminId, null, 'manual');
            $tid = (int) $res['task_id'];

            $tasksRepo->assign($tid, $hkId);
            $hkSvc->startTask($tid, $hkId);

            $startAudit = $db->fetchOne(
                "SELECT action FROM audit_logs WHERE module = 'housekeeping' AND action = 'task.start' AND record_id = ? LIMIT 1",
                [$tid]
            );
            check('G1. startTask writes task.start audit', $startAudit !== null);

            $res = $hkSvc->completeCleaning($tid, $hkId, null);
            $inspId = (int) $res['inspection_id'];

            $completeAudit = $db->fetchOne(
                "SELECT action FROM audit_logs WHERE module = 'housekeeping' AND action = 'task.complete' AND record_id = ? LIMIT 1",
                [$tid]
            );
            check('G2. completeCleaning writes task.complete audit', $completeAudit !== null);

            $hkSvc->inspect($inspId, $adminId, 'Approved');
            $inspectAudit = $db->fetchOne(
                "SELECT action FROM audit_logs WHERE module = 'housekeeping' AND action = 'task.inspect' AND record_id = ? LIMIT 1",
                [$inspId]
            );
            check('G3. inspect writes task.inspect audit', $inspectAudit !== null);

            // Reset for reject test
            $db->execute("UPDATE rooms SET housekeeping_status = 'dirty' WHERE id = ?", [$r1]);
            $db->execute(
                "UPDATE housekeeping_tasks SET status = 'done', completed_at = NOW() WHERE room_id = ? AND status IN ('pending','in_progress')",
                [$r1]
            );

            $res = $hkSvc->requestCleaning($r1, $adminId, null, 'manual');
            $tid2 = (int) $res['task_id'];
            $tasksRepo->assign($tid2, $hkId);
            $hkSvc->startTask($tid2, $hkId);
            $res2 = $hkSvc->completeCleaning($tid2, $hkId, null);
            $insp2 = (int) $res2['inspection_id'];

            $hkSvc->rejectInspection($insp2, $adminId, 'QA reject reason');
            $rejectAudit = $db->fetchOne(
                "SELECT action FROM audit_logs WHERE module = 'housekeeping' AND action = 'task.reject' AND record_id = ? LIMIT 1",
                [$insp2]
            );
            check('G4. rejectInspection writes task.reject audit', $rejectAudit !== null);
        } catch (\Throwable $e) {
            check('G1. startTask writes task.start audit', false, $e->getMessage());
            check('G2. completeCleaning writes task.complete audit', false, $e->getMessage());
            check('G3. inspect writes task.inspect audit', false, $e->getMessage());
            check('G4. rejectInspection writes task.reject audit', false, $e->getMessage());
        }
    } else {
        echo "    (skipped G1-G4: no suitable room)\n";
    }

    // =============================================================
    // H. Total wiring count
    // =============================================================

    echo "\nH. Total wiring\n";

    $finalAuditCount = (int) $db->fetchValue("SELECT COUNT(*) FROM audit_logs", [], 0);
    check('H1. audit_logs grew during test (>= 10 new rows)', $finalAuditCount >= $baselineAuditCount + 10,
        "baseline={$baselineAuditCount}, final={$finalAuditCount}");

    // H2. Every module we touched has at least one audit row
    $touchedModules = ['users', 'roles', 'settings', 'auth', 'housekeeping'];
    $allPresent = true;
    foreach ($touchedModules as $m) {
        $cnt = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM audit_logs WHERE module = ?",
            [$m],
            0
        );
        if ($cnt === 0) {
            $allPresent = false;
            echo "    (missing module: {$m})\n";
        }
    }
    check('H2. every touched module has audit rows', $allPresent);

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
