<?php

declare(strict_types=1);

/**
 * Shared PWA head tags (manifest, iOS/Android icons, Service Worker scope).
 */
?>
<link rel="manifest" href="<?= e(url('/manifest.webmanifest')) ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?= e(asset('images/icon-192.png')) ?>">
<link rel="apple-touch-icon" sizes="192x192" href="<?= e(asset('images/icon-192.png')) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Welabu Motel">
<meta name="app-sw-url" content="<?= e(url('/sw.js')) ?>">
<meta name="app-sw-scope" content="<?= e(rtrim(url('/'), '/') . '/') ?>">
