<?php

declare(strict_types=1);

use App\Core\Translator;

/**
 * includes/helpers.php
 * =========================================================
 * Global helper functions used throughout views and controllers.
 *
 * Thin, safe wrappers so views stay short and secure:
 *   t()        - translate a key
 *   e()        - escape output for HTML (XSS protection)
 *   lang()     - current language code
 *   lang_dir() - current language text direction
 *   url()      - build an absolute URL to a path
 *   asset()    - URL to a file in /public/assets/
 *   redirect() - HTTP redirect + exit
 *   config()   - read a config value by dotted key
 *   flash()    - set / get one-time session messages
 *   old()      - repopulate form values after a failed submit
 *   db()       - database singleton shortcut
 *   csrf_token() / csrf_field() / verify_csrf() - CSRF protection
 * =========================================================
 */

// ----------------------------------------------------------------
// Configuration cache
// ----------------------------------------------------------------
if (!function_exists('config')) {
    /**
     * Read a config value by dotted key: config('app.name')
     * Returns $default if not found.
     */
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
// Localization
// ----------------------------------------------------------------
if (!function_exists('t')) {
    /**
     * Translate a key. Supports :placeholder replacement.
     *
     * t('auth.login')                            -> "Login" / "ግባ" / "Seeni"
     * t('auth.login_success', ['name'=>'Sara'])  -> "Welcome back, Sara!"
     *
     * @param array<string,scalar> $replace
     */
    function t(string $key, array $replace = []): string
    {
        return Translator::t($key, $replace);
    }
}

if (!function_exists('lang')) {
    /**
     * Current language code (e.g. 'en', 'am', 'om').
     */
    function lang(): string
    {
        return Translator::current();
    }
}

if (!function_exists('lang_dir')) {
    /**
     * Text direction for the current language: 'ltr' or 'rtl'.
     */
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
     * ALWAYS use this when echoing user-provided or DB-provided text.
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
    /**
     * Build a full URL to a path inside the app.
     * url('/login') -> http://localhost/hotel_management/login
     */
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
    /**
     * URL to a file under public/assets/.
     * asset('css/app.css') -> http://.../assets/css/app.css
     */
    function asset(string $path): string
    {
        return url('assets/' . ltrim($path, '/'));
    }
}

// ----------------------------------------------------------------
// Navigation
// ----------------------------------------------------------------
if (!function_exists('redirect')) {
    /**
     * Redirect and terminate. Never returns.
     */
    function redirect(string $path, int $status = 302): never
    {
        $target = preg_match('#^https?://#i', $path) ? $path : url($path);

        if (!headers_sent()) {
            header('Location: ' . $target, true, $status);
        }

        exit;
    }
}

// ----------------------------------------------------------------
// Flash messages (one-time session messages)
// ----------------------------------------------------------------
if (!function_exists('flash')) {
    /**
     * Set or get a flash message.
     *   flash('success', 'Guest saved.');    // set
     *   $msg = flash('success');             // get + clear
     */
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
// Form old input (after a validation error)
// ----------------------------------------------------------------
if (!function_exists('old')) {
    /**
     * Retrieve a previously-submitted value from the session.
     */
    function old(string $key, mixed $default = ''): mixed
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return $default;
        }

        return $_SESSION['_old'][$key] ?? $default;
    }
}

if (!function_exists('store_old')) {
    /**
     * Save the current POST data as "old" for the next request.
     * Password fields are excluded automatically.
     *
     * @param array<string,mixed> $data
     */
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
    /**
     * Get the current CSRF token, generating one if needed.
     */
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
    /**
     * Output a hidden CSRF input for a form.
     */
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('verify_csrf')) {
    /**
     * Verify a submitted CSRF token. Returns true if valid.
     * Uses hash_equals to prevent timing attacks.
     */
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
    /**
     * Shortcut to the Database singleton.
     *
     * The Database class loads config itself on first call,
     * so this helper just forwards to the singleton. No
     * initialization-order dependencies.
     *
     * Usage:
     *   db()->fetchAll('SELECT * FROM rooms');
     *   db()->fetchOne('SELECT * FROM guests WHERE id = ?', [$id]);
     *   db()->insert('INSERT INTO ...', [...]);
     *   db()->transaction(function ($db) { ... });
     */
    function db(): \App\Core\Database
    {
        return \App\Core\Database::instance();
    }
}

