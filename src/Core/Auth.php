<?php

declare(strict_types=1);

namespace App\Core;

use App\Repositories\UserRepository;

/**
 * Auth
 * =========================================================
 * Authentication facade.
 *
 * The session stores ONLY the user id. Everything else (role,
 * name, permissions) is rebuilt from the database on each
 * request, so a role change or a disabled account takes effect
 * on the very next page load.
 *
 * Session ID is regenerated on login (prevents session fixation)
 * and on logout (fully clears the session).
 *
 * Usage:
 *   Auth::attempt('admin', 'secret');    // bool
 *   Auth::check();                       // bool
 *   Auth::id();                          // ?int
 *   Auth::user();                        // ?array (full row + role info)
 *   Auth::role();                        // ?string (role code)
 *   Auth::login($userId);                // manual (used internally by attempt)
 *   Auth::logout();
 * =========================================================
 */
final class Auth
{
    /** Session key for the authenticated user id. */
    private const SESSION_KEY = '_auth_user_id';

    /** Cached user row for the current request. */
    private static ?array $cachedUser = null;

    /** Flag so we only hit the DB once per request. */
    private static bool $loaded = false;

    /** User repository (lazy). */
    private static ?UserRepository $repo = null;

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * Is a user currently authenticated?
     */
    public static function check(): bool
    {
        return self::id() !== null && self::user() !== null;
    }

    /**
     * Return the authenticated user's id, or null.
     */
    public static function id(): ?int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $id = $_SESSION[self::SESSION_KEY] ?? null;
        return is_int($id) && $id > 0 ? $id : null;
    }

    /**
     * Return the full user row (with role info) for the current session.
     * Returns null if not logged in or the user no longer exists/is deleted.
     *
     * @return array<string,mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$cachedUser;
        }
        self::$loaded = true;

        $id = self::id();
        if ($id === null) {
            return self::$cachedUser = null;
        }

        $user = self::repo()->findByIdWithRole($id);
        if ($user === null || (int) ($user['is_active'] ?? 0) !== 1) {
            // User was deleted, soft-deleted, or deactivated since login — force logout.
            self::logout();
            return self::$cachedUser = null;
        }

        return self::$cachedUser = $user;
    }

    /**
     * Return the current user's role code (e.g. 'admin').
     */
    public static function role(): ?string
    {
        $user = self::user();
        return $user !== null ? (string) ($user['role_code'] ?? '') : null;
    }

    /**
     * Return the current user's id if active, else null.
     * (Convenience; identical to id() but reads better in some contexts.)
     */
    public static function userId(): ?int
    {
        return self::id();
    }

    /**
     * Convenience: does the current user have the given permission?
     * Delegates to Rbac.
     */
    public static function can(string $permission): bool
    {
        $id = self::id();
        return $id !== null && Rbac::userCan($id, $permission);
    }

    // -----------------------------------------------------------------
    // Writes
    // -----------------------------------------------------------------

    /**
     * Attempt to log a user in with username + plaintext password.
     *
     * This method performs ONLY the credential check and session setup.
     * Rate limiting, audit logging, and account-state checks belong in
     * AuthService — this method is safe to call from anywhere.
     *
     * @return array<string,mixed>|null  The authenticated user row, or null.
     */
    public static function attempt(string $username, string $password): ?array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            return null;
        }

        $row = self::repo()->findByUsernameWithRole($username);
        if ($row === null) {
            // No such user — do a dummy verify so timing doesn't leak.
            password_verify($password, '$2y$12$0000000000000000000000000000000000000000000000000000');
            return null;
        }

        if (!self::repo()->verifyPassword($password, (string) $row['password_hash'])) {
            return null;
        }

        $userId = (int) $row['id'];
        self::login($userId);

        return $row;
    }

    /**
     * Log a user in by id. Rotates the session id and clears caches.
     */
    public static function login(int $userId): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new \RuntimeException('Cannot log in: session not started.');
        }

        // Session fixation defense: new session id, delete old session file.
        session_regenerate_id(true);

        $_SESSION[self::SESSION_KEY] = $userId;

        // Reset per-request caches.
        self::$loaded     = false;
        self::$cachedUser = null;

        // Clear permission caches so they're rebuilt for the new user.
        Rbac::flush();
    }

    /**
     * Log the current user out and destroy the session.
     */
    public static function logout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        // Unset the auth key
        unset($_SESSION[self::SESSION_KEY]);

        // Clear everything from the session (flash, csrf, old, lang, etc.)
        $_SESSION = [];

        // Delete the session cookie
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?: '/',
                    'domain'   => $params['domain'] ?: '',
                    'secure'   => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        // Regenerate the id one more time so any lingering client
        // session file points to a fresh empty session.
        session_regenerate_id(true);

        // Reset caches
        self::$loaded     = false;
        self::$cachedUser = null;
        Rbac::flush();
    }

    /**
     * Force a reload of the cached user on the next call to user().
     * Useful after updating the current user's own profile.
     */
    public static function refresh(): void
    {
        self::$loaded     = false;
        self::$cachedUser = null;
    }

    // -----------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------

    private static function repo(): UserRepository
    {
        if (self::$repo === null) {
            self::$repo = new UserRepository(Database::instance());
        }
        return self::$repo;
    }
}
