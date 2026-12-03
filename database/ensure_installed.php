<?php

declare(strict_types=1);

/**
 * database/ensure_installed.php
 * =========================================================
 * Idempotent CLI bootstrapper for cloud/Docker deployments.
 * If the configured database has no `users` table yet, it
 * installs schema.sql + seed.sql (adapting to the connected
 * cloud DB name without running CREATE DATABASE / USE) and
 * runs phase32_migrate.php cleanly.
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
    exit(0); // Do not crash container startup; app shows friendly error if DB still configuring
}

$splitSqlStatements = static function (string $sql): array {
    $stmts   = [];
    $buf     = '';
    $len     = strlen($sql);
    $inSq    = false;
    $inDq    = false;
    $inLine  = false;
    $inBlock = false;

    for ($i = 0; $i < $len; $i++) {
        $ch   = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inLine) {
            if ($ch === "\n") {
                $inLine = false;
            }
            continue;
        }
        if ($inBlock) {
            if ($ch === '*' && $next === '/') {
                $inBlock = false;
                $i++;
            }
            continue;
        }
        if (!$inSq && !$inDq) {
            if (($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) || $ch === '#') {
                $inLine = true;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $inBlock = true;
                $i++;
                continue;
            }
        }

        if ($ch === "'" && !$inDq) {
            $escaped = ($i > 0 && $sql[$i - 1] === '\\' && ($i < 2 || $sql[$i - 2] !== '\\'));
            if (!$escaped) {
                $inSq = !$inSq;
            }
        } elseif ($ch === '"' && !$inSq) {
            $escaped = ($i > 0 && $sql[$i - 1] === '\\' && ($i < 2 || $sql[$i - 2] !== '\\'));
            if (!$escaped) {
                $inDq = !$inDq;
            }
        }

        if ($ch === ';' && !$inSq && !$inDq) {
            $trimmed = trim($buf);
            if ($trimmed !== '') {
                $stmts[] = $trimmed;
            }
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }

    $trimmed = trim($buf);
    if ($trimmed !== '') {
        $stmts[] = $trimmed;
    }
    return $stmts;
};

$hasUsers = (int) $db->fetchValue(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'",
    [],
    0
);

if ($hasUsers === 0) {
    echo "[ensure_installed] Empty database detected — installing schema.sql and seed.sql...\n";
    foreach (['schema.sql', 'seed.sql'] as $file) {
        $path = __DIR__ . '/' . $file;
        if (!is_file($path)) {
            continue;
        }
        $sql = (string) file_get_contents($path);
        foreach ($splitSqlStatements($sql) as $stmt) {
            if (preg_match('/^(CREATE\s+DATABASE|USE\s+|SET\s+FOREIGN_KEY_CHECKS\s*=)/i', $stmt)) {
                if (stripos($stmt, 'SET FOREIGN_KEY_CHECKS') === 0) {
                    $db->pdo()->exec($stmt);
                }
                continue;
            }
            $db->pdo()->exec($stmt);
        }
    }
    echo "[ensure_installed] Base schema & seed installed.\n";
}

$hasServiceCfg = (int) $db->fetchValue(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'hotel_service_configs'",
    [],
    0
);

if ($hasUsers === 0 || $hasServiceCfg === 0) {
    require __DIR__ . '/phase32_migrate.php';
} else {
    echo "[ensure_installed] Database already initialized.\n";
}
