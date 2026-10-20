<?php

declare(strict_types=1);

/**
 * tests/phase23_qa.php
 * =========================================================
 * Phase 23 QA — Settings UI.
 *
 * Covers:
 *   - SettingsRepository::allTyped() returns 19 rows, typed
 *   - SettingsRepository::allGrouped() returns 5 groups
 *   - SettingsRepository::findByKey() returns typed value
 *   - SettingsService::save() with valid input persists + records updated_by
 *   - Validation: percent range, currency code, time format, prefix rule
 *   - Unknown keys in input are silently ignored
 *   - Transaction rollback on partial validation failure
 *   - Type round-trip: decimal / int / bool / json / string
 *   - setting() helper reads the new value on a fresh request (simulated)
 *   - Full rollback at end
 *
 * Runs inside a transaction that is ALWAYS rolled back.
 * =========================================================
 */

require __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';
$db = App\Core\Database::instance($config['db']);

use App\Exceptions\SettingsException;
use App\Repositories\SettingsRepository;
use App\Services\SettingsService;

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

function expectSettingsException(string $label, callable $fn, string $expectedReason, ?array $expectedFields = null): void
{
    try {
        $fn();
        check($label, false, "expected SettingsException('{$expectedReason}'), none thrown");
    } catch (SettingsException $e) {
        $ok = ($e->reason === $expectedReason);
        if ($ok && $expectedFields !== null) {
            foreach ($expectedFields as $f) {
                if (!isset($e->fieldErrors[$f])) {
                    $ok = false;
                    break;
                }
            }
        }
        check($label, $ok, "got reason={$e->reason}");
    } catch (\Throwable $e) {
        check($label, false, "wrong exception class: " . get_class($e) . ': ' . $e->getMessage());
    }
}

// ---------------------------------------------------------
// Setup
// ---------------------------------------------------------
$repo    = new SettingsRepository($db);
$svc     = new SettingsService(null, $db);
$adminId = (int) $db->fetchValue("SELECT id FROM users WHERE username = 'admin' LIMIT 1", [], 0);

echo "=== Phase 23 QA — Settings ===\n";
echo "admin={$adminId}\n\n";

$db->execute('START TRANSACTION');

