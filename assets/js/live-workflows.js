// Read the same guarded GET pages as ordinary navigation, preserving their filters.
async function readPage(url, signal) {
    const response = await fetch(url, {
        signal,
        credentials: 'same-origin',
        headers: {'X-Atok-Refresh': '1'},
        cache: 'no-store'
    });
    if (!response.ok || response.redirected) throw new Error('Page unavailable');
    return new DOMParser().parseFromString(await response.text(), 'text/html');
}

for (const form of document.querySelectorAll('form[method="get"][data-search-results]')) {
    const input = form.querySelector('input[name="q"], input[name="search"]');
    const targetName = form.dataset.searchResults;
    const target = Array.from(document.querySelectorAll('main [data-live]'))
        .find(section => section.dataset.live === targetName);
    if (!input || !target) continue;

    const results = document.createElement('div');
    results.className = 'mt-2';
    const options = document.createElement('div');
    options.className = 'd-flex flex-wrap gap-2';
    options.id = 'search-suggestions-' + (document.querySelectorAll('[data-search-suggestions]').length + 1);
    options.dataset.searchSuggestions = '';
    options.setAttribute('role', 'listbox');
    options.setAttribute('aria-label', 'Search suggestions');
    const status = document.createElement('div');
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    results.append(options, status);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', options.id);
    input.setAttribute('aria-expanded', 'false');
    input.type = 'search';
    const clearButton = document.createElement('button');
    clearButton.type = 'button';
    clearButton.className = 'btn btn-outline-secondary';
    clearButton.textContent = 'Clear search';
    clearButton.setAttribute('aria-label', 'Clear search and keep other filters');
    clearButton.addEventListener('click', () => {
        input.value = '';
        startSearch(true);
        input.focus();
    });
    form.append(clearButton);
    form.after(results);
    let timer;
    let controller;
    let requestId = 0;
    function clear() {
        requestId++;
        clearTimeout(timer);
        controller?.abort();
        options.replaceChildren();
        status.textContent = '';
        input.setAttribute('aria-expanded', 'false');
    }
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); clear(); }
        if (event.key === 'ArrowDown' && options.querySelector('a')) {
            event.preventDefault();
            options.querySelector('a').focus();
        }
    });
    options.addEventListener('keydown', event => {
        if (event.key === 'Escape') { clear(); input.focus(); }
        if (event.key === 'ArrowDown') event.target.nextElementSibling?.focus();
        if (event.key === 'ArrowUp') (event.target.previousElementSibling || input).focus();
    });
    function allowSelectionChange() {
        const count = target.querySelectorAll('input[name="ids[]"]:checked').length;
        return !count || window.confirm('Changing the search clears ' + count + ' selected record(s). Continue?');
    }
    form.addEventListener('submit', event => {
        if (!allowSelectionChange()) event.preventDefault();
    });
    input.addEventListener('input', () => startSearch(false));
    function startSearch(resetList) {
        clear();
        const term = input.value.trim();
        if (!term && !resetList && !new URL(location.href).searchParams.has(input.name)) return;
        const url = new URL(form.action || location.href, location.href);
        url.search = new URLSearchParams(new FormData(form));
        if (term) url.searchParams.set(input.name, term);
        else url.searchParams.delete(input.name);
        url.searchParams.delete('page');
        const currentRequest = ++requestId;
        controller = new AbortController();
        const signal = controller.signal;
        status.textContent = 'Searching…';
        timer = setTimeout(async () => {
            try {
                const doc = await readPage(url, signal);
                if (signal.aborted || currentRequest !== requestId) return;
                const nextTarget = Array.from(doc.querySelectorAll('main [data-live]'))
                    .find(section => section.dataset.live === targetName);
                if (!nextTarget) throw new Error('Search results are unavailable.');

                if (!allowSelectionChange()) {
                    input.value = new URL(location.href).searchParams.get(input.name) || '';
                    clear();
                    return;
                }
                target.replaceChildren(...Array.from(nextTarget.childNodes, node => node.cloneNode(true)));
                document.dispatchEvent(new CustomEvent('atok-live-updated'));
                history.replaceState(null, '', url.href);

                const rows = target.querySelectorAll('tbody tr, .dashboard-row.content-card, .resident-announcements article');
                for (const row of term ? Array.from(rows).slice(0, 5) : []) {
                    const link = row.querySelector('a[href]');
                    const fields = row.cells ? Array.from(row.cells).filter(cell => !cell.querySelector('button,form') && cell.textContent.trim()).slice(0, 3) : [row.querySelector('h3,p') || row];
                    const item = document.createElement('a');
                    item.href = link ? new URL(link.getAttribute('href'), url).href : url.href;
                    if (!link) {
                        item.addEventListener('click', event => {
                            event.preventDefault();
                            clear();
                            row.tabIndex = -1;
                            row.focus();
                        });
                    }
                    item.textContent = fields.map(field => field.textContent.trim()).join(' · ');
                    item.className = 'btn btn-outline-secondary';
                    item.setAttribute('role', 'option');
                    options.append(item);
                }
                if (!options.children.length) {
                    status.textContent = term ? 'No matching records.' : 'Showing all available records.';
                } else {
                    input.setAttribute('aria-expanded', 'true');
                    status.textContent = 'Search results updated.';
                }
            } catch {
                if (!signal.aborted && currentRequest === requestId) {
                    status.textContent = 'Search results could not be updated. Use Search to try again.';
                }
            }
        }, 250);
    }
}

