<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Rbac;
use App\Repositories\PasswordResetRepository;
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
    private const OTP_EXPIRY_MINUTES  = 10;
    private const OTP_MAX_ATTEMPTS    = 5;
    private const OTP_RATE_LIMIT      = 5;
    private const OTP_RATE_WINDOW_MIN = 15;

    private UserRepository $users;
    private PasswordResetRepository $otps;
    private Database $db;
    private AuditService $audit;
    private Mailer $mailer;

    public function __construct(
        ?UserRepository $users = null,
        ?AuditService $audit = null,
        ?PasswordResetRepository $otps = null,
        ?Mailer $mailer = null
    ) {
        $this->db     = Database::instance();
        $this->users  = $users ?? new UserRepository($this->db);
        $this->audit  = $audit ?? new AuditService(null, $this->db);
        $this->otps   = $otps ?? new PasswordResetRepository($this->db);
        $this->mailer = $mailer ?? new Mailer();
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
    // Forgot Password via Email OTP
    // -----------------------------------------------------------------

    /**
     * Request a 6-digit email OTP to reset a forgotten password.
     * Uses neutral success response for unknown/inactive emails to avoid enumeration.
     *
     * @return array{
     *   ok: bool,
     *   reason: 'ok'|'invalid_email'|'rate_limited'|'mail_failed',
     *   dispatched: bool,
     *   driver: string,
     *   dev_otp: ?string
     * }
     */
    public function requestPasswordResetOtp(string $email, ?string $ip = null): array
    {
        $email = strtolower(trim($email));
        $ip    = $ip ?? $this->clientIp();

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'ok'         => false,
                'reason'     => 'invalid_email',
                'dispatched' => false,
                'driver'     => 'none',
                'dev_otp'    => null,
            ];
        }

        if ($this->otps->countRecentRequests($email, $ip, self::OTP_RATE_WINDOW_MIN) >= self::OTP_RATE_LIMIT) {
            return [
                'ok'         => false,
                'reason'     => 'rate_limited',
                'dispatched' => false,
                'driver'     => 'none',
                'dev_otp'    => null,
            ];
        }

        $user = $this->users->findByEmailWithRole($email);
        if ($user === null || (int) ($user['is_active'] ?? 0) !== 1) {
            return [
                'ok'         => true,
                'reason'     => 'ok',
                'dispatched' => false,
                'driver'     => 'none',
                'dev_otp'    => null,
            ];
        }

        $userId = (int) $user['id'];
        $otp    = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash   = password_hash($otp, PASSWORD_BCRYPT, ['cost' => 10]);
        $exp    = date('Y-m-d H:i:s', time() + (self::OTP_EXPIRY_MINUTES * 60));

        $this->otps->invalidateActiveForUser($userId);
        $otpId = $this->otps->createOtp($userId, $email, $hash, $exp, $ip);

        $hotelName = (string) setting('hotel.name', config('app.name', 'Welabu Motel'));
        $fullName  = (string) ($user['full_name'] ?? $user['username'] ?? '');
        $subject   = t('auth.otp.email_subject', ['hotel' => $hotelName]);

        $html = $this->renderOtpEmailHtml($hotelName, $fullName, $otp, self::OTP_EXPIRY_MINUTES);
        $text = t('auth.otp.email_greeting', ['name' => $fullName]) . "\n\n"
            . t('auth.otp.email_body', ['otp' => $otp, 'minutes' => (string) self::OTP_EXPIRY_MINUTES]) . "\n\n"
            . t('auth.otp.email_ignore') . "\n\n"
            . "-- {$hotelName}\n";

        $send = $this->mailer->send($email, $fullName, $subject, $html, $text);
        if (!$send['ok']) {
            $this->otps->markUsed($otpId);
            return [
                'ok'         => false,
                'reason'     => 'mail_failed',
                'dispatched' => false,
                'driver'     => (string) $send['driver'],
                'dev_otp'    => null,
            ];
        }

        $this->audit->log(
            $userId,
            'auth',
            'password_reset.requested',
            $userId,
            "Password reset OTP sent to '{$email}' via {$send['driver']}"
        );

        $showDevOtp = $send['driver'] === 'log' && (bool) config('app.debug', false);

        return [
            'ok'         => true,
            'reason'     => 'ok',
            'dispatched' => true,
            'driver'     => (string) $send['driver'],
            'dev_otp'    => $showDevOtp ? $otp : null,
        ];
    }

    /**
     * Verify a 6-digit email OTP code before allowing the user to set a new password.
     *
     * @return array{
     *   ok: bool,
     *   reason: 'ok'|'invalid_otp'|'expired'|'too_many_attempts'|'missing',
     *   otp_id: ?int,
     *   user_id: ?int,
     *   email: string
     * }
     */
    public function verifyPasswordResetOtp(string $email, string $otp): array
    {
        $email = strtolower(trim($email));
        $otp   = preg_replace('/\s+/', '', trim($otp)) ?? '';

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{6}$/', $otp)) {
            return ['ok' => false, 'reason' => 'invalid_otp', 'otp_id' => null, 'user_id' => null, 'email' => $email];
        }

        $row = $this->otps->findLatestUnusedByEmail($email);
        if ($row === null) {
            return ['ok' => false, 'reason' => 'missing', 'otp_id' => null, 'user_id' => null, 'email' => $email];
        }

        $otpId = (int) $row['id'];
        if (!$this->isFuture((string) $row['expires_at'])) {
            $this->otps->markUsed($otpId);
            return ['ok' => false, 'reason' => 'expired', 'otp_id' => null, 'user_id' => null, 'email' => $email];
        }

        if ((int) $row['attempts'] >= self::OTP_MAX_ATTEMPTS) {
            $this->otps->markUsed($otpId);
            return ['ok' => false, 'reason' => 'too_many_attempts', 'otp_id' => null, 'user_id' => null, 'email' => $email];
        }

        if (!password_verify($otp, (string) $row['otp_hash'])) {
            $newAttempts = $this->otps->incrementAttempts($otpId);
            if ($newAttempts >= self::OTP_MAX_ATTEMPTS) {
                $this->otps->markUsed($otpId);
                return ['ok' => false, 'reason' => 'too_many_attempts', 'otp_id' => null, 'user_id' => null, 'email' => $email];
            }
            return ['ok' => false, 'reason' => 'invalid_otp', 'otp_id' => null, 'user_id' => null, 'email' => $email];
        }

        return [
            'ok'      => true,
            'reason'  => 'ok',
            'otp_id'  => $otpId,
            'user_id' => (int) $row['user_id'],
            'email'   => $email,
        ];
    }

    /**
     * Complete password reset after OTP verification and unlock any login lockout.
     *
     * @return array{ok:bool, reason:'ok'|'empty'|'too_short'|'mismatch'|'expired'|'not_found'}
     */
    public function completePasswordResetOtp(int $otpId, int $userId, string $newPassword, string $confirmPassword): array
    {
        if ($newPassword === '' || $confirmPassword === '') {
            return ['ok' => false, 'reason' => 'empty'];
        }
        if (strlen($newPassword) < 8) {
            return ['ok' => false, 'reason' => 'too_short'];
        }
        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'reason' => 'mismatch'];
        }

        $otpRow = $this->otps->findByIdRaw($otpId);
        if (
            $otpRow === null
            || (int) $otpRow['user_id'] !== $userId
            || $otpRow['used_at'] !== null
            || !$this->isFuture((string) $otpRow['expires_at'])
            || (int) $otpRow['attempts'] >= self::OTP_MAX_ATTEMPTS
        ) {
            return ['ok' => false, 'reason' => 'expired'];
        }

        $user = $this->users->findByIdWithRole($userId);
        if ($user === null || (int) ($user['is_active'] ?? 0) !== 1) {
            return ['ok' => false, 'reason' => 'not_found'];
        }

        $newHash = $this->users->hashPassword($newPassword);

        $this->db->transaction(function () use ($userId, $otpId, $newHash): void {
            $this->users->update($userId, ['password_hash' => $newHash]);
            $this->users->resetFailedAttempts($userId);
            $this->otps->markUsed($otpId);
        });

        $this->audit->log(
            $userId,
            'auth',
            'password_reset.completed',
            $userId,
            "Password reset completed via email OTP for user #{$userId}"
        );

        return ['ok' => true, 'reason' => 'ok'];
    }

    private function renderOtpEmailHtml(string $hotelName, string $fullName, string $otp, int $minutes): string
    {
        $h = htmlspecialchars($hotelName, ENT_QUOTES, 'UTF-8');
        $n = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
        $c = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
        $g = htmlspecialchars(t('auth.otp.email_greeting', ['name' => $fullName]), ENT_QUOTES, 'UTF-8');
        $b = htmlspecialchars(t('auth.otp.email_body', ['otp' => $otp, 'minutes' => (string) $minutes]), ENT_QUOTES, 'UTF-8');
        $i = htmlspecialchars(t('auth.otp.email_ignore'), ENT_QUOTES, 'UTF-8');

        return "<div style=\"font-family:Inter,Arial,sans-serif;max-width:520px;margin:0 auto;padding:24px;background:#f8f6f1;border-radius:12px;border:1px solid #e7e2d6\">"
            . "<div style=\"background:#0b6e3a;color:#fff;padding:16px 20px;border-radius:8px 8px 0 0;font-weight:700;font-size:18px\">{$h}</div>"
            . "<div style=\"background:#fff;padding:24px;border-radius:0 0 8px 8px;color:#1f2937\">"
            . "<p style=\"margin-top:0\">{$g}</p>"
            . "<p>{$b}</p>"
            . "<div style=\"margin:20px 0;padding:14px;text-align:center;font-size:28px;font-weight:800;letter-spacing:8px;background:#f2ede3;border:1px dashed #d4a017;border-radius:8px;color:#052f18\">{$c}</div>"
            . "<p style=\"font-size:13px;color:#6b7280\">{$i}</p>"
            . "<hr style=\"border:none;border-top:1px solid #e7e2d6;margin:18px 0\">"
            . "<p style=\"font-size:12px;color:#6b7280;margin-bottom:0\">&copy; " . date('Y') . " {$h} &middot; Dev. Tamirat A.</p>"
            . "</div></div>";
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
