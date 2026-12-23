document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const root = document.getElementById('oauth-result-root');
    if (!root) return;

    const success = root.dataset.success === '1';
    const message = root.dataset.message || '';

    const payload = {
        type: 'drive-oauth-complete',
        success,
        message,
    };

    try {
        if (window.opener && !window.opener.closed) {
            window.opener.postMessage(payload, '*');
        }
    } catch {
        // Cross-origin opener notification fallback
    }

    document.getElementById('btn-close-tab')?.addEventListener('click', function () {
        window.close();
    });

    if (success) {
        setTimeout(function () {
            if (window.opener && !window.opener.closed) {
                window.close();
            }
        }, 2500);
    }
});
