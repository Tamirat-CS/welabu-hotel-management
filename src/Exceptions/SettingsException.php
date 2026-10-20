<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * SettingsException
 * =========================================================
 * Thrown when a settings save operation cannot proceed.
 *
 * Reasons:
 *   invalid_input       one or more fields failed validation
 *   unknown_key         caller attempted to write an unrecognized setting_key
 *   no_change           (reserved) nothing actually changed
 * =========================================================
 */
final class SettingsException extends RuntimeException
{
    /** @var string */
    public $reason;

    /** @var array<string,string> */
    public $fieldErrors;

    /**
     * @param string                $reason       stable snake_case code
     * @param array<string,string>  $fieldErrors  field => message (translated)
     * @param string                $message      developer/log message
     */
    public function __construct(
        string $reason,
        array $fieldErrors = [],
        string $message = ''
    ) {
        $this->reason      = $reason;
        $this->fieldErrors = $fieldErrors;

        parent::__construct(
            $message !== '' ? $message : "Settings operation failed: {$reason}"
        );
    }
}