const liveSelectors = [
    'main .table-responsive',
    'main .results-summary',
    'main .household-results-summary',
    'main .household-member-list',
    'main .household-profile',
    'main .household-members',
    'main .response-history',
    'main .resident-announcements',
    'main .login-announcements',
    'main .summary-selection',
    'main .summary-metrics',
    'main .summary-section',
    'main .content-card',
    'main .dashboard-card',
    'main .record-summary'
];
const savedMarkers = document.querySelector('#saved-markers');
const goodsLines = document.querySelector('#goods-lines');
const refreshNote = document.createElement('p');
refreshNote.className = 'small text-secondary';
refreshNote.setAttribute('role', 'status');
refreshNote.setAttribute('aria-live', 'off');
refreshNote.textContent = 'Checking for updates every 10 seconds.';
document.querySelector('main')?.append(refreshNote);

function refreshTargets(root) {
    const targets = new Map();
    const containsMap = section =>
        section.matches('.leaflet-container, [id$="-map"]') ||
        section.querySelector('.leaflet-container, [id$="-map"]');
    for (const section of root.querySelectorAll('[data-live]')) {
        if (!containsMap(section)) targets.set('live:' + section.dataset.live, section);
    }
    for (const selector of liveSelectors) {
        Array.from(root.querySelectorAll(selector)).forEach((section, index) => {
            if (
                section.closest('[data-live]') ||
                section.querySelector('[data-live]') ||
                containsMap(section)
            ) return;
            targets.set(selector + ':' + index, section);
        });
    }
    return targets;
}

const initialFieldValues = new WeakMap();
function fieldValue(field) {
    if (field.type === 'checkbox' || field.type === 'radio') return field.checked;
    return field.value;
}

function captureFieldValues(section) {
    section.querySelectorAll('input,textarea,select').forEach(field => {
        initialFieldValues.set(field, fieldValue(field));
    });
}

function hasUnsavedChanges(section) {
    return Array.from(section.querySelectorAll('input,textarea,select')).some(field =>
        fieldValue(field) !== initialFieldValues.get(field)
    );
}

for (const section of refreshTargets(document).values()) captureFieldValues(section);
if (goodsLines) captureFieldValues(goodsLines);

