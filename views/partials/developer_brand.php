<?php

declare(strict_types=1);

/**
 * views/partials/developer_brand.php
 * =========================================================
 * Renders the "Dev. Tamirat A." geometric monogram logo + name badge.
 *
 * Optional variables before include:
 *   $devBrandVariant  'dark' | 'light' | 'sidebar' (default: 'light')
 *   $devShowRole      bool (default: true)
 * =========================================================
 */

$variant  = $devBrandVariant ?? 'light';
$showRole = $devShowRole ?? true;

$pillClass = match ($variant) {
    'sidebar' => 'dev-brand-pill dev-brand-pill--sidebar',
    'dark'    => 'dev-brand-pill',
    default   => 'dev-brand-pill dev-brand-pill--light',
};
?>
<div class="<?= e($pillClass) ?>" title="Dev. Tamirat A.">
    <span class="dev-logo-mark" aria-hidden="true">
        <svg viewBox="0 0 32 32" width="18" height="18" fill="none" xmlns="http://www.w3.org/2000/svg">
            <rect x="2" y="2" width="28" height="28" rx="6" stroke="currentColor" stroke-width="2"/>
            <path d="M8.5 11H16.5M12.5 11V22" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>
            <path d="M17.5 22L21 11L24.5 22M18.8 18.5H23.2" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </span>
    <span class="dev-brand-info">
        <?php if ($showRole && $variant !== 'sidebar'): ?>
            <span class="dev-brand-role">Crafted by</span>
        <?php endif; ?>
        <span class="dev-brand-name">Dev. Tamirat A.</span>
    </span>
</div>
<?php
unset($devBrandVariant, $devShowRole, $variant, $showRole, $pillClass);