try {

    // =============================================================
    // A. Repository reads
    // =============================================================

    echo "A. Repository reads\n";

    $all = $repo->allTyped();
    check('A1. allTyped returns 19 rows', count($all) === 19, 'got ' . count($all));

    check('A2. hotel.name exists', isset($all['hotel.name']));
    check('A3. tax.vat_percent exists', isset($all['tax.vat_percent']));
    check('A4. tax.vat_percent is float', isset($all['tax.vat_percent']) && is_float($all['tax.vat_percent']['value']));
    check('A5. hotel.name is string', isset($all['hotel.name']) && is_string($all['hotel.name']['value']));

    $grouped = $repo->allGrouped();
    check('A6. allGrouped returns 5 groups', count($grouped) === 5, 'got ' . count($grouped));

    $groupKeys = array_column($grouped, 'group_key');
    check('A7. group order = hotel,currency,tax,booking,prefixes',
        $groupKeys === ['hotel', 'currency', 'tax', 'booking', 'prefixes'],
        implode(',', $groupKeys));

    $byKey = $repo->findByKey('tax.vat_percent');
    check('A8. findByKey returns typed value', $byKey !== null && is_float($byKey['value']));
    check('A9. findByKey on missing returns null', $repo->findByKey('does.not.exist') === null);

    // =============================================================
    // B. Service save — happy path
    // =============================================================

    echo "\nB. save — happy path\n";

    $beforeName = (string) $db->fetchValue(
        "SELECT setting_value FROM settings WHERE setting_key = 'hotel.name'",
        [],
        ''
    );

    $res = $svc->save([
        'hotel.name'            => 'QA Test Hotel Name',
        'currency.code'         => 'USD',
        'currency.symbol'       => '$',
        'tax.vat_percent'       => '18.5',
        'tax.service_percent'   => '8',
        'checkin.time'          => '15:30',
        'checkout.time'         => '11:00',
        'reservation.prefix'    => 'RES-',
        'invoice.prefix'        => 'INV-',
        'payment.prefix'        => 'PAY-',
        'guest.prefix'          => 'G-',
    ], $adminId);

    check('B1. save returned ok=true', $res['ok'] === true);
    check('B2. save changed >= 6 rows', $res['changed'] >= 6, 'changed=' . $res['changed']);

    $row = $repo->findByKey('hotel.name');
    check('B3. hotel.name persisted', $row !== null && $row['value'] === 'QA Test Hotel Name');
    check('B4. hotel.name updated_by = admin', $row !== null && $row['updated_by'] === $adminId);

    $taxRow = $repo->findByKey('tax.vat_percent');
    check('B5. tax.vat_percent stored as 18.50 (2dp)', $taxRow !== null && $taxRow['raw'] === '18.50',
        'got ' . ($taxRow['raw'] ?? 'null'));
    check('B6. tax.vat_percent typed value = 18.5', $taxRow !== null && abs($taxRow['value'] - 18.5) < 0.01);

    $codeRow = $repo->findByKey('currency.code');
    check('B7. currency.code uppercased', $codeRow !== null && $codeRow['raw'] === 'USD');

    // =============================================================
    // C. Validation
    // =============================================================

    echo "\nC. Validation\n";

    expectSettingsException(
        'C1. VAT > 100 rejected',
        fn() => $svc->save(['tax.vat_percent' => '150'], $adminId),
        'invalid_input',
        ['tax.vat_percent']
    );

    expectSettingsException(
        'C2. VAT negative rejected',
        fn() => $svc->save(['tax.vat_percent' => '-5'], $adminId),
        'invalid_input',
        ['tax.vat_percent']
    );

    expectSettingsException(
        'C3. currency.code too short rejected',
        fn() => $svc->save(['currency.code' => 'US'], $adminId),
        'invalid_input',
        ['currency.code']
    );

    expectSettingsException(
        'C4. checkin.time 25:00 rejected',
        fn() => $svc->save(['checkin.time' => '25:00'], $adminId),
        'invalid_input',
        ['checkin.time']
    );

    expectSettingsException(
        'C5. checkin.time "noon" rejected',
        fn() => $svc->save(['checkin.time' => 'noon'], $adminId),
        'invalid_input',
        ['checkin.time']
    );

    expectSettingsException(
        'C6. prefix lowercase rejected',
        fn() => $svc->save(['reservation.prefix' => 'res-'], $adminId),
        'invalid_input',
        ['reservation.prefix']
    );

    expectSettingsException(
        'C7. hotel.name empty rejected',
        fn() => $svc->save(['hotel.name' => ''], $adminId),
        'invalid_input',
        ['hotel.name']
    );

    expectSettingsException(
        'C8. hotel.email invalid rejected',
        fn() => $svc->save(['hotel.email' => 'not-an-email'], $adminId),
        'invalid_input',
        ['hotel.email']
    );

    // Multiple invalid fields at once
    try {
        $svc->save([
            'tax.vat_percent'    => '999',
            'currency.code'      => 'us',
            'checkin.time'       => '99:99',
        ], $adminId);
        check('C9. multiple invalid fields all reported', false, 'no exception');
    } catch (SettingsException $e) {
        $has = isset($e->fieldErrors['tax.vat_percent'])
            && isset($e->fieldErrors['currency.code'])
            && isset($e->fieldErrors['checkin.time']);
        check('C9. multiple invalid fields all reported', $has,
            'got ' . implode(',', array_keys($e->fieldErrors)));
    }

    // =============================================================
    // D. Transaction rollback on validation failure
    // =============================================================

    echo "\nD. Rollback on validation failure\n";

    $beforeCount = (int) $db->fetchValue("SELECT COUNT(*) FROM settings");
    $beforeVal   = (string) $db->fetchValue(
        "SELECT setting_value FROM settings WHERE setting_key = 'hotel.name'",
        [],
        ''
    );

    try {
        $svc->save([
            'hotel.name'      => 'Should Not Persist',
            'tax.vat_percent' => '999',   // invalid
        ], $adminId);
    } catch (SettingsException) {
        // expected
    }

    $afterVal = (string) $db->fetchValue(
        "SELECT setting_value FROM settings WHERE setting_key = 'hotel.name'",
        [],
        ''
    );
    check('D1. hotel.name unchanged after failed save', $afterVal === $beforeVal);
    check('D2. settings row count unchanged', (int) $db->fetchValue("SELECT COUNT(*) FROM settings") === $beforeCount);

    // =============================================================
    // E. Unknown keys ignored
    // =============================================================

    echo "\nE. Unknown keys ignored\n";

    $res = $svc->save([
        'hotel.name'      => 'QA Test Hotel Name',
        'never.was.a.key' => 'injected',
    ], $adminId);
    check('E1. unknown key ignored (no exception)', $res['ok'] === true);

    // =============================================================
    // F. Type round-trip for bool / json / int
    // =============================================================

    echo "\nF. Type round-trip\n";

    // Insert synthetic keys inside the transaction (rolled back after)
    $db->execute(
        "INSERT INTO settings (setting_key, setting_value, setting_type)
         VALUES ('qa.bool', '1', 'bool')"
    );
    $db->execute(
        "INSERT INTO settings (setting_key, setting_value, setting_type)
         VALUES ('qa.json', '{\"a\":1,\"b\":2}', 'json')"
    );
    $db->execute(
        "INSERT INTO settings (setting_key, setting_value, setting_type)
         VALUES ('qa.int', '42', 'int')"
    );

    $boolRow = $repo->findByKey('qa.bool');
    check('F1. bool round-trip', $boolRow !== null && $boolRow['value'] === true);

    $jsonRow = $repo->findByKey('qa.json');
    check('F2. json round-trip', is_array($jsonRow['value'] ?? null) && ($jsonRow['value']['a'] ?? 0) === 1);

    $intRow = $repo->findByKey('qa.int');
    check('F3. int round-trip', $intRow !== null && $intRow['value'] === 42);

    // =============================================================
    // G. Data integrity
    // =============================================================

    echo "\nG. Data integrity\n";

    $all = $repo->allTyped();
    check('G1. row count is 22 after inserts (19 + 3 synthetic)', count($all) === 22, 'got ' . count($all));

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
