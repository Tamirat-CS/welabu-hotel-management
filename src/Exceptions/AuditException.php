<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * AuditException
 * =========================================================
 * Thrown when an audit-log READ operation cannot proceed.
 *
 * Audit WRITES (AuditService::log()) do NOT throw — they are
 * best-effort and log to php-errors.log on failure. This
 * exception is only for the /audit list page (bad date format,
 * bad range, etc.).
 *
 * Reasons:
 *   invalid_date
 *   invalid_range
 * =========================================================
 */
final class AuditException extends RuntimeException
{
    /** @var string */
    public $reason;

    public function __construct(string $reason, string $message = '')
    {
        $this->reason = $reason;

        parent::__construct(
            $message !== '' ? $message : "Audit operation failed: {$reason}"
        );
    }
}
