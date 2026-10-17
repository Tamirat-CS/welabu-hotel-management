<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * RefundException
 * =========================================================
 * Thrown when a payment refund cannot proceed.
 *
 * Reasons:
 *   not_found
 *   already_refunded
 *   invalid_reason
 *   no_invoice
 *   insert_failed
 * =========================================================
 */
final class RefundException extends RuntimeException
{
    /** @var string */
    public $reason;

    /** @var int|null */
    public $paymentId;

    public function __construct(
        string $reason,
        ?int $paymentId = null,
        string $message = ''
    ) {
        $this->reason    = $reason;
        $this->paymentId = $paymentId;

        parent::__construct(
            $message !== '' ? $message : "Refund failed: {$reason}"
        );
    }
}
