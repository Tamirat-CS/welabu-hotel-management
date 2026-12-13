<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Repository;

/**
 * UserRepository
 * =========================================================
 * Data access for `users` and login tracking.
 *
 * Passwords are handled as follows:
 *   - On create/update, callers pass a plaintext password
 *     to hashPassword(), which returns a bcrypt hash.
 *   - On login, verifyPassword() uses password_verify().
 *
 * Never log, echo, or serialize password hashes.
 * =========================================================
 */
final class UserRepository extends Repository
{
    protected string $table = 'users';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'username', 'email', 'password_hash', 'role_id',
        'full_name', 'phone', 'preferred_lang',
        'is_active', 'last_login_at', 'failed_attempts', 'locked_until',
    ];

    protected bool $timestamps = true;
    protected bool $softDelete = true;
    protected string $defaultOrder = 'full_name ASC';

    // -----------------------------------------------------------------
    // Lookups
    // -----------------------------------------------------------------

    /**
     * Find a user by username, including the role's code and name.
     * Does NOT filter by is_active — we need to know if a user is disabled.
     *
     * @return array<string,mixed>|null
     */
    public function findByUsernameWithRole(string $username): ?array
    {
        return $this->db->fetchOne(
            'SELECT u.*,
                    r.code        AS role_code,
                    r.name        AS role_name
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.username = ?
                AND u.deleted_at IS NULL
              LIMIT 1',
            [$username]
        );
    }

    /**
     * Find a user by email address (case-insensitive), including role info.
     * Does NOT filter by is_active so callers can inspect state cleanly.
     *
     * @return array<string,mixed>|null
     */
    public function findByEmailWithRole(string $email): ?array
    {
        $email = trim($email);
        if ($email === '') {
            return null;
        }

        return $this->db->fetchOne(
            'SELECT u.*,
                    r.code        AS role_code,
                    r.name        AS role_name
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE LOWER(u.email) = LOWER(?)
                AND u.deleted_at IS NULL
              LIMIT 1',
            [$email]
        );
    }

    /**
     * Find a user by id, including role code and name.
     *
     * @return array<string,mixed>|null
     */
    public function findByIdWithRole(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT u.*,
                    r.code        AS role_code,
                    r.name        AS role_name
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.id = ?
                AND u.deleted_at IS NULL
              LIMIT 1',
            [$id]
        );
    }

    /**
     * List users with optional search, role filter, and active filter.
     * Used by the /users admin list.
     *
     * @param array{q?:string,role_id?:int,is_active?:?int} $filters
     * @return array<int,array<string,mixed>>
     */
    public function listFiltered(array $filters = []): array
    {
        $sql    = 'SELECT u.id, u.username, u.email, u.full_name, u.phone,
                          u.preferred_lang, u.is_active, u.last_login_at,
                          u.failed_attempts, u.locked_until,
                          u.created_at, u.updated_at,
                          r.id   AS role_id,
                          r.code AS role_code,
                          r.name AS role_name
                     FROM users u
                     JOIN roles r ON r.id = u.role_id
                    WHERE u.deleted_at IS NULL';
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND (u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $roleId = (int) ($filters['role_id'] ?? 0);
        if ($roleId > 0) {
            $sql .= ' AND u.role_id = ?';
            $params[] = $roleId;
        }

        $isActive = $filters['is_active'] ?? null;
        if ($isActive !== null && $isActive !== '') {
            $sql .= ' AND u.is_active = ?';
            $params[] = (int) $isActive;
        }

        $sql .= ' ORDER BY u.full_name ASC, u.id ASC';

        return $this->db->fetchAll($sql, $params);
    }

    // -----------------------------------------------------------------
    // Password helpers
    // -----------------------------------------------------------------

    /**
     * Hash a plaintext password with bcrypt.
     * Cost 12 is a good default on modern hardware (~150ms).
     */
    public function hashPassword(string $plain): string
    {
        $hash = password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
        if ($hash === false) {
            throw new \RuntimeException('Password hashing failed.');
        }
        return $hash;
    }

    /**
     * Verify a plaintext password against a stored hash.
     * Uses password_verify() — constant-time, safe against timing attacks.
     */
    public function verifyPassword(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    // -----------------------------------------------------------------
    // Login tracking
    // -----------------------------------------------------------------

    /**
     * Record a successful login: set last_login_at, clear counters.
     */
    public function recordSuccessfulLogin(int $userId): void
    {
        $this->db->execute(
            'UPDATE users
                SET last_login_at  = ?,
                    failed_attempts = 0,
                    locked_until   = NULL
              WHERE id = ?',
            [date('Y-m-d H:i:s'), $userId]
        );
    }

    /**
     * Increment failed_attempts. Returns the new count.
     */
    public function incrementFailedAttempts(int $userId): int
    {
        $this->db->execute(
            'UPDATE users
                SET failed_attempts = failed_attempts + 1
              WHERE id = ?',
            [$userId]
        );

        return (int) $this->db->fetchValue(
            'SELECT failed_attempts FROM users WHERE id = ?',
            [$userId],
            0
        );
    }

    /**
     * Lock the account until a given datetime.
     */
    public function lockUntil(int $userId, string $until): void
    {
        $this->db->execute(
            'UPDATE users SET locked_until = ? WHERE id = ?',
            [$until, $userId]
        );
    }

    /**
     * Clear failed_attempts and locked_until (e.g. after a successful login
     * or by an admin unlocking the account).
     */
    public function resetFailedAttempts(int $userId): void
    {
        $this->db->execute(
            'UPDATE users
                SET failed_attempts = 0,
                    locked_until    = NULL
              WHERE id = ?',
            [$userId]
        );
    }

    // -----------------------------------------------------------------
    // Uniqueness / existence checks (Phase 21)
    // -----------------------------------------------------------------

    /**
     * Is a username already taken (excluding an optional user id)?
     */
    public function usernameExists(string $username, ?int $exceptUserId = null): bool
    {
        $sql    = 'SELECT COUNT(*) FROM users WHERE username = ? AND deleted_at IS NULL';
        $params = [$username];

        if ($exceptUserId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptUserId;
        }

        return (int) $this->db->fetchValue($sql, $params, 0) > 0;
    }

    /**
     * Is an email already taken (excluding an optional user id)?
     * Empty/null emails never collide.
     */
    public function emailExists(string $email, ?int $exceptUserId = null): bool
    {
        $email = trim($email);
        if ($email === '') {
            return false;
        }

        $sql    = 'SELECT COUNT(*) FROM users WHERE email = ? AND deleted_at IS NULL';
        $params = [$email];

        if ($exceptUserId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptUserId;
        }

        return (int) $this->db->fetchValue($sql, $params, 0) > 0;
    }

    // -----------------------------------------------------------------
    // Last-admin guards (Phase 21)
    // -----------------------------------------------------------------

    /**
     * Return the ids of all currently-active administrators.
     *
     * @return array<int,int>
     */
    public function findActiveAdminIds(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT u.id
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE r.code = 'admin'
                AND u.is_active = 1
                AND u.deleted_at IS NULL
              ORDER BY u.id ASC"
        );

        return array_map(static fn (array $r): int => (int) $r['id'], $rows);
    }

    /**
     * Count currently-active administrators.
     */
    public function countActiveAdmins(): int
    {
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*)
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE r.code = 'admin'
                AND u.is_active = 1
                AND u.deleted_at IS NULL",
            [],
            0
        );
    }

    /**
     * Is this user currently an active administrator?
     */
    public function isLastActiveAdmin(int $userId): bool
    {
        $count = $this->countActiveAdmins();
        if ($count !== 1) {
            return false;
        }

        $row = $this->db->fetchOne(
            "SELECT u.id
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.id = ?
                AND r.code = 'admin'
                AND u.is_active = 1
                AND u.deleted_at IS NULL
              LIMIT 1",
            [$userId]
        );

        return $row !== null;
    }

    /**
     * Invalidate any unused password reset OTPs for a staff user (e.g. during
     * staff handover, username/email change, or password reset by admin).
     */
    public function invalidatePasswordResetOtps(int $userId): void
    {
        try {
            $this->db->execute(
                'UPDATE password_reset_otps
                    SET used_at = ?
                  WHERE user_id = ?
                    AND used_at IS NULL',
                [date('Y-m-d H:i:s'), $userId]
            );
        } catch (\Throwable) {
            // Optional table in minimal test DBs
        }
    }
}
