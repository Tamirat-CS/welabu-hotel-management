<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * CheckOutException
 * =========================================================
 * Thrown when a check-out cannot proceed.
 *
 * Reasons:
 *   not_found
 *   not_checked_in
 *   already_checked_out
 *   cancelled
 *   no_show
 *   invoice_failed
 * =========================================================
 */
final class CheckOutException extends RuntimeException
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
            $message !== '' ? $message : "Check-out failed: {$reason}"
        );
    }
}
