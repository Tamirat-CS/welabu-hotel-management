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
}
