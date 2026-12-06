<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * config/config.php
 *
 * Central application configuration.
 * Loads values from .env and returns them as a PHP array.
 *
 * This file is ONLY loaded by public/index.php (the front controller).
 * It is never web-accessible thanks to config/.htaccess.
 */

// Resolve the project root (parent of config/)
$root = dirname(__DIR__);

// Manually require the Env class — no autoloader yet (added Phase 5)
require_once $root . '/src/Core/Env.php';

// Load .env (optional when env vars are injected by hosting platform)
Env::load($root . '/.env');

// Auto-resolve public/web URL when APP_URL is empty/'auto' or accessed from a non-localhost domain
$configuredUrl = trim((string) Env::get('APP_URL', ''));
$appUrl        = $configuredUrl;
$isHttpsReq    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443');

if (!empty($_SERVER['HTTP_HOST'])) {
    $scheme      = $isHttpsReq ? 'https' : 'http';
    $reqHost     = (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST']);
    $configuredH = strtolower((string) (parse_url($configuredUrl, PHP_URL_HOST) ?: ''));
    $actualH     = strtolower((string) preg_replace('/:\d+$/', '', $reqHost));

    if ($configuredUrl === '' || strtolower($configuredUrl) === 'auto'
        || ($configuredH === 'localhost' && $actualH !== 'localhost' && $actualH !== '127.0.0.1')) {
        $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
        $scriptDir = rtrim($scriptDir, '/');
        if ($scriptDir === '.') {
            $scriptDir = '';
        }
        if (str_ends_with($scriptDir, '/public')) {
            $scriptDir = substr($scriptDir, 0, -7);
        }
        $appUrl = $scheme . '://' . $reqHost . $scriptDir;
    }
}
if ($appUrl === '') {
    $appUrl = 'http://localhost';
}

// Parse cloud/public DATABASE_URL or MYSQL_URL if present (e.g. mysql://user:pass@host:port/db)
$dbHost      = trim((string) Env::get('DB_HOST', '127.0.0.1'));
$dbPort      = (int) Env::get('DB_PORT', 3306);
$dbName      = trim((string) Env::get('DB_NAME', 'ethio_hms'));
$dbUser      = trim((string) Env::get('DB_USER', 'root'));
$dbPass      = (string) Env::get('DB_PASS', '');
$dbCharset   = trim((string) Env::get('DB_CHARSET', 'utf8mb4'));
$dbUrlRaw    = trim((string) (Env::get('DATABASE_URL', '') ?: Env::get('MYSQL_URL', '') ?: Env::get('DB_URL', '')));
$dbUrl       = trim($dbUrlRaw, " \t\n\r\0\x0B\"'");
$dbSslCa     = trim((string) Env::get('DB_SSL_CA', ''), " \t\n\r\0\x0B\"'");
$dbSslVerify = (bool) Env::get('DB_SSL_VERIFY', true);
$dbSource    = ($dbUrl !== '') ? 'url' : (($dbHost !== '127.0.0.1' && $dbHost !== 'localhost' && $dbHost !== '') ? 'env_host' : 'local_default');
$needSsl     = (bool) Env::get('DB_SSL', false);

$sslEnvMode = strtolower(trim((string) Env::get('DB_SSL_MODE', '')));
if (in_array($sslEnvMode, ['required', 'require', 'verify_ca', 'verify_identity', 'true', '1'], true)) {
    $needSsl = true;
}

if ($dbUrl !== '') {
    if (preg_match('/^mysqls:\/\//i', $dbUrl)) {
        $needSsl = true;
        $dbUrl   = preg_replace('/^mysqls:\/\//i', 'mysql://', $dbUrl) ?? $dbUrl;
    } elseif (preg_match('/^(mysql2|mariadb):\/\//i', $dbUrl)) {
        $dbUrl = preg_replace('/^(mysql2|mariadb):\/\//i', 'mysql://', $dbUrl) ?? $dbUrl;
    }

    $parsedDb = parse_url($dbUrl);
    if ($parsedDb !== false && !empty($parsedDb['host'])) {
        $dbHost = (string) $parsedDb['host'];
        $dbPort = (int) ($parsedDb['port'] ?? 3306);
        $dbUser = isset($parsedDb['user']) ? rawurldecode((string) $parsedDb['user']) : $dbUser;
        $dbPass = isset($parsedDb['pass']) ? rawurldecode((string) $parsedDb['pass']) : $dbPass;
        if (!empty($parsedDb['path'])) {
            $dbName = ltrim((string) $parsedDb['path'], '/');
        }
        if (!empty($parsedDb['query'])) {
            parse_str((string) $parsedDb['query'], $dbQuery);
            $sslMode = strtolower((string) ($dbQuery['ssl-mode'] ?? $dbQuery['sslmode'] ?? $dbQuery['sslMode'] ?? $dbQuery['ssl'] ?? $dbQuery['sslaccept'] ?? $dbQuery['tls'] ?? ''));
            if (in_array($sslMode, ['required', 'require', 'verify_ca', 'verify_identity', 'strict', 'true', '1'], true)
                || str_contains($sslMode, 'rejectunauthorized')) {
                $needSsl = true;
            }
        }
    }
}

$hostLower = strtolower($dbHost);
if (
    str_ends_with($hostLower, '.tidbcloud.com')
    || str_ends_with($hostLower, '.aivencloud.com')
    || str_ends_with($hostLower, '.psdb.cloud')
    || str_ends_with($hostLower, '.mysql.database.azure.com')
    || str_ends_with($hostLower, '.rds.amazonaws.com')
) {
    $needSsl = true;
}

if ($dbSslCa !== '' && !str_contains($dbSslCa, '-----BEGIN ') && !is_file($dbSslCa)) {
    // Discard stale non-existent file paths (e.g. from local Windows/tutorials) so system CA fallback can run
    $dbSslCa = '';
}

if ($needSsl && $dbSslCa === '') {
    foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem', '/etc/pki/tls/certs/ca-bundle.crt', 'C:/xampp/apache/bin/curl-ca-bundle.crt'] as $sysCa) {
        if (is_file($sysCa)) {
            $dbSslCa = $sysCa;
            break;
        }
    }
    $dbSslVerify = false;
}

