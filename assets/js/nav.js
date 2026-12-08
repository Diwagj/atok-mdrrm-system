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

    /* ---------- Tables: give every cell its column heading, for the card layout on small screens ---------- */

    function labelTables(root) {
        (root || document).querySelectorAll('table.table').forEach(function (table) {
            var heads = Array.prototype.slice.call(table.querySelectorAll('thead th')).map(function (th) { return th.textContent.trim(); });
            if (!heads.length || table.querySelector('[colspan], [rowspan]')) { return; }
            table.querySelectorAll('tbody tr').forEach(function (row) {
                Array.prototype.forEach.call(row.children, function (cell, index) {
                    if (cell.tagName === 'TD' && heads[index] && !cell.hasAttribute('data-label')) { cell.setAttribute('data-label', heads[index]); }
                });
            });
        });
    }

    // A table that is wider than its box becomes a list of cards. Measured from the normal table each time,
    // so it switches back by itself when the window or the text size gives it enough room.
    function fitTables() {
        document.querySelectorAll('.table-responsive').forEach(function (box) {
            var table = box.querySelector('table.table');
            if (!table) { return; }
            box.classList.remove('is-stacked');
            if (table.scrollWidth > box.clientWidth + 1) { box.classList.add('is-stacked'); }
        });
    }

    function initTables() {
        var pending = false;
        function refresh() {
            labelTables(document);
            fitTables();
        }
        function schedule() {
            if (pending) { return; }
            pending = true;
            window.requestAnimationFrame(function () { pending = false; refresh(); });
        }
        refresh();
        window.atokLabelTables = refresh;
        window.addEventListener('resize', schedule);
        window.addEventListener('load', schedule);
        // Live search and other updates replace table rows, so check new ones as they arrive.
        if (window.MutationObserver) {
            var observer = new MutationObserver(function (records) {
                var tableChanged = records.some(function (r) { return r.target.nodeType === 1 && !r.target.classList.contains('table-responsive') ? !!r.target.closest('.table-responsive, [data-live-results]') || r.target.matches('[data-live-results]') : false; });
                if (tableChanged) { schedule(); }
            });
            observer.observe(document.body, { childList: true, subtree: true });
        }
        // Text size changes alter the room available.
        if (window.MutationObserver) { new MutationObserver(schedule).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] }); }
    }

    /* ---------- Gentle section snapping ---------- */

    function initSnap() {
        var footer = document.querySelector('.site-footer');
        if (!footer || document.body.hasAttribute('data-no-snap')) { return; }
        var root = document.documentElement;
        var reduce = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;

        // Snapping is allowed only when it can never hide anything.
        function evaluate() {
            var bar = document.querySelector('.topbar');
            var visible = window.innerHeight - (bar ? bar.offsetHeight : 0);
            var contactFits = footer.offsetHeight <= visible - 24;
            var longEnough = root.scrollHeight > window.innerHeight * 1.3;
            var allowed = !(reduce && reduce.matches) && contactFits && longEnough;
            root.classList.toggle('snap-on', allowed);
        }

        evaluate();
        window.addEventListener('resize', evaluate);
        window.addEventListener('load', evaluate);
        if (window.ResizeObserver) { new ResizeObserver(evaluate).observe(document.body); }
        if (window.MutationObserver) { new MutationObserver(evaluate).observe(root, { attributes: true, attributeFilter: ['class'] }); }
        if (reduce && reduce.addEventListener) { reduce.addEventListener('change', evaluate); }
    }

    initSidebar();
    initTables();
    initSnap();
    initTextSize();
    initOffline();
    initSaving();
}());
