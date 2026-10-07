<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Rbac;

/**
 * AuthMiddleware
 * =========================================================
 * Route guards.
 *
 * Usage (at the top of a route handler):
 *   requireAuth();                              // any logged-in user
 *   requirePermission('reservations.create');   // specific permission
 *   requireRole('admin');                       // specific role
 *
 * All guards terminate the request (redirect/403/exit) if
 * the check fails. They never return normally when the check
 * is negative.
 *
 * The "intended URL" is stored WITHOUT the app's base path
 * prefix (e.g. `/dashboard`, not `/hotel_management/dashboard`),
 * so that after login `redirect($intended)` produces the correct
 * final URL without duplicating the base prefix.
 * =========================================================
 */
final class AuthMiddleware
{
    /**
     * Require an authenticated user. Redirects to /login if not.
     * Remembers the attempted URL so we can return there after login.
     */
    public static function requireAuth(): void
    {
        if (Auth::check()) {
            return;
        }

        self::rememberIntendedUrl();

        flash('warning', t('auth.required'));
        redirect('/login');
    }

    /**
     * Require a specific permission. Redirects to /login if not
     * authenticated; renders 403 if authenticated but not permitted.
     */
    public static function requirePermission(string $permission): void
    {
        if (!Auth::check()) {
            self::rememberIntendedUrl();
            flash('warning', t('auth.required'));
            redirect('/login');
        }

        if (!Auth::can($permission)) {
            self::render403();
        }
    }

    /**
     * Require one of the listed permissions (any-of).
     *
     * @param array<int,string> $permissions
     */
    public static function requireAnyPermission(array $permissions): void
    {
        if (!Auth::check()) {
            self::rememberIntendedUrl();
            flash('warning', t('auth.required'));
            redirect('/login');
        }

        $id = Auth::id();
        if ($id === null || !Rbac::userCanAny($id, $permissions)) {
            self::render403();
        }
    }

    /**
     * Require a specific role by code.
     */
    public static function requireRole(string $roleCode): void
    {
        if (!Auth::check()) {
            self::rememberIntendedUrl();
            flash('warning', t('auth.required'));
            redirect('/login');
        }

        if (Auth::role() !== $roleCode && !Rbac::isSuperAdmin((int) Auth::id())) {
            self::render403();
        }
    }

    /**
     * Redirect an already-authenticated user away from guest-only pages
     * (like /login). By default, sends them to /dashboard.
     */
    public static function redirectIfAuthenticated(string $to = '/dashboard'): void
    {
        if (Auth::check()) {
            redirect($to);
        }
    }

    /**
     * Render the 403 page and terminate.
     */
    public static function render403(): never
    {
        error_page(403);
    }

    // -----------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------

    /**
     * Save the current GET request path (base-prefix stripped) so that
     * after login the user is returned to where they were trying to go.
     *
     * We only remember GET requests — for POSTs, redirecting back to the
     * same URL would just 405 or fail; better to send them to /dashboard.
     *
     * IMPORTANT: We compute the path ourselves rather than using
     * $_SERVER['REQUEST_URI'], because REQUEST_URI still includes the
     * deployment base path (e.g. `/hotel_management/dashboard`). If we
     * stored that, the post-login redirect() would prepend the base
     * again, producing `/hotel_management/hotel_management/dashboard`.
     */
    private static function rememberIntendedUrl(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return;
        }

        $_SESSION['_intended_url'] = self::currentAppPath();
    }

    /**
     * Compute the current request path with the app base prefix removed,
     * query string preserved.
     *
     * Examples (dev, base = /hotel_management):
     *   /hotel_management/dashboard      -> /dashboard
     *   /hotel_management/dashboard?x=1  -> /dashboard?x=1
     *   /hotel_management/               -> /
     *
     * Production (app at domain root):
     *   /dashboard      -> /dashboard
     *   /               -> /
     */
    private static function currentAppPath(): string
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

        // Strip longest prefix first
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
