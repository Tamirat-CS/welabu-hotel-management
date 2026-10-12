<?php

declare(strict_types=1);

/**
 * views/reservations/partials/status_badge.php
 * =========================================================
 * Renders a color-coded badge for a reservation status.
 *
 * Expected variables:
 *   $status      (string)  one of ReservationRepository::STATUSES
 *   $extraClass  (string)  optional additional CSS classes
 * =========================================================
 */

$status     = (string) ($status ?? 'pending');
$extraClass = (string) ($extraClass ?? '');

$colors = [
    'pending'     => 'warning',
    'confirmed'   => 'primary',
    'checked_in'  => 'success',
    'checked_out' => 'secondary',
    'cancelled'   => 'light text-dark border',
    'no_show'     => 'dark',
];

$color = $colors[$status] ?? 'secondary';
$label = t('reservations.status.' . $status);
?>
<span class="badge text-bg-<?= e($color) ?> <?= e($extraClass) ?>">
    <?= e($label) ?>
</span>
