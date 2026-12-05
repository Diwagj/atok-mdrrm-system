// Place suggestions are independent of saved operational markers.
function setupPlaceSearch(map, boundary, root, selectPlace, clearPlace) {
    const input = root.querySelector('[data-place-input]');
    const results = root.querySelector('[data-place-results]');
    const status = root.querySelector('[data-place-status]');
    const bounds = L.geoJSON(boundary).getBounds();
    let request, timer, pin;
    function clear() {
        clearTimeout(timer);
        if (request) request.abort();
        request = null;
        if (pin) {
            map.closePopup();
            pin.remove();
            pin = null;
        }
        results.replaceChildren();
        status.textContent = '';
        input.setAttribute('aria-expanded', 'false');
    }
    function scrollMapIntoView() {
        map.getContainer().scrollIntoView({
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
            block: 'center',
        });
    }
    function choosePlace(lat, lng, label) {
        if (selectPlace) {
            selectPlace(lat, lng, label);
            clear();
            scrollMapIntoView();
            return;
        }
        if (pin) {
            map.closePopup();
            pin.remove();
        }
        map.setView([lat,lng],Math.max(map.getZoom(),17));
        pin = L.marker([lat,lng], {title:label}).addTo(map);
        const text = document.createElement('span');
        text.textContent = label;
        pin.bindPopup(text).openPopup();
        results.replaceChildren();
        input.setAttribute('aria-expanded', 'false');
        status.textContent = 'Showing ' + label;
        scrollMapIntoView();
    }
    async function lookup(term) {
        clear();
        if (!term) return;
        const current = new AbortController();
        request = current;
        let timedOut = false;
        const timeout = setTimeout(() => {
            timedOut = true;
            current.abort();
        }, 7000);
        status.textContent = 'Finding places…';
        try {
            const params = new URLSearchParams({q:term, bbox:bounds.toBBoxString(), limit:'10'});
            const response = await fetch('https://photon.komoot.io/api/?' + params, {
                signal:current.signal, credentials:'omit', referrerPolicy:'no-referrer'
            });
            if (!response.ok) throw new Error('Place lookup failed.');
            const data = await response.json();
            if (request !== current) return;
            for (const feature of data.features) {
                const [lng,lat] = feature.geometry.coordinates;
                const p = feature.properties;
                if (p.countrycode?.toUpperCase() !== 'PH' || !insideAtok(lat,lng,boundary)) continue;
                const label = [...new Set([p.name || p.street,p.district,p.city,p.state,p.country].filter(Boolean))].join(', ');
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-outline-secondary';
                button.setAttribute('role', 'option');
                button.textContent = label + ' · ' + lat.toFixed(4) + ', ' + lng.toFixed(4);
                button.onclick = () => choosePlace(lat, lng, label);
                results.append(button);
            }
            if (current === request) {
                status.textContent = results.children.length
                    ? 'Select a suggested place.'
                    : 'No matching place inside the approximate Atok boundary.';
                input.setAttribute('aria-expanded', String(results.children.length > 0));
            }
        } catch (error) {
            if (current === request && (timedOut || error.name !== 'AbortError')) {
                status.textContent = 'Place lookup is temporarily unavailable. Try again or mark the map.';
            }
        } finally {
            clearTimeout(timeout);
        }
    }
    function search() {
        clear();
        const term = input.value.trim();
        if (term) lookup(term);
    }
    root.querySelector('[data-reset]').onclick = () => {
        input.value = '';
        clear();
        if (clearPlace) clearPlace();
    };
    input.addEventListener('input', () => {
        clear();
        const term = input.value.trim();
        if (term.length < 2) return;
        status.textContent = 'Finding places…';
        timer = setTimeout(() => lookup(term), 300);
    });
    input.onkeydown = event => {
        if (event.key === 'Enter') { event.preventDefault(); root.querySelector('[data-search]').click(); }
        if (event.key === 'ArrowDown') {
            const first = results.querySelector('button');
            if (first) { event.preventDefault(); first.focus(); }
        }
        if (event.key === 'Escape') clear();
    };
    results.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown') event.target.nextElementSibling?.focus();
        if (event.key === 'ArrowUp') (event.target.previousElementSibling || input).focus();
        if (event.key === 'Escape') { clear(); input.focus(); }
    });
    root.querySelector('[data-search]').onclick = search;
}
