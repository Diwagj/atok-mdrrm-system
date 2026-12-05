(() => {
    const settings = JSON.parse(document.querySelector('#weather-settings').textContent);
    const opening = settings.boundary.properties.opening_view;
    const status = document.querySelector('#point-status');
    const print = document.querySelector('#weather-print');
    const fields = print.form.elements;
    const body = document.querySelector('#weather-rows');
    const panel = document.querySelector('#weather-readings');
    const places = JSON.parse(document.querySelector('[data-map-place-labels]').textContent);
    let map, pin, selection, request, timer;
    const entries = [];

    // A known nearby name also works when online address lookup is unavailable.
    function placeAt(lat, lng) {
        const point = L.latLng(lat, lng);
        const nearby = [...places.landmarks, ...places.barangays]
            .map(place => ({name: place.name, distance: point.distanceTo([place.lat, place.lng])}))
            .sort((a, b) => a.distance - b.distance)[0];
        if (!nearby) return 'Selected location in Atok';
        const distance = nearby.distance < 1000
            ? Math.round(nearby.distance) + ' m'
            : (nearby.distance / 1000).toFixed(1) + ' km';
        return distance + ' from ' + nearby.name + ', Atok';
    }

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
        if (!selection || request) return;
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
            entries.unshift(result);
            if (entries.length > 5) entries.pop();
            body.prepend(row(data.row, false));
            if (body.rows.length > 5) body.deleteRow(-1);
            fields.snapshot.value = JSON.stringify(entries);
            fields.delayed.value = '0';
            print.disabled = false;
            panel.hidden = false;
            status.textContent = 'Last checked ' + data.checked + ' Philippine time. Checks every five seconds.';
        } catch {
            if (current !== request) return;
            fields.delayed.value = '1';
            status.textContent = print.disabled ? 'Weather unavailable. Retrying in five seconds.' : 'Update unavailable. Showing the last successful estimates.';
        } finally {
            if (request === current) request = null;
        }
    }

    function select(lat, lng, place) {
        reset();
        selection = {lat: lat.toFixed(5), lng: lng.toFixed(5), place};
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
        timer = setInterval(refresh, 5000);
    }

    function reset() {
        clearInterval(timer);
        entries.length = 0;
        request?.abort();
        request = null;
        selection = null;
        pin?.remove();
        pin = null;
        panel.hidden = true;
        print.disabled = true;
        fields.snapshot.value = '';
        body.replaceChildren();
        status.textContent = '';
        document.querySelector('#weather-place').textContent = '';
    }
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
            if (insideAtok(lat, lng, settings.boundary)) select(lat, lng, placeAt(lat, lng));
            else status.textContent = 'Choose a point inside Atok. The previous location is still selected.';
        });
    }
    reset();
    window.addEventListener('pagehide', reset);
})();
