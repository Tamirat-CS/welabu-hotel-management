<?php

declare(strict_types=1);

/**
 * includes/middleware.php
 * =========================================================
 * Thin procedural wrappers around App\Middleware\AuthMiddleware.
 *
 * Loaded by public/index.php. Lets route handlers write:
 *   require_auth();
 *   require_permission('reservations.create');
 * instead of the fully-qualified class name.
 * =========================================================
 */

use App\Middleware\AuthMiddleware;

if (!function_exists('require_auth')) {
    function require_auth(): void
    {
        AuthMiddleware::requireAuth();
    }
}

if (!function_exists('require_permission')) {
    function require_permission(string $permission): void
    {
        AuthMiddleware::requirePermission($permission);
    }
}

if (!function_exists('require_any_permission')) {
    /**
     * @param array<int,string> $permissions
     */
    function require_any_permission(array $permissions): void
    {
        AuthMiddleware::requireAnyPermission($permissions);
    }
}

if (!function_exists('require_role')) {
    function require_role(string $roleCode): void
    {
        AuthMiddleware::requireRole($roleCode);
    }
}

if (!function_exists('redirect_if_authenticated')) {
    function redirect_if_authenticated(string $to = '/dashboard'): void
    {
        AuthMiddleware::redirectIfAuthenticated($to);
    }
}
