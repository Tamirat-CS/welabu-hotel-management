<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * HousekeepingException
 * =========================================================
 * Thrown when a housekeeping task transition cannot proceed.
 *
 * Reasons:
 *   not_found               task does not exist
 *   room_not_found          the target room does not exist
 *   invalid_type            task_type is not 'cleaning' / 'inspection'
 *   invalid_status          task status does not permit the transition
 *   not_assigned            actor is not assigned to this task
 *   invalid_room_state      rooms.housekeeping_status is not what the op expects
 *   reason_required         reject requires a note (>= 5 chars)
 *   already_active          requestCleaning: an active cleaning task already exists
 * =========================================================
 */
final class HousekeepingException extends RuntimeException
{
    /** @var string */
    public $reason;

    /** @var int|null */
    public $taskId;

    /** @var int|null */
    public $roomId;

    public function __construct(
        string $reason,
        ?int $taskId = null,
        ?int $roomId = null,
        string $message = ''
    ) {
        $this->reason = $reason;
        $this->taskId = $taskId;
        $this->roomId = $roomId;

        parent::__construct(
            $message !== '' ? $message : "Housekeeping operation failed: {$reason}"
        );
    }
}
