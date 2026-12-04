/**
 * Form helpers
 * - After a failed submit, focus the first invalid field (its error text is linked via aria-describedby)
 * - "Today" button next to date fields: <button data-today="input-id">
 */
(function () {
    'use strict';

    var firstInvalid = document.querySelector('[aria-invalid="true"]');
    if (firstInvalid) {
        firstInvalid.focus();
    }

    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-today]');
        if (!btn) return;
        var input = document.getElementById(btn.getAttribute('data-today'));
        if (!input) return;
        var d = new Date();
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        input.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
})();
