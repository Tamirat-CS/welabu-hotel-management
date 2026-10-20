<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * RoleException
 * =========================================================
 * Thrown when a role permission operation cannot proceed.
 *
 * Reasons:
 *   not_found
 *   unknown_permission
 * =========================================================
 */
final class RoleException extends RuntimeException
{
    /** @var string */
    public $reason;

    /** @var int|null */
    public $roleId;

    public function __construct(
        string $reason,
        ?int $roleId = null,
        string $message = ''
    ) {
        $this->reason = $reason;
        $this->roleId = $roleId;

        parent::__construct(
            $message !== '' ? $message : "Role operation failed: {$reason}"
        );
    }
}
