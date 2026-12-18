/* =========================================================
 * Welabu Motel — Global App Runtime & Offline-First Engine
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

    // Confirmation dialog + offline submission protection + private cache clear on login/logout
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        var msg = form.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            event.preventDefault();
            return;
        }
        var method = (form.getAttribute('method') || 'get').toUpperCase();
        var action = (form.getAttribute('action') || window.location.href).toLowerCase();
        if (method === 'POST' && navigator.onLine === false) {
            event.preventDefault();
            showOfflineToast('You are offline. Viewing & navigating cached pages works offline — reconnect to submit changes.');
            return;
        }
        if (method === 'POST' && (action.endsWith('/login') || action.endsWith('/logout') || action.endsWith('/register'))) {
            clearPrivateOfflineState();
        }
    });

    function clearPrivateOfflineState() {
        try {
            Object.keys(localStorage).forEach(function (k) {
                if (k.indexOf('welabu_api_cache:') === 0) localStorage.removeItem(k);
            });
            sessionStorage.removeItem('welabu_warmed_once');
        } catch (e) {}
        if (navigator.serviceWorker && navigator.serviceWorker.controller) {
            navigator.serviceWorker.controller.postMessage({ type: 'CLEAR_PRIVATE_CACHES' });
        }
    }

    function showOfflineToast(text) {
        var existing = document.getElementById('wbOfflineActionBanner');
        if (existing) existing.remove();
        var div = document.createElement('div');
        div.id = 'wbOfflineActionBanner';
        div.className = 'alert alert-warning border-warning shadow-lg fw-bold position-fixed bottom-0 end-0 m-3';
        div.style.zIndex = '2000';
        div.style.maxWidth = '420px';
        div.innerHTML = '<i class="bi bi-wifi-off me-2 text-danger"></i>' + text +
            ' <button type="button" class="btn-close ms-2" aria-label="Close"></button>';
        div.querySelector('.btn-close').addEventListener('click', function () { div.remove(); });
        document.body.appendChild(div);
        setTimeout(function () { if (div.parentNode) div.remove(); }, 5500);
    }

    // Expose CSRF token & App REST API helper (with automatic offline JSON snapshot cache)
    const meta = document.querySelector('meta[name="csrf-token"]');
    window.EthioHMS = window.EthioHMS || {};
    window.EthioHMS.csrfToken = meta ? meta.getAttribute('content') : '';

    const swMeta    = document.querySelector('meta[name="app-sw-url"]');
    const scopeMeta = document.querySelector('meta[name="app-sw-scope"]');
    const appBase   = scopeMeta ? scopeMeta.getAttribute('content') : '/';

    function readApiSnapshot(endpoint) {
        try {
            const raw = localStorage.getItem('welabu_api_cache:' + endpoint);
            return raw ? JSON.parse(raw) : null;
        } catch (e) { return null; }
    }

    function writeApiSnapshot(endpoint, payload) {
        try {
            if (payload && payload.ok) {
                localStorage.setItem('welabu_api_cache:' + endpoint, JSON.stringify(payload));
            }
        } catch (e) {}
    }

    window.WelabuApp = {
        baseUrl: appBase.replace(/\/+$/, ''),
        isOnline: function () { return navigator.onLine !== false; },
        api: function (endpoint, options) {
            const path = endpoint.startsWith('/') ? endpoint : '/' + endpoint;
            const opts = Object.assign({ credentials: 'same-origin', headers: {} }, options || {});
            opts.headers = Object.assign({
                'Accept': 'application/json',
                'X-CSRF-TOKEN': window.EthioHMS.csrfToken || ''
            }, opts.headers);
            return fetch(this.baseUrl + path, opts).then(function (res) {
                const isCachedHeader = res.headers.get('X-Welabu-Offline') === '1';
                return res.json().then(function (json) {
                    if (json && json.ok && !isCachedHeader) {
                        writeApiSnapshot(path, json);
                    }
                    if (isCachedHeader && json) {
                        json._cachedOffline = true;
                    }
                    return json;
                });
            }).catch(function () {
                const snap = readApiSnapshot(path);
                if (snap) {
                    snap._cachedOffline = true;
                    return snap;
                }
                throw new Error('Offline');
            });
        },
        collectRoleNavUrls: function () {
            const urls = [];
            const seen = {};
            const candidates = document.querySelectorAll('.app-sidebar-nav a.nav-item, .customer-topbar a.btn, .app-bottom-nav a');
            candidates.forEach(function (a) {
                const href = a.getAttribute('href');
                if (!href || href.indexOf('http') === 0 || href.indexOf('#') === 0) return;
                const full = new URL(href, window.location.origin).href;
                if (!seen[full]) { seen[full] = true; urls.push(full); }
            });
            return urls;
        },
        warmOfflinePages: function () {
            const urls = this.collectRoleNavUrls();
            if (urls.length === 0) return Promise.resolve(0);
            if (navigator.serviceWorker && navigator.serviceWorker.controller) {
                navigator.serviceWorker.controller.postMessage({ type: 'WARM_PAGES', urls: urls });
            }
            if (!('caches' in window)) return Promise.resolve(0);
            return caches.open('welabu-pages-v5').then(async function (cache) {
                let saved = 0;
                for (const u of urls.slice(0, 12)) {
                    try {
                        const existing = await cache.match(u);
                        if (existing) { saved++; continue; }
                        const res = await fetch(u, { credentials: 'same-origin' });
                        if (res && res.ok && (res.headers.get('content-type') || '').indexOf('text/html') !== -1) {
                            await cache.put(u, res);
                            saved++;
                        }
                    } catch (e) {}
                }
                return saved;
            });
        },
        getCachedPageCount: function () {
            if (!('caches' in window)) return Promise.resolve(0);
            return caches.open('welabu-pages-v5').then(function (c) {
                return c.keys().then(function (k) { return k.length; });
            }).catch(function () { return 0; });
        }
    };

    // Detect standalone installed app mode
    if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) {
        document.body.classList.add('is-standalone-app');
    }

    // Register Progressive Web App Service Worker & gently cache active session pages if not in strict Save-Data mode
    if ('serviceWorker' in navigator && swMeta) {
        const swUrl = swMeta.getAttribute('content');
        const swScope = scopeMeta ? scopeMeta.getAttribute('content') : '/';
        if (swUrl) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register(swUrl, { scope: swScope }).then(function () {
                    const saveData = navigator.connection && navigator.connection.saveData === true;
                    const isAuthPortal = document.body.classList.contains('layout-app') || document.body.classList.contains('page-customer-portal');
                    if (isAuthPortal && !saveData && navigator.onLine !== false) {
                        try {
                            if (!sessionStorage.getItem('welabu_warmed_once')) {
                                sessionStorage.setItem('welabu_warmed_once', '1');
                                setTimeout(function () {
                                    window.WelabuApp.warmOfflinePages().then(function () {
                                        window.dispatchEvent(new CustomEvent('welabu-cache-updated'));
                                    });
                                }, 1400);
                            }
                        } catch (e) {}
                    }
                }).catch(function () { /* non-fatal on self-signed local certs */ });
            });
        }
    }

    // Cache the currently opened page HTML directly as a fast fallback too
    if ('caches' in window && navigator.onLine !== false && (document.body.classList.contains('layout-app') || document.body.classList.contains('page-customer-portal'))) {
        window.addEventListener('load', function () {
            caches.open('welabu-pages-v5').then(function (cache) {
                cache.match(window.location.href).then(function (hit) {
                    if (!hit) {
                        fetch(window.location.href, { credentials: 'same-origin' }).then(function (r) {
                            if (r && r.ok) cache.put(window.location.href, r);
                        }).catch(function () {});
                    }
                });
            }).catch(function () {});
        });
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

    // Live background sync for staff dashboards & remote order queues
    const roCard = document.getElementById('remoteOrdersCard');
    if (roCard) {
        let lastTotal   = parseInt(roCard.getAttribute('data-orders-total') || '0', 10);
        let lastPending = parseInt(roCard.getAttribute('data-orders-pending') || '0', 10);
        setInterval(function () {
            if (document.hidden || navigator.onLine === false) return;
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
