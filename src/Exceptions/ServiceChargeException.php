<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * ServiceChargeException
 * =========================================================
 * Thrown when attaching/detaching a service to/from a
 * reservation cannot proceed.
 *
 * Reasons:
 *   not_found
 *   invalid_status
 *   service_inactive
 *   invalid_quantity
 *   line_not_found
 *   insert_failed
 * =========================================================
 */
final class ServiceChargeException extends RuntimeException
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
            $message !== '' ? $message : "Service charge failed: {$reason}"
        );
    }
}
