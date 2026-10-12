<?php

declare(strict_types=1);

/**
 * tools/_booking-worker.php
 * =========================================================
 * Internal subprocess used by test-concurrency.php.
 *
 * NOT meant to be run directly. Spawned by the parent
 * test with command-line args.
 *
 * Usage (called by parent):
 *   php tools/_booking-worker.php <room_id> <check_in> <check_out> <delay_ms>
 *
 * Prints a single JSON line on stdout describing the outcome:
 *   {"ok":true,"reservation_id":42,"reservation_no":"RES-...","elapsed_ms":123}
 *   {"ok":false,"reason":"double_booking","elapsed_ms":89}
 * =========================================================
 */

if ($argc < 5) {
    fwrite(STDERR, "Usage: php _booking-worker.php <roomId> <in> <out> <delayMs>\n");
    exit(2);
}

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';

use App\Core\Translator;
use App\Services\ReservationService;

Translator::boot($config);

$roomId   = (int) $argv[1];
$checkIn  = (string) $argv[2];
$checkOut = (string) $argv[3];
$delayMs  = (int) ($argv[4] ?? 0);

if ($delayMs > 0) {
    usleep($delayMs * 1000);
}

// Pick any guest (we just need a valid FK)
$guestId = (int) db()->fetchValue(
    "SELECT id FROM guests WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1",
    [],
    0
);

if ($guestId <= 0) {
    echo json_encode(['ok' => false, 'reason' => 'no_guest']) . PHP_EOL;
    exit(0);
}

$start = microtime(true);

try {
    $svc = new ReservationService();
    $result = $svc->createReservation([
        'guest_id'       => $guestId,
        'room_id'        => $roomId,
        'check_in_date'  => $checkIn,
        'check_out_date' => $checkOut,
        'adults'         => 1,
        'children'       => 0,
        'booking_source' => 'walk_in',
        'notes'          => 'concurrency test worker',
    ], 1);

    $elapsed = (int) round((microtime(true) - $start) * 1000);

    if ($result['ok']) {
        echo json_encode([
            'ok'             => true,
            'reservation_id' => (int) ($result['reservation']['id'] ?? 0),
            'reservation_no' => (string) ($result['reservation']['reservation_no'] ?? ''),
            'elapsed_ms'     => $elapsed,
        ]) . PHP_EOL;
    } else {
        // Distinguish double-booking from other failures
        $reason = 'other';
        if (isset($result['errors']['room_id'])) {
            $reason = 'double_booking';
        }
        echo json_encode([
            'ok'         => false,
            'reason'     => $reason,
            'errors'     => $result['errors'],
            'elapsed_ms' => $elapsed,
        ]) . PHP_EOL;
    }
} catch (\Throwable $e) {
    echo json_encode([
        'ok'         => false,
        'reason'     => 'exception',
        'message'    => $e->getMessage(),
        'elapsed_ms' => (int) round((microtime(true) - $start) * 1000),
    ]) . PHP_EOL;
}
