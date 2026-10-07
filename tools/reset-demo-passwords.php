<?php

declare(strict_types=1);

/**
 * tools/reset-demo-passwords.php
 * =========================================================
 * Reset the password hashes for all demo users.
 *
 * Purpose: The seed data in Phase 3 used placeholder hashes.
 * This script generates real bcrypt hashes so the demo
 * accounts can actually be used to log in.
 *
 * Run from the project root:
 *   php tools/reset-demo-passwords.php
 *
 * Requires: XAMPP MariaDB running, ethio_hms database present.
 *
 * Demo credentials (all users share the same password for
 * simplicity — this is a DEMO, not production):
 *
 *   admin       / ChangeMe!2025
 *   manager     / ChangeMe!2025
 *   reception   / ChangeMe!2025
 *   accountant  / ChangeMe!2025
 *   hk_staff    / ChangeMe!2025
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
require __DIR__ . '/../src/Core/Env.php';
require __DIR__ . '/../includes/helpers.php';

use App\Repositories\UserRepository;

// ---------------------------------------------------------
// Configuration
// ---------------------------------------------------------
const DEMO_PASSWORD = 'ChangeMe!2025';

/**
 * Usernames to reset.
 * Order matters only for display.
 *
 * @var array<int,string>
 */
const DEMO_USERNAMES = [
    'admin',
    'manager',
    'reception',
    'accountant',
    'hk_staff',
];

// ---------------------------------------------------------
// Setup
// ---------------------------------------------------------
$isTTY = (function_exists('posix_isatty') && posix_isatty(STDOUT))
      || (defined('STDOUT') && !getenv('CI'));

function color(string $text, string $code, bool $enable): string
{
    return $enable ? "\033[{$code}m{$text}\033[0m" : $text;
}

$cBold   = fn (string $s): string => color($s, '1',  $isTTY);
$cGreen  = fn (string $s): string => color($s, '32', $isTTY);
$cRed    = fn (string $s): string => color($s, '31', $isTTY);
$cYellow = fn (string $s): string => color($s, '33', $isTTY);
$cCyan   = fn (string $s): string => color($s, '36', $isTTY);

// ---------------------------------------------------------
// Banner
// ---------------------------------------------------------
echo PHP_EOL;
echo $cBold($cCyan('=== Demo Password Reset ===')) . PHP_EOL;
echo PHP_EOL;
echo 'Target DB:   ' . (string) config('db.name') . PHP_EOL;
echo 'New password: ' . $cBold(DEMO_PASSWORD) . PHP_EOL;
echo 'Users:        ' . implode(', ', DEMO_USERNAMES) . PHP_EOL;
echo PHP_EOL;

// ---------------------------------------------------------
// Confirm user wants to proceed
// ---------------------------------------------------------
echo $cYellow('This will overwrite the password_hash of ' . count(DEMO_USERNAMES) . ' demo users.') . PHP_EOL;
echo 'Continue? [y/N] ';

$handle = fopen('php://stdin', 'r');
$answer = $handle !== false ? trim((string) fgets($handle)) : '';
if ($handle !== false) {
    fclose($handle);
}

if (strtolower($answer) !== 'y') {
    echo 'Aborted.' . PHP_EOL;
    exit(1);
}

// ---------------------------------------------------------
// Perform the resets
// ---------------------------------------------------------
echo PHP_EOL;
$db   = db();
$repo = new UserRepository($db);

// Pre-compute one hash for all users.
$hash = $repo->hashPassword(DEMO_PASSWORD);

if (!password_verify(DEMO_PASSWORD, $hash)) {
    echo $cRed('FATAL: generated hash does not verify. Aborting.') . PHP_EOL;
    exit(2);
}

echo 'Generated hash: ' . substr($hash, 0, 20) . '...' . substr($hash, -10) . PHP_EOL;
echo 'Hash verifies:  ' . $cGreen('OK') . PHP_EOL;
echo PHP_EOL;

$results = [];

foreach (DEMO_USERNAMES as $username) {
    // Look up the user
    $row = $db->fetchOne(
        'SELECT id, full_name, is_active, deleted_at FROM users WHERE username = ? LIMIT 1',
        [$username]
    );

    if ($row === null) {
        $results[] = [
            'username' => $username,
            'status'   => 'missing',
            'note'     => 'user not found',
        ];
        continue;
    }

    $userId = (int) $row['id'];

    // Update the hash and reset login-tracking fields
    $db->execute(
        'UPDATE users
            SET password_hash   = ?,
                failed_attempts = 0,
                locked_until    = NULL
          WHERE id = ?',
        [$hash, $userId]
    );

    // Verify
    $storedHash = (string) $db->fetchValue(
        'SELECT password_hash FROM users WHERE id = ?',
        [$userId],
        ''
    );
    $ok = password_verify(DEMO_PASSWORD, $storedHash);

    $results[] = [
        'username' => $username,
        'status'   => $ok ? 'ok' : 'verify-failed',
        'note'     => $ok ? (string) $row['full_name'] : 'stored hash did not verify',
    ];
}

// ---------------------------------------------------------
// Report
// ---------------------------------------------------------
$okCount      = 0;
$failCount    = 0;

foreach ($results as $r) {
    if ($r['status'] === 'ok') {
        $okCount++;
        echo $cGreen('  [OK]   ') . str_pad($r['username'], 12) . ' ' . $r['note'] . PHP_EOL;
    } elseif ($r['status'] === 'missing') {
        $failCount++;
        echo $cRed('  [MISS] ') . str_pad($r['username'], 12) . ' ' . $r['note'] . PHP_EOL;
    } else {
        $failCount++;
        echo $cRed('  [FAIL] ') . str_pad($r['username'], 12) . ' ' . $r['note'] . PHP_EOL;
    }
}

echo PHP_EOL;
echo $cBold('Summary:') . PHP_EOL;
echo '  ' . $cGreen($okCount . ' succeeded') . PHP_EOL;
if ($failCount > 0) {
    echo '  ' . $cRed($failCount . ' failed') . PHP_EOL;
}

// ---------------------------------------------------------
// Write to log file (best-effort; never blocks)
// ---------------------------------------------------------
try {
    $logDir = dirname(__DIR__) . '/storage/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    $line = sprintf(
        "[%s] demo-password-reset: %d ok, %d failed (users: %s)\n",
        date('Y-m-d H:i:s'),
        $okCount,
        $failCount,
        implode(',', DEMO_USERNAMES)
    );
    @file_put_contents($logDir . '/demo-reset.log', $line, FILE_APPEND | LOCK_EX);
} catch (\Throwable) {
    // ignore
}

echo PHP_EOL;

exit($failCount > 0 ? 1 : 0);
