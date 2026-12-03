<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Repository;

/**
 * PasswordResetRepository
 * =========================================================
 * Data access for `password_reset_otps`.
 * =========================================================
 */
final class PasswordResetRepository extends Repository
{
    protected string $table = 'password_reset_otps';
    protected string $primaryKey = 'id';

    /** @var array<int,string> */
    protected array $fillable = [
        'user_id', 'email', 'otp_hash', 'expires_at',
        'attempts', 'used_at', 'ip_address',
    ];

    protected bool $timestamps = false;
    protected bool $softDelete = false;

    public function __construct(?Database $db = null)
    {
        parent::__construct($db);
    }

    public function invalidateActiveForUser(int $userId): void
    {
        $this->db->execute(
            'UPDATE password_reset_otps
                SET used_at = ?
              WHERE user_id = ?
                AND used_at IS NULL',
            [date('Y-m-d H:i:s'), $userId]
        );
    }

    public function createOtp(
        int $userId,
        string $email,
        string $otpHash,
        string $expiresAt,
        string $ipAddress
    ): int {
        return $this->db->insert(
            'INSERT INTO password_reset_otps (user_id, email, otp_hash, expires_at, attempts, ip_address)
             VALUES (?, ?, ?, ?, 0, ?)',
            [$userId, strtolower(trim($email)), $otpHash, $expiresAt, mb_substr($ipAddress, 0, 45)]
        );
    }

    /**
     * Find latest unused OTP record for an email (even if expired, so caller can report expiry cleanly).
     *
     * @return array<string,mixed>|null
     */
    public function findLatestUnusedByEmail(string $email): ?array
    {
        return $this->db->fetchOne(
            'SELECT *
               FROM password_reset_otps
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
    public function findByIdRaw(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM password_reset_otps WHERE id = ? LIMIT 1',
            [$id]
        );
    }

    public function incrementAttempts(int $id): int
    {
        $this->db->execute(
            'UPDATE password_reset_otps SET attempts = attempts + 1 WHERE id = ?',
            [$id]
        );

        return (int) $this->db->fetchValue(
            'SELECT attempts FROM password_reset_otps WHERE id = ?',
            [$id],
            0
        );
    }

    public function markUsed(int $id): void
    {
        $this->db->execute(
            'UPDATE password_reset_otps SET used_at = ? WHERE id = ? AND used_at IS NULL',
            [date('Y-m-d H:i:s'), $id]
        );
    }

    public function countRecentRequests(string $email, string $ipAddress, int $windowMinutes = 15): int
    {
        $since = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));

        return (int) $this->db->fetchValue(
            'SELECT COUNT(*)
               FROM password_reset_otps
              WHERE created_at >= ?
                AND (LOWER(email) = LOWER(?) OR ip_address = ?)',
            [$since, trim($email), mb_substr($ipAddress, 0, 45)],
            0
        );
    }
}