let refreshBusy = false;
let refreshController;
async function refresh(force = false) {
    if (refreshBusy) {
        if (force) setTimeout(() => refresh(true), 100);
        return;
    }
    if (document.querySelector('[data-search-suggestions] a')) return;
    if (document.hidden || document.querySelector('dialog[open], .modal.show')) return;
    if (!force && document.querySelector('form[data-ajax-pending]')) return;
    refreshBusy = true;
    const currentUrl = location.href;
    refreshController = new AbortController();
    const signal = refreshController.signal;
    const timeout = setTimeout(() => refreshController.abort(), 10000);
    try {
        const doc = await readPage(currentUrl, refreshController.signal);
        if (signal.aborted || location.href !== currentUrl) return;
        const currentTargets = refreshTargets(document);
        const nextTargets = refreshTargets(doc);
        for (const [key, section] of currentTargets) {
            const next = nextTargets.get(key);
            if (
                next &&
                (force || !section.contains(document.activeElement)) &&
                !hasUnsavedChanges(section) &&
                section.innerHTML !== next.innerHTML
            ) {
                section.replaceChildren(...next.childNodes);
                captureFieldValues(section);
            }
        }
        document.dispatchEvent(new CustomEvent('atok-live-updated'));
        if (savedMarkers) {
            const markerData = doc.querySelector('#saved-markers');
            if (!markerData) throw new Error('Map marker data unavailable');
            const points = JSON.parse(markerData.textContent);
            document.dispatchEvent(new CustomEvent('atok-points', {detail: points}));
        }
        if (goodsLines) {
            const choices = doc.querySelector('#goods-lines select')?.options;
            if (choices) {
                for (const select of goodsLines.querySelectorAll('select')) {
                    if (select === document.activeElement || hasUnsavedChanges(select.parentElement)) continue;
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
        refreshNote.textContent = 'Updated at ' + new Date().toLocaleTimeString();
    } catch {
        refreshNote.textContent = 'Update unavailable. Showing the last loaded information.';
    } finally {
        clearTimeout(timeout);
        refreshController = null;
        refreshBusy = false;
    }
}

document.addEventListener('submit', async event => {
    const form = event.target.closest('form[data-ajax-action]');
    if (!form || event.defaultPrevented) return;
    event.preventDefault();
    const submitter = event.submitter;
    const payload = new FormData(form);
    if (submitter?.name) payload.append(submitter.name, submitter.value);
    const feedback = form.querySelector('[data-ajax-feedback]');
    const buttons = Array.from(form.querySelectorAll('button[type="submit"],button:not([type])'));
    form.dataset.ajaxPending = 'true';
    buttons.forEach(button => { button.disabled = true; });
    if (feedback) {
        feedback.textContent = 'Saving…';
        feedback.className = 'small text-secondary';
    }
    try {
        // Buttons named "action" can shadow the form.action URL property.
        const endpoint = new URL(form.getAttribute('action') || location.href, document.baseURI);
        const response = await fetch(endpoint, {
            method: 'POST',
            body: payload,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            cache: 'no-store'
        });
        const contentType = response.headers.get('content-type') || '';
        if (response.redirected) {
            throw new Error('Your session may have expired. Reload the page and sign in again.');
        }
        const responseBody = await response.text();
        if (!contentType.includes('application/json')) {
            if (response.status === 403) {
                throw new Error('This form is no longer valid or your access has changed. Reload the page and try again.');
            }
            if (response.status >= 500) {
                throw new Error('The server could not save this response. Your entries are still here; try again later.');
            }
            if (response.status === 404) {
                throw new Error('Could not save this response (HTTP 404). Reopen the incident from the reports list and try again.');
            }
            throw new Error(`The server could not process this request (HTTP ${response.status}). Your entries are still here; reload the incident and try again.`);
        }
        let result;
        try {
            result = JSON.parse(responseBody);
        } catch {
            throw new Error(`The server returned an invalid response (HTTP ${response.status}). Your entries are still here; try again or reload the incident.`);
        }
        if (!response.ok || !result.ok) throw new Error(result.message || 'Could not save this response.');
        // An older polling response must not overwrite the status just committed.
        refreshController?.abort();
        const badge = document.querySelector('[data-live="status"] .status-badge');
        if (badge && typeof result.status === 'string') {
            badge.textContent = result.status;
            badge.className = 'status-badge status-' + result.status.toLowerCase();
        }
        form.reset();
        document.activeElement?.blur();
        if (feedback) {
            feedback.textContent = result.message;
            feedback.className = 'small text-success';
        }
        delete form.dataset.ajaxPending;
        await refresh(true);
    } catch (error) {
        if (feedback) {
            feedback.textContent = error.message || 'Update unavailable. Your entries are still here; try again.';
            feedback.className = 'small text-danger';
        }
    } finally {
        delete form.dataset.ajaxPending;
        buttons.forEach(button => { button.disabled = false; });
    }
});

function updateSelectionControls() {
    const recordForm = document.querySelector('#record-selection');
    if (recordForm) {
        const boxes = Array.from(document.querySelectorAll('input[type="checkbox"][form="record-selection"]:not(:disabled)'));
        const selectAll = recordForm.querySelector('#select-records');
        const count = boxes.filter(box => box.checked).length;
        const countField = recordForm.elements.namedItem('selection_count');
        const status = recordForm.querySelector('[role="status"]');
        const button = recordForm.querySelector('button[type="submit"],button:not([type])');
        if (countField) {
            countField.disabled = false;
            countField.value = String(count);
            initialFieldValues.set(countField, fieldValue(countField));
        }
        if (status) status.textContent = count + ' selected';
        if (button) button.disabled = count === 0;
        if (selectAll) {
            selectAll.checked = count > 0 && count === boxes.length;
            selectAll.indeterminate = count > 0 && !selectAll.checked;
        }
    }

    const archiveForm = document.querySelector('#archive-batch');
    if (archiveForm) {
        const boxes = Array.from(document.querySelectorAll('input[type="checkbox"][form="archive-batch"]'));
        const selectAll = document.querySelector('#select-page');
        const count = boxes.filter(box => box.checked).length;
        const countField = archiveForm.querySelector('#selection-count');
        const status = archiveForm.querySelector('#selected-count');
        const deleteButton = archiveForm.querySelector('#delete-selection');
        if (countField) {
            countField.disabled = false;
            countField.value = String(count);
            initialFieldValues.set(countField, fieldValue(countField));
        }
        if (status) status.textContent = count + ' selected';
        archiveForm.querySelectorAll('button').forEach(button => { button.disabled = count === 0; });
        if (deleteButton) {
            deleteButton.dataset.confirm = boxes.some(box => box.checked && box.dataset.enrolled === '1')
                ? 'Permanently delete the selected records and their enrolled accounts?'
                : 'Permanently delete the selected records?';
        }
        if (selectAll) {
            selectAll.checked = boxes.length > 0 && count === boxes.length;
            selectAll.indeterminate = count > 0 && count < boxes.length;
        }
    }
}

document.addEventListener('change', event => {
    if (event.target.matches('#select-records, input[type="checkbox"][form="record-selection"]')) {
        if (event.target.matches('#select-records')) {
            document.querySelectorAll('input[type="checkbox"][form="record-selection"]:not(:disabled)').forEach(box => {
                box.checked = event.target.checked;
            });
        }
        updateSelectionControls();
    } else if (event.target.matches('#select-page, input[type="checkbox"][form="archive-batch"]')) {
        if (event.target.matches('#select-page')) {
            document.querySelectorAll('input[type="checkbox"][form="archive-batch"]').forEach(box => {
                box.checked = event.target.checked;
            });
        }
        updateSelectionControls();
    }
});
document.addEventListener('atok-live-updated', updateSelectionControls);
updateSelectionControls();

setTimeout(() => refresh(), 1000);
setInterval(() => refresh(), 10000);
document.addEventListener('hidden.bs.modal', () => refresh(true));
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) refresh();
});
window.addEventListener('beforeunload', () => refreshController?.abort());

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
