<?php

declare(strict_types=1);

/**
 * views/partials/window_titlebar.php
 * Full-width emerald & gold desktop app window header behind minimize/maximize/close
 * when launched in PWA window-controls-overlay mode (hidden in normal browser tabs).
 */
$tbTitle = isset($appName) && $appName !== '' ? (string) $appName : 'Welabu Motel';
?>
<header class="wb-window-header" aria-label="<?= e($tbTitle) ?> Window Header">
    <div class="wb-window-brand">
        <span class="wb-window-mark">
            <?php $wmSize = 20; require BASE_PATH . '/views/partials/wm_logo.php'; ?>
        </span>
        <span class="wb-window-title"><?= e($tbTitle) ?></span>
        <span class="wb-window-badge">Tulu Bolo App</span>
    </div>
</header>
