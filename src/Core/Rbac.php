<?php

declare(strict_types=1);

namespace App\Core;

use App\Repositories\RoleRepository;

/**
 * Rbac
 * =========================================================
 * Role-Based Access Control engine.
 *
 * Central authority for "can this user do X?"
 *
 * Usage:
 *   Rbac::userCan($userId, 'reservations.create')      // bool
 *   Rbac::userCanAny($userId, ['rooms.update', 'rooms.create'])
 *   Rbac::userCanAll($userId, ['invoices.view', 'invoices.generate'])
 *   Rbac::roleCan($roleCode, 'payments.create')
 *   Rbac::permissionsForUser($userId)                 // array of codes
 *
 * Behavior:
 *   - A user with role code `admin` is a superadmin: every check passes.
 *   - Permission codes are cached per user id for the duration of the request.
 *   - Cache is flushed by Auth::login() and Auth::logout().
 * =========================================================
 */
final class Rbac
{
    /** Superadmin role code — bypasses all checks. */
    private const SUPERADMIN_ROLE = 'admin';

    /**
     * Cache of permission sets, keyed by user id.
     *
     * @var array<int,array<int,string>>
     */
    private static array $userPermissionsCache = [];

    /**
     * Cache of superadmin flags, keyed by user id.
     *
     * @var array<int,bool>
     */
    private static array $superAdminCache = [];

    /**
     * Cache of permission sets, keyed by role code.
     *
     * @var array<string,array<int,string>>
     */
    private static array $rolePermissionsCache = [];

    /**
     * Role repository (lazy-initialized).
     */
    private static ?RoleRepository $roleRepo = null;

    /**
     * Flush all caches. Called after login/logout so a new user
     * in the same session doesn't see stale permissions.
     */
    public static function flush(): void
    {
        self::$userPermissionsCache = [];
        self::$superAdminCache      = [];
        self::$rolePermissionsCache = [];
    }

    // -----------------------------------------------------------------
    // User-level checks
    // -----------------------------------------------------------------

    /**
     * Does the given user have the given permission?
     */
    public static function userCan(int $userId, string $permission): bool
    {
        if ($userId <= 0 || $permission === '') {
            return false;
        }

        if (self::isSuperAdmin($userId)) {
            return true;
        }

        return in_array($permission, self::permissionsForUser($userId), true);
    }

    /**
     * Does the given user have ANY of the listed permissions?
     *
     * @param array<int,string> $permissions
     */
    public static function userCanAny(int $userId, array $permissions): bool
    {
        foreach ($permissions as $p) {
            if (self::userCan($userId, $p)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Does the given user have ALL of the listed permissions?
     *
     * @param array<int,string> $permissions
     */
    public static function userCanAll(int $userId, array $permissions): bool
    {
        if ($permissions === []) {
            return true;
        }
        foreach ($permissions as $p) {
            if (!self::userCan($userId, $p)) {
                return false;
            }
        }
        return true;
    }

    // -----------------------------------------------------------------
    // Role-level checks
    // -----------------------------------------------------------------

    /**
     * Does the given role code have the given permission?
     * Useful when you don't have a user context (e.g. admin preview).
     */
    public static function roleCan(string $roleCode, string $permission): bool
    {
        if ($roleCode === '' || $permission === '') {
            return false;
        }

        if ($roleCode === self::SUPERADMIN_ROLE) {
            return true;
        }

        return in_array($permission, self::permissionsForRole($roleCode), true);
    }

    // -----------------------------------------------------------------
    // Data accessors
    // -----------------------------------------------------------------

    /**
     * Return all permission codes for a given user id.
     * Result is cached for the request.
     *
     * @return array<int,string>
     */
    public static function permissionsForUser(int $userId): array
    {
        if (isset(self::$userPermissionsCache[$userId])) {
            return self::$userPermissionsCache[$userId];
        }

        $roleCode = self::roleCodeForUser($userId);
        if ($roleCode === null) {
            return self::$userPermissionsCache[$userId] = [];
        }

        if ($roleCode === self::SUPERADMIN_ROLE) {
            // Superadmin implicitly has all permissions.
            // We return an empty array because userCan() short-circuits
            // via isSuperAdmin() — but callers who use this method directly
            // get an explicit list for display purposes.
            $codes = self::allPermissionCodes();
            return self::$userPermissionsCache[$userId] = $codes;
        }

        $role = self::roleRepo()->findByCode($roleCode);
        if ($role === null) {
            return self::$userPermissionsCache[$userId] = [];
        }

        $codes = self::roleRepo()->permissionsFor((int) $role['id']);

        return self::$userPermissionsCache[$userId] = $codes;
    }

    /**
     * Return all permission codes for a role code.
     *
     * @return array<int,string>
     */
    public static function permissionsForRole(string $roleCode): array
    {
        if (isset(self::$rolePermissionsCache[$roleCode])) {
            return self::$rolePermissionsCache[$roleCode];
        }

        if ($roleCode === self::SUPERADMIN_ROLE) {
            return self::$rolePermissionsCache[$roleCode] = self::allPermissionCodes();
        }

        $role = self::roleRepo()->findByCode($roleCode);
        if ($role === null) {
            return self::$rolePermissionsCache[$roleCode] = [];
        }

        $codes = self::roleRepo()->permissionsFor((int) $role['id']);

        return self::$rolePermissionsCache[$roleCode] = $codes;
    }

    /**
     * Check whether a user is a superadmin.
     */
    public static function isSuperAdmin(int $userId): bool
    {
        if (isset(self::$superAdminCache[$userId])) {
            return self::$superAdminCache[$userId];
        }

        $roleCode = self::roleCodeForUser($userId);
        $isSuper  = ($roleCode === self::SUPERADMIN_ROLE);

        return self::$superAdminCache[$userId] = $isSuper;
    }

    // -----------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------

    /**
     * Look up the role code for a user id (cached).
     */
    private static function roleCodeForUser(int $userId): ?string
    {
        static $cache = [];

        if (array_key_exists($userId, $cache)) {
            return $cache[$userId];
        }

        $row = Database::instance()->fetchOne(
            'SELECT r.code
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.id = ?
                AND u.deleted_at IS NULL
              LIMIT 1',
            [$userId]
        );

        return $cache[$userId] = ($row !== null ? (string) $row['code'] : null);
    }

    /**
     * Return every permission code in the system (used for superadmin).
     *
     * @return array<int,string>
     */
    private static function allPermissionCodes(): array
    {
        static $codes = null;
        if ($codes !== null) {
            return $codes;
        }

        $rows = Database::instance()->fetchAll(
            'SELECT code FROM permissions ORDER BY code ASC'
        );

        return $codes = array_map(
            static fn (array $r): string => (string) $r['code'],
            $rows
        );
    }

    /**
     * Lazy-init the role repository.
     */
    private static function roleRepo(): RoleRepository
    {
        if (self::$roleRepo === null) {
            self::$roleRepo = new RoleRepository(Database::instance());
        }
        return self::$roleRepo;
    }
}
