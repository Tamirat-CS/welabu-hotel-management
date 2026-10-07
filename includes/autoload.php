<?php

declare(strict_types=1);

/**
 * includes/autoload.php
 * =========================================================
 * Minimal PSR-4-style autoloader.
 *
 * Maps namespace prefixes to directories:
 *   App\Core\Env          -> src/Core/Env.php
 *   App\Core\Translator   -> src/Core/Translator.php
 *   App\Controllers\X     -> src/Controllers/X.php
 *   App\Services\X        -> src/Services/X.php
 *   App\Repositories\X    -> src/Repositories/X.php
 *   App\Models\X          -> src/Models/X.php
 *
 * When we introduce Composer in a later phase, this file is
 * replaced by vendor/autoload.php with the same interface.
 * =========================================================
 */

spl_autoload_register(static function (string $class): void {
    // Only handle our own namespace
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    // Strip prefix and convert backslashes to slashes
    $relative = substr($class, strlen($prefix));
    $relative = str_replace('\\', '/', $relative);

    // App\Core\Env -> src/Core/Env.php
    $file = dirname(__DIR__) . '/src/' . $relative . '.php';

    if (is_file($file)) {
        require $file;
    }
});
