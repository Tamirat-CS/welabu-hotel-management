<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Env
 *
 * Minimal .env file loader.
 *
 * Why we wrote our own instead of using vlucas/phpdotenv:
 *  - One less Composer dependency
 *  - Educational: you see exactly how .env parsing works
 *  - Small enough to audit in 2 minutes
 *
 * Format supported:
 *   KEY=value
 *   KEY="value with spaces"
 *   KEY='single quoted'
 *   # comment lines and blank lines are ignored
 *
 * Values are cast to sensible types:
 *   true / false  -> bool
 *   null          -> null
 *   (numeric)     -> int or float
 *   "quoted"      -> string
 */
final class Env
{
    /** @var array<string, mixed> */
    private static array $values = [];

    private static bool $loaded = false;

    /**
     * Load and parse a .env file if present (optional in cloud/container deployments
     * where variables are supplied via process environment).
     * Calling twice does nothing (idempotent).
     */
    public static function load(string $path): void
    {
        if (self::$loaded) {
            return;
        }

        if (!is_file($path) || !is_readable($path)) {
            // In public cloud hosts (Render/Railway/Docker), OS env vars replace .env
            self::$loaded = true;
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new \RuntimeException("Failed to read env file: {$path}");
        }

        foreach ($lines as $line) {
            $line = trim($line);

            // Skip comments and empty lines
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // Must contain '='
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }

            $key   = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));

            if ($key === '') {
                continue;
            }

            self::$values[$key] = self::cast($value);
        }

        self::$loaded = true;
    }

    /**
     * Get an env value. Checks OS/process env first (cloud/public host),
     * then loaded .env values, then $default.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $sys = getenv($key);
        if ($sys !== false) {
            return self::cast((string) $sys);
        }
        if (array_key_exists($key, $_ENV)) {
            return is_string($_ENV[$key]) ? self::cast($_ENV[$key]) : $_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER) && is_string($_SERVER[$key])) {
            return self::cast($_SERVER[$key]);
        }

        return self::$values[$key] ?? $default;
    }

    /**
     * Get a value and require it to exist.
     * Throws if missing or empty string.
     */
    public static function required(string $key): mixed
    {
        $val = self::get($key, null);
        if ($val === null || $val === '') {
            throw new \RuntimeException("Required env var missing: {$key}");
        }
        return $val;
    }

    /**
     * Type-cast a raw string from .env into a PHP value.
     */
    private static function cast(string $value): mixed
    {
        // Strip surrounding quotes (" or ')
        $len = strlen($value);
        if ($len >= 2) {
            $first = $value[0];
            $last  = $value[$len - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                return substr($value, 1, $len - 2);
            }
        }

        return match (strtolower($value)) {
            'true',  '(true)'  => true,
            'false', '(false)' => false,
            'null',  '(null)'  => null,
            'empty', '(empty)' => '',
            default            => self::castScalar($value),
        };
    }

    /**
     * Cast numeric strings to int/float, leave others (and leading-zero strings like phones/accounts) as strings.
     */
    private static function castScalar(string $value): mixed
    {
        if (is_numeric($value)) {
            if (strlen($value) > 1 && $value[0] === '0' && $value[1] !== '.') {
                return $value;
            }
            return str_contains($value, '.') ? (float)$value : (int)$value;
        }
        return $value;
    }
}
