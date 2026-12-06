<?php

declare(strict_types=1);

use App\Core\Translator;

/**
 * includes/helpers.php
 * =========================================================
 * Global helper functions used throughout views and controllers.
 * =========================================================
 */

// ----------------------------------------------------------------
// Configuration cache (config/config.php)
// ----------------------------------------------------------------
if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        static $config = null;

        if ($config === null) {
            $config = require dirname(__DIR__) . '/config/config.php';
        }

        $segments = explode('.', $key);
        $value    = $config;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}

// ----------------------------------------------------------------
// Settings accessor (reads from `settings` table)
// ----------------------------------------------------------------
if (!function_exists('setting')) {
    /**
     * Read a hotel setting from the `settings` table.
     * Cached per-request to avoid N+1 queries.
     *
     * Usage:
     *   setting('tax.vat_percent', 15)
     *   setting('hotel.name', 'My Hotel')
     */
    function setting(string $key, mixed $default = null): mixed
    {
        static $cache = null;

        if ($cache === null) {
            $cache = [];
            try {
                $rows = db()->fetchAll(
                    'SELECT setting_key, setting_value, setting_type FROM settings'
                );
                foreach ($rows as $row) {
                    $raw  = $row['setting_value'];
                    $type = (string) ($row['setting_type'] ?? 'string');
                    $cache[(string) $row['setting_key']] = match ($type) {
                        'int'     => (int) $raw,
                        'decimal' => (float) $raw,
                        'bool'    => (bool) $raw,
                        'json'    => json_decode((string) $raw, true),
                        default   => $raw,
                    };
                }
            } catch (\Throwable) {
                // If the settings table doesn't exist or fails, keep defaults
                $cache = [];
            }
        }

        return $cache[$key] ?? $default;
    }
}

if (!function_exists('service_config')) {
    /**
     * Read extended service configuration (`hotel_service_configs` table)
     * for mail/OTP, online payment accounts, and Tulu Bolo geolocation settings.
     */
    function service_config(string $key, mixed $default = null, bool $refresh = false): mixed
    {
        static $cache = null;

        if ($cache === null || $refresh) {
            $cache = [];
            try {
                $rows = db()->fetchAll(
                    'SELECT config_key, config_value FROM hotel_service_configs'
                );
                foreach ($rows as $row) {
                    $cache[(string) $row['config_key']] = $row['config_value'];
                }
            } catch (\Throwable) {
                $cache = [];
            }
        }

        if (!array_key_exists($key, $cache) || $cache[$key] === null || $cache[$key] === '') {
            return $default;
        }
        return $cache[$key];
    }
}

if (!function_exists('hotel_initials')) {
    /**
     * Derive up to 2 uppercase initials for the hotel monogram badge.
     * Welabu Motel / Welabu Hotel always uses the official 'WH' logo monogram.
     */
    function hotel_initials(?string $name = null): string
    {
        $name = trim($name ?? (string) setting('hotel.name', config('app.name', 'Welabu Motel')));
        if ($name === '' || stripos($name, 'welabu') !== false) {
            return 'WH';
        }
        $words = preg_split('/\s+/u', $name) ?: [];
        $letters = '';
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }
            $letters .= mb_strtoupper(mb_substr($word, 0, 1));
            if (mb_strlen($letters) >= 2) {
                break;
            }
        }
        return $letters !== '' ? $letters : 'WH';
    }
}

// ----------------------------------------------------------------
// Localization
// ----------------------------------------------------------------
if (!function_exists('t')) {
    /**
     * Translate a key. Supports :placeholder replacement.
     *
     * @param array<string,scalar> $replace
     */
    function t(string $key, array $replace = []): string
    {
        return Translator::t($key, $replace);
    }
}

if (!function_exists('lang')) {
    function lang(): string
    {
        return Translator::current();
    }
}

if (!function_exists('lang_dir')) {
    function lang_dir(): string
    {
        return Translator::direction();
    }
}

