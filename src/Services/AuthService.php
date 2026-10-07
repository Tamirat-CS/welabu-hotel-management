<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Rbac;
use App\Repositories\UserRepository;

/**
 * AuthService
 * =========================================================
 * Business logic for authentication:
 *   - Credential verification (delegates to Auth::attempt)
 *   - Account state checks (disabled, locked)
 *   - Failed-attempt tracking and lockout
 *   - Login attempt audit logging
 *
 * The Auth class is a thin technical facade for session
 * management. AuthService holds the POLICY: who is allowed
 * to log in, when to lock, and when to log.
 * =========================================================
 */
final class AuthService
{
    /** Maximum consecutive failed attempts before lockout. */
    private const MAX_FAILED_ATTEMPTS = 5;

    /** Lockout duration in minutes. */
    private const LOCKOUT_MINUTES = 15;

    private UserRepository $users;
    private Database $db;

    public function __construct(?UserRepository $users = null)
    {
        $this->db    = Database::instance();
        $this->users = $users ?? new UserRepository($this->db);
    }

    /**
     * Attempt a login.
     *
     * @return array{
     *   ok: bool,
     *   reason: 'ok'|'invalid'|'locked'|'disabled'|'empty',
     *   user: array<string,mixed>|null,
     *   locked_until: string|null
     * }
     */
    public function login(string $username, string $password, ?string $ip = null): array
    {
        $username = trim($username);
        $ip       = $ip ?? $this->clientIp();

        // --- Empty input guard -----------------------------------
        if ($username === '' || $password === '') {
            $this->recordAttempt($username, $ip, false);
            return $this->fail('empty');
        }

        // --- Look up the user (regardless of state) --------------
        $user = $this->users->findByUsernameWithRole($username);

        // --- No such user ----------------------------------------
        if ($user === null) {
            // Constant-time defense: dummy verify so response time matches
            // the "user exists but password wrong" path.
            password_verify($password, '$2y$12$0000000000000000000000000000000000000000000000000000');
            $this->recordAttempt($username, $ip, false);
            return $this->fail('invalid');
        }

        $userId = (int) $user['id'];

        // --- Account disabled ------------------------------------
        if ((int) $user['is_active'] !== 1) {
            $this->recordAttempt($username, $ip, false);
            return $this->fail('disabled');
        }

        // --- Currently locked ------------------------------------
        if (!empty($user['locked_until']) && $this->isFuture((string) $user['locked_until'])) {
            $this->recordAttempt($username, $ip, false);
            return [
                'ok'           => false,
                'reason'       => 'locked',
                'user'         => null,
                'locked_until' => (string) $user['locked_until'],
            ];
        }

        // --- Wrong password --------------------------------------
        if (!password_verify($password, (string) $user['password_hash'])) {
            $newCount = $this->users->incrementFailedAttempts($userId);
            $this->recordAttempt($username, $ip, false);

            // Lock after too many failures
            if ($newCount >= self::MAX_FAILED_ATTEMPTS) {
                $until = date('Y-m-d H:i:s', time() + (self::LOCKOUT_MINUTES * 60));
                $this->users->lockUntil($userId, $until);

                return [
                    'ok'           => false,
                    'reason'       => 'locked',
                    'user'         => null,
                    'locked_until' => $until,
                ];
            }

            return $this->fail('invalid');
        }

        // --- Success ---------------------------------------------
        // (Also clears failed_attempts and locked_until)
        $this->users->recordSuccessfulLogin($userId);

        // Establish the session
        Auth::login($userId);

        // Clear cached permission state for the fresh user
        Rbac::flush();

        $this->recordAttempt($username, $ip, true);

        return [
            'ok'           => true,
            'reason'       => 'ok',
            'user'         => $this->users->findByIdWithRole($userId),
            'locked_until' => null,
        ];
    }

    /**
     * Log the current user out and record the event.
     */
    public function logout(): void
    {
        $userId = Auth::id();

        Auth::logout();

        if ($userId !== null) {
            $this->recordAttempt(
                'user:' . $userId,
                $this->clientIp(),
                true,
                'logout'
            );
        }
    }

    // -----------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------

    /**
     * @return array{ok:false,reason:string,user:null,locked_until:null}
     */
    private function fail(string $reason): array
    {
        return [
            'ok'           => false,
            'reason'       => $reason,
            'user'         => null,
            'locked_until' => null,
        ];
    }

    /**
     * Insert a row into login_attempts.
     */
    private function recordAttempt(string $username, string $ip, bool $succeeded, string $note = ''): void
    {
        try {
            $this->db->execute(
                'INSERT INTO login_attempts (username, ip_address, succeeded, attempted_at)
                 VALUES (?, ?, ?, ?)',
                [
                    mb_substr($username . ($note !== '' ? ' (' . $note . ')' : ''), 0, 50),
                    mb_substr($ip, 0, 45),
                    $succeeded ? 1 : 0,
                    date('Y-m-d H:i:s'),
                ]
            );
        } catch (\Throwable) {
            // Never let audit-log failures break authentication.
        }
    }

    /**
     * Best-effort client IP.
     */
    private function clientIp(): string
    {
        // We deliberately do NOT trust X-Forwarded-For unless behind a
        // known proxy. For XAMPP/shared hosting, REMOTE_ADDR is safe.
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    private function isFuture(string $datetime): bool
    {
        $ts = strtotime($datetime);
        return $ts !== false && $ts > time();
    }
}
