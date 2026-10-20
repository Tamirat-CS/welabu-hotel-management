<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * UserException
 * =========================================================
 * Thrown when a user create/update/disable/delete operation
 * cannot proceed.
 *
 * Reasons:
 *   not_found
 *   duplicate_username
 *   duplicate_email
 *   invalid_role
 *   invalid_input
 *   last_admin
 *   self_demote
 *   self_disable
 * =========================================================
 */
final class UserException extends RuntimeException
{
    /** @var string */
    public $reason;

    /** @var int|null */
    public $userId;

    public function __construct(
        string $reason,
        ?int $userId = null,
        string $message = ''
    ) {
        $this->reason = $reason;
        $this->userId = $userId;

        parent::__construct(
            $message !== '' ? $message : "User operation failed: {$reason}"
        );
    }
}