// ----------------------------------------------------------------
// Output safety
// ----------------------------------------------------------------
if (!function_exists('e')) {
    /**
     * Escape a value for safe HTML output.
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

// ----------------------------------------------------------------
// URLs & assets
// ----------------------------------------------------------------
if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = (string) config('app.url', '');
        $base = rtrim($base, '/');

        if ($path === '' || $path === '/') {
            return $base . '/';
        }

        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $rel  = 'assets/' . ltrim($path, '/');
        $disk = BASE_PATH . '/public/' . $rel;
        $ver  = is_file($disk) ? ('?v=' . (string) filemtime($disk)) : '';
        return url($rel) . $ver;
    }
}

// ----------------------------------------------------------------
// Navigation
// ----------------------------------------------------------------
if (!function_exists('redirect')) {
    function redirect(string $path, int $status = 302): never
    {
        $target = preg_match('#^https?://#i', $path) ? $path : url($path);

        if (!headers_sent()) {
            header('Location: ' . $target, true, $status);
        }

        exit;
    }
}

if (!function_exists('safe_referer')) {
    function safe_referer(string $fallback = '/'): string
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        if (!is_string($referer) || trim($referer) === '') {
            return url($fallback);
        }

        $refParts = parse_url(trim($referer));
        $appParts = parse_url(url('/'));
        if (!is_array($refParts) || !is_array($appParts)) {
            return url($fallback);
        }

        if (isset($refParts['user']) || isset($refParts['pass'])) {
            return url($fallback);
        }

        $basePath = rtrim((string) ($appParts['path'] ?? ''), '/');
        $query    = isset($refParts['query']) && $refParts['query'] !== '' ? ('?' . $refParts['query']) : '';

        if (isset($refParts['host'])) {
            $appHost = strtolower((string) ($appParts['host'] ?? ($_SERVER['HTTP_HOST'] ?? '')));
            $refHost = strtolower((string) $refParts['host']);
            if ($appHost === '' || $refHost !== $appHost) {
                return url($fallback);
            }
            if (isset($appParts['port']) && isset($refParts['port']) && (int) $appParts['port'] !== (int) $refParts['port']) {
                return url($fallback);
            }

            $refPath = (string) ($refParts['path'] ?? '/');
            if ($basePath !== '') {
                if ($refPath === $basePath || $refPath === $basePath . '/') {
                    return url('/') . $query;
                }
                if (!str_starts_with($refPath, $basePath . '/')) {
                    return url($fallback);
                }
                $relPath = substr($refPath, strlen($basePath));
                return url($relPath) . $query;
            }

            return url($refPath) . $query;
        }

        $refPath = (string) ($refParts['path'] ?? '');
        if ($refPath === '' || $refPath[0] !== '/' || str_starts_with($refPath, '//')) {
            return url($fallback);
        }
        if ($basePath !== '' && str_starts_with($refPath, $basePath . '/')) {
            $refPath = substr($refPath, strlen($basePath));
        }

        return url($refPath) . $query;
    }
}

// ----------------------------------------------------------------
// Flash messages
// ----------------------------------------------------------------
if (!function_exists('flash')) {
    function flash(string $key, ?string $message = null): ?string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }

        if ($message !== null) {
            $_SESSION['_flash'][$key] = $message;
            return null;
        }

        if (isset($_SESSION['_flash'][$key])) {
            $value = (string) $_SESSION['_flash'][$key];
            unset($_SESSION['_flash'][$key]);
            return $value;
        }

        return null;
    }
}

if (!function_exists('has_flash')) {
    function has_flash(string $key): bool
    {
        return session_status() === PHP_SESSION_ACTIVE
            && isset($_SESSION['_flash'][$key]);
    }
}

// ----------------------------------------------------------------
// Form old input
// ----------------------------------------------------------------
if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return $default;
        }

        return $_SESSION['_old'][$key] ?? $default;
    }
}

if (!function_exists('store_old')) {
    function store_old(array $data): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        unset($data['password'], $data['password_confirm'], $data['current_password']);
        $_SESSION['_old'] = $data;
    }
}

if (!function_exists('clear_old')) {
    function clear_old(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['_old']);
        }
    }
}

// ----------------------------------------------------------------
// CSRF protection
// ----------------------------------------------------------------
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }

        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['_csrf'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('verify_csrf')) {
    function verify_csrf(?string $token): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }

        $expected = $_SESSION['_csrf'] ?? '';
        if ($expected === '' || $token === null || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }
}

// ----------------------------------------------------------------
// Database access
// ----------------------------------------------------------------
if (!function_exists('db')) {
    function db(): \App\Core\Database
    {
        return \App\Core\Database::instance();
    }
}

// ----------------------------------------------------------------
// Auth service accessor
// ----------------------------------------------------------------
if (!function_exists('auth_service')) {
    function auth_service(): \App\Services\AuthService
    {
        static $service = null;
        if ($service === null) {
            $service = new \App\Services\AuthService();
        }
        return $service;
    }
}

// ----------------------------------------------------------------
// Error page rendering
// ----------------------------------------------------------------
if (!function_exists('error_page')) {
    function error_page(int $code, array $context = []): never
    {
        http_response_code($code);

        if (config('app.debug') && isset($context['exception'])) {
            /** @var \Throwable $exception */
            $exception = $context['exception'];
            require BASE_PATH . '/views/errors/debug.php';
            exit;
        }

        $file = BASE_PATH . '/views/errors/' . $code . '.php';
        if (!is_file($file)) {
            $file = BASE_PATH . '/views/errors/500.php';
        }

        require $file;
        exit;
    }
}

if (!function_exists('error_page_debug')) {
    function error_page_debug(\Throwable $exception): never
    {
        http_response_code(500);
        require BASE_PATH . '/views/errors/debug.php';
        exit;
    }
}

// ----------------------------------------------------------------
// Human-readable time ("3 hours ago")
// ----------------------------------------------------------------
if (!function_exists('ago')) {
    function ago(?string $datetime): string
    {
        if ($datetime === null || $datetime === '') {
            return '—';
        }

        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }

        $diff   = time() - $ts;
        $future = $diff < 0;
        $diff   = abs($diff);

        $units = [
            ['s' => 60,          'key' => 'time.seconds_ago'],
            ['s' => 60,          'key' => 'time.minutes_ago'],
            ['s' => 24,          'key' => 'time.hours_ago'],
            ['s' => 7,           'key' => 'time.days_ago'],
            ['s' => 4.34524,     'key' => 'time.weeks_ago'],
            ['s' => 12,          'key' => 'time.months_ago'],
            ['s' => PHP_INT_MAX, 'key' => 'time.years_ago'],
        ];

        $value    = $diff;
        $selected = $units[0];
        foreach ($units as $unit) {
            if ($value < $unit['s'] || $unit['s'] === PHP_INT_MAX) {
                $selected = $unit;
                break;
            }
            $value /= $unit['s'];
        }

        $n = (int) floor($value);
        if ($n < 1) {
            $n = 1;
        }

        $phrase = t($selected['key'], ['n' => (string) $n]);
        return $future ? 'in ' . $phrase : $phrase;
    }
}
