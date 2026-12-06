// Sidebar drawer, text size, offline notice and save protection.
(function () {
    'use strict';

    function safeGet(key) {
        try { return window.localStorage.getItem(key); } catch (e) { return null; }
    }
    function safeSet(key, value) {
        try { window.localStorage.setItem(key, value); } catch (e) { /* storage may be blocked */ }
    }

    /* ---------- Sidebar: always visible on large screens, a slide-in drawer on phones ---------- */

    function initSidebar() {
        var sidebar = document.getElementById('sidebar');
        var toggle = document.getElementById('menu-button');
        var scrim = document.querySelector('.scrim');
        if (!sidebar || !toggle) { return; }

        function setOpen(open) {
            sidebar.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', String(open));
            if (scrim) { scrim.hidden = !open; }
            document.documentElement.style.overflow = open ? 'hidden' : '';
            if (open) {
                var current = sidebar.querySelector('.is-active') || sidebar.querySelector('a');
                if (current) { current.focus({ preventScroll: true }); }
            }
        }

        toggle.addEventListener('click', function () { setOpen(!sidebar.classList.contains('is-open')); });
        document.querySelectorAll('[data-sidebar-close]').forEach(function (button) {
            button.addEventListener('click', function () { setOpen(false); toggle.focus(); });
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && sidebar.classList.contains('is-open')) { setOpen(false); toggle.focus(); }
        });
        // Choosing a page, or opening a form window, folds the drawer away.
        sidebar.addEventListener('click', function (event) {
            if (event.target.closest('a')) { setOpen(false); }
        });
        // Rotating the phone or widening the window must not leave the page locked.
        window.addEventListener('resize', function () {
            if (window.innerWidth >= 992 && sidebar.classList.contains('is-open')) { setOpen(false); }
        });
        window.addEventListener('pageshow', function () { setOpen(false); });
    }

    /* ---------- Text size ---------- */

    function initTextSize() {
        var buttons = document.querySelectorAll('[data-text-size]');
        if (!buttons.length) { return; }
        var root = document.documentElement;

        function apply(size) {
            root.classList.remove('ts-lg', 'ts-xl');
            if (size === 'lg' || size === 'xl') { root.classList.add('ts-' + size); } else { size = 'md'; }
            buttons.forEach(function (button) {
                button.setAttribute('aria-pressed', String(button.getAttribute('data-text-size') === size));
            });
            return size;
        }

        apply(safeGet('atok.textsize'));
        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                var size = apply(button.getAttribute('data-text-size'));
                safeSet('atok.textsize', size);
            });
        });
    }

    /* ---------- Offline notice (mountain signal comes and goes) ---------- */

    function initOffline() {
        var banner = document.getElementById('offline-banner');
        if (!banner) { return; }
        function update() { banner.hidden = navigator.onLine !== false; }
        window.addEventListener('online', update);
        window.addEventListener('offline', update);
        update();
    }

    /* ---------- Saving: stop double sends on a slow connection ---------- */

    function initSaving() {
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form || (form.method || '').toLowerCase() !== 'post' || form.target === '_blank') { return; }
            window.setTimeout(function () {
                if (event.defaultPrevented) { return; }
                form.querySelectorAll('button:not([type]), button[type="submit"]').forEach(function (button) {
                    if (button.disabled) { return; }
                    button.disabled = true;
                    button.classList.add('is-saving');
                    button.setAttribute('data-original', button.innerHTML);
                    button.textContent = 'Please wait…';
                });
            }, 0);
        });
        // Coming back with the Back button should not leave buttons stuck on "Please wait".
        window.addEventListener('pageshow', function (event) {
            if (!event.persisted) { return; }
            document.querySelectorAll('button[data-original]').forEach(function (button) {
                button.disabled = false;
                button.classList.remove('is-saving');
                button.innerHTML = button.getAttribute('data-original');
                button.removeAttribute('data-original');
            });
        });
    }

    initSidebar();
    initTextSize();
    initOffline();
    initSaving();
}());
