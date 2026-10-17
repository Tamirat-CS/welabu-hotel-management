<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * RoomTransferException
 * =========================================================
 * Thrown when a mid-stay room transfer cannot proceed.
 *
 * Reasons:
 *   not_found
 *   invalid_status
 *   room_not_found
 *   room_not_available
 *   room_dirty
 *   same_room
 *   invalid_reason
 *   overlap
 *   insert_failed
 * =========================================================
 */
final class RoomTransferException extends RuntimeException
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
            $message !== '' ? $message : "Room transfer failed: {$reason}"
        );
    }
}
