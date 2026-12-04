/**
 * Dark mode toggle: <button data-theme-toggle aria-pressed="…">
 * The choice is stored in the cookie "socio_theme" (light|dark), so the server can render
 * <html data-theme="…"> right away – no flash of the wrong theme and no inline script needed.
 * Without a stored choice the operating system setting (prefers-color-scheme) is used.
 */
(function () {
    'use strict';
    var root = document.documentElement;
    var systemDark = window.matchMedia('(prefers-color-scheme: dark)');

    function isDark() {
        var chosen = root.getAttribute('data-theme');
        return chosen ? chosen === 'dark' : systemDark.matches;
    }

    function sync() {
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            btn.setAttribute('aria-pressed', isDark() ? 'true' : 'false');
        });
        var meta = document.querySelector('meta[name="color-scheme"]');
        if (meta) meta.setAttribute('content', isDark() ? 'dark' : 'light');
    }

    document.addEventListener('click', function (ev) {
        if (!ev.target.closest('[data-theme-toggle]')) return;
        var next = isDark() ? 'light' : 'dark';
        root.setAttribute('data-theme', next);
        document.cookie = 'socio_theme=' + next + '; path=/; max-age=31536000; SameSite=Lax'
            + (location.protocol === 'https:' ? '; Secure' : '');
        sync();
    });

    systemDark.addEventListener('change', sync);
    sync();
})();
