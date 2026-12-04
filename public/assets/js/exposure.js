/**
 * Exposure check (dashboard, administrators): <div data-exposure-check="data/socio.sqlite" hidden>
 * Requests the database file the way a stranger would. If the web server delivers it, the .htaccess protection
 * isn't working and the warning is shown.
 */
(function () {
    'use strict';
    var box = document.querySelector('[data-exposure-check]');
    if (!box || !window.fetch) return;
    fetch(box.getAttribute('data-exposure-check'), { method: 'HEAD', cache: 'no-store', credentials: 'omit' })
        .then(function (res) {
            if (res.ok) box.hidden = false;
        })
        .catch(function () { /* not reachable = fine */ });
})();
