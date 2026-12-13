<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Mailer;
use App\Repositories\CustomerRepository;
use App\Repositories\UserRepository;

/**
 * CustomerAuthService
 * =========================================================
 * Customer portal self-registration, login (shared /login
 * screen), profile management (email/phone/password),
 * and real-email OTP password recovery.
 * =========================================================
 */
final class CustomerAuthService
{
    private const SESSION_KEY         = '_customer_user_id';
    private const OTP_EXPIRY_MINUTES  = 10;
    private const OTP_MAX_ATTEMPTS    = 5;
    private const OTP_RATE_LIMIT      = 5;
    private const OTP_RATE_WINDOW_MIN = 15;

    private CustomerRepository $customers;
    private UserRepository $staffUsers;
    private Mailer $mailer;
    private AuditService $audit;

    public function __construct(
        ?CustomerRepository $customers = null,
        ?UserRepository $staffUsers = null,
        ?Mailer $mailer = null,
        ?Database $db = null,
        ?AuditService $audit = null
    ) {
        $db               = $db ?? Database::instance();
        $this->customers  = $customers ?? new CustomerRepository($db);
        $this->staffUsers = $staffUsers ?? new UserRepository($db);
        $this->mailer     = $mailer ?? new Mailer();
        $this->audit      = $audit ?? new AuditService(null, $db);
    }

    public static function sessionCustomerId(): ?int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $id = $_SESSION[self::SESSION_KEY] ?? null;
        return is_int($id) && $id > 0 ? $id : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function currentCustomer(): ?array
    {
        $id = self::sessionCustomerId();
        if ($id === null) {
            return null;
        }
        $row = $this->customers->findById($id);
        if ($row === null || (int) ($row['is_active'] ?? 0) !== 1) {
            unset($_SESSION[self::SESSION_KEY]);
            return null;
        }
        return $row;
    }

