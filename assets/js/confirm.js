/**
 * Confirmation dialog for destructive forms: <form data-confirm="Really delete …?">,
 * or on a single submit button when a form has several: <button data-confirm="…">
 */
(function () {
    'use strict';
    document.addEventListener('submit', function (ev) {
        var source = ev.submitter && ev.submitter.hasAttribute('data-confirm') ? ev.submitter : ev.target;
        var msg = source.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            ev.preventDefault();
        }
    });
})();
