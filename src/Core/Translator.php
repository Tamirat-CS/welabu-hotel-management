<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Translator
 * =========================================================
 * Resolves the active language, loads its translation file,
 * and provides string lookup with fallback.
 *
 * Priority order for resolving the language:
 *   1. ?lang=xx in the URL (for explicit override / testing)
 *   2. $_SESSION['lang']
 *   3. $_COOKIE['lang']
 *   4. HTTP Accept-Language header
 *   5. Configured default (config['default_language'])
 *
 * Usage:
 *   Translator::boot($config);           // call once at bootstrap
 *   echo Translator::t('auth.login');    // "Login"
 *   echo Translator::t('auth.login_success', ['name' => 'Sara']);
 *
 * Storage:
 *   UI strings live in translations/<lang>.php (PHP arrays).
 *   Business data (hotel name, service names) is NOT translated here;
 *   that comes from the database with its own translation tables.
 * =========================================================
 */
final class Translator
{
    /** Current language code, e.g. 'en'. */
    private static string $current = 'en';

    /** Fallback language code, e.g. 'en'. */
    private static string $fallback = 'en';

    /** The active translation array for $current. @var array<string,string> */
    private static array $strings = [];

    /** The fallback translation array for $fallback. @var array<string,string> */
    private static array $fallbackStrings = [];

    /** Full config languages block. @var array<string,array<string,mixed>> */
    private static array $languages = [];

    /** Path to translations folder. */
    private static string $translationsPath = '';

    /** True once boot() has run. */
    private static bool $booted = false;

    /** Cookie name for language preference. */
    private const COOKIE_NAME = 'ethio_hms_lang';

    /** Cookie lifetime (seconds). 1 year. */
    private const COOKIE_LIFETIME = 31536000;

    /**
     * Boot the translator with the app config.
     * Must be called once, early in the request lifecycle.
     *
     * @param array<string,mixed> $config Full config from config/config.php
     */
    public static function boot(array $config): void
    {
        if (self::$booted) {
            return;
        }

        self::$languages        = $config['languages'] ?? [];
        self::$fallback         = (string) ($config['default_language'] ?? 'en');
        self::$translationsPath = rtrim((string) ($config['app']['root'] ?? ''), '/\\') . '/translations';

        // Resolve which language to use
        self::$current = self::resolveLanguage(self::$fallback);

        // Load both current and fallback translation files
        self::$strings         = self::loadFile(self::$current);
        self::$fallbackStrings = self::$current === self::$fallback
            ? self::$strings
            : self::loadFile(self::$fallback);

        self::$booted = true;
    }

    /**
     * Translate a key. Supports :placeholder replacement.
     *
     * Fallback chain:
     *   current language -> fallback (en) -> the key itself
     *
     * @param string                $key     e.g. 'auth.login'
     * @param array<string,scalar>  $replace e.g. ['name' => 'Sara']
     */
    public static function t(string $key, array $replace = []): string
    {
        $value = self::$strings[$key]
            ?? self::$fallbackStrings[$key]
            ?? $key;

        return self::interpolate((string) $value, $replace);
    }

    /**
     * Check if a key exists in the current language.
     */
    public static function has(string $key): bool
    {
        return isset(self::$strings[$key]) || isset(self::$fallbackStrings[$key]);
    }

    /**
     * Get the current language code.
     */
    public static function current(): string
    {
        return self::$current;
    }

    /**
     * Get the fallback language code.
     */
    public static function fallback(): string
    {
        return self::$fallback;
    }

    /**
     * Change the active language at runtime.
     * Persists to session + cookie.
     * Returns true on success, false if the code is not supported.
     */
    public static function setLanguage(string $code): bool
    {
        if (!self::isSupported($code)) {
            return false;
        }

        self::$current = $code;
        self::$strings = self::loadFile($code);

        // Persist
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['lang'] = $code;
        }

        self::setCookie($code);