    public static function loginById(int $customerId): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION[self::SESSION_KEY] = $customerId;
        }
    }

    public static function logout(): void
    {
        $cid = self::sessionCustomerId();
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[self::SESSION_KEY]);
        }
        if ($cid !== null) {
            try {
                (new AuditService())->log(0, 'auth', 'customer.logout', $cid, "Customer #{$cid} logged out");
            } catch (\Throwable) {
            }
        }
    }

    /**
     * Register a new Customer account.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,errors:array<string,string>,customer_id:?int}
     */
    public function register(array $input): array
    {
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $username = trim((string) ($input['username'] ?? ''));
        $email    = strtolower(trim((string) ($input['email'] ?? '')));
        $phone    = trim((string) ($input['phone'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $confirm  = (string) ($input['password_confirm'] ?? '');

        $errors = [];

        if ($fullName === '' || mb_strlen($fullName) > 120) {
            $errors['full_name'] = 'Full name is required (max 120 characters).';
        }
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
            $errors['username'] = 'Username must be 3-50 letters, numbers, dots, dashes, or underscores.';
        } elseif ($this->customers->usernameExists($username) || $this->staffUsers->usernameExists($username)) {
            $errors['username'] = 'That username is already taken.';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
            $errors['email'] = 'A valid real email address is required (used for receipts and OTP reset).';
        } elseif ($this->customers->emailExists($email) || $this->staffUsers->emailExists($email)) {
            $errors['email'] = 'That email address is already registered.';
        }

        if ($phone === '' || mb_strlen($phone) < 7 || mb_strlen($phone) > 25) {
            $errors['phone'] = 'Please enter a valid phone number.';
        }

        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $errors['password_confirm'] = 'Password confirmation does not match.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'customer_id' => null];
        }

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 11]);
        $lang = function_exists('lang') ? lang() : 'en';

        $id = (int) $this->customers->insert([
            'username'       => $username,
            'email'          => $email,
            'phone'          => $phone,
            'full_name'      => $fullName,
            'password_hash'  => $hash,
            'preferred_lang' => in_array($lang, ['en', 'am', 'om'], true) ? $lang : 'en',
            'is_active'      => 1,
        ]);

        $this->customers->recordLogin($id);
        self::loginById($id);
        $this->audit->log(0, 'auth', 'customer.login', $id, "Customer '{$username}' registered & logged in");

        return ['ok' => true, 'errors' => [], 'customer_id' => $id];
    }

    /**
     * Authenticate a customer by username or email.
     *
     * @return array{ok:bool,reason:string,customer:?array<string,mixed>}
     */
    public function attemptLogin(string $identifier, string $password): array
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            return ['ok' => false, 'reason' => 'empty', 'customer' => null];
        }

        $customer = $this->customers->findByUsernameOrEmail($identifier);
        if ($customer === null) {
            return ['ok' => false, 'reason' => 'invalid', 'customer' => null];
        }
        if ((int) ($customer['is_active'] ?? 0) !== 1) {
            return ['ok' => false, 'reason' => 'disabled', 'customer' => null];
        }
        if (!password_verify($password, (string) $customer['password_hash'])) {
            return ['ok' => false, 'reason' => 'invalid', 'customer' => null];
        }

        $this->customers->recordLogin((int) $customer['id']);
        self::loginById((int) $customer['id']);
        $this->audit->log(
            0,
            'auth',
            'customer.login',
            (int) $customer['id'],
            "Customer '{$customer['username']}' logged in"
        );

        return ['ok' => true, 'reason' => 'ok', 'customer' => $customer];
    }

    /**
     * Update a logged-in customer's own full name, email, phone, and language.
     *
     * @return array{ok:bool,errors:array<int,string>}
     */
    public function updateProfile(int $customerId, array $input): array
    {
        $existing = $this->customers->findById($customerId);
        if ($existing === null) {
            return ['ok' => false, 'errors' => ['Customer account not found.']];
        }

        $fullName = trim((string) ($input['full_name'] ?? ''));
        $username = trim((string) ($input['username'] ?? ($existing['username'] ?? '')));
        $email    = strtolower(trim((string) ($input['email'] ?? '')));
        $phone    = trim((string) ($input['phone'] ?? ''));
        $lang     = trim((string) ($input['preferred_lang'] ?? 'en'));

        $errors = [];
        if ($fullName === '' || mb_strlen($fullName) > 120) {
            $errors[] = 'Full name is required (max 120 characters).';
        }
        if ($username === '' || mb_strlen($username) < 3 || mb_strlen($username) > 50 || !preg_match('/^[A-Za-z0-9_.-]+$/', $username)) {
            $errors[] = 'Username must be 3–50 characters (letters, numbers, _, ., -).';
        } elseif ($this->customers->usernameExists($username, $customerId) || $this->staffUsers->usernameExists($username)) {
            $errors[] = 'That username is already taken by another account.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
            $errors[] = 'Please enter a valid email address.';
        } elseif ($this->customers->emailExists($email, $customerId) || $this->staffUsers->emailExists($email)) {
            $errors[] = 'That email address is already used by another account.';
        }
        if ($phone === '' || mb_strlen($phone) < 7 || mb_strlen($phone) > 25) {
            $errors[] = 'Please enter a valid phone number.';
        }
        if (!in_array($lang, ['en', 'am', 'om'], true)) {
            $lang = 'en';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $this->customers->update($customerId, [
            'username'       => $username,
            'full_name'      => $fullName,
            'email'          => $email,
            'phone'          => $phone,
            'preferred_lang' => $lang,
        ]);

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Change logged-in customer's password.
     *
     * @return array{ok:bool,error:?string}
     */
    public function changePassword(int $customerId, string $current, string $new, string $confirm): array
    {
        $cust = $this->customers->findById($customerId);
        if ($cust === null) {
            return ['ok' => false, 'error' => 'Customer account not found.'];
        }
        if ($current === '' || $new === '' || $confirm === '') {
            return ['ok' => false, 'error' => 'Please fill in all password fields.'];
        }
        if (!password_verify($current, (string) $cust['password_hash'])) {
            return ['ok' => false, 'error' => 'Current password is incorrect.'];
        }
        if (strlen($new) < 8) {
            return ['ok' => false, 'error' => 'New password must be at least 8 characters.'];
        }
        if ($new !== $confirm) {
            return ['ok' => false, 'error' => 'New password and confirmation do not match.'];
        }

        $this->customers->update($customerId, [
            'password_hash' => password_hash($new, PASSWORD_BCRYPT, ['cost' => 11]),
        ]);

        return ['ok' => true, 'error' => null];
    }

    /**
     * Request Email OTP for a customer account.
     *
     * @return array{ok:bool,reason:string,dispatched:bool,driver:string,dev_otp:?string}
     */
    public function requestPasswordResetOtp(string $email, string $ip = '127.0.0.1'): array
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'reason' => 'invalid_email', 'dispatched' => false, 'driver' => 'none', 'dev_otp' => null];
        }
        if ($this->customers->countRecentOtpRequests($email, $ip, self::OTP_RATE_WINDOW_MIN) >= self::OTP_RATE_LIMIT) {
            return ['ok' => false, 'reason' => 'rate_limited', 'dispatched' => false, 'driver' => 'none', 'dev_otp' => null];
        }

        $customer = $this->customers->findByEmail($email);
        if ($customer === null || (int) ($customer['is_active'] ?? 0) !== 1) {
            return ['ok' => true, 'reason' => 'ok', 'dispatched' => false, 'driver' => 'none', 'dev_otp' => null];
        }

        $customerId = (int) $customer['id'];
        $otp        = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash       = password_hash($otp, PASSWORD_BCRYPT, ['cost' => 10]);
        $exp        = date('Y-m-d H:i:s', time() + (self::OTP_EXPIRY_MINUTES * 60));

        $this->customers->invalidateActiveOtps($customerId);
        $otpId = $this->customers->createOtp($customerId, $email, $hash, $exp, $ip);

        $hotelName = function_exists('setting')
            ? (string) setting('hotel.name', 'Welabu Motel')
            : 'Welabu Motel';
        $fullName  = (string) ($customer['full_name'] ?? $customer['username'] ?? '');
        $subject   = "Your {$hotelName} Password Reset Code";

        $html = '<div style="font-family:Arial,sans-serif;max-width:520px;margin:0 auto;padding:24px;border:1px solid #e4ded0;border-radius:12px;">'
            . '<h2 style="color:#0b6e3a;margin:0 0 12px;">' . htmlspecialchars($hotelName, ENT_QUOTES, 'UTF-8') . ' &mdash; Tulu Bolo</h2>'
            . '<p>Hello ' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . ',</p>'
            . '<p>Your one-time password reset code is:</p>'
            . '<div style="font-size:28px;font-weight:800;letter-spacing:6px;color:#0b6e3a;background:#f7f5ef;padding:14px;text-align:center;border-radius:8px;margin:16px 0;">' . $otp . '</div>'
            . '<p style="font-size:13px;color:#555;">This code expires in ' . self::OTP_EXPIRY_MINUTES . ' minutes. If you did not request a reset, please ignore this email.</p>'
            . '</div>';
        $text = "Hello {$fullName},\n\nYour {$hotelName} password reset OTP is: {$otp}\nIt expires in " . self::OTP_EXPIRY_MINUTES . " minutes.\n";

        $send = $this->mailer->send($email, $fullName, $subject, $html, $text);
        if (!$send['ok']) {
            $this->customers->markOtpUsed($otpId);
            return ['ok' => false, 'reason' => 'mail_failed', 'dispatched' => false, 'driver' => (string) $send['driver'], 'dev_otp' => null];
        }

        $showDevOtp = $send['driver'] === 'log' && (bool) (function_exists('config') ? config('app.debug', false) : false);

        return [
            'ok'         => true,
            'reason'     => 'ok',
            'dispatched' => true,
            'driver'     => (string) $send['driver'],
            'dev_otp'    => $showDevOtp ? $otp : null,
        ];
    }

    /**
     * @return array{ok:bool,reason:string,otp_id:?int,customer_id:?int}
     */
    public function verifyOtp(string $email, string $otp): array
    {
        $email = strtolower(trim($email));
        $otp   = preg_replace('/\s+/', '', trim($otp)) ?? '';

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{6}$/', $otp)) {
            return ['ok' => false, 'reason' => 'invalid_otp', 'otp_id' => null, 'customer_id' => null];
        }

        $row = $this->customers->findLatestUnusedOtpByEmail($email);
        if ($row === null) {
            return ['ok' => false, 'reason' => 'missing', 'otp_id' => null, 'customer_id' => null];
        }

        $otpId = (int) $row['id'];
        if (strtotime((string) $row['expires_at']) <= time()) {
            $this->customers->markOtpUsed($otpId);
            return ['ok' => false, 'reason' => 'expired', 'otp_id' => null, 'customer_id' => null];
        }
        if ((int) $row['attempts'] >= self::OTP_MAX_ATTEMPTS) {
            $this->customers->markOtpUsed($otpId);
            return ['ok' => false, 'reason' => 'too_many_attempts', 'otp_id' => null, 'customer_id' => null];
        }
        if (!password_verify($otp, (string) $row['otp_hash'])) {
            $n = $this->customers->incrementOtpAttempts($otpId);
            if ($n >= self::OTP_MAX_ATTEMPTS) {
                $this->customers->markOtpUsed($otpId);
                return ['ok' => false, 'reason' => 'too_many_attempts', 'otp_id' => null, 'customer_id' => null];
            }
            return ['ok' => false, 'reason' => 'invalid_otp', 'otp_id' => null, 'customer_id' => null];
        }

        return ['ok' => true, 'reason' => 'ok', 'otp_id' => $otpId, 'customer_id' => (int) $row['customer_id']];
    }

    /**
     * @return array{ok:bool,reason:string}
     */
    public function completePasswordResetOtp(int $otpId, int $customerId, string $newPassword, string $confirmPassword): array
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

        $row = $this->customers->findOtpById($otpId);
        if ($row === null || (int) $row['customer_id'] !== $customerId || $row['used_at'] !== null || strtotime((string) $row['expires_at']) <= time()) {
            return ['ok' => false, 'reason' => 'expired'];
        }

        $this->customers->update($customerId, [
            'password_hash' => password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 11]),
        ]);
        $this->customers->markOtpUsed($otpId);

        return ['ok' => true, 'reason' => 'ok'];
    }
}
