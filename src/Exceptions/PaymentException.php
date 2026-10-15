<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * PaymentException
 * =========================================================
 * Thrown when a payment cannot be recorded.
 *
 * Reasons:
 *   invoice_not_found
 *   reservation_not_found
 *   invalid_amount
 *   invalid_method
 *   exceeds_balance
 *   insert_failed
 * =========================================================
 */
final class PaymentException extends RuntimeException
{
    /** @var string */
    public $reason;

    /** @var int|null */
    public $invoiceId;

    public function __construct(
        string $reason,
        ?int $invoiceId = null,
        string $message = ''
    ) {
        $this->reason    = $reason;
        $this->invoiceId = $invoiceId;

        parent::__construct(
            $message !== '' ? $message : "Payment failed: {$reason}"
        );
    }
}
