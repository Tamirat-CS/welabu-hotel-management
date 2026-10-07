<?php

declare(strict_types=1);

/**
 * views/errors/500.php — Server Error
 *
 * Shown to users in production when something unexpected happens.
 * The actual error is logged server-side.
 */

$errorCode    = 500;
$errorTitle   = t('error.500.title');
$errorMessage = t('error.500.message');
$errorIcon    = 'bi-exclamation-octagon';

require __DIR__ . '/_base.php';
