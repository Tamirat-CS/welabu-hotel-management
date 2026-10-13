<?php

declare(strict_types=1);

/**
 * includes/autoload.php
 * =========================================================
 * PSR-4-ish autoloader that maps the App\* namespace to src/.
 *
 * Examples:
 *   App\Core\Env               -> src/Core/Env.php
 *   App\Core\Database          -> src/Core/Database.php
 *   App\Core\Translator        -> src/Core/Translator.php
 *   App\Services\GuestService  -> src/Services/GuestService.php
 *   App\Repositories\UserRepo  -> src/Repositories/UserRepo.php
 *   App\Exceptions\Anything    -> src/Exceptions/Anything.php
 *   App\Middleware\Anything    -> src/Middleware/Anything.php
 *   App\Support\Anything       -> src/Support/Anything.php
 *   App\Models\Anything        -> src/Models/Anything.php
 *   App\Controllers\Anything   -> src/Controllers/Anything.php
 *
 * Also loads App\* classes outside src/ if a matching file exists
 * (see includes/autoload_middleware.php for that path). Right now
 * every App\ class lives under src/.
 *
 * When we introduce Composer in a later phase, this file will be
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
