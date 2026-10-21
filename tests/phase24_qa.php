<?php

declare(strict_types=1);

/**
 * tests/phase24_qa.php
 * =========================================================
 * Phase 24 QA — Password change flow.
 *
 * Covers:
 *   - AuthService has a changePassword() method
 *   - Correct current + valid new → ok, new hash verifies, old does not
 *   - Wrong current → wrong_password
 *   - New < 8 chars → too_short
 *   - New === current → same_password
 *   - Empty current or new → empty
 *   - Non-existent user → not_found
 *   - Failed attempt leaves hash unchanged
 *
 * Runs inside a transaction that is ALWAYS rolled back.
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
$db = App\Core\Database::instance($config['db']);

use App\Repositories\UserRepository;
use App\Services\AuthService;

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
$svc      = new AuthService();
$users    = new UserRepository($db);
$adminId  = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'admin' LIMIT 1", [], 0);
$adminRow = $users->findByIdWithRole($adminId);

echo "=== Phase 24 QA — Password change ===\n";
echo "admin id: {$adminId}\n\n";

if ($adminId === 0 || $adminRow === null) {
    echo "!! admin user not found — cannot run QA\n";
    exit(1);
}

$originalHash = (string) $adminRow['password_hash'];

// Set a known current password inside the transaction (rolled back at end).
$db->execute('START TRANSACTION');
$db->execute(
    "UPDATE users SET password_hash = ? WHERE id = ?",
    [$users->hashPassword('QaAdmin!23'), $adminId]
);

try {

    // =============================================================
    // A. Happy path
    // =============================================================

    echo "A. Happy path\n";

    check('A1. changePassword method exists', method_exists($svc, 'changePassword'));

    $res = $svc->changePassword($adminId, 'QaAdmin!23', 'NewQaPass!456');
    check('A2. valid change succeeds', $res['ok'] === true && $res['reason'] === 'ok');

    $afterRow = $users->findByIdWithRole($adminId);
    $newHash  = (string) $afterRow['password_hash'];
    check('A3. hash changed', $newHash !== $originalHash);
    check('A4. new password verifies', password_verify('NewQaPass!456', $newHash));
    check('A5. old password no longer verifies', !password_verify('QaAdmin!23', $newHash));

    // =============================================================
    // B. Wrong current password
    // =============================================================

    echo "\nB. Wrong current password\n";

    $res = $svc->changePassword($adminId, 'WrongPass!', 'AnotherNew!9');
    check('B1. wrong current → ok=false', $res['ok'] === false);
    check('B2. wrong current → reason=wrong_password', $res['reason'] === 'wrong_password');

    $stillRow = $users->findByIdWithRole($adminId);
    check('B3. hash unchanged after wrong-current attempt',
        (string) $stillRow['password_hash'] === $newHash);
    check('B4. current password still works',
        password_verify('NewQaPass!456', (string) $stillRow['password_hash']));

    // =============================================================
    // C. New password too short
    // =============================================================

    echo "\nC. New password too short\n";

    $res = $svc->changePassword($adminId, 'NewQaPass!456', 'abc');
    check('C1. too short → ok=false', $res['ok'] === false);
    check('C2. too short → reason=too_short', $res['reason'] === 'too_short');

    // =============================================================
    // D. New password === current
    // =============================================================

    echo "\nD. New password same as current\n";

    $res = $svc->changePassword($adminId, 'NewQaPass!456', 'NewQaPass!456');
    check('D1. same → ok=false', $res['ok'] === false);
    check('D2. same → reason=same_password', $res['reason'] === 'same_password');

    // =============================================================
    // E. Empty inputs
    // =============================================================

    echo "\nE. Empty inputs\n";

    $res = $svc->changePassword($adminId, '', 'SomethingElse!9');
    check('E1. empty current → ok=false', $res['ok'] === false);
    check('E2. empty current → reason=empty', $res['reason'] === 'empty');

    $res = $svc->changePassword($adminId, 'NewQaPass!456', '');
    check('E3. empty new → ok=false', $res['ok'] === false);
    check('E4. empty new → reason=empty', $res['reason'] === 'empty');

    // =============================================================
    // F. Non-existent user
    // =============================================================

    echo "\nF. Non-existent user\n";

    $res = $svc->changePassword(999999, 'Whatever!9', 'NewValidPass!1');
    check('F1. missing user → ok=false', $res['ok'] === false);
    check('F2. missing user → reason=not_found', $res['reason'] === 'not_found');

    // =============================================================
    // G. Final state
    // =============================================================

    echo "\nG. Final state\n";

    $finalRow = $users->findByIdWithRole($adminId);
    check('G1. final hash still the one from A2', (string) $finalRow['password_hash'] === $newHash);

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
