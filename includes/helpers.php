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
     * Usage:
     *   db()->fetchAll('SELECT * FROM rooms');
     *   db()->fetchOne('SELECT * FROM guests WHERE id = ?', [$id]);
     *   db()->insert('INSERT INTO ...', [...]);
     *   db()->transaction(function ($db) { ... });
     */
    function db(): \App\Core\Database
    {
        static $dbConfig = null;

        if ($dbConfig === null) {
            $dbConfig = (array) config('db', []);
        }

        return \App\Core\Database::instance($dbConfig);
    }
}
