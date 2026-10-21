<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * RefundCancelException
 * =========================================================
 * Thrown when a reservation cancel-with-refunds operation
 * cannot proceed.
 *
 * Reasons:
 *   not_found         reservation does not exist
 *   invalid_status    reservation is not in pending/confirmed
 *   refund_failed     one or more refunds failed (transaction rolled back)
 *
 * Note: "no payments to refund" is NOT an error — the cancel
 * succeeds with refunded_count=0. The route flashes a success
 * message either way.
 * =========================================================
 */
final class RefundCancelException extends RuntimeException
{
    /** @var string */
    public $reason;

    public function __construct(string $reason, string $message = '')
    {
        $this->reason = $reason;

        parent::__construct(
            $message !== '' ? $message : "Cancel-with-refund operation failed: {$reason}"
        );
    }
}
