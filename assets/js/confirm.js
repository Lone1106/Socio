/**
 * Confirmation dialog for destructive forms: <form data-confirm="Really delete …?">
 */
(function () {
    'use strict';
    document.addEventListener('submit', function (ev) {
        var msg = ev.target.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            ev.preventDefault();
        }
    });
})();
