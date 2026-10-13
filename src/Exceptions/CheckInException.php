<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * CheckInException
 * =========================================================
 * Thrown when a check-in cannot proceed.
 *
 * `$reason` is a stable code that the caller maps to a
 * translated user-facing message.
 *
 * Common reasons:
 *   not_found
 *   already_checked_in
 *   already_checked_out
 *   cancelled
 *   no_show
 *   room_not_ready
 *   room_dirty
 *   too_early
 *   too_late
 * =========================================================
 */
final class CheckInException extends RuntimeException
{
    /** @var string */
    public $reason;

    /** @var int|null */
    public $reservationId;

    public function __construct(
        string $reason,
        ?int $reservationId = null,
        string $message = ''
    ) {
        $this->reason        = $reason;
        $this->reservationId = $reservationId;

        parent::__construct(
            $message !== '' ? $message : "Check-in failed: {$reason}"
        );
    }
}
