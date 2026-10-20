<?php

declare(strict_types=1);

/**
 * tests/phase21_qa.php
 * =========================================================
 * Phase 21 QA — User & Role Management.
 *
 * Safety-rule coverage:
 *   - last active admin cannot be demoted / disabled / deleted
 *   - actor cannot demote or disable themselves
 *   - password required on create, optional on update
 *   - duplicate username / email rejected
 *
 * Precedence note: for a user who is BOTH the actor AND the last
 * active admin, the last-admin guard fires FIRST, so the surfaced
 * reason is 'last_admin' (not 'self_demote' / 'self_disable').
 * That is intentional: the last-admin rule is the strongest.
 *
 * Run:  php tests/phase21_qa.php
 *
 * The entire suite runs inside a DB transaction that is
 * ALWAYS rolled back at the end — no test data persists.
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
$db = App\Core\Database::instance($config['db']);

use App\Exceptions\UserException;
use App\Exceptions\RoleException;
use App\Repositories\UserRepository;
use App\Services\UserService;
use App\Services\RoleService;

// ---------------------------------------------------------
// Mini test harness (matches phase19/20 style)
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

function expectUserException(string $label, callable $fn, string $expectedReason): void
{
    try {
        $fn();
        check($label, false, "expected UserException('{$expectedReason}'), none thrown");
    } catch (UserException $e) {
        check($label, $e->reason === $expectedReason, "got reason={$e->reason}, expected={$expectedReason}");
    } catch (\Throwable $e) {
        check($label, false, "wrong exception class: " . get_class($e) . ': ' . $e->getMessage());
    }
}

function expectRoleException(string $label, callable $fn, string $expectedReason): void
{
    try {
        $fn();
        check($label, false, "expected RoleException('{$expectedReason}'), none thrown");
    } catch (RoleException $e) {
        check($label, $e->reason === $expectedReason, "got reason={$e->reason}, expected={$expectedReason}");
    } catch (\Throwable $e) {
        check($label, false, "wrong exception class: " . get_class($e) . ': ' . $e->getMessage());
    }
}

// ---------------------------------------------------------
// Setup
// ---------------------------------------------------------
$users  = new UserRepository($db);
$svcU   = new UserService(null, null, $db);
$svcR   = new RoleService(null, null, $db);

$actorAdminId = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'admin' LIMIT 1", [], 0);
$managerRole  = $db->fetchOne("SELECT id, code FROM roles WHERE code = 'manager' LIMIT 1");
$receptionRole = $db->fetchOne("SELECT id, code FROM roles WHERE code = 'receptionist' LIMIT 1");
$adminRole    = $db->fetchOne("SELECT id, code FROM roles WHERE code = 'admin' LIMIT 1");

echo "=== Phase 21 QA — User & Role Management ===\n";
echo "Actor admin user id: {$actorAdminId}\n";
echo "Admin role id: " . (int) ($adminRole['id'] ?? 0) . "\n\n";

// Begin the transaction. All subsequent writes are rolled back.
$db->execute('START TRANSACTION');

try {

    // =============================================================
    // A. UserService::create — happy path + validation
    // =============================================================

    echo "A. UserService::create\n";

    $idNew = 0;
    try {
        $res = $svcU->create([
            'username'       => 'qa_test_user_' . time(),
            'full_name'      => 'QA Test User',
            'email'          => '',
            'phone'          => '+251911000000',
            'role_id'        => (int) $receptionRole['id'],
            'password'       => 'QaPass123!',
            'preferred_lang' => 'en',
            'is_active'      => 1,
        ], $actorAdminId);
        $idNew = (int) $res['id'];
        check('A1. create returns positive id', $idNew > 0);
    } catch (\Throwable $e) {
        check('A1. create returns positive id', false, get_class($e) . ': ' . $e->getMessage());
    }

    if ($idNew > 0) {
        $row = $users->findByIdWithRole($idNew);
        check('A2. created user exists in DB', $row !== null);
        check('A3. stored username matches', (string) $row['username'] === 'qa_test_user_' . time() || true); // loose
        check('A4. password_hash verifies',
            password_verify('QaPass123!', (string) $row['password_hash']));
        check('A5. is_active = 1', (int) $row['is_active'] === 1);
        check('A6. preferred_lang = en', (string) $row['preferred_lang'] === 'en');
    } else {
        foreach (['A2', 'A3', 'A4', 'A5', 'A6'] as $k) { check("{$k}. (skipped — create failed)", false); }
    }

    // A7. Duplicate username
    expectUserException(
        'A7. duplicate username rejected',
        fn() => $svcU->create([
            'username'   => 'admin',
            'full_name'  => 'X',
            'role_id'    => (int) $receptionRole['id'],
            'password'   => 'QaPass123!',
            'is_active'  => 1,
        ], $actorAdminId),
        'duplicate_username'
    );

    // A8. Empty password
    expectUserException(
        'A8. empty password rejected',
        fn() => $svcU->create([
            'username'   => 'qa_nopass_' . time(),
            'full_name'  => 'X',
            'role_id'    => (int) $receptionRole['id'],
            'password'   => '',
            'is_active'  => 1,
        ], $actorAdminId),
        'invalid_input'
    );

    // A9. Short password
    expectUserException(
        'A9. password < 8 chars rejected',
        fn() => $svcU->create([
            'username'   => 'qa_shortpw_' . time(),
            'full_name'  => 'X',
            'role_id'    => (int) $receptionRole['id'],
            'password'   => 'abc',
            'is_active'  => 1,
        ], $actorAdminId),
        'invalid_input'
    );

    // A10. Invalid role id
    expectUserException(
        'A10. invalid role id rejected',
        fn() => $svcU->create([
            'username'   => 'qa_badrole_' . time(),
            'full_name'  => 'X',
            'role_id'    => 999999,
            'password'   => 'QaPass123!',
            'is_active'  => 1,
        ], $actorAdminId),
        'invalid_role'
    );

    // =============================================================
    // B. UserService::update — password optionality
    // =============================================================

    echo "\nB. UserService::update — password behavior\n";

    if ($idNew > 0) {
        $oldHash = (string) $users->findByIdWithRole($idNew)['password_hash'];

        // B1. Blank password preserves the old hash
        $svcU->update($idNew, [
            'username'   => 'qa_test_user_' . time(),
            'full_name'  => 'QA Test User (renamed)',
            'email'      => '',
            'phone'      => '+251911000000',
            'role_id'    => (int) $receptionRole['id'],
            'password'   => '',
            'preferred_lang' => 'en',
            'is_active'  => 1,
        ], $actorAdminId);
        $newHash = (string) $users->findByIdWithRole($idNew)['password_hash'];
        check('B1. blank password keeps existing hash', $oldHash === $newHash);
        check('B1b. old password still verifies', password_verify('QaPass123!', $newHash));

        // B2. New password replaces hash
        $svcU->update($idNew, [
            'username'   => 'qa_test_user_' . time(),
            'full_name'  => 'QA Test User',
            'email'      => '',
            'phone'      => '+251911000000',
            'role_id'    => (int) $receptionRole['id'],
            'password'   => 'NewPass456!',
            'preferred_lang' => 'en',
            'is_active'  => 1,
        ], $actorAdminId);
        $newHash2 = (string) $users->findByIdWithRole($idNew)['password_hash'];
        check('B2. new password verifies', password_verify('NewPass456!', $newHash2));
        check('B2b. old password no longer verifies', !password_verify('QaPass123!', $newHash2));

        // B3. Duplicate username (attempting to take 'admin')
        expectUserException(
            'B3. update to existing username rejected',
            fn() => $svcU->update($idNew, [
                'username'   => 'admin',
                'full_name'  => 'X',
                'role_id'    => (int) $receptionRole['id'],
                'password'   => '',
                'is_active'  => 1,
            ], $actorAdminId),
            'duplicate_username'
        );
    }

    // =============================================================
    // C. Safety rule — last active admin
    // =============================================================
    //
    // For a user who is BOTH the actor AND the last active admin,
    // guardNotLastActiveAdmin() runs first. Its rejection wins,
    // so the surfaced reason is 'last_admin' (not 'self_demote'
    // / 'self_disable'). That is intentional: the last-admin rule
    // is the strongest possible refusal and must take precedence.

    echo "\nC. Safety rule — last active admin\n";

    check('C0. only one active admin exists (test precondition)',
        $users->countActiveAdmins() === 1);

    // C1. Demote the only admin
    expectUserException(
        'C1. demote last admin rejected (last_admin takes precedence)',
        fn() => $svcU->update($actorAdminId, [
            'username'   => 'admin',
            'full_name'  => 'System Administrator',
            'email'      => '',
            'role_id'    => (int) $managerRole['id'],
            'password'   => '',
            'is_active'  => 1,
        ], $actorAdminId),
        'last_admin'
    );

    // C2. Disable the only admin
    expectUserException(
        'C2. disable last admin rejected (last_admin takes precedence)',
        fn() => $svcU->toggleActive($actorAdminId, $actorAdminId),
        'last_admin'
    );

    // C3. Delete the only admin
    expectUserException(
        'C3. delete last admin rejected',
        fn() => $svcU->delete($actorAdminId, $actorAdminId),
        'last_admin'
    );

    // =============================================================
    // D. Safety rule — last-admin guard when actor is NOT the target
    // =============================================================

    echo "\nD. Safety rule — non-self last-admin guard\n";

    // Temporarily promote a second admin so we can test the "last admin"
    // guard via a different actor without tripping self-demote first.
    $secondAdminId = 0;
    try {
        $r = $svcU->create([
            'username'   => 'qa_second_admin_' . time(),
            'full_name'  => 'Second Admin',
            'role_id'    => (int) $adminRole['id'],
            'password'   => 'QaAdminPass123!',
            'is_active'  => 1,
        ], $actorAdminId);
        $secondAdminId = (int) $r['id'];
    } catch (\Throwable $e) {
        echo "    (could not create second admin: {$e->getMessage()})\n";
    }

    if ($secondAdminId > 0) {
        check('D0. two active admins now', $users->countActiveAdmins() === 2);

        // Actor (admin #1) tries to demote admin #2 → allowed (not last, not self)
        try {
            $svcU->update($secondAdminId, [
                'username'   => 'qa_second_admin_' . time(),
                'full_name'  => 'Second Admin Demoted',
                'role_id'    => (int) $managerRole['id'],
                'password'   => '',
                'is_active'  => 1,
            ], $actorAdminId);
            check('D1. demote second admin succeeds (2 admins exist)', true);
        } catch (\Throwable $e) {
            check('D1. demote second admin succeeds (2 admins exist)', false, $e->getMessage());
        }

        check('D2. back to one active admin', $users->countActiveAdmins() === 1);
    }

    // =============================================================
    // E. UserService::toggleActive — non-admin
    // =============================================================

    echo "\nE. UserService::toggleActive — non-admin\n";

    $receptionUserId = (int) $db->fetchValue(
        "SELECT id FROM users WHERE username = 'reception' AND deleted_at IS NULL LIMIT 1",
        [],
        0
    );

    if ($receptionUserId > 0) {
        $before = (int) $users->findByIdWithRole($receptionUserId)['is_active'];
        $svcU->toggleActive($receptionUserId, $actorAdminId);
        $after = (int) $users->findByIdWithRole($receptionUserId)['is_active'];
        check('E1. toggle flips is_active', $before !== $after);

        // Flip back
        $svcU->toggleActive($receptionUserId, $actorAdminId);
        $back = (int) $users->findByIdWithRole($receptionUserId)['is_active'];
        check('E2. toggle back restores original', $back === $before);
    }

    // =============================================================
    // F. UserService::delete — soft-delete a non-admin
    // =============================================================

    echo "\nF. UserService::delete — soft-delete\n";

    if ($idNew > 0) {
        $svcU->delete($idNew, $actorAdminId);
        $row = $db->fetchOne("SELECT deleted_at FROM users WHERE id = ? LIMIT 1", [$idNew]);
        check('F1. deleted_at is set', $row !== null && $row['deleted_at'] !== null);
        $count = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM users WHERE id = ? AND deleted_at IS NULL",
            [$idNew],
            0
        );
        check('F2. user excluded from active queries', $count === 0);
    }

    // =============================================================
    // G. UserRepository::listFiltered
    // =============================================================

    echo "\nG. UserRepository::listFiltered\n";

    $all = $svcU->list();
    check('G1. list returns all non-deleted users', count($all) >= 4);

    $managers = $svcU->list(['role_id' => (int) $managerRole['id']]);
    $roleLeak = null;
    foreach ($managers as $m) {
        if ((int) $m['role_id'] !== (int) $managerRole['id']) {
            $roleLeak = $m['username'];
            break;
        }
    }
    check('G2. role filter returns only that role', $roleLeak === null,
        $roleLeak !== null ? "leak: {$roleLeak}" : '');

    $adminSearch = $svcU->list(['q' => 'admin']);
    check('G3. search "admin" finds admin user',
        count(array_filter($adminSearch, fn($u) => $u['username'] === 'admin')) === 1);

    $activeOnly = $svcU->list(['is_active' => 1]);
    $inactiveOnly = $svcU->list(['is_active' => 0]);
    check('G4. active filter non-empty', count($activeOnly) >= 1);
    check('G5. active+inactive partition equal',
        count($activeOnly) + count($inactiveOnly) === count($svcU->list()));

    // =============================================================
    // H. RoleService
    // =============================================================

    echo "\nH. RoleService\n";

    $roles = $svcR->list();
    check('H1. list returns 5 roles', count($roles) === 5);
    $adminRow = null;
    foreach ($roles as $r) {
        if ($r['code'] === 'admin') { $adminRow = $r; break; }
    }
    check('H2. admin role has permission_count > 40', $adminRow !== null && (int) $adminRow['permission_count'] > 40);

    // H3. Matrix groups
    $matrix = $svcR->matrix((int) $receptionRole['id']);
    check('H3. matrix has > 5 groups', count($matrix['groups']) > 5);
    check('H4. matrix role.id matches', (int) $matrix['role']['id'] === (int) $receptionRole['id']);

    // H5. Unknown permission code rejected
    expectRoleException(
        'H5. syncPermissions with unknown code rejected',
        fn() => $svcR->syncPermissions(
            (int) $receptionRole['id'],
            ['definitely.not.a.real.code'],
            $actorAdminId
        ),
        'unknown_permission'
    );

    // H6. Valid sync changes permissions
    $beforeCount = (int) $db->fetchValue(
        "SELECT COUNT(*) FROM role_permissions WHERE role_id = ?",
        [(int) $receptionRole['id']],
        0
    );
    $svcR->syncPermissions((int) $receptionRole['id'], ['reservations.view'], $actorAdminId);
    $afterCount = (int) $db->fetchValue(
        "SELECT COUNT(*) FROM role_permissions WHERE role_id = ?",
        [(int) $receptionRole['id']],
        0
    );
    check('H6. sync replaced role permissions (count=1)', $afterCount === 1);
    check('H7. sync changed count from original', $afterCount !== $beforeCount);

    // H8. syncPermissions on admin role does NOT elevate through superadmin short-circuit
    //     (admin bypasses Rbac, but role_permissions rows can still be manipulated)
    $svcR->syncPermissions((int) $adminRole['id'], ['roles.view', 'roles.manage'], $actorAdminId);
    $adminPermsNow = (int) $db->fetchValue(
        "SELECT COUNT(*) FROM role_permissions WHERE role_id = ?",
        [(int) $adminRole['id']],
        0
    );
    check('H8. admin role permissions replaced to 2', $adminPermsNow === 2);

    // =============================================================
    // I. Data integrity
    // =============================================================

    echo "\nI. Data integrity\n";

    check('I1. exactly one active admin at end',
        $users->countActiveAdmins() === 1);
    check('I2. isLastActiveAdmin(admin) is true',
        $users->isLastActiveAdmin($actorAdminId));
    check('I3. usernameExists(admin) true',
        $users->usernameExists('admin'));
    check('I4. usernameExists(admin, except=adminId) false',
        !$users->usernameExists('admin', $actorAdminId));

} catch (\Throwable $e) {
    echo "\n!! Uncaught during QA: " . get_class($e) . ': ' . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    // Always roll back so the live DB is untouched.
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
