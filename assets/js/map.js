// The same municipal outline is embedded by PHP on each map page.
function drawAtok(map, boundary, button) {
    const layer = L.geoJSON(boundary, {
        interactive: false,
        style: { color: '#294960', weight: 2, fillOpacity: 0.035 },
    }).addTo(map);

    if (button) {
        button.disabled = false;
        button.addEventListener('click', () => {
            map.fitBounds(layer.getBounds(), { padding: [12, 12] });
        });
    }
    return layer;
}

function insideAtok(lat, lng, boundary) {
    const ring = boundary.geometry.coordinates[0];
    let inside = false;

    for (let i = 1; i < ring.length; i++) {
        const [x1, y1] = ring[i - 1];
        const [x2, y2] = ring[i];

        if (y1 > lat !== y2 > lat) {
            const crossing = x1 + ((lat - y1) * (x2 - x1)) / (y2 - y1);

            if (lng < crossing) inside = !inside;
        }
    }
    return inside;
}

function addCartoTiles(map, apiKey, onError) {
    map.attributionControl?.setPrefix(false);
    if (!apiKey) {
        onError();
        return null;
    }

    return L.tileLayer(
        'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png?key=' +
            encodeURIComponent(apiKey),
        {
            maxNativeZoom: 18,
            maxZoom: 22,
            subdomains: 'abcd',
            attribution:
                '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a> &copy; <a href="https://carto.com/attributions">CARTO</a>'
        }
    )
        .on('tileerror', onError)
        .addTo(map);
}

function drawPublicPlaceLabels(map, boundary, placeData) {
    const labels = L.layerGroup().addTo(map);
    const placePoints = [
        ...(placeData.municipality || []).map(place => ({...place, tier: 0})),
        ...(placeData.barangays || []).map(place => ({...place, tier: 1})),
        ...(placeData.landmarks || []).map(place => ({...place, tier: 2}))
    ];

    function render() {
        labels.clearLayers();
        const zoom = map.getZoom();
        const visiblePlaces = placePoints
            .filter(place => insideAtok(place.lat, place.lng, boundary))
            .filter(place => map.getBounds().contains([place.lat, place.lng]))
            .filter(place => place.tier === 0 ? zoom >= 11 : (place.tier === 1 ? zoom >= 12 : zoom >= 15))
            .sort((a, b) => a.tier - b.tier || a.name.localeCompare(b.name));
        const occupied = [];

        for (const place of visiblePlaces) {
            const point = map.latLngToContainerPoint([place.lat, place.lng]);
            const width = Math.min(210, Math.max(70, place.name.length * 7 + 22));
            const labelBox = {
                left: point.x - width / 2,
                right: point.x + width / 2,
                top: point.y - 36,
                bottom: point.y - 8
            };
            const overlaps = occupied.some(box =>
                labelBox.left < box.right + 8 &&
                labelBox.right + 8 > box.left &&
                labelBox.top < box.bottom + 5 &&
                labelBox.bottom + 5 > box.top
            );
            if (overlaps) continue;

            occupied.push(labelBox);
            L.circleMarker([place.lat, place.lng], {
                radius: 3,
                weight: 1,
                color: '#124c65',
                fillColor: '#ffffff',
                fillOpacity: 1,
                interactive: false
            }).bindTooltip(place.name, {
                permanent: true,
                direction: 'top',
                offset: [0, -5],
                className: place.tier === 2 ? 'map-place-label map-place-label--landmark' : 'map-place-label',
                opacity: 1
            }).addTo(labels);
        }
    }

    map.on('zoomend moveend resize', render);
    render();
    return labels;
}

function recordPin(kind, type, count = 1) {
    const icons = {
        Flooding: [
            'flood',
            '<path d="M3 9c2-2 4-2 6 0s4 2 6 0 4-2 6 0M3 15c2-2 4-2 6 0s4 2 6 0 4-2 6 0M5 20c2-2 4-2 6 0s4 2 6 0"/>',
        ],
        Fire: [
            'fire',
            '<path d="M12 22c4.4 0 7-3 7-7 0-3.1-1.6-5.3-4.1-8-.2 2-1 3.2-2.1 4.1C12.4 7.3 10.9 4.5 8 2c.2 4.4-3 7.1-3 12.2C5 18.5 7.8 22 12 22Z"/><path d="M12 19c1.8 0 3-1.3 3-3.1 0-1.2-.7-2.3-1.8-3.5-.2 1.1-.7 1.6-1.4 2.1-.4-1.2-1-2-2-2.8-.2 2.3-1 3.1-1 4.4C8.8 17.8 10 19 12 19Z"/>',
        ],
        Landslide: [
            'landslide',
            '<path d="m2 20 7-12 4 6 3-4 6 10H2Z"/><path d="m8 20 2-3 2 3m2-5 1-2m-7 1 1-2"/>',
        ],
        'Road obstruction': [
            'road',
            '<path d="M7 22 10 2m7 20L14 2M12 5v3m0 4v3m0 4v2M3 8h4m10 0h4M2 16h4m12 0h4"/>',
        ],
        'Other emergency': ['emergency', '<path d="M12 3 2 21h20L12 3Z"/><path d="M12 9v5m0 3h.01"/>'],
        center: [
            'center',
            '<path d="M3 21h18M5 21V5h14v16M9 21v-5h6v5M9 9h2m2 0h2m-6 3h2m2 0h2M10 2h4v3h-4z"/>',
        ],
        'closed-center': [
            'closed-center',
            '<path d="M3 21h18M5 21V5h14v16M9 21v-5h6v5M9 9h2m2 0h2m-6 3h2m2 0h2M4 4l16 16"/>',
        ],
        household: ['household', '<path d="m2 11 10-8 10 8M5 9v12h14V9M9 21v-7h6v7"/>'],
        person: ['person', '<circle cx="12" cy="7" r="4"/><path d="M4 22v-2a8 8 0 0 1 16 0v2"/>'],
    };
    let icon = icons[type] || icons['Other emergency'];

    if (kind === 'centers') icon = icons[type === 'Closed' ? 'closed-center' : 'center'];

    if (kind === 'households') icon = icons.household;

    if (kind === 'walkins') icon = icons.person;

    return L.divIcon({
        className: 'record-marker record-marker--' + icon[0],
        html:
            '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' +
            icon[1] +
            '</svg>' +
            (count > 1 ? '<b class="map-pin-count">' + count + '</b>' : ''),
        iconSize: [34, 34],
        iconAnchor: [17, 17],
    });
}
