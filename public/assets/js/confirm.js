/**
 * Confirmation dialog for destructive forms: <form data-confirm="Really delete …?">,
 * or on a single submit button when a form has several: <button data-confirm="…">.
 *
 * Shows the app's own modal (#confirm-dialog, app/Views/layouts/confirm_dialog.php) instead of the browser's confirm().
 * The confirm button is labelled like the clicked submit button (or data-confirm-button) and is red when that
 * button is a .btn-danger. Focus starts on "Cancel"; Escape and a click on the backdrop cancel too.
 */
(function () {
    'use strict';

    var dialog = document.getElementById('confirm-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return; // no dialog on this page (login etc.) or a very old browser: forms submit without confirmation
    }
    var message = dialog.querySelector('[data-confirm-message]');
    var okBtn = dialog.querySelector('[data-confirm-ok]');
    var cancelBtn = dialog.querySelector('[data-confirm-cancel]');
    var defaultOk = okBtn.textContent;
    var pending = null;   // {form, submitter} waiting for an answer
    var approved = null;  // form allowed through on the next submit

    /** Visible text of a button, without screen-reader-only parts. */
    function label(btn) {
        var clone = btn.cloneNode(true);
        clone.querySelectorAll('.visually-hidden, svg').forEach(function (n) { n.remove(); });
        return clone.textContent.replace(/\s+/g, ' ').trim();
    }

    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        var submitter = ev.submitter || null;
        var source = submitter && submitter.hasAttribute('data-confirm') ? submitter : form;
        var msg = source.getAttribute('data-confirm');
        if (!msg) return;
        if (approved === form) {
            approved = null;
            return;
        }
        ev.preventDefault();

        var text = source.getAttribute('data-confirm-button') || (submitter && label(submitter)) || defaultOk;
        message.textContent = msg;
        okBtn.textContent = text === cancelBtn.textContent ? defaultOk : text;
        okBtn.classList.toggle('btn-danger-solid', !!(submitter && submitter.classList.contains('btn-danger')));
        pending = { form: form, submitter: submitter };
        dialog.showModal();
        cancelBtn.focus();
    });

    okBtn.addEventListener('click', function () {
        var p = pending;
        pending = null;
        dialog.close();
        if (!p) return;
        approved = p.form;
        if (p.submitter && typeof p.form.requestSubmit === 'function') {
            p.form.requestSubmit(p.submitter); // keeps the submitter's name/value
        } else {
            p.form.requestSubmit ? p.form.requestSubmit() : p.form.submit();
        }
    });

    cancelBtn.addEventListener('click', function () {
        dialog.close();
    });

    dialog.addEventListener('close', function () {
        pending = null;
    });

    // Click on the backdrop (outside the dialog box) cancels
    dialog.addEventListener('click', function (ev) {
        if (ev.target === dialog) {
            dialog.close();
        }
    });
})();