return [
    'app' => [
        'name'        => Env::get('APP_NAME', 'Welabu Motel'),
        'env'         => Env::get('APP_ENV', 'production'),
        'debug'       => (bool) Env::get('APP_DEBUG', false),
        'url'         => rtrim($appUrl, '/'),
        'timezone'    => Env::get('APP_TIMEZONE', 'Africa/Addis_Ababa'),
        'locale'      => Env::get('APP_LOCALE', 'en'),
        'fallback'    => Env::get('APP_FALLBACK_LOCALE', 'en'),
        'key'         => Env::get('APP_KEY', ''),
        'root'        => $root,
    ],

    'mail' => [
        'driver'        => strtolower((string) Env::get('MAIL_DRIVER', 'log')),
        'brevo_api_key' => (string) Env::get('BREVO_API_KEY', ''),
        'webhook_url'   => (string) Env::get('MAIL_WEBHOOK_URL', ''),
        'host'          => (string) Env::get('MAIL_HOST', 'localhost'),
        'port'          => (int) Env::get('MAIL_PORT', 587),
        'username'      => (string) Env::get('MAIL_USERNAME', ''),
        'password'      => (string) Env::get('MAIL_PASSWORD', ''),
        'encryption'    => strtolower((string) Env::get('MAIL_ENCRYPTION', 'tls')),
        'from_address'  => (string) Env::get('MAIL_FROM_ADDRESS', 'noreply@welabuhotel.et'),
        'from_name'     => (string) Env::get('MAIL_FROM_NAME', Env::get('APP_NAME', 'Welabu Motel')),
    ],

    'db' => [
        'host'       => $dbHost,
        'port'       => $dbPort,
        'name'       => $dbName,
        'user'       => $dbUser,
        'pass'       => $dbPass,
        'charset'    => $dbCharset,
        'ssl_ca'     => $dbSslCa,
        'ssl_verify' => $dbSslVerify,
        'ssl_needed' => $needSsl,
        'source'     => $dbSource,
    ],

    'session' => [
        'name'     => Env::get('SESSION_NAME', 'ethio_hms_session'),
        'lifetime' => (int) Env::get('SESSION_LIFETIME', 120),
        'secure'   => (is_string($sec = Env::get('SESSION_SECURE', 'auto')) && strtolower($sec) === 'auto')
            ? $isHttpsReq
            : (bool) $sec,
    ],

    'log' => [
        'level' => Env::get('LOG_LEVEL', 'debug'),
        'path'  => $root . '/' . ltrim((string) Env::get('LOG_PATH', 'storage/logs'), '/'),
    ],

    'uploads' => [
        'max_size' => (int) Env::get('UPLOAD_MAX_SIZE', 5 * 1024 * 1024),
        'allowed'  => array_filter(array_map('trim', explode(',', (string) Env::get('UPLOAD_ALLOWED', 'jpg,jpeg,png,webp,pdf')))),
        'path'     => $root . '/public/uploads',
    ],

    // ---------------------------------------------------------
    // Supported languages (localization)
    // ---------------------------------------------------------
    'languages' => [
        'en' => [
            'code'        => 'en',
            'name'        => 'English',
            'native_name' => 'English',
            'flag'        => '🇬🇧',
            'dir'         => 'ltr',
            'file'        => 'en.php',
            'is_default'  => true,
        ],
        'am' => [
            'code'        => 'am',
            'name'        => 'Amharic',
            'native_name' => 'አማርኛ',
            'flag'        => '🇪🇹',
            'dir'         => 'ltr',
            'file'        => 'am.php',
            'is_default'  => false,
        ],
        'om' => [
            'code'        => 'om',
            'name'        => 'Afaan Oromo',
            'native_name' => 'Afaan Oromoo',
            'flag'        => '🇪🇹',
            'dir'         => 'ltr',
            'file'        => 'om.php',
            'is_default'  => false,
        ],
    ],

    // Default language code (must exist in languages above)
    'default_language' => 'en',

    // Supported locales as a flat list for quick validation
    'supported_locales' => ['en', 'am', 'om'],
];