// ----------------------------------------------------------------
// Auth service accessor
// ----------------------------------------------------------------
if (!function_exists('auth_service')) {
    /**
     * Return an AuthService instance.
     */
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
    /**
     * Render an error page and terminate the request.
     *
     * Usage:
     *   error_page(403);
     *   error_page(404);
     *   error_page(500);
     *   error_page(500, ['exception' => $e]);   // renders debug page in dev
     *
     * @param array<string,mixed> $context
     */
    function error_page(int $code, array $context = []): never
    {
        http_response_code($code);

        // In debug mode, prefer the debug view when an exception is provided.
        if (config('app.debug') && isset($context['exception'])) {
            /** @var \Throwable $exception */
            $exception = $context['exception'];
            require BASE_PATH . '/views/errors/debug.php';
            exit;
        }

        // Pick the view file for this code; fall back to 500.
        $file = BASE_PATH . '/views/errors/' . $code . '.php';
        if (!is_file($file)) {
            $file = BASE_PATH . '/views/errors/500.php';
        }

        require $file;
        exit;
    }
}

if (!function_exists('error_page_debug')) {
    /**
     * Force-render the debug error view (used by index.php's catch block).
     */
    function error_page_debug(\Throwable $exception): never
    {
        http_response_code(500);
        require BASE_PATH . '/views/errors/debug.php';
        exit;
    }
}

// ----------------------------------------------------------------
// Current request path (with base prefix stripped)
// ----------------------------------------------------------------
if (!function_exists('current_path')) {
    /**
     * Return the current request URI with the app's base path removed
     * and any query string preserved.
     *
     * Example (dev): request to /hotel_management/dashboard?x=1
     *   -> '/dashboard?x=1'
     *
     * In production (app at domain root): request to /dashboard?x=1
     *   -> '/dashboard?x=1'
     *
     * Use this anywhere you need to remember or redirect to
     * "the current page" — never use $_SERVER['REQUEST_URI'] directly.
     */
    function current_path(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        // Same base-prefix logic as public/index.php
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $publicBase = rtrim(dirname($scriptName), '/');

        $appBase = $publicBase;
        $pos = strrpos($appBase, '/');
        if ($pos !== false && $pos > 0) {
            $appBase = substr($appBase, 0, $pos);
        }

        $pathOnly = parse_url($uri, PHP_URL_PATH) ?: '/';
        $query    = parse_url($uri, PHP_URL_QUERY);

        foreach ([$publicBase, $appBase] as $prefix) {
            if ($prefix !== '' && $prefix !== '/' && str_starts_with($pathOnly, $prefix)) {
                $pathOnly = substr($pathOnly, strlen($prefix));
                break;
            }
        }

        $pathOnly = '/' . ltrim($pathOnly, '/');

        return $pathOnly . ($query !== null ? '?' . $query : '');
    }
}

// ----------------------------------------------------------------
// Human-readable time ("3 hours ago")
// ----------------------------------------------------------------
if (!function_exists('ago')) {
    /**
     * Convert a datetime string into a short, human-readable
     * "time ago" phrase in the user's language.
     *
     * Examples:
     *   ago('2026-10-09 14:00:00') -> "3 hours ago"
     *   ago('2026-10-09 14:00:00') -> "3 ሰዓት በፊት"  (Amharic)
     *   ago('2026-10-09 14:00:00') -> "Sa'aatii 3 dura"  (Oromo)
     *
     * Falls back to the raw date if the string is empty or invalid.
     */
    function ago(?string $datetime): string
    {
        if ($datetime === null || $datetime === '') {
            return '—';
        }

        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }

        $diff = time() - $ts;
        $future = $diff < 0;
        $diff = abs($diff);

        $units = [
            ['s' => 60,           'key' => 'time.seconds_ago'],
            ['s' => 60,           'key' => 'time.minutes_ago'],
            ['s' => 24,           'key' => 'time.hours_ago'],
            ['s' => 7,            'key' => 'time.days_ago'],
            ['s' => 4.34524,      'key' => 'time.weeks_ago'],
            ['s' => 12,           'key' => 'time.months_ago'],
            ['s' => PHP_INT_MAX,  'key' => 'time.years_ago'],
        ];

        $value = $diff;
        $selected = $units[0];
        foreach ($units as $unit) {
            if ($value < $unit['s'] * 60 || $unit['s'] === PHP_INT_MAX) {
                $selected = $unit;
                break;
            }
            $value /= $unit['s'];
        }

        // Round down to integer (except for very short durations)
        $n = (int) floor($value);
        if ($n < 1) { $n = 1; }

        $phrase = t($selected['key'], ['n' => (string) $n]);
        return $future ? 'in ' . $phrase : $phrase;
    }
}
