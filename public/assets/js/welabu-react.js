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

    const ROLE_QUICK_ACTIONS = {
        admin: [
            { label: 'Staff & Handover', path: '/users', icon: 'bi-people-fill', cls: 'btn-outline-primary' },
            { label: 'Services & Photos', path: '/services', icon: 'bi-images', cls: 'btn-outline-success' },
        ],
        manager: [
            { label: 'Reports', path: '/reports', icon: 'bi-graph-up-arrow', cls: 'btn-outline-primary' },
            { label: 'Rooms', path: '/rooms', icon: 'bi-door-closed-fill', cls: 'btn-outline-success' },
        ],
        accountant: [
            { label: 'Invoices', path: '/invoices', icon: 'bi-receipt', cls: 'btn-outline-primary' },
            { label: 'Payments', path: '/payments', icon: 'bi-cash-coin', cls: 'btn-outline-success' },
        ],
        receptionist: [
            { label: 'New Booking', path: '/reservations/new', icon: 'bi-plus-circle-fill', cls: 'btn-outline-primary' },
            { label: 'Reservations', path: '/reservations', icon: 'bi-calendar-check', cls: 'btn-outline-success' },
        ],
        housekeeping: [
            { label: 'Cleaning Board', path: '/housekeeping', icon: 'bi-kanban-fill', cls: 'btn-outline-primary' },
            { label: 'My Tasks', path: '/housekeeping/my', icon: 'bi-check2-square', cls: 'btn-outline-success' },
        ],
        customer: [
            { label: 'Services & Photos', path: '/services/browse', icon: 'bi-images', cls: 'btn-outline-success' },
            { label: 'Track Order', path: '/order/track', icon: 'bi-search', cls: 'btn-outline-primary' },
        ],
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

    function formatEatClock() {
        try {
            return new Date().toLocaleTimeString('en-US', {
                timeZone: 'Africa/Addis_Ababa',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: true,
            });
        } catch (err) {
            return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        }
    }

    function AppLiveCommandBar(props) {
        const portal = props.portal || 'staff';
        const roleCode = (props.roleCode || (portal === 'customer' ? 'customer' : 'staff')).toLowerCase();
        const base = (props.baseUrl || '').replace(/\/+$/, '');
        const canViewOrders = props.canViewOrders === true;
        const [metrics, setMetrics] = useState(null);
        const [dbReady, setDbReady] = useState(true);
        const [refreshing, setRefreshing] = useState(false);
        const [clockText, setClockText] = useState(formatEatClock);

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
            const clockTimer = setInterval(function () {
                if (!document.hidden) setClockText(formatEatClock());
            }, 1000);
            return function () { clearInterval(clockTimer); };
        }, []);

        useEffect(function () {
            if (!canViewOrders && portal !== 'customer') return;
            fetchLive();
            const timer = setInterval(function () {
                if (!document.hidden) fetchLive();
            }, 25000);
            return function () { clearInterval(timer); };
        }, [canViewOrders, portal, fetchLive]);

        const roleLinks = ROLE_QUICK_ACTIONS[roleCode] || [];

        return e(
            'div',
            { className: 'wb-react-appbar shadow-sm mb-3 wb-fade-slide' },
            e(
                'div',
                { className: 'wb-react-appbar-left' },
                e('span', { className: 'wb-react-appbar-logo wb-logo-pulse', 'aria-hidden': 'true' }, WmInlineSvg(22)),
                e(
                    'div',
                    null,
                    e('div', { className: 'wb-react-appbar-title wb-text-animated' }, 'Welabu Motel App'),
                    e(
                        'div',
                        { className: 'wb-react-appbar-sub' },
                        e('span', { className: 'wb-dot ' + (dbReady ? 'is-online' : 'is-offline') }),
                        e('span', null, dbReady ? 'Cloud Sync Live' : 'Offline Mode'),
                        e('span', { className: 'wb-clock-chip ms-1' },
                            e('i', { className: 'bi bi-clock-fill me-1' }),
                            clockText
                        )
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
                roleLinks.map(function (item) {
                    return e(
                        'a',
                        { key: item.path, href: base + item.path, className: 'btn btn-sm fw-bold ' + item.cls },
                        e('i', { className: 'bi ' + item.icon + ' me-1' }),
                        item.label
                    );
                }),
                portal === 'customer'
                    ? e(
                        'a',
                        { href: base + '/order', className: 'btn btn-sm btn-success fw-bold' },
                        e('i', { className: 'bi bi-bag-plus-fill me-1' }),
                        'Order Now'
                    )
                    : canViewOrders && e(
                        'a',
                        { href: base + '/remote-orders', className: 'btn btn-sm btn-success fw-bold' },
                        e('i', { className: 'bi bi-bag-heart-fill me-1' }),
                        'Orders' + (metrics && metrics.pending > 0 ? ' (' + metrics.pending + ')' : '')
                    ),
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

        const appBarMount = document.getElementById('reactAppLiveMount');
        if (appBarMount) {
            mountNode(appBarMount, e(AppLiveCommandBar, {
                portal: appBarMount.getAttribute('data-portal') || 'staff',
                roleCode: appBarMount.getAttribute('data-role') || '',
                userName: appBarMount.getAttribute('data-user') || '',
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
