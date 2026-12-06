// Shared interface helpers: live search, modal forms and the notification bell.
(function () {
    'use strict';

    var base = document.documentElement.getAttribute('data-base') || '';

    function safeGet(key) {
        try { return window.localStorage.getItem(key); } catch (e) { return null; }
    }
    function safeSet(key, value) {
        try { window.localStorage.setItem(key, value); } catch (e) { /* storage may be blocked */ }
    }

    /* ---------- Re-bind page scripts after live results replace the markup ---------- */

    function bindConfirm(root) {
        root.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.dataset.confirmed === '1') { event.preventDefault(); return; }
                if (form.hasAttribute('data-blocked')) {
                    var note = document.getElementById('archive-blocked');
                    if (note) { note.classList.remove('d-none'); }
                    event.preventDefault();
                    return;
                }
                if (!window.confirm(form.dataset.confirm)) { event.preventDefault(); return; }
                form.dataset.confirmed = '1';
            });
        });
    }

    function bindSelection(root) {
        var form = root.querySelector('#record-selection');
        if (!form) { return; }
        var boxes = Array.prototype.slice.call(document.querySelectorAll('input[form="record-selection"]'));
        var all = form.querySelector('#select-records');
        function update() {
            var count = boxes.filter(function (box) { return box.checked; }).length;
            form.elements.selection_count.disabled = false;
            form.elements.selection_count.value = count;
            form.querySelector('span').textContent = count + ' selected';
            form.querySelector('button').disabled = !count;
            all.checked = count > 0 && count === boxes.length;
            all.indeterminate = count > 0 && !all.checked;
        }
        all.onchange = function () {
            boxes.forEach(function (box) { box.checked = all.checked; });
            update();
        };
        boxes.forEach(function (box) { box.onchange = update; });
        update();
    }

    /* ---------- Live search ---------- */

    function initLiveSearch() {
        var form = document.querySelector('form[data-live]');
        var box = document.querySelector('[data-live-results]');
        if (!form || !box) { return; }
        var timer = null;
        var controller = null;

        function currentParams() {
            var params = new URLSearchParams();
            new FormData(form).forEach(function (value, key) {
                if (typeof value === 'string' && value !== '') { params.append(key, value); }
            });
            return params;
        }

        function syncLinks(params) {
            document.querySelectorAll('[data-live-sync]').forEach(function (link) {
                var next = new URLSearchParams(params.toString());
                var extra = new URLSearchParams(link.getAttribute('data-live-extra') || '');
                extra.forEach(function (value, key) { next.set(key, value); });
                link.setAttribute('href', location.pathname + '?' + next.toString());
            });
        }

        function load(params) {
            if (controller) { controller.abort(); }
            controller = new AbortController();
            var query = params.toString();
            var url = location.pathname + (query ? '?' + query : '');
            box.setAttribute('aria-busy', 'true');
            box.classList.add('is-loading');
            fetch(url, { signal: controller.signal, credentials: 'same-origin' })
                .then(function (response) {
                    if (!response.ok) { throw new Error('status ' + response.status); }
                    return response.text();
                })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var next = doc.querySelector('[data-live-results]');
                    if (!next) { window.location.href = url; return; }
                    box.innerHTML = next.innerHTML;
                    history.replaceState(null, '', url);
                    syncLinks(params);
                    bindConfirm(box);
                    bindSelection(box);
                })
                .catch(function (error) {
                    if (error && error.name === 'AbortError') { return; }
                    box.innerHTML = '<p role="alert">Results could not be loaded. Check your connection and try again.</p>';
                })
                .then(function () {
                    box.removeAttribute('aria-busy');
                    box.classList.remove('is-loading');
                });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            window.clearTimeout(timer);
            load(currentParams());
        });
        form.addEventListener('input', function (event) {
            var field = event.target;
            if (field.tagName === 'INPUT' && (field.type === 'text' || field.type === 'search' || !field.type)) {
                window.clearTimeout(timer);
                timer = window.setTimeout(function () { load(currentParams()); }, 300);
            }
        });
        form.addEventListener('change', function (event) {
            var field = event.target;
            if (field.tagName === 'SELECT' || (field.tagName === 'INPUT' && field.type === 'date')) {
                window.clearTimeout(timer);
                load(currentParams());
            }
        });
        form.querySelectorAll('a[href="index.php"]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                form.querySelectorAll('input:not([type=submit]), select').forEach(function (field) {
                    if (field.tagName === 'SELECT') { field.selectedIndex = 0; } else { field.value = ''; }
                });
                var note = form.querySelector('.household-filter-note');
                if (note) { note.hidden = true; }
                load(currentParams());
            });
        });
        box.addEventListener('click', function (event) {
            var link = event.target.closest('a[href^="?"]');
            if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) { return; }
            event.preventDefault();
            load(new URLSearchParams(link.getAttribute('href').slice(1)));
        });
        document.addEventListener('keydown', function (event) {
            var tag = (event.target.tagName || '').toLowerCase();
            if (event.key === '/' && tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
                var first = form.querySelector('input[type=text], input:not([type])');
                if (first) { event.preventDefault(); first.focus(); }
            }
        });
    }

    /* ---------- Modal forms (the existing page opens inside a dialog) ---------- */

    function initModal() {
        var links = document.querySelectorAll('a[data-modal]');
        if (!links.length || typeof HTMLDialogElement === 'undefined') { return; }
        var dialog = null, frame = null, title = null, loading = null, observer = null, startPath = '';

        function build() {
            dialog = document.createElement('dialog');
            dialog.className = 'modal-sheet';
            dialog.setAttribute('aria-labelledby', 'modal-sheet-title');
            dialog.innerHTML =
                '<div class="modal-sheet__bar"><h2 id="modal-sheet-title"></h2>' +
                '<button type="button" class="modal-sheet__close" aria-label="Close">&times;</button></div>' +
                '<div class="modal-sheet__body"><p class="modal-sheet__loading" role="status">Loading form…</p>' +
                '<iframe title="Form"></iframe></div>';
            document.body.appendChild(dialog);
            frame = dialog.querySelector('iframe');
            title = dialog.querySelector('h2');
            loading = dialog.querySelector('.modal-sheet__loading');
            dialog.querySelector('.modal-sheet__close').addEventListener('click', function () { dialog.close(); });
            dialog.addEventListener('click', function (event) { if (event.target === dialog) { dialog.close(); } });
            dialog.addEventListener('close', function () {
                document.documentElement.classList.remove('modal-open');
                if (observer) { observer.disconnect(); }
                frame.removeAttribute('src');
                frame.style.height = '';
            });
            frame.addEventListener('load', onFrameLoad);
        }

        function fit() {
            try {
                var doc = frame.contentDocument;
                var style = frame.contentWindow.getComputedStyle(doc.body);
                var margins = parseFloat(style.marginTop) + parseFloat(style.marginBottom);
                frame.style.height = Math.max(160, Math.ceil(doc.body.getBoundingClientRect().height + margins)) + 'px';
            } catch (e) { /* cross-origin pages are left alone */ }
        }

        function onFrameLoad() {
            var win;
            try { win = frame.contentWindow; var probe = win.location.href; } catch (e) { return; }
            if (!frame.getAttribute('src') || win.location.href === 'about:blank') { return; }
            var here = win.location.pathname;
            if (here !== startPath) {
                if (here === location.pathname) { dialog.close(); return; }
                var target = new URL(win.location.href);
                target.searchParams.delete('modal');
                window.location.href = target.href;
                return;
            }
            loading.hidden = true;
            fit();
            if (observer) { observer.disconnect(); }
            if (window.ResizeObserver) {
                observer = new ResizeObserver(fit);
                observer.observe(frame.contentDocument.body);
            }
            var firstField = frame.contentDocument.querySelector('input:not([type=hidden]), select, textarea');
            if (firstField) { firstField.focus({ preventScroll: true }); }
        }

        function open(href, heading) {
            if (!dialog) { build(); }
            var url = new URL(href, location.href);
            url.searchParams.set('modal', '1');
            startPath = url.pathname;
            title.textContent = heading;
            loading.hidden = false;
            frame.style.height = '';
            frame.src = url.href;
            document.documentElement.classList.add('modal-open');
            dialog.showModal();
        }

        document.addEventListener('click', function (event) {
            var link = event.target.closest('a[data-modal]');
            if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) { return; }
            event.preventDefault();
            open(link.href, link.getAttribute('data-modal-title') || link.textContent.trim());
        });
    }

    /* ---------- Notification bell ---------- */

    function initNotifications() {
        var root = document.querySelector('[data-notif]');
        if (!root) { return; }
        var bell = root.querySelector('.notif-bell');
        var badge = root.querySelector('.notif-badge');
        var panel = root.querySelector('.notif-panel');
        var list = root.querySelector('.notif-list');
        var empty = root.querySelector('.notif-empty');
        var endpoint = root.getAttribute('data-endpoint');
        var token = root.getAttribute('data-token') || '';
        var lastId = null;
        var items = [];
        var alerts = [];
        var unread = 0;
        var baseTitle = document.title;
        var stack = document.createElement('div');
        stack.className = 'toast-stack';
        stack.setAttribute('aria-live', 'polite');
        document.body.appendChild(stack);

        function paintBadge() {
            badge.textContent = unread > 99 ? '99+' : String(unread);
            badge.hidden = unread === 0;
            bell.setAttribute('aria-label', unread ? 'Notifications, ' + unread + ' unread' : 'Notifications');
            document.title = unread ? '(' + unread + ') ' + baseTitle : baseTitle;
        }

        function row(item, isUnread) {
            var li = document.createElement('li');
            li.className = 'notif-item' + (isUnread ? ' is-unread' : '') + (item.kind === 'alert' ? ' is-alert' : '');
            var link = document.createElement('a');
            link.href = base + '/' + item.url;
            var text = document.createElement('span');
            text.className = 'notif-text';
            text.textContent = item.text;
            link.appendChild(text);
            if (item.detail) {
                var detail = document.createElement('span');
                detail.className = 'notif-detail';
                detail.textContent = item.detail;
                link.appendChild(detail);
            }
            li.appendChild(link);
            return li;
        }

        function render() {
            list.textContent = '';
            alerts.forEach(function (item) { list.appendChild(row(item, false)); });
            items.forEach(function (item) { list.appendChild(row(item, !item.read)); });
            empty.hidden = (items.length + alerts.length) > 0;
        }

        function toast(item) {
            var node = document.createElement('div');
            node.className = 'toast';
            node.setAttribute('role', 'status');
            var link = document.createElement('a');
            link.href = base + '/' + item.url;
            link.textContent = item.text;
            var close = document.createElement('button');
            close.type = 'button';
            close.setAttribute('aria-label', 'Dismiss notification');
            close.innerHTML = '&times;';
            close.addEventListener('click', function () { node.remove(); });
            node.appendChild(link);
            node.appendChild(close);
            stack.appendChild(node);
            window.setTimeout(function () { node.remove(); }, 9000);
        }

        function apply(data) {
            items = Array.isArray(data.items) ? data.items : [];
            alerts = Array.isArray(data.alerts) ? data.alerts : [];
            unread = Number(data.unread) || 0;
            var maxId = items.reduce(function (top, item) { return Math.max(top, item.id); }, 0);
            if (lastId !== null) {
                items.filter(function (item) { return item.id > lastId && !item.read; })
                    .slice(0, 3).reverse().forEach(toast);
            }
            lastId = maxId;
            paintBadge();
            if (!panel.hidden) { render(); }
        }

        function poll() {
            if (document.hidden) { return; }
            fetch(endpoint, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (response) { return response.ok ? response.json() : null; })
                .then(function (data) { if (data) { apply(data); } })
                .catch(function () { /* try again at the next interval */ });
        }

        // Opening the bell marks everything as read on the server, so it stays read on every device.
        function markRead() {
            if (!unread) { return; }
            fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
                body: new URLSearchParams({ token: token, action: 'read' }).toString()
            }).catch(function () { /* the next poll will show the true state */ });
            unread = 0;
            paintBadge();
        }

        function setOpen(open) {
            panel.hidden = !open;
            bell.setAttribute('aria-expanded', String(open));
            if (open) {
                render();
                markRead();
            }
        }

        bell.addEventListener('click', function () { setOpen(panel.hidden); });
        document.addEventListener('click', function (event) {
            if (!panel.hidden && !root.contains(event.target)) { setOpen(false); }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !panel.hidden) { setOpen(false); bell.focus(); }
        });
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(); } });
        poll();
        // Check less often when the phone is set to save data or the signal is weak.
        var slow = navigator.connection && (navigator.connection.saveData || /(^|-)2g$/.test(navigator.connection.effectiveType || ''));
        window.setInterval(poll, slow ? 60000 : 20000);
    }

    initLiveSearch();
    initModal();
    initNotifications();
}());
