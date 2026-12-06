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

})();
