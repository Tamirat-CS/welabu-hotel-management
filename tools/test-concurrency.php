<?php

declare(strict_types=1);

/**
 * tools/test-concurrency.php
 * =========================================================
 * Fires two simultaneous booking attempts for the same room
 * and overlapping dates. Asserts that exactly ONE succeeds
 * and the other is rejected as a double-booking.
 *
 * Verifies the row-lock strategy is working under real
 * OS-level process concurrency.
 *
 * Usage:
 *   php tools/test-concurrency.php
 *
 * Exit codes:
 *   0 = test passed (exactly 1 success, 1 rejection)
 *   1 = test failed (both succeeded = double-booking bug)
 *   2 = test could not run (environment error)
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';

use App\Core\Translator;

Translator::boot($config);

// ---------- ANSI helpers ----------
$isTTY = (function_exists('posix_isatty') && defined('STDOUT') && posix_isatty(STDOUT))
    || (defined('STDOUT') && !getenv('CI'));

$c = static function (string $text, string $code) use ($isTTY): string {
    return $isTTY ? "\033[{$code}m{$text}\033[0m" : $text;
};
$red    = static fn (string $s): string => $c($s, '31');
$green  = static fn (string $s): string => $c($s, '32');
$yellow = static fn (string $s): string => $c($s, '33');
$bold   = static fn (string $s): string => $c($s, '1');
$dim    = static fn (string $s): string => $c($s, '2');
$cyan   = static fn (string $s): string => $c($s, '36');

// ---------- Banner ----------
echo PHP_EOL;
echo $bold($cyan('=== Concurrency Double-Booking Test ===')) . PHP_EOL;
echo PHP_EOL;

// ---------- Find an unused room + date range ----------
// We want a room with NO blocking reservations in the target window.
// Use a window 400+ days out so it's very likely free.
$checkIn  = date('Y-m-d', strtotime('+400 days'));
$checkOut = date('Y-m-d', strtotime('+403 days'));

$roomId = (int) db()->fetchValue(
    "SELECT r.id
       FROM rooms r
      WHERE r.is_active = 1
        AND r.status NOT IN ('maintenance', 'out_of_service')
        AND NOT EXISTS (
              SELECT 1 FROM reservations res
               WHERE res.room_id = r.id
                 AND res.status IN ('pending', 'confirmed', 'checked_in')
                 AND res.check_in_date  < ?
                 AND res.check_out_date > ?
        )
      ORDER BY r.id ASC
      LIMIT 1",
    [$checkOut, $checkIn],
    0
);

if ($roomId <= 0) {
    echo $red('No available room found for the test window.') . PHP_EOL;
    echo $dim('Try again with a wider window, or reset the demo DB.') . PHP_EOL;
    exit(2);
}

$roomNumber = (string) db()->fetchValue(
    'SELECT room_number FROM rooms WHERE id = ?',
    [$roomId],
    '?'
);

echo 'Target room:  ' . $bold($roomNumber) . " (id={$roomId})" . PHP_EOL;
echo 'Target dates: ' . $bold("{$checkIn} → {$checkOut}") . PHP_EOL;
echo PHP_EOL;
echo $dim('Spawning 2 workers with a 500ms sync delay...') . PHP_EOL;
echo PHP_EOL;

// ---------- Spawn two workers in parallel ----------
$phpBin   = PHP_BINARY;                       // path to the php.exe we're running
$worker   = __DIR__ . '/_booking-worker.php';
$delayMs  = 500;                              // both sleep 500ms so they hit the lock together

$cmd1 = escapeshellarg($phpBin)
      . ' ' . escapeshellarg($worker)
      . ' ' . escapeshellarg((string) $roomId)
      . ' ' . escapeshellarg($checkIn)
      . ' ' . escapeshellarg($checkOut)
      . ' ' . escapeshellarg((string) $delayMs);

// Second worker with a slightly different delay so process startup time
// doesn't skew the race — 550ms means it wakes 50ms after the first,
// but inside the lock window either way.
$cmd2 = escapeshellarg($phpBin)
      . ' ' . escapeshellarg($worker)
      . ' ' . escapeshellarg((string) $roomId)
      . ' ' . escapeshellarg($checkIn)
      . ' ' . escapeshellarg($checkOut)
      . ' ' . escapeshellarg((string) ($delayMs + 50));

$descriptors = [
    1 => ['pipe', 'w'],  // stdout
    2 => ['pipe', 'w'],  // stderr
];

$p1 = proc_open($cmd1, $descriptors, $pipes1);
$p2 = proc_open($cmd2, $descriptors, $pipes2);

if (!is_resource($p1) || !is_resource($p2)) {
    echo $red('Failed to spawn workers.') . PHP_EOL;
    exit(2);
}

$out1 = stream_get_contents($pipes1[1]);
$err1 = stream_get_contents($pipes1[2]);
$out2 = stream_get_contents($pipes2[1]);
$err2 = stream_get_contents($pipes2[2]);

fclose($pipes1[1]); fclose($pipes1[2]);
fclose($pipes2[1]); fclose($pipes2[2]);

$code1 = proc_close($p1);
$code2 = proc_close($p2);

// ---------- Parse worker outputs ----------
$parse = static function (string $raw): array {
    $line = trim((string) (explode("\n", trim($raw))[0] ?? ''));
    if ($line === '') {
        return [];
    }
    $decoded = json_decode($line, true);
    return is_array($decoded) ? $decoded : [];
};

$r1 = $parse($out1);
$r2 = $parse($out2);

if ($r1 === [] && $err1 !== '') {
    echo $red('Worker 1 stderr:') . PHP_EOL . $err1 . PHP_EOL;
}
if ($r2 === [] && $err2 !== '') {
    echo $red('Worker 2 stderr:') . PHP_EOL . $err2 . PHP_EOL;
}

// ---------- Report ----------
echo $bold('Worker 1:') . PHP_EOL;
echo '  ' . json_encode($r1) . PHP_EOL;
echo PHP_EOL;

echo $bold('Worker 2:') . PHP_EOL;
echo '  ' . json_encode($r2) . PHP_EOL;
echo PHP_EOL;

$successes = 0;
$doubleBookings = 0;
$otherFailures = 0;

foreach ([$r1, $r2] as $r) {
    if (!empty($r['ok'])) {
        $successes++;
    } elseif (($r['reason'] ?? '') === 'double_booking') {
        $doubleBookings++;
    } else {
        $otherFailures++;
    }
}

echo $bold('Summary:') . PHP_EOL;
echo '  Successes:        ' . $successes . PHP_EOL;
echo '  Double-booking:   ' . $doubleBookings . PHP_EOL;
echo '  Other failures:   ' . $otherFailures . PHP_EOL;
echo PHP_EOL;

// ---------- Cleanup any reservations created ----------
$cleanupIds = [];
foreach ([$r1, $r2] as $r) {
    if (!empty($r['ok']) && !empty($r['reservation_id'])) {
        $cleanupIds[] = (int) $r['reservation_id'];
    }
}
if ($cleanupIds !== []) {
    $placeholders = implode(',', array_fill(0, count($cleanupIds), '?'));
    db()->execute(
        "DELETE FROM reservations WHERE id IN ($placeholders)",
        $cleanupIds
    );
    echo $dim('Cleaned up ' . count($cleanupIds) . ' test reservation(s).') . PHP_EOL;
    echo PHP_EOL;
}

// ---------- Verdict ----------
if ($successes === 1 && $doubleBookings === 1) {
    echo $green($bold('✓ PASS — exactly one booking succeeded; the other was correctly rejected.')) . PHP_EOL;
    echo $dim('The row-lock strategy is working.') . PHP_EOL;
    echo PHP_EOL;
    exit(0);
}

if ($successes === 2) {
    echo $red($bold('✗ FAIL — both bookings succeeded!')) . PHP_EOL;
    echo $red('Double-booking bug is present. The row lock did not serialize the writes.') . PHP_EOL;
    echo PHP_EOL;
    exit(1);
}

echo $yellow($bold('⚠ INCONCLUSIVE')) . PHP_EOL;
echo $yellow("Expected 1 success + 1 double-booking rejection, got:") . PHP_EOL;
echo "  Successes: {$successes}, double-booking: {$doubleBookings}, other: {$otherFailures}" . PHP_EOL;
echo PHP_EOL;
exit(2);
