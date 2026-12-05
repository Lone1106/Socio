/**
 * Test version (socio.testMode, <html data-test-mode="note">): the app can only be looked at. Every form that
 * would change something is disabled and gets the note next to it – once per form, once per table for the small
 * button forms in table rows. Forms that change nothing stored carry data-test-allowed (sign-in, sign-out,
 * showing an IBAN). The server refuses the rest anyway (App\Filters\PageAccess); this only shows it.
 */
(function () {
    'use strict';

    var text = document.documentElement.getAttribute('data-test-mode');
    if (!text) return;

    var noted = [];
    var note = function (container) {
        if (noted.indexOf(container) !== -1) return;
        noted.push(container);
        var p = document.createElement('p');
        p.className = 'test-mode-note';
        p.textContent = text;
        if (container.tagName === 'FORM') {
            // Inside the form's action bar, if it has one – the bar ends flush with the card, a note after it would be cut off
            var bars = container.querySelectorAll(':scope > .form-actions');
            (bars.length ? bars[bars.length - 1] : container).appendChild(p);
        } else {
            container.parentNode.insertBefore(p, container);
        }
    };

    document.querySelectorAll('form[method="post"]:not([data-test-allowed])').forEach(function (form) {
        var controls = Array.prototype.slice.call(form.elements); // includes controls outside with form="id"
        controls.forEach(function (el) {
            if (el.type === 'hidden') return;
            el.disabled = true;
            if (el.matches('button, [type=submit]')) el.title = text;
        });
        // Where the note goes: the visible form itself, or – for a hidden form – where its buttons are
        var anchor = form.hidden ? controls.filter(function (el) { return el.type !== 'hidden'; })[0] : form;
        if (!anchor) return;
        var table = anchor.closest('.table-scroll, table');
        note(table || (form.hidden ? anchor.closest('form') || anchor.parentElement : form));
    });
})();
