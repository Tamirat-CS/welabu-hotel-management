/* =========================================================================
 * Welabu Motel — React 18 Interactive App Shell Components
 * Mounted cleanly inside the PHP/PWA container without external build steps.
 * ========================================================================= */
(function () {
    'use strict';

    if (typeof window.React === 'undefined' || typeof window.ReactDOM === 'undefined') {
        return;
    }

    const e = window.React.createElement;
    const { useState, useEffect, useCallback } = window.React;

    const ROLE_META = {
        admin: {
            title: 'Admin',
            badgeBg: '#dc2626',
            badgeFg: '#ffffff',
            icon: 'bi-shield-lock-fill',
            scope: 'Full motel operations, staff roles, settings & incoming remote orders',
        },
        manager: {
            title: 'Manager',
            badgeBg: '#1d4ed8',
            badgeFg: '#ffffff',
            icon: 'bi-briefcase-fill',
            scope: 'Daily operations, rooms, reservations, reports & incoming orders',
        },
        accountant: {
            title: 'Accountant',
            badgeBg: '#b45309',
            badgeFg: '#ffffff',
            icon: 'bi-calculator-fill',
            scope: 'CBE & Telebirr payment verification, invoices & financial reports',
        },
        receptionist: {
            title: 'Receptionist',
            badgeBg: '#0d9488',
            badgeFg: '#ffffff',
            icon: 'bi-person-badge-fill',
            scope: 'Front desk check-in/out, guest bookings & live delivery orders',
        },
        housekeeping: {
            title: 'Housekeeping',
            badgeBg: '#15803d',
            badgeFg: '#ffffff',
            icon: 'bi-brush-fill',
            scope: 'Room readiness board, maintenance tasks & incoming service orders',
        },
        customer: {
            title: 'Customer',
            badgeBg: '#0b6e3a',
            badgeFg: '#ffffff',
            icon: 'bi-bag-heart-fill',
            scope: 'Order food & services online, upload receipts & track live delivery',
        },
    };

    function WmInlineSvg(size) {
        return e(
            'svg',
            { viewBox: '0 0 64 64', width: size || 22, height: size || 22, 'aria-hidden': 'true' },
            e('polygon', { points: '27,13 32,7 37,13 35,16 29,16', fill: '#fde047' }),
            e('path', {
                d: 'M10 21 L16 44 L22 29 L28 44 L34 21',
                fill: 'none',
                stroke: '#ffffff',
                strokeWidth: '5.2',
                strokeLinecap: 'round',
                strokeLinejoin: 'round',
            }),
            e('path', {
                d: 'M33 44 L33 21 L43.5 35 L54 21 L54 44',
                fill: 'none',
                stroke: '#facc15',
                strokeWidth: '5.2',
                strokeLinecap: 'round',
                strokeLinejoin: 'round',
            })
        );
    }

    function LoginRolePreview() {
        const selectEl = document.getElementById('loginAccountSelect');
        const userInput = document.getElementById('username');
        const pwInput = document.getElementById('password');
        const [selectedRole, setSelectedRole] = useState('');
        const [selectedUsername, setSelectedUsername] = useState('');

        const readSelection = useCallback(function () {
            if (!selectEl) return;
            const opt = selectEl.options[selectEl.selectedIndex];
            const val = selectEl.value || '';
            const role = opt ? (opt.getAttribute('data-role') || '') : '';
            if (!val || val === '__register_customer__' || !role) {
                setSelectedRole('');
                setSelectedUsername('');
                return;
            }
            setSelectedRole(role);
            setSelectedUsername(val);
        }, [selectEl]);

        useEffect(function () {
            readSelection();
            if (!selectEl) return;
            selectEl.addEventListener('change', readSelection);
            if (userInput) {
                userInput.addEventListener('input', readSelection);
            }
            return function () {
                selectEl.removeEventListener('change', readSelection);
                if (userInput) {
                    userInput.removeEventListener('input', readSelection);
                }
            };
        }, [selectEl, userInput, readSelection]);

        const pickRole = function (roleKey) {
            if (!selectEl) return;
            for (let i = 0; i < selectEl.options.length; i++) {
                const o = selectEl.options[i];
                if (o.getAttribute('data-role') === roleKey && o.value && o.value !== '__register_customer__') {
                    selectEl.value = o.value;
                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    if (pwInput) pwInput.focus();
                    break;
                }
            }
        };

        const quickButtons = e(
            'div',
            { className: 'wb-role-btn-grid' },
            Object.keys(ROLE_META).map(function (rk) {
                const m = ROLE_META[rk];
                const isActive = selectedRole === rk;
                return e(
                    'button',
                    {
                        key: rk,
                        type: 'button',
                        className: 'wb-role-quick-btn' + (isActive ? ' is-active' : ''),
                        style: isActive ? { backgroundColor: m.badgeBg, color: m.badgeFg, borderColor: m.badgeBg } : null,
                        onClick: function () { pickRole(rk); },
                    },
                    e('i', { className: 'bi ' + m.icon + ' me-1' }),
                    m.title
                );
            })
        );

        if (!selectedRole || !ROLE_META[selectedRole]) {
            return e(
                'div',
                { className: 'wb-react-role-wrap' },
                quickButtons,
                e(
                    'div',
                    { className: 'wb-react-role-hint mt-2' },
                    e('i', { className: 'bi bi-person-check-fill text-success me-2' }),
                    e('span', { className: 'fw-semibold' }, 'Choose a role from the dropdown or tap a role button above.')
                )
            );
        }

        const meta = ROLE_META[selectedRole];
        return e(
            'div',
            { className: 'wb-react-role-wrap' },
            quickButtons,
            e(
                'div',
                { className: 'wb-react-role-card mt-2', role: 'status', 'aria-live': 'polite' },
                e(
                    'div',
                    { className: 'wb-react-role-top' },
                    e(
                        'span',
                        {
                            className: 'wb-react-role-pill',
                            style: { backgroundColor: meta.badgeBg, color: meta.badgeFg },
                        },
                        e('i', { className: 'bi ' + meta.icon + ' me-1' }),
                        meta.title
                    ),
                    e('code', { className: 'wb-react-role-user fw-bold' }, '@' + selectedUsername)
                ),
                e('div', { className: 'wb-react-role-desc fw-semibold' }, meta.scope)
            )
        );
    }

    function AppLiveCommandBar(props) {
        const portal = props.portal || 'staff';
        const base = (props.baseUrl || '').replace(/\/+$/, '');
        const canViewOrders = props.canViewOrders === true;
        const [metrics, setMetrics] = useState(null);
        const [dbReady, setDbReady] = useState(true);
        const [refreshing, setRefreshing] = useState(false);

        const fetchLive = useCallback(function () {
            if (typeof window.WelabuApp === 'undefined' || !window.WelabuApp.api) return;
            setRefreshing(true);
            window.WelabuApp.api('/api/orders')
                .then(function (data) {
                    if (data && data.ok) {
                        setDbReady(true);
                        if (data.metrics) {
                            setMetrics(data.metrics);
                        } else if (Array.isArray(data.orders)) {
                            const pending = data.orders.filter(function (o) { return o.status === 'pending_verification'; }).length;
                            const active = data.orders.filter(function (o) { return ['verified', 'preparing', 'out_for_delivery'].indexOf(o.status) !== -1; }).length;
                            const delivered = data.orders.filter(function (o) { return o.status === 'delivered'; }).length;
                            setMetrics({ total: data.orders.length, pending: pending, active_delivery: active, delivered: delivered });
                        }
                    }
                })
                .catch(function () { /* non-fatal offline fallback */ })
                .finally(function () { setRefreshing(false); });
        }, []);

        useEffect(function () {
            if (!canViewOrders && portal !== 'customer') return;
            fetchLive();
            const timer = setInterval(function () {
                if (!document.hidden) fetchLive();
            }, 25000);
            return function () { clearInterval(timer); };
        }, [canViewOrders, portal, fetchLive]);

        return e(
            'div',
            { className: 'wb-react-appbar shadow-sm mb-3' },
            e(
                'div',
                { className: 'wb-react-appbar-left' },
                e('span', { className: 'wb-react-appbar-logo', 'aria-hidden': 'true' }, WmInlineSvg(22)),
                e(
                    'div',
                    null,
                    e('div', { className: 'wb-react-appbar-title' }, 'Welabu Motel App'),
                    e(
                        'div',
                        { className: 'wb-react-appbar-sub' },
                        e('span', { className: 'wb-dot ' + (dbReady ? 'is-online' : 'is-offline') }),
                        dbReady ? 'Cloud Sync Live' : 'Offline Mode'
                    )
                )
            ),
            metrics && e(
                'div',
                { className: 'wb-react-appbar-metrics' },
                e('span', { className: 'wb-metric-chip is-warn' }, metrics.pending + ' Pending'),
                e('span', { className: 'wb-metric-chip is-info' }, metrics.active_delivery + ' Active'),
                e('span', { className: 'wb-metric-chip is-ok' }, metrics.delivered + ' Delivered')
            ),
            e(
                'div',
                { className: 'wb-react-appbar-actions' },
                portal === 'customer'
                    ? e(
                        'a',
                        { href: base + '/order', className: 'btn btn-sm btn-success fw-bold' },
                        e('i', { className: 'bi bi-bag-plus-fill me-1' }),
                        'Order Now'
                    )
                    : [
                        e(
                            'a',
                            { key: 'dash', href: base + '/dashboard', className: 'btn btn-sm btn-outline-success fw-bold' },
                            e('i', { className: 'bi bi-speedometer2 me-1' }),
                            'Dashboard'
                        ),
                        canViewOrders && e(
                            'a',
                            { key: 'ord', href: base + '/remote-orders', className: 'btn btn-sm btn-success fw-bold' },
                            e('i', { className: 'bi bi-bag-heart-fill me-1' }),
                            'Orders' + (metrics && metrics.pending > 0 ? ' (' + metrics.pending + ')' : '')
                        ),
                    ],
                e(
                    'button',
                    {
                        type: 'button',
                        className: 'btn btn-sm btn-warning text-dark fw-bold',
                        onClick: fetchLive,
                        disabled: refreshing,
                        title: 'Sync Live App Data',
                    },
                    e('i', { className: 'bi ' + (refreshing ? 'bi-hourglass-split' : 'bi-arrow-repeat') + ' me-1' }),
                    'Sync'
                )
            )
        );
    }

    function mountReactIslands() {
        const mountNode = function (el, comp) {
            if (!el) return;
            if (typeof window.ReactDOM.createRoot === 'function') {
                window.ReactDOM.createRoot(el).render(comp);
            } else if (typeof window.ReactDOM.render === 'function') {
                window.ReactDOM.render(comp, el);
            }
        };

        const loginMount = document.getElementById('reactLoginRoleMount');
        if (loginMount) {
            mountNode(loginMount, e(LoginRolePreview));
        }

        const appBarMount = document.getElementById('reactAppLiveMount');
        if (appBarMount) {
            mountNode(appBarMount, e(AppLiveCommandBar, {
                portal: appBarMount.getAttribute('data-portal') || 'staff',
                baseUrl: appBarMount.getAttribute('data-base') || '',
                canViewOrders: appBarMount.getAttribute('data-orders-view') === '1',
            }));
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mountReactIslands);
    } else {
        mountReactIslands();
    }
})();
