<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Repository;

/**
 * CustomerRepository
 * =========================================================
 * Persistence for customer portal accounts (`customers`)
 * and customer email OTPs (`customer_password_reset_otps`).
 * =========================================================
 */
final class CustomerRepository extends Repository
{
    protected string $table = 'customers';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'username', 'email', 'phone', 'full_name',
        'password_hash', 'preferred_lang', 'is_active', 'last_login_at',
    ];

    protected bool $timestamps = true;
    protected bool $softDelete = false;
    protected string $defaultOrder = 'id DESC';

    public function __construct(?Database $db = null)
    {
        parent::__construct($db ?? Database::instance());
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByUsernameOrEmail(string $identifier): ?array
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        return $this->db->fetchOne(
            'SELECT *
               FROM customers
              WHERE username = ? OR LOWER(email) = LOWER(?)
              LIMIT 1',
            [$identifier, $identifier]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $email = trim($email);
        if ($email === '') {
            return null;
        }

        return $this->db->fetchOne(
            'SELECT * FROM customers WHERE LOWER(email) = LOWER(?) LIMIT 1',
            [$email]
        );
    }

    public function usernameExists(string $username, ?int $exceptId = null): bool
    {
        $sql    = 'SELECT COUNT(*) FROM customers WHERE LOWER(username) = LOWER(?)';
        $params = [trim($username)];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }
        return (int) $this->db->fetchValue($sql, $params, 0) > 0;
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        $sql    = 'SELECT COUNT(*) FROM customers WHERE LOWER(email) = LOWER(?)';
        $params = [trim($email)];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }
        return (int) $this->db->fetchValue($sql, $params, 0) > 0;
    }

    public function recordLogin(int $customerId): void
    {
        $this->db->execute(
            'UPDATE customers SET last_login_at = NOW() WHERE id = ?',
            [$customerId]
        );
    }

    /**
     * List all joined customers with their order counts (for Admin Users directory).
     *
     * @return array<int,array<string,mixed>>
     */
    public function listAllWithStats(string $q = ''): array
    {
        try {
            $sql = 'SELECT c.*,
                           (SELECT COUNT(*) FROM remote_orders ro WHERE ro.customer_id = c.id) AS order_count
                      FROM customers c
                     WHERE 1=1';
            $params = [];
            $q = trim($q);
            if ($q !== '') {
                $sql .= ' AND (c.username LIKE ? OR c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)';
                $like = '%' . $q . '%';
                array_push($params, $like, $like, $like, $like);
            }
            $sql .= ' ORDER BY c.id DESC';
            return $this->db->fetchAll($sql, $params);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Lightweight active customer list (username + full_name only) for the
     * unified /login quick-selector dropdown.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listActiveLoginAccounts(): array
    {
        try {
            return $this->db->fetchAll(
                'SELECT username, full_name
                   FROM customers
                  WHERE is_active = 1
                  ORDER BY id ASC
                  LIMIT 50'
            );
        } catch (\Throwable) {
            return [];
        }
    }

    // -----------------------------------------------------------------
    // Customer Password Reset OTP helpers
    // -----------------------------------------------------------------

    public function invalidateActiveOtps(int $customerId): void
    {
        $this->db->execute(
            'UPDATE customer_password_reset_otps SET used_at = ? WHERE customer_id = ? AND used_at IS NULL',
            [date('Y-m-d H:i:s'), $customerId]
        );
    }

    public function createOtp(int $customerId, string $email, string $otpHash, string $expiresAt, string $ipAddress): int
    {
        return $this->db->insert(
            'INSERT INTO customer_password_reset_otps (customer_id, email, otp_hash, expires_at, attempts, ip_address)
             VALUES (?, ?, ?, ?, 0, ?)',
            [$customerId, strtolower(trim($email)), $otpHash, $expiresAt, mb_substr($ipAddress, 0, 45)]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findLatestUnusedOtpByEmail(string $email): ?array
    {
        return $this->db->fetchOne(
            'SELECT *
               FROM customer_password_reset_otps
              WHERE LOWER(email) = LOWER(?)
                AND used_at IS NULL
              ORDER BY id DESC
              LIMIT 1',
            [trim($email)]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findOtpById(int $otpId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM customer_password_reset_otps WHERE id = ? LIMIT 1',
            [$otpId]
        );
    }

    public function incrementOtpAttempts(int $otpId): int
    {
        $this->db->execute(
            'UPDATE customer_password_reset_otps SET attempts = attempts + 1 WHERE id = ?',
            [$otpId]
        );
        return (int) $this->db->fetchValue(
            'SELECT attempts FROM customer_password_reset_otps WHERE id = ?',
            [$otpId],
            0
        );
    }

    public function markOtpUsed(int $otpId): void
    {
        $this->db->execute(
            'UPDATE customer_password_reset_otps SET used_at = ? WHERE id = ? AND used_at IS NULL',
            [date('Y-m-d H:i:s'), $otpId]
        );
    }

    public function countRecentOtpRequests(string $email, string $ipAddress, int $windowMinutes = 15): int
    {
        $since = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*)
               FROM customer_password_reset_otps
              WHERE created_at >= ?
                AND (LOWER(email) = LOWER(?) OR ip_address = ?)',
            [$since, trim($email), mb_substr($ipAddress, 0, 45)],
            0
        );
    }
}
