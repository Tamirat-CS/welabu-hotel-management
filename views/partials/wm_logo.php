<?php

declare(strict_types=1);

/**
 * views/partials/wm_logo.php
 * Renders the stylized professional W + M geometric monogram SVG.
 * Optional $wmSize (int, px, default 32).
 */
$wmSize = (int) ($wmSize ?? 32);
?>
<svg viewBox="0 0 64 64" width="<?= $wmSize ?>" height="<?= $wmSize ?>" class="wm-logo-svg" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
    <polygon points="27,13 32,6 37,13 35,16.5 29,16.5" fill="#fde047"/>
    <path d="M10 21 L16 44 L22 29 L28 44 L34 21" fill="none" stroke="#ffffff" stroke-width="4.8" stroke-linecap="round" stroke-linejoin="round"/>
    <path d="M33 44 L33 21 L43.5 35 L54 21 L54 44" fill="none" stroke="#facc15" stroke-width="4.8" stroke-linecap="round" stroke-linejoin="round"/>
    <rect x="16" y="49.5" width="32" height="3.2" rx="1.6" fill="#eab308"/>
</svg>
<?php unset($wmSize); ?>
