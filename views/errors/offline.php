<?php

declare(strict_types=1);

$pageTitle = 'Offline — Welabu Motel';
$bodyClass = 'page-offline';

ob_start();
?>
<div class="login-page" style="max-width: 560px;">
    <div class="login-card text-center">
        <div class="brand-mark-lg mx-auto mb-3" aria-label="Welabu Motel Logo WM">
            <?php $wmSize = 40; require BASE_PATH . '/views/partials/wm_logo.php'; ?>
        </div>
        <span class="badge text-bg-warning text-dark fw-bold px-3 py-2 mb-2">
            <i class="bi bi-wifi-off me-1"></i>Offline Mode Active
        </span>
        <h1 class="login-title mb-2">Welabu Motel &mdash; Offline Hub</h1>
        <p class="text-muted fw-semibold mb-3" style="font-size:0.95rem;">
            You are offline right now, or mobile data is paused. Any previously opened dashboards and app screens below are still available to open instantly!
        </p>

        <div id="offlineCachedPagesWrap" class="text-start mb-4 d-none">
            <div class="small fw-bold text-uppercase text-success mb-2">
                <i class="bi bi-hdd-stack-fill me-1"></i>Open Cached Pages &amp; Dashboards Offline
            </div>
            <div id="offlineCachedPagesList" class="d-grid gap-2"></div>
        </div>

        <div class="d-grid gap-2">
            <button type="button" class="btn btn-login fw-bold" onclick="window.location.reload()">
                <i class="bi bi-arrow-clockwise me-1"></i>Retry Connection
            </button>
            <div class="d-flex gap-2 justify-content-center flex-wrap mt-1">
                <a href="<?= e(url('/services/browse')) ?>" class="btn btn-sm btn-success fw-bold flex-fill">
                    <i class="bi bi-images me-1"></i>Services &amp; Photos
                </a>
                <a href="<?= e(url('/order/track')) ?>" class="btn btn-sm btn-primary fw-bold flex-fill">
                    <i class="bi bi-search me-1"></i>Track Order
                </a>
                <a href="<?= e(url('/login')) ?>" class="btn btn-sm btn-outline-success fw-bold flex-fill">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Sign In Page
                </a>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    if (!('caches' in window)) return;
    Promise.all([
        caches.open('welabu-pages-v5').then(function (c) { return c.keys(); }).catch(function () { return []; }),
        caches.open('welabu-shell-v5').then(function (c) { return c.keys(); }).catch(function () { return []; })
    ]).then(function (groups) {
        var wrap = document.getElementById('offlineCachedPagesWrap');
        var list = document.getElementById('offlineCachedPagesList');
        if (!wrap || !list) return;
        var seen = {};
        var urls = [];
        groups[0].concat(groups[1]).forEach(function (req) {
            try {
                var u = new URL(req.url);
                if (u.pathname.indexOf('/assets/') !== -1 || u.pathname.indexOf('/vendor/') !== -1 || u.pathname.indexOf('/api/') !== -1 || /\/services\/\d+\/image/.test(u.pathname) || u.pathname.endsWith('/offline')) return;
                if (!seen[u.href]) { seen[u.href] = true; urls.push(u); }
            } catch (e) {}
        });
        if (urls.length === 0) return;
        wrap.classList.remove('d-none');
        urls.slice(0, 12).forEach(function (u) {
            var a = document.createElement('a');
            a.href = u.href;
            a.className = 'btn btn-outline-success fw-bold d-flex justify-content-between align-items-center text-start px-3 py-2';
            var label = u.pathname.replace(/^\/hotel_management(?:\/public)?/, '') || '/';
            a.innerHTML = '<span><i class="bi bi-file-earmark-check-fill text-success me-2"></i>' + label + '</span><span class="badge text-bg-success">Cached</span>';
            list.appendChild(a);
        });
    });
})();
</script>
<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
