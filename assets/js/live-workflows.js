// Read the same guarded GET pages as ordinary navigation, preserving their filters.
async function readPage(url, signal) {
    const response = await fetch(url, {signal, headers: {'X-Atok-Refresh': '1'}, cache: 'no-store'});
    if (!response.ok || response.redirected) throw new Error('Page unavailable');
    return new DOMParser().parseFromString(await response.text(), 'text/html');
}

for (const input of document.querySelectorAll('form[method="get"] input[name="q"]')) {
    const results = document.createElement('div');
    results.className = 'd-flex flex-wrap gap-2 mt-2';
    input.form.after(results);
    let timer;
    let controller;
    function clear() {
        clearTimeout(timer);
        controller?.abort();
        results.replaceChildren();
    }
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') clear();
        if (event.key === 'ArrowDown' && results.querySelector('a')) {
            event.preventDefault();
            results.querySelector('a').focus();
        }
    });
    results.addEventListener('keydown', event => {
        if (event.key === 'Escape') { clear(); input.focus(); }
        if (event.key === 'ArrowDown') event.target.nextElementSibling?.focus();
        if (event.key === 'ArrowUp') (event.target.previousElementSibling || input).focus();
    });
    input.addEventListener('input', () => {
        clear();
        const term = input.value.trim();
        if (!term && new URL(location.href).searchParams.get('q')) {
            input.value = '';
            input.form.requestSubmit();
            return;
        }
        if (term.length < 2) return;
        const url = new URL(input.form.action || location.href, location.href);
        url.search = new URLSearchParams(new FormData(input.form));
        url.searchParams.set('q', term);
        controller = new AbortController();
        const signal = controller.signal;
        timer = setTimeout(async () => {
            try {
                const doc = await readPage(url, signal);
                if (signal.aborted) return;
                const rows = doc.querySelectorAll('main tbody tr, main .dashboard-row.content-card, main .resident-announcements article');
                for (const row of Array.from(rows).slice(0, 5)) {
                    const link = row.querySelector('a[href]');
                    const fields = row.cells ? Array.from(row.cells).filter(cell => !cell.querySelector('button,form') && cell.textContent.trim()).slice(0, 3) : [row.querySelector('h3,p') || row];
                    const item = document.createElement('a');
                    item.href = link ? new URL(link.getAttribute('href'), url).href : url.href;
                    item.textContent = fields.map(field => field.textContent.trim()).join(' · ');
                    item.className = 'btn btn-outline-secondary';
                    results.append(item);
                }
                if (!results.children.length) results.textContent = 'No matches.';
            } catch {
                if (!signal.aborted) results.textContent = 'Suggestions unavailable. Use Search to try again.';
            }
        }, 300);
    });
}

const liveSections = document.querySelectorAll('[data-live]');
const savedMarkers = document.querySelector('#saved-markers');
const goodsLines = document.querySelector('#goods-lines');
if (liveSections.length || savedMarkers || goodsLines) {
    const note = document.createElement('p');
    note.className = 'small text-secondary';
    note.textContent = 'Updates automatically while this page is open.';
    document.querySelector('main').append(note);
    let busy = false;
    async function refresh() {
        if (busy || document.hidden || document.querySelector('dialog[open]')) return;
        busy = true;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const doc = await readPage(location.href, controller.signal);
            for (const section of liveSections) {
                const next = doc.querySelector('[data-live="' + section.dataset.live + '"]');
                if (next && !section.contains(document.activeElement) && section.innerHTML !== next.innerHTML) {
                    section.replaceChildren(...next.childNodes);
                }
            }
            if (savedMarkers) {
                const points = JSON.parse(doc.querySelector('#saved-markers').textContent);
                document.dispatchEvent(new CustomEvent('atok-points', {detail: points}));
            }
            if (goodsLines) {
                const choices = doc.querySelector('#goods-lines select')?.options;
                if (choices) {
                    for (const select of goodsLines.querySelectorAll('select')) {
                        if (select === document.activeElement) continue;
                        const selected = select.value;
                        const oldLabel = select.selectedOptions[0]?.textContent.split(' · ')[0];
                        select.replaceChildren(...Array.from(choices, option => new Option(option.text, option.value)));
                        if (selected && !Array.from(select.options).some(option => option.value === selected)) {
                            select.add(new Option(oldLabel + ' · unavailable', selected));
                        }
                        select.value = selected;
                    }
                }
            }
            arrivalPreview();
            note.textContent = 'Updated at ' + new Date().toLocaleTimeString();
        } catch {
            note.textContent = 'Update unavailable. Showing the last loaded information.';
        } finally {
            clearTimeout(timeout);
            busy = false;
        }
    }
    setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', refresh);
}

function arrivalPreview() {
    const preview = document.querySelector('#arrival-preview');
    if (!preview) return;
    const arriving = preview.closest('form').querySelectorAll('input[name="members[]"]:checked').length;
    const remaining = Number(document.querySelector('[data-remaining]').textContent);
    preview.textContent = arriving + ' arriving · ' + (arriving > remaining ? 'Group exceeds available space.' : (remaining - arriving) + ' spaces after check-in.');
}
if (document.querySelector('#arrival-preview')) {
    arrivalPreview();
    document.addEventListener('change', arrivalPreview);
}
