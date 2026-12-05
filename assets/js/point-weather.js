(() => {
    const settings = JSON.parse(document.querySelector('#weather-settings').textContent);
    const opening = settings.boundary.properties.opening_view;
    const status = document.querySelector('#point-status');
    const print = document.querySelector('#weather-print');
    const fields = print.form.elements;
    const body = document.querySelector('#weather-rows');
    let map, pin, selection, request;

    function row(values, heading) {
        const tr = document.createElement('tr');
        for (const value of values) {
            const cell = document.createElement(heading ? 'th' : 'td');
            cell.textContent = value;
            tr.append(cell);
        }
        return tr;
    }

    async function refresh() {
        if (request) request.abort();
        const current = new AbortController();
        request = current;
        try {
            const query = new URLSearchParams(selection);
            const response = await fetch('point-weather.php?' + query, {signal: current.signal, headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error();
            const result = await response.json();
            if (current !== request) return;
            const data = JSON.parse(result.snapshot);
            document.querySelector('#weather-columns').replaceChildren(row(data.headers, true));
            body.replaceChildren(...data.rows.map(values => row(values, false)));
            fields.snapshot.value = result.snapshot;
            fields.signature.value = result.signature;
            fields.delayed.value = '0';
            print.disabled = false;
            status.textContent = 'Last checked ' + data.checked + ' Philippine time. Checks every five minutes.';
        } catch {
            if (current !== request) return;
            fields.delayed.value = '1';
            status.textContent = print.disabled ? 'Weather unavailable. Retrying in five minutes.' : 'Update unavailable. Showing the last successful estimates.';
        }
    }

    function select(lat, lng, place) {
        selection = {lat, lng, place};
        print.disabled = true;
        fields.snapshot.value = '';
        body.replaceChildren();
        document.querySelector('#weather-place').textContent = place;
        status.textContent = 'Checking weather…';
        if (map) {
            if (pin) pin.remove();
            pin = L.marker([lat, lng], {title: place}).addTo(map);
            map.panTo([lat, lng]);
        }
        refresh();
    }

    function reset() { select(opening[0], opening[1], 'Sayangan, Paoay'); }
    if (window.L) {
        map = L.map('community-map').setView(opening, 14);
        drawAtok(map, settings.boundary, document.querySelector('#show-atok'));
        addCartoTiles(map, settings.key, () => {
            document.querySelector('#tile-message').textContent = 'Map tiles unavailable. You can still search for a place.';
        });
        setupPlaceSearch(map, settings.boundary, document.querySelector('[data-place-search]'), (lat, lng, place) => {
            map.setView([lat, lng], 16);
            select(lat, lng, place);
        }, reset);
        map.on('click', event => {
            const {lat, lng} = event.latlng;
            if (insideAtok(lat, lng, settings.boundary)) select(lat, lng, 'Selected point (' + lat.toFixed(4) + ', ' + lng.toFixed(4) + ')');
            else status.textContent = 'Choose a point inside Atok. The previous location is still selected.';
        });
    }
    reset();
    setInterval(() => { if (!document.hidden) refresh(); }, 300000);
})();