        return true;
    }

    /**
     * Persist the current choice in a cookie (called separately
     * so it can also be invoked after login).
     */
    public static function remember(): void
    {
        self::setCookie(self::$current);
    }

    /**
     * Is a language code in the supported list?
     */
    public static function isSupported(string $code): bool
    {
        return isset(self::$languages[$code]);
    }

    /**
     * Return the full languages config block.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function languages(): array
    {
        return self::$languages;
    }

    /**
     * Return just the current language's metadata.
     *
     * @return array<string,mixed>
     */
    public static function currentMeta(): array
    {
        return self::$languages[self::$current] ?? [];
    }

    /**
     * Return the text direction ('ltr' or 'rtl') for the current language.
     */
    public static function direction(): string
    {
        return (string) (self::$languages[self::$current]['dir'] ?? 'ltr');
    }

    /**
     * Get the value of the language cookie, if any.
     */
    public static function cookieName(): string
    {
        return self::COOKIE_NAME;
    }

    // -----------------------------------------------------------------
    // Internal helpers
    // -----------------------------------------------------------------

    /**
     * Determine which language should be used for this request.
     */
    private static function resolveLanguage(string $default): string
    {
        // 1. Explicit URL override (?lang=xx) — highest priority
        if (!empty($_GET['lang']) && is_string($_GET['lang'])) {
            $code = strtolower(trim($_GET['lang']));
            if (self::isSupported($code)) {
                return $code;
            }
        }

        // 2. Session
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['lang']) && is_string($_SESSION['lang'])) {
            $code = strtolower(trim($_SESSION['lang']));
            if (self::isSupported($code)) {
                return $code;
            }
        }

        // 3. Cookie
        if (!empty($_COOKIE[self::COOKIE_NAME]) && is_string($_COOKIE[self::COOKIE_NAME])) {
            $code = strtolower(trim($_COOKIE[self::COOKIE_NAME]));
            if (self::isSupported($code)) {
                return $code;
            }
        }

        // 4. Accept-Language header (best-effort)
        $fromHeader = self::fromAcceptLanguage();
        if ($fromHeader !== null) {
            return $fromHeader;
        }

        // 5. Configured default
        return self::isSupported($default) ? $default : 'en';
    }

    /**
     * Parse Accept-Language header and return the first supported code.
     * Example header: "am,en-US;q=0.9,en;q=0.8"
     */
    private static function fromAcceptLanguage(): ?string
    {
        $header = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
        if (!is_string($header) || $header === '') {
            return null;
        }

        foreach (explode(',', $header) as $part) {
            $code = strtolower(trim(explode(';', $part)[0]));
            // Try exact match first (e.g. "am")
            if (self::isSupported($code)) {
                return $code;
            }
            // Try base code before the dash (e.g. "en-US" -> "en")
            if (str_contains($code, '-')) {
                $base = substr($code, 0, strpos($code, '-'));
                if (self::isSupported($base)) {
                    return $base;
                }
            }
        }

        return null;
    }

    /**
     * Load a translation file and return its array.
     * Returns empty array on failure (never throws — fallback logic handles it).
     *
     * @return array<string,string>
     */
    private static function loadFile(string $code): array
    {
        $meta = self::$languages[$code] ?? null;
        if ($meta === null) {
            return [];
        }

        $file = self::$translationsPath . '/' . (string) ($meta['file'] ?? ($code . '.php'));

        if (!is_file($file) || !is_readable($file)) {
            return [];
        }

        /** @var mixed $data */
        $data = require $file;

        return is_array($data) ? $data : [];
    }

    /**
     * Replace :placeholder tokens with values from $replace.
     * Example: interpolate('Welcome, :name!', ['name' => 'Sara']) -> 'Welcome, Sara!'
     *
     * @param array<string,scalar> $replace
     */
    private static function interpolate(string $string, array $replace): string
    {
        if ($replace === []) {
            return $string;
        }

        $pairs = [];
        foreach ($replace as $k => $v) {
            if (is_scalar($v)) {
                $pairs[':' . $k] = (string) $v;
            }
        }

        return strtr($string, $pairs);
    }

    /**
     * Set the language cookie with sane flags.
     * Secure flag mirrors the session config so HTTP dev still works.
     */
    private static function setCookie(string $code): void
    {
        if (headers_sent()) {
            return;
        }

        // Detect HTTPS. In dev we won't have it, in production we will.
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');

        setcookie(
            self::COOKIE_NAME,
            $code,
            [
                'expires'  => time() + self::COOKIE_LIFETIME,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => false, // the language selector reads it client-side in some UIs
                'samesite' => 'Lax',
            ]
        );

        // Also reflect in superglobal so this request sees it
        $_COOKIE[self::COOKIE_NAME] = $code;
    }
}
