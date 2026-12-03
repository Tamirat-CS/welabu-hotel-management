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

    // Expose CSRF token for future AJAX calls
    const meta = document.querySelector('meta[name="csrf-token"]');
    window.EthioHMS = window.EthioHMS || {};
    window.EthioHMS.csrfToken = meta ? meta.getAttribute('content') : '';

})();
