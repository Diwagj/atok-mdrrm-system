(() => {
    const get = id => document.getElementById(id);
    const form = get('conditions');
    const period = get('period');
    const message = get('message');
    let version, query, pending;

    function list(id, items) {
        get(id).replaceChildren();
        for (const item of items) {
            const li = document.createElement('li');
            li.textContent = item;
            get(id).append(li);
        }
    }

    function setConditions(values) {
        for (const [name, value] of Object.entries(values)) form.elements[name].value = value;
    }

    function render(report) {
        get('scope').textContent = report.area + ' · ' + report.cutoff + ' PHT';
        const available = report.weather.length > 0;
        get('estimate').hidden = !available;
        get('weather-source').hidden = !available;
        get('missing-weather').hidden = available;
        report.weather.forEach((value, index) => {
            get('estimate').rows[index].cells[1].textContent = value;
        });
        get('activity-section').hidden = !report.activity.length;
        list('activity', report.activity);
        get('cases').replaceChildren();
        for (const values of report.rows) {
            const row = get('cases').insertRow();
            for (const value of values) row.insertCell().textContent = value;
        }
        if (report.conditions) setConditions(report.conditions);
        get('preview').hidden = false;
    }

    if (!period) {
        render(JSON.parse(get('stored').textContent));
        return;
    }

    period.elements.time.oninput = () => { period.elements.current.checked = false; };
    period.addEventListener('change', () => {
        pending?.abort();
        version = null;
        get('preview').hidden = true;
        get('update').disabled = true;
        message.textContent = 'Generate a report for this selection.';
    });

    async function load(check) {
        if (check && (!version || pending || document.hidden)) return;
        pending?.abort();
        const current = new AbortController();
        pending = current;
        const params = new URLSearchParams(new FormData(period)).toString();
        if (!check) message.textContent = 'Preparing report…';
        try {
            const response = await fetch('sitrep_data.php?' + params + (check ? '&check=1' : ''), {
                signal: current.signal, cache: 'no-store'
            });
            const result = await response.json();
            if (pending !== current) return;
            if (!response.ok) {
                message.textContent = result.error || 'Report unavailable.';
                return;
            }
            if (check) {
                if (version !== result.version) message.textContent = 'Records changed. Select Refresh data to review the updated figures.';
                return;
            }
            if (query !== params) form.reset();
            query = params;
            version = result.version;
            form.elements.payload.value = result.payload;
            form.elements.signature.value = result.signature;
            render(JSON.parse(result.payload));
            const prior = result.previous;
            const previous = get('previous');
            previous.hidden = !prior;
            if (prior) {
                previous.querySelector('p').textContent = 'Last saved ' + prior.cutoff + ' · ' +
                    Object.entries(prior.conditions).map(([name, value]) => name + ': ' + value).join(' · ');
                previous.querySelector('button').onclick = () => setConditions(prior.conditions);
            }
            get('update').disabled = false;
            message.textContent = 'Review local conditions before saving. Checking for changes every 10 seconds.';
        } catch {
            if (!current.signal.aborted) message.textContent = 'Unable to update. Check your connection or sign in again.';
        } finally {
            if (pending === current) pending = null;
        }
    }
    period.onsubmit = event => {
        event.preventDefault();
        load(false);
    };
    get('update').onclick = () => load(false);
    setInterval(() => load(true), 10000);
})();
