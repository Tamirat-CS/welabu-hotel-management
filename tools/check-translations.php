<?php

declare(strict_types=1);

/**
 * tools/check-translations.php
 * =========================================================
 * Compares all translation files against the base (English)
 * file and reports any inconsistencies.
 *
 * Run from project root:
 *   php tools/check-translations.php
 *
 * Exit codes:
 *   0 = all good
 *   1 = problems found (missing keys, extra keys, empty values)
 *
 * Hook this into a pre-commit script or CI pipeline later.
 * =========================================================
 */

// Resolve project root (parent of tools/)
$root = dirname(__DIR__);

// ---------------------------------------------------------
// Config
// ---------------------------------------------------------
$translationsDir = $root . '/translations';

// Base language file that defines the "canonical" key set.
$baseLang = 'en';

// All language files to check (including base).
$languages = ['en', 'am', 'om'];

// Colors for terminal output (works in Windows 10+ terminals)
function color(string $text, string $code): string
{
    return "\033[{$code}m{$text}\033[0m";
}

function green(string $s): string  { return color($s, '32'); }
function red(string $s): string    { return color($s, '31'); }
function yellow(string $s): string { return color($s, '33'); }
function cyan(string $s): string   { return color($s, '36'); }
function bold(string $s): string   { return color($s, '1'); }

// ---------------------------------------------------------
// Load all translation files
// ---------------------------------------------------------
$translations = [];
$loadErrors   = [];

foreach ($languages as $lang) {
    $file = $translationsDir . '/' . $lang . '.php';

    if (!is_file($file)) {
        $loadErrors[] = "Translation file not found: {$lang}.php";
        continue;
    }

    /** @var mixed $data */
    $data = require $file;

    if (!is_array($data)) {
        $loadErrors[] = "Translation file {$lang}.php did not return an array.";
        continue;
    }

    $translations[$lang] = $data;
}

// ---------------------------------------------------------
// Report load errors and exit if any
// ---------------------------------------------------------
if ($loadErrors !== []) {
    echo red(bold('LOAD ERRORS')) . PHP_EOL;
    foreach ($loadErrors as $err) {
        echo red('  ✗ ') . $err . PHP_EOL;
    }
    echo PHP_EOL;
    exit(1);
}

if (!isset($translations[$baseLang])) {
    echo red("Base language file not loaded: {$baseLang}.php") . PHP_EOL;
    exit(1);
}

// ---------------------------------------------------------
// Compute base key set
// ---------------------------------------------------------
$baseKeys = array_keys($translations[$baseLang]);
$baseKeys = array_filter($baseKeys, 'is_string');
sort($baseKeys);

// ---------------------------------------------------------
// Run the checks
// ---------------------------------------------------------
$problems = 0;
$warnings = 0;

echo PHP_EOL;
echo bold(cyan('=== Translation Check ===')) . PHP_EOL;
echo PHP_EOL;
echo 'Base language: ' . bold($baseLang) . ' (' . count($baseKeys) . ' keys)' . PHP_EOL;
echo 'Checking:      ' . implode(', ', $languages) . PHP_EOL;
echo PHP_EOL;

foreach ($languages as $lang) {
    echo bold('--- ' . strtoupper($lang) . ' ---') . PHP_EOL;

    $data = $translations[$lang];
    $keys = array_keys($data);
    $keys = array_filter($keys, 'is_string');

    if ($lang === $baseLang) {
        // For the base language, only check for empty values.
        $emptyValues = [];
        foreach ($data as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if (!is_string($value)) {
                $warnings++;
                echo yellow('  ⚠ Non-string value for key: ') . $key
                   . ' (type: ' . gettype($value) . ')' . PHP_EOL;
                continue;
            }
            if (trim($value) === '') {
                $emptyValues[] = $key;
            }
        }

        if ($emptyValues !== []) {
            $problems += count($emptyValues);
            echo red('  ✗ Empty values (' . count($emptyValues) . '):') . PHP_EOL;
            foreach ($emptyValues as $key) {
                echo '      - ' . $key . PHP_EOL;
            }
        } else {
            echo green('  ✓ No empty values.') . PHP_EOL;
        }

        echo PHP_EOL;
        continue;
    }

    // For non-base languages, compare key sets.
    $missing = array_diff($baseKeys, $keys);
    $extra   = array_diff($keys, $baseKeys);

    if ($missing === [] && $extra === []) {
        echo green('  ✓ All ' . count($baseKeys) . ' keys present.') . PHP_EOL;
    } else {
        if ($missing !== []) {
            $problems += count($missing);
            echo red('  ✗ Missing keys (' . count($missing) . '):') . PHP_EOL;
            foreach ($missing as $key) {
                echo '      - ' . $key . PHP_EOL;
            }
        }
        if ($extra !== []) {
            $warnings += count($extra);
            echo yellow('  ⚠ Extra keys (' . count($extra) . '):') . PHP_EOL;
            foreach ($extra as $key) {
                echo '      - ' . $key . PHP_EOL;
            }
        }
    }

    // Also check for empty values in this language.
    $emptyValues = [];
    foreach ($data as $key => $value) {
        if (!is_string($key)) {
            continue;
        }
        if (is_string($value) && trim($value) === '') {
            $emptyValues[] = $key;
        }
    }
    if ($emptyValues !== []) {
        $problems += count($emptyValues);
        echo red('  ✗ Empty values (' . count($emptyValues) . '):') . PHP_EOL;
        foreach ($emptyValues as $key) {
            echo '      - ' . $key . PHP_EOL;
        }
    }

    echo PHP_EOL;
}

// ---------------------------------------------------------
// Summary + exit code
// ---------------------------------------------------------
echo bold('=== Summary ===') . PHP_EOL;

if ($problems === 0 && $warnings === 0) {
    echo green('✓ All translations are consistent.') . PHP_EOL;
    echo PHP_EOL;
    exit(0);
}

if ($problems > 0) {
    echo red("✗ {$problems} problem(s) found.") . PHP_EOL;
}
if ($warnings > 0) {
    echo yellow("⚠ {$warnings} warning(s) found.") . PHP_EOL;
}
echo PHP_EOL;

// Exit 1 if problems (missing keys / empty values); exit 0 if only warnings.
exit($problems > 0 ? 1 : 0);
