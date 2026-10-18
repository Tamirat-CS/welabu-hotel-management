<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * ReportException
 * =========================================================
 * Thrown when a report range cannot be generated.
 *
 * Reasons:
 *   invalid_date
 *   invalid_range
 *   range_too_large
 * =========================================================
 */
final class ReportException extends RuntimeException
{
    /** @var string */
    public $reason;

    public function __construct(
        string $reason,
        string $message = ''
    ) {
        $this->reason = $reason;

        parent::__construct(
            $message !== '' ? $message : "Report failed: {$reason}"
        );
    }
}
