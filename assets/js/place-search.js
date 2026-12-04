// Search only on submit. This pin is independent of the saved operational markers.
function setupPlaceSearch(map, boundary, root, selectPlace) {
    const input = root.querySelector('[data-place-input]');
    const results = root.querySelector('[data-place-results]');
    const status = root.querySelector('[data-place-status]');
    const bounds = L.geoJSON(boundary).getBounds();
    let request, pin;
    function clear() {
        if (request) request.abort();
        request = null;
        if (pin) pin.remove();
        results.replaceChildren();
        status.textContent = '';
    }
    root.querySelector('[data-reset]').onclick = () => { input.value = ''; clear(); };
    input.addEventListener('input', () => {
        clear();
        if (input.value.trim().length >= 2) input.setAttribute('list', input.dataset.localNames);
        else input.removeAttribute('list');
    });
    input.onkeydown = event => {
        if (event.key === 'Enter') { event.preventDefault(); root.querySelector('[data-search]').click(); }
    };
    root.querySelector('[data-search]').onclick = async () => {
        clear();
        const term = input.value.trim();
        if (!term) return;
        const current = new AbortController();
        request = current;
        const timer = setTimeout(() => current.abort(), 7000);
        status.textContent = 'Searching…';
        try {
            const params = new URLSearchParams({q:term, bbox:bounds.toBBoxString(), limit:'5'});
            const response = await fetch('https://photon.komoot.io/api/?' + params, {
                signal:current.signal, credentials:'omit', referrerPolicy:'no-referrer'
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (request !== current) return;
            for (const feature of data.features) {
                const [lng,lat] = feature.geometry.coordinates;
                const p = feature.properties;
                if (p.countrycode?.toUpperCase() !== 'PH' || !insideAtok(lat,lng,boundary)) continue;
                const label = [...new Set([p.name || p.street,p.district,p.city,p.state].filter(Boolean))].join(', ');
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-outline-secondary';
                button.textContent = (selectPlace ? 'Use this location: ' : '') + label + ' · ' + lat.toFixed(4) + ', ' + lng.toFixed(4);
                button.onclick = () => {
                    if (selectPlace) {
                        selectPlace(lat, lng, label);
                        clear();
                        return;
                    }
                    if (pin) pin.remove();
                    map.setView([lat,lng],16);
                    pin = L.marker([lat,lng], {title:label}).addTo(map);
                    const text = document.createElement('span');
                    text.textContent = label;
                    pin.bindPopup(text).openPopup();
                    status.textContent = 'Showing ' + label;
                };
                results.append(button);
            }
            status.textContent = results.children.length ? 'Select a place below.' : 'No matching place inside the approximate Atok boundary.';
        } catch {
            if (current === request) status.textContent = 'Location search is temporarily unavailable.';
        } finally {
            clearTimeout(timer);
        }
    };
}
