/* =========================================================
 * Ethiopian Hotel Management System — Global JS
 * ========================================================= */

(function () {
    'use strict';

    // Auto-dismiss flash alerts (only dismissible alerts, never static notices)
    document.querySelectorAll('.app-content > .alert.alert-dismissible[role="alert"]').forEach(function (el) {
        setTimeout(function () {
            if (!document.body.contains(el)) return;
            el.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
            el.style.opacity = '0';
            el.style.transform = 'translateY(-4px)';
            setTimeout(function () { el.remove(); }, 400);
        }, 6000);
    });

    // Confirmation dialog for forms/links carrying data-confirm="..."
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        var msg = form.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            event.preventDefault();
        }
    });

    // Expose CSRF token & App REST API helper
    const meta = document.querySelector('meta[name="csrf-token"]');
    window.EthioHMS = window.EthioHMS || {};
    window.EthioHMS.csrfToken = meta ? meta.getAttribute('content') : '';

    const swMeta    = document.querySelector('meta[name="app-sw-url"]');
    const scopeMeta = document.querySelector('meta[name="app-sw-scope"]');
    const appBase   = scopeMeta ? scopeMeta.getAttribute('content') : '/';

    window.WelabuApp = {
        baseUrl: appBase.replace(/\/+$/, ''),
        api: function (endpoint, options) {
            const path = endpoint.startsWith('/') ? endpoint : '/' + endpoint;
            const opts = Object.assign({ credentials: 'same-origin', headers: {} }, options || {});
            opts.headers = Object.assign({
                'Accept': 'application/json',
                'X-CSRF-TOKEN': window.EthioHMS.csrfToken || ''
            }, opts.headers);
            return fetch(this.baseUrl + path, opts).then(function (res) {
                return res.json();
            });
        }
    };

    // Detect standalone installed app mode
    if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) {
        document.body.classList.add('is-standalone-app');
    }

    // Register Progressive Web App Service Worker
    if ('serviceWorker' in navigator && swMeta) {
        const swUrl = swMeta.getAttribute('content');
        const swScope = scopeMeta ? scopeMeta.getAttribute('content') : '/';
        if (swUrl) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register(swUrl, { scope: swScope }).catch(function () {
                    // Service Worker registration failed softly (e.g. non-HTTPS non-localhost)
                });
            });
        }
    }

    // Native "Install Welabu App" prompt handler
    let deferredInstallPrompt = null;
    const installBtn = document.getElementById('pwaInstallBtn');
    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredInstallPrompt = e;
        if (installBtn) {
            installBtn.classList.remove('d-none');
        }
    });

    if (installBtn) {
        installBtn.addEventListener('click', function () {
            if (!deferredInstallPrompt) return;
            deferredInstallPrompt.prompt();
            deferredInstallPrompt.userChoice.finally(function () {
                deferredInstallPrompt = null;
                installBtn.classList.add('d-none');
            });
        });
    }

    window.addEventListener('appinstalled', function () {
        deferredInstallPrompt = null;
        if (installBtn) {
            installBtn.classList.add('d-none');
        }
        document.body.classList.add('is-standalone-app');
    });

    // Live background sync for staff dashboards & remote order queues (no extra setup needed)
    const roCard = document.getElementById('remoteOrdersCard');
    if (roCard) {
        let lastTotal   = parseInt(roCard.getAttribute('data-orders-total') || '0', 10);
        let lastPending = parseInt(roCard.getAttribute('data-orders-pending') || '0', 10);
        setInterval(function () {
            if (document.hidden) return;
            window.WelabuApp.api('/api/orders').then(function (data) {
                if (!data || !data.ok || !data.metrics) return;
                const m = data.metrics;
                const pEl = document.getElementById('roBadgePending');
                const aEl = document.getElementById('roBadgeActive');
                const dEl = document.getElementById('roBadgeDelivered');
                if (pEl) pEl.textContent = m.pending + ' pending verification';
                if (aEl) aEl.textContent = m.active_delivery + ' in progress';
                if (dEl) dEl.textContent = m.delivered + ' delivered';
                document.querySelectorAll('.ro-nav-badge').forEach(function (b) {
                    b.textContent = String(m.pending);
                    b.classList.toggle('d-none', m.pending <= 0);
                });
                if (m.total > lastTotal || m.pending > lastPending) {
                    lastTotal   = m.total;
                    lastPending = m.pending;
                    const notice = document.getElementById('roLiveSyncNotice');
                    if (notice) notice.classList.remove('d-none');
                }
            }).catch(function () { /* ignore background poll hiccups */ });
        }, 25000);
    }

    // Bold animated KPI & metric count-up engine across all dashboards
    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!reduceMotion && typeof window.requestAnimationFrame === 'function') {
        document.querySelectorAll('.kpi-value, .wb-count-up').forEach(function (el) {
            const raw = (el.textContent || '').trim();
            if (!raw) return;
            // Match optional prefix (e.g. 'ETB '), numeric body (digits + optional commas/decimal), optional suffix (e.g. '%')
            const match = raw.match(/^([^\d\-]*?)(\d[\d,]*(?:\.\d+)?)([^\d]*)$/);
            if (!match) return;
            const prefix = match[1];
            const numStr = match[2];
            const suffix = match[3];
            const decimals = numStr.indexOf('.') !== -1 ? numStr.split('.')[1].length : 0;
            const target = parseFloat(numStr.replace(/,/g, ''));
            if (!isFinite(target) || target <= 0) return;

            const startTs = performance.now();
            const duration = 680;
            const hasComma = numStr.indexOf(',') !== -1;

            function formatNum(val) {
                const fixed = val.toFixed(decimals);
                if (!hasComma) return fixed;
                const parts = fixed.split('.');
                parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                return parts.join('.');
            }

            function step(now) {
                const progress = Math.min(1, (now - startTs) / duration);
                const eased = 1 - Math.pow(1 - progress, 3);
                el.textContent = prefix + formatNum(target * eased) + suffix;
                if (progress < 1) {
                    requestAnimationFrame(step);
                } else {
                    el.textContent = raw;
                }
            }
            requestAnimationFrame(step);
        });
    }

})();
