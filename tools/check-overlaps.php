<?php

declare(strict_types=1);

/**
 * tools/check-overlaps.php
 * =========================================================
 * Scans the `reservations` table for any two blocking
 * reservations on the same room whose date ranges overlap.
 *
 * This is a safety net. It should always find zero overlaps.
 * If it finds any, the app's booking engine has a bug OR
 * the data was corrupted by an external process.
 *
 * Usage:
 *   php tools/check-overlaps.php
 *
 * Exit codes:
 *   0 = clean (no overlaps)
 *   1 = overlaps found
 *   2 = script error (DB, load, etc.)
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';

use App\Core\Translator;

Translator::boot($config);

// ANSI colors, enabled only on interactive TTYs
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

echo PHP_EOL;
echo $bold($cyan('=== Reservation Overlap Scanner ===')) . PHP_EOL;
echo PHP_EOL;

// -----------------------------------------------------------------
// Self-join query — find any two blocking reservations on the same
// room whose date ranges overlap.
//
// Overlap predicate (half-open intervals):
//   a.check_in < b.check_out  AND  b.check_in < a.check_out
//
// We restrict to blocking statuses because cancelled/checked_out/
// no_show reservations do not hold the room.
// -----------------------------------------------------------------
$blocking = ['pending', 'confirmed', 'checked_in'];
$placeholders = implode(',', array_fill(0, count($blocking), '?'));

$sql = "
    SELECT
        a.id            AS a_id,
        a.reservation_no AS a_no,
        a.check_in_date  AS a_in,
        a.check_out_date AS a_out,
        a.status         AS a_status,
        ga.given_name    AS a_given,
        ga.father_name   AS a_father,
        ga.family_name   AS a_family,

        b.id            AS b_id,
        b.reservation_no AS b_no,
        b.check_in_date  AS b_in,
        b.check_out_date AS b_out,
        b.status         AS b_status,
        gb.given_name    AS b_given,
        gb.father_name   AS b_father,
        gb.family_name   AS b_family,

        r.room_number    AS room_number,
        rt.name          AS room_type_name
      FROM reservations a
      JOIN reservations b
        ON b.room_id = a.room_id
       AND b.id      > a.id
       AND b.status  IN ($placeholders)
       AND b.check_in_date  < a.check_out_date
       AND b.check_out_date > a.check_in_date
      JOIN guests ga ON ga.id = a.guest_id
      JOIN guests gb ON gb.id = b.guest_id
      JOIN rooms  r  ON r.id  = a.room_id
      JOIN room_types rt ON rt.id = r.room_type_id
     WHERE a.status IN ($placeholders)
     ORDER BY r.room_number ASC, a.check_in_date ASC
";

$params = array_merge($blocking, $blocking);

try {
    $rows = db()->fetchAll($sql, $params);
} catch (\Throwable $e) {
    echo $red('ERROR:') . ' Could not run overlap scan: ' . $e->getMessage() . PHP_EOL;
    exit(2);
}

// -----------------------------------------------------------------
// Report
// -----------------------------------------------------------------
$totalReservations = (int) db()->fetchValue(
    'SELECT COUNT(*) FROM reservations',
    [],
    0
);

$blockingCount = (int) db()->fetchValue(
    'SELECT COUNT(*) FROM reservations WHERE status IN (?,?,?)',
    $blocking,
    0
);

echo 'Total reservations:      ' . $totalReservations . PHP_EOL;
echo 'Blocking reservations:   ' . $blockingCount
     . ' ' . $dim('(pending, confirmed, checked_in)') . PHP_EOL;
echo PHP_EOL;

if ($rows === []) {
    echo $green('✓ No overlaps found.') . PHP_EOL;
    echo $dim('The booking engine is behaving correctly.') . PHP_EOL;
    echo PHP_EOL;
    exit(0);
}

// Overlaps found — report each one
echo $red($bold('✗ Overlaps detected: ' . count($rows))) . PHP_EOL;
echo PHP_EOL;

foreach ($rows as $i => $r) {
    $n = $i + 1;

    $aName = trim(implode(' ', array_filter([
        $r['a_given']  ?? '',
        $r['a_father'] ?? '',
        $r['a_family'] ?? '',
    ])));

    $bName = trim(implode(' ', array_filter([
        $r['b_given']  ?? '',
        $r['b_father'] ?? '',
        $r['b_family'] ?? '',
    ])));

    echo $bold("#{$n} Room " . $r['room_number']
        . ' (' . $r['room_type_name'] . ')') . PHP_EOL;

    echo '  A: ' . $yellow((string) $r['a_no']) . '  '
        . $dim($r['a_in'] . ' → ' . $r['a_out'])
        . '  ' . $aName
        . '  [' . $r['a_status'] . ']' . PHP_EOL;

    echo '  B: ' . $yellow((string) $r['b_no']) . '  '
        . $dim($r['b_in'] . ' → ' . $r['b_out'])
        . '  ' . $bName
        . '  [' . $r['b_status'] . ']' . PHP_EOL;

    // Compute the actual overlap window
    $aIn  = strtotime((string) $r['a_in']);
    $aOut = strtotime((string) $r['a_out']);
    $bIn  = strtotime((string) $r['b_in']);
    $bOut = strtotime((string) $r['b_out']);

    if ($aIn !== false && $aOut !== false && $bIn !== false && $bOut !== false) {
        $ovIn  = max($aIn, $bIn);
        $ovOut = min($aOut, $bOut);
        if ($ovIn < $ovOut) {
            echo '  Overlap: '
                . $dim(date('Y-m-d', $ovIn) . ' → ' . date('Y-m-d', $ovOut))
                . PHP_EOL;
        }
    }

    echo PHP_EOL;
}

echo $red($bold('Investigate the reservations above.')) . PHP_EOL;
echo $dim('Do NOT auto-delete. A human must decide which booking is correct.') . PHP_EOL;
echo PHP_EOL;

exit(1);
