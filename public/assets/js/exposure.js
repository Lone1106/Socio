/**
 * Exposure check (dashboard, administrators): <div data-exposure-check="data/socio.sqlite" hidden>, one per private
 * file (database, .env). Requests each file the way a stranger would; if the web server delivers it, the .htaccess
 * protection isn't working and that warning is shown.
 */
(function () {
    'use strict';
    if (!window.fetch) return;
    document.querySelectorAll('[data-exposure-check]').forEach(function (box) {
        fetch(box.getAttribute('data-exposure-check'), { method: 'HEAD', cache: 'no-store', credentials: 'omit' })
            .then(function (res) {
                if (res.ok) box.hidden = false;
            })
            .catch(function () { /* not reachable = fine */ });
    });
})();
