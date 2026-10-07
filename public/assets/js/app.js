/* =========================================================
 * Ethiopian Hotel Management System — Global JS
 * ========================================================= */

(function () {
    'use strict';

    // Auto-dismiss alerts after 6 seconds
    document.querySelectorAll('.alert[role="alert"]').forEach(function (el) {
        setTimeout(function () {
            el.style.transition = 'opacity 0.4s ease';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 400);
        }, 6000);
    });

    // Expose CSRF token for future AJAX calls
    const meta = document.querySelector('meta[name="csrf-token"]');
    window.EthioHMS = window.EthioHMS || {};
    window.EthioHMS.csrfToken = meta ? meta.getAttribute('content') : '';

})();
