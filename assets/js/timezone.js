(function () {
    'use strict';

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    var COOKIE_NAME = 'rb_timezone';
    var existing = document.cookie
        .split(';')
        .map(function (chunk) {
            return chunk.trim();
        })
        .find(function (chunk) {
            return chunk.indexOf(COOKIE_NAME + '=') === 0;
        });

    var detectedTz = null;
    try {
        detectedTz = Intl.DateTimeFormat().resolvedOptions().timeZone;
    } catch (err) {
        detectedTz = null;
    }

    if (!detectedTz) {
        return;
    }

    if (existing) {
        var currentValue = decodeURIComponent(existing.split('=').slice(1).join('='));
        if (currentValue === detectedTz) {
            return;
        }
    }

    var expires = new Date(Date.now() + 365 * 24 * 60 * 60 * 1000).toUTCString();
    document.cookie = [
        COOKIE_NAME + '=' + encodeURIComponent(detectedTz),
        'expires=' + expires,
        'path=/',
        'SameSite=Lax'
    ].join('; ');
})();
