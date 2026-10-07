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

// Load .env
Env::load($root . '/.env');

return [
    'app' => [
        'name'        => Env::get('APP_NAME', 'Hotel Management System'),
        'env'         => Env::get('APP_ENV', 'production'),
        'debug'       => (bool) Env::get('APP_DEBUG', false),
        'url'         => Env::get('APP_URL', 'http://localhost'),
        'timezone'    => Env::get('APP_TIMEZONE', 'Africa/Addis_Ababa'),
        'locale'      => Env::get('APP_LOCALE', 'en'),
        'fallback'    => Env::get('APP_FALLBACK_LOCALE', 'en'),
        'key'         => Env::get('APP_KEY', ''),
        'root'        => $root,
    ],

    'db' => [
        'host'    => Env::get('DB_HOST', '127.0.0.1'),
        'port'    => (int) Env::get('DB_PORT', 3306),
        'name'    => Env::get('DB_NAME', 'ethio_hms'),
        'user'    => Env::get('DB_USER', 'root'),
        'pass'    => Env::get('DB_PASS', ''),
        'charset' => Env::get('DB_CHARSET', 'utf8mb4'),
    ],

    'session' => [
        'name'     => Env::get('SESSION_NAME', 'ethio_hms_session'),
        'lifetime' => (int) Env::get('SESSION_LIFETIME', 120),
        'secure'   => (bool) Env::get('SESSION_SECURE', false),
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
