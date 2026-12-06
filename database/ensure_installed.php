<?php

declare(strict_types=1);

/**
 * database/ensure_installed.php
 * =========================================================
 * Idempotent CLI bootstrapper for cloud/Docker deployments.
 * Delegates to App\Core\SchemaBootstrap::ensureInstalled().
 * =========================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../includes/autoload.php';
$config = require __DIR__ . '/../config/config.php';

try {
    $db = \App\Core\Database::instance($config['db']);
} catch (\Throwable $e) {
    fwrite(STDERR, "[ensure_installed] DB not ready or unreachable: {$e->getMessage()}\n");
    fwrite(STDERR, "[ensure_installed] Diagnostic: " . \App\Core\Database::connectionDiagnostic() . "\n");
    exit(0); // Do not crash container startup; app shows diagnostic if DB still configuring
}

\App\Core\SchemaBootstrap::ensureInstalled($db, false);
