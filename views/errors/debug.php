<?php

declare(strict_types=1);

/**
 * views/errors/debug.php
 * =========================================================
 * Development-only error page. NEVER shown when APP_DEBUG=false.
 *
 * Expected variables:
 *   $exception  \Throwable
 * =========================================================
 */

/** @var \Throwable $exception */
$exception = $exception ?? new \RuntimeException('No exception provided.');

$pageTitle = 'Debug Error';

ob_start();
?>
<div class="card-elevated" style="max-width: 900px; text-align: left;">

    <div class="d-flex align-items-center gap-2 mb-3">
        <i class="bi bi-bug-fill text-danger" style="font-size:2rem;"></i>
        <h1 class="mb-0" style="color:var(--flag-red);">Debug Error</h1>
    </div>

    <div class="alert alert-danger">
        <strong><?= e(get_class($exception)) ?></strong><br>
        <?= e($exception->getMessage()) ?>
    </div>

    <table class="table table-sm">
        <tr>
            <th style="width:180px;">File</th>
            <td><?= e($exception->getFile()) ?></td>
        </tr>
        <tr>
            <th>Line</th>
            <td><?= e((string) $exception->getLine()) ?></td>
        </tr>
    </table>

    <h2 class="h6 mt-4">Stack Trace</h2>
    <pre style="background:#f4f4f4; padding:1rem; border-radius:6px; font-size:0.8rem; overflow-x:auto;"><?php
        echo e($exception->getTraceAsString());
    ?></pre>

    <div class="mt-4">
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/')) ?>">
            <i class="bi bi-house-door me-1"></i>Back to app
        </a>
    </div>

</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
