/**
 * Mobile navigation: off-canvas sidebar opened by the menu button in the top bar.
 * Closes via backdrop, close button or Escape. While open, the page behind is inert.
 */
(function () {
    'use strict';
    var navToggle = document.querySelector('[data-nav-toggle]');
    var sidebar = document.getElementById('sidebar');
    if (!navToggle || !sidebar) return;

    var behind = document.querySelectorAll('.topbar, .content, .credit, .skip-link');

    function setNav(open) {
        var wasOpen = document.body.classList.contains('nav-open');
        document.body.classList.toggle('nav-open', open);
        navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        behind.forEach(function (el) {
            if (open) { el.setAttribute('inert', ''); } else { el.removeAttribute('inert'); }
        });
        if (open) {
            var first = sidebar.querySelector('nav a');
            if (first) setTimeout(function () { first.focus({ preventScroll: true }); }, 50);
        } else if (wasOpen) {
            navToggle.focus({ preventScroll: true });
        }
    }

    navToggle.addEventListener('click', function () {
        setNav(!document.body.classList.contains('nav-open'));
    });
    document.querySelectorAll('[data-nav-close]').forEach(function (el) {
        el.addEventListener('click', function () { setNav(false); });
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && document.body.classList.contains('nav-open')) setNav(false);
    });
    // Back to desktop width → reset the drawer
    window.matchMedia('(min-width: 801px)').addEventListener('change', function (mq) {
        if (mq.matches) setNav(false);
    });
})();
