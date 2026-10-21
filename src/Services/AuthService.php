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
 *   - Login attempt audit logging (login_attempts table)
 *   - Password change (Phase 24)
 *
 * Phase 26 additionally writes to the general audit_logs table
 * on successful login / logout / password change — this is the
 * business-event trail (who did what), distinct from the
 * security trail (login_attempts: success/failure counts).
 * =========================================================
 */
final class AuthService
{
    private const MAX_FAILED_ATTEMPTS = 5;
    private const LOCKOUT_MINUTES     = 15;

    private UserRepository $users;
    private Database $db;
    private AuditService $audit;

    public function __construct(
        ?UserRepository $users = null,
        ?AuditService $audit = null
    ) {
        $this->db    = Database::instance();
        $this->users = $users ?? new UserRepository($this->db);
        $this->audit = $audit ?? new AuditService(null, $this->db);
    }

    /**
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

        if ($username === '' || $password === '') {
            $this->recordAttempt($username, $ip, false);
            return $this->fail('empty');
        }

        $user = $this->users->findByUsernameWithRole($username);

        if ($user === null) {
            password_verify($password, '$2y$12$0000000000000000000000000000000000000000000000000000');
            $this->recordAttempt($username, $ip, false);
            return $this->fail('invalid');
        }

        $userId = (int) $user['id'];

        if ((int) $user['is_active'] !== 1) {
            $this->recordAttempt($username, $ip, false);
            return $this->fail('disabled');
        }

        if (!empty($user['locked_until']) && $this->isFuture((string) $user['locked_until'])) {
            $this->recordAttempt($username, $ip, false);
            return [
                'ok'           => false,
                'reason'       => 'locked',
                'user'         => null,
                'locked_until' => (string) $user['locked_until'],
            ];
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $newCount = $this->users->incrementFailedAttempts($userId);
            $this->recordAttempt($username, $ip, false);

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

        $this->users->recordSuccessfulLogin($userId);

        Auth::login($userId);

        Rbac::flush();

        $this->recordAttempt($username, $ip, true);

        // Phase 26: audit the successful login
        $this->audit->log(
            $userId,
            'auth',
            'login',
            $userId,
            "User '{$username}' logged in"
        );

        return [
            'ok'           => true,
            'reason'       => 'ok',
            'user'         => $this->users->findByIdWithRole($userId),
            'locked_until' => null,
        ];
    }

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

            // Phase 26: audit the logout
            $this->audit->log(
                $userId,
                'auth',
                'logout',
                $userId,
                "User #{$userId} logged out"
            );
        }
    }

    /**
     * @return array{ok:bool, reason:'ok'|'empty'|'too_short'|'not_found'|'wrong_password'|'same_password'}
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): array
    {
        if ($userId <= 0 || $currentPassword === '' || $newPassword === '') {
            return ['ok' => false, 'reason' => 'empty'];
        }

        if (strlen($newPassword) < 8) {
            return ['ok' => false, 'reason' => 'too_short'];
        }

        $user = $this->users->findByIdWithRole($userId);
        if ($user === null) {
            return ['ok' => false, 'reason' => 'not_found'];
        }

        if (!password_verify($currentPassword, (string) $user['password_hash'])) {
            return ['ok' => false, 'reason' => 'wrong_password'];
        }

        if ($currentPassword === $newPassword) {
            return ['ok' => false, 'reason' => 'same_password'];
        }

        $newHash = $this->users->hashPassword($newPassword);

        $this->users->update($userId, ['password_hash' => $newHash]);

        Auth::refresh();

        // Phase 26: audit the password change (success only)
        $this->audit->log(
            $userId,
            'auth',
            'user.password_change',
            $userId,
            "Password changed for user #{$userId}"
        );

        return ['ok' => true, 'reason' => 'ok'];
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

    private function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    private function isFuture(string $datetime): bool
    {
        $ts = strtotime($datetime);
        return $ts !== false && $ts > time();
    }
}
