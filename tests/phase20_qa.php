<?php
declare(strict_types=1);

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';

use App\Core\Translator;
use App\Exceptions\ReportException;
use App\Services\ReportService;

Translator::boot($config);

$pass = 0; $fail = 0; $lines = [];
function check(string $name, bool $ok, string $extra = ''): void {
    global $pass, $fail, $lines;
    if ($ok) { $pass++; $lines[] = "  [PASS] $name"; }
    else     { $fail++; $lines[] = "  [FAIL] $name" . ($extra !== '' ? " — $extra" : ""); }
}

$lines[] = "=== Phase 20 QA Suite ===";
$lines[] = "";

$lines[] = "Class existence:";
check("ReportException", class_exists("App\\Exceptions\\ReportException"));
check("ReportRepository", class_exists("App\\Repositories\\ReportRepository"));
check("ReportService", class_exists("App\\Services\\ReportService"));
check("ReportService::generate",
    method_exists("App\\Services\\ReportService", "generate"));
check("ReportService::resolveRange",
    method_exists("App\\Services\\ReportService", "resolveRange"));

$lines[] = "";
$lines[] = "Translations:";
$en = require __DIR__ . "/../translations/en.php";
$am = require __DIR__ . "/../translations/am.php";
$om = require __DIR__ . "/../translations/om.php";

check("en==am key count", count($en) === count($am));
check("en==om key count", count($en) === count($om));

$newKeys = [
    'reports.preset_today', 'reports.preset_week', 'reports.preset_month', 'reports.preset_ytd',
    'reports.gross_revenue', 'reports.refunds', 'reports.net_revenue', 'reports.outstanding_total',
    'reports.total_reservations', 'reports.avg_occupancy', 'reports.new_guests', 'reports.transfers_count',
    'reports.tab_revenue', 'reports.tab_occupancy', 'reports.tab_payments',
    'reports.tab_room_types', 'reports.tab_services', 'reports.tab_transfers',
    'reports.col_day', 'reports.col_gross', 'reports.col_refunds', 'reports.col_net',
    'reports.col_occupied', 'reports.col_total_rooms', 'reports.col_rate',
    'reports.col_method', 'reports.col_count', 'reports.col_total',
    'reports.col_reservations', 'reports.col_from', 'reports.col_to',
    'reports.col_delta', 'reports.col_reason',
    'reports.invalid_date', 'reports.invalid_range', 'reports.range_too_large',
];
foreach ($newKeys as $k) {
    check("en has $k", array_key_exists($k, $en));
    check("am has $k", array_key_exists($k, $am));
    check("om has $k", array_key_exists($k, $om));
}

$lines[] = "";
$lines[] = "Date-range validation:";
$svc = new ReportService();

// Default range (no inputs)
$r = $svc->resolveRange(null, null);
check("default from = first of month",
    $r['from'] === date('Y-m-01'));
check("default to = today",
    $r['to'] === date('Y-m-d'));

// Only from
$r2 = $svc->resolveRange('2026-10-01', null);
check("only from → to = today", $r2['to'] === date('Y-m-d'));

// Only to
$r3 = $svc->resolveRange(null, '2026-10-15');
check("only to → from = 1st of month", $r3['from'] === '2026-10-01');

// from > to
try {
    $svc->resolveRange('2026-10-15', '2026-10-01');
    check("reject from > to", false, "exception not thrown");
} catch (ReportException $e) {
    check("reject from > to", $e->reason === 'invalid_range');
}

// Range too large
try {
    $svc->resolveRange('2020-01-01', '2026-01-01');
    check("reject > 366 days", false, "exception not thrown");
} catch (ReportException $e) {
    check("reject > 366 days", $e->reason === 'range_too_large');
}

// Invalid date
try {
    $svc->resolveRange('not-a-date', '2026-10-01');
    check("reject bad date", false, "exception not thrown");
} catch (ReportException $e) {
    check("reject bad date", $e->reason === 'invalid_date');
}

$lines[] = "";
$lines[] = "Payload shape (no financial):";
$from = date('Y-m-01');
$to   = date('Y-m-d');
$payload = $svc->generate($from, $to, false);

check("payload has from",    ($payload['from'] ?? '') === $from);
check("payload has to",      ($payload['to']   ?? '') === $to);
check("payload has operational", is_array($payload['operational'] ?? null));
check("payload financial is null when denied",
    ($payload['financial'] ?? null) === null);

$op = $payload['operational'];
check("operational has reservations", is_array($op['reservations'] ?? null));
check("operational has guests", is_array($op['guests'] ?? null));
check("operational has occupancy", is_array($op['occupancy'] ?? null));
check("operational has transfers", is_array($op['transfers'] ?? null));

$lines[] = "";
$lines[] = "Payload shape (with financial):";
$payload2 = $svc->generate($from, $to, true);
check("financial included", is_array($payload2['financial'] ?? null));

$fin = $payload2['financial'];
check("financial has summary",      is_array($fin['summary'] ?? null));
check("summary has gross_revenue",  isset($fin['summary']['gross_revenue']));
check("summary has net_revenue",    isset($fin['summary']['net_revenue']));
check("summary has refunds",        isset($fin['summary']['refunds']));
check("financial has daily",        is_array($fin['daily'] ?? null));
check("financial has by_method",    is_array($fin['by_method'] ?? null));
check("financial has by_room_type", is_array($fin['by_room_type'] ?? null));
check("financial has by_service",   is_array($fin['by_service'] ?? null));
check("financial has outstanding",  isset($fin['outstanding']));

$lines[] = "";
$lines[] = "=== Summary ===";
$lines[] = "$pass passed, $fail failed";

echo implode(PHP_EOL, $lines) . PHP_EOL;
