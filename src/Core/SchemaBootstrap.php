<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * SchemaBootstrap
 * =========================================================
 * Idempotent schema installer & incremental cloud migration
 * helper. Runs via CLI (`database/ensure_installed.php`) on
 * container boot AND automatically on HTTP requests whenever
 * a fresh or upgraded public remote database is connected.
 * =========================================================
 */
final class SchemaBootstrap
{
    private static bool $checkedThisProcess = false;

    /**
     * Lightweight request-time guard: checks a quick column probe
     * (`SELECT receipt_data FROM remote_orders LIMIT 0`) and only runs
     * full installation/migration if the schema is missing or outdated.
     */
    public static function ensureReady(Database $db, ?array $dbConfig = null): void
    {
        if (self::$checkedThisProcess) {
            return;
        }
        self::$checkedThisProcess = true;

        $flagFile = null;
        if ($dbConfig !== null) {
            $cacheDir = (defined('STORAGE_PATH') ? STORAGE_PATH : dirname(__DIR__, 2) . '/storage') . '/cache';
            if (is_dir($cacheDir) || @mkdir($cacheDir, 0775, true)) {
                $sig      = md5(($dbConfig['host'] ?? '') . ':' . ($dbConfig['port'] ?? '') . '/' . ($dbConfig['name'] ?? '') . '|v7');
                $flagFile = $cacheDir . '/schema_ready_' . $sig . '.flag';
            }
        }

        try {
            // Fast probe (0 rows): confirms users, latest remote_orders & services columns, and hk perm exist
            $db->pdo()->query('SELECT 1 FROM users LIMIT 0');
            $db->pdo()->query('SELECT receipt_data, national_id_data, customer_ack_at FROM remote_orders LIMIT 0');
            $db->pdo()->query('SELECT image_data FROM services LIMIT 0');
            if ($flagFile !== null && is_file($flagFile)) {
                return;
            }
            $hkHasPerm = (int) $db->fetchValue(
                "SELECT COUNT(*)
                   FROM role_permissions rp
                   JOIN roles r       ON r.id = rp.role_id
                   JOIN permissions p ON p.id = rp.permission_id
                  WHERE r.code = 'housekeeping' AND p.code = 'remote_orders.view'",
                [],
                0
            );
            $hotelNameVal = (string) $db->fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'hotel.name' LIMIT 1", [], '');
            if ($hkHasPerm > 0 && $hotelNameVal === 'Welabu Motel') {
                self::seedDefaultServiceImages($db);
                if ($flagFile !== null) {
                    @file_put_contents($flagFile, date('c'));
                }
                return;
            }
        } catch (Throwable) {
            // Missing table or column — fall through to idempotent bootstrap
        }

        self::ensureInstalled($db, true);

        if ($flagFile !== null) {
            @file_put_contents($flagFile, date('c'));
        }
    }

    /**
     * Install base schema/seed if `users` is missing and run idempotent
     * incremental migrations (`phase32_migrate.php`).
     */
    public static function ensureInstalled(Database $db, bool $quiet = false): void
    {
        $rootDir = dirname(__DIR__, 2);
        $hasUsers = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'",
            [],
            0
        );

        if ($hasUsers === 0) {
            if (!$quiet) {
                echo "[ensure_installed] Empty database detected — installing schema.sql and seed.sql...\n";
            }
            foreach (['schema.sql', 'seed.sql'] as $file) {
                $path = $rootDir . '/database/' . $file;
                if (!is_file($path)) {
                    continue;
                }
                $sql = (string) file_get_contents($path);
                foreach (self::splitSqlStatements($sql) as $stmt) {
                    if (preg_match('/^(CREATE\s+DATABASE|USE\s+|LOCK\s+TABLES|UNLOCK\s+TABLES)/i', $stmt)) {
                        continue;
                    }
                    $db->pdo()->exec($stmt);
                }
            }
            if (!$quiet) {
                echo "[ensure_installed] Base schema & seed installed.\n";
            }
        }

        // Always verify latest columns & permissions exist (idempotent)
        $hasReceiptCol = 0;
        $hkHasPerm     = 0;
        $hasServiceCfg = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'hotel_service_configs'",
            [],
            0
        );

        if ($hasServiceCfg > 0) {
            $hasReceiptCol = (int) $db->fetchValue(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'services' AND COLUMN_NAME = 'image_data'",
                [],
                0
            );
            $hkHasPerm = (int) $db->fetchValue(
                "SELECT COUNT(*)
                   FROM role_permissions rp
                   JOIN roles r       ON r.id = rp.role_id
                   JOIN permissions p ON p.id = rp.permission_id
                  WHERE r.code = 'housekeeping' AND p.code = 'remote_orders.view'",
                [],
                0
            );
        }

        $hotelNameVal = $hasServiceCfg > 0
            ? (string) $db->fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'hotel.name' LIMIT 1", [], '')
            : '';

        if ($hasUsers === 0 || $hasServiceCfg === 0 || $hasReceiptCol === 0 || $hkHasPerm === 0 || $hotelNameVal !== 'Welabu Motel') {
            if ($quiet) {
                ob_start();
                try {
                    require $rootDir . '/database/phase32_migrate.php';
                } finally {
                    ob_end_clean();
                }
            } else {
                require $rootDir . '/database/phase32_migrate.php';
            }
            $db->execute(
                "UPDATE hotel_service_configs SET config_value = 'Welabu Motel' WHERE config_key = 'mail.from_name' AND config_value = 'Welabu Hotel'"
            );
        } elseif (!$quiet) {
            echo "[ensure_installed] Database already initialized.\n";
        }

        self::seedDefaultServiceImages($db);
    }

    /**
     * Populate bundled curated photos onto default services that do not yet
     * have a custom photo uploaded by Admin (runs idempotently locally and on cloud).
     */
    public static function seedDefaultServiceImages(Database $db): void
    {
        $rootDir = dirname(__DIR__, 2);
        $codes   = ['REST', 'ROOMSVC', 'LAUNDRY', 'AIRPORT', 'SPA', 'CONF', 'TIBS', 'FIRFIR', 'DORO', 'MEALBOX'];
        foreach ($codes as $code) {
            $rel = 'assets/images/services/' . strtolower($code) . '.jpg';
            if (!is_file($rootDir . '/public/' . $rel)) {
                continue;
            }
            try {
                $db->execute(
                    "UPDATE services
                        SET image_path = ?, image_mime = 'image/jpeg'
                      WHERE code = ?
                        AND (image_path IS NULL OR image_path = '')",
                    [$rel, $code]
                );
            } catch (Throwable) {
                // Skip safely if schema is older
            }
        }
    }

    /**
     * Split a multi-statement SQL file cleanly respecting quotes and comments.
     *
     * @return array<int,string>
     */
    public static function splitSqlStatements(string $sql): array
    {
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
    }
}
