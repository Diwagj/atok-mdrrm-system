<?php
// Build the marker list from records the current role may see.

require __DIR__ . '/../includes/session.php';

$user = requireLogin();
$user = requireRole($user['role']);

require_once __DIR__ . '/boundary.php';

$area = in_array($_GET['barangay'] ?? '', BARANGAYS, true) ? $_GET['barangay'] : '';
$points = [];
// Only these columns are sent to the map. A resident never receives a household row.
$queries = [
    'incidents' => "SELECT incident_type AS label, status, barangay, latitude, longitude FROM incidents
        WHERE status IN ('Verified','Responding','Resolved') AND archived_at IS NULL AND latitude IS NOT NULL AND longitude IS NOT NULL",
    'centers' => "SELECT name AS label,status,barangay,latitude,longitude FROM evacuation_centers
        WHERE archived_at IS NULL AND status='Open' AND latitude IS NOT NULL AND longitude IS NOT NULL"
];

if ($user['role'] === 'staff') {
    $queries[
        'households'
    ] = "SELECT registry_reason AS label,'Household' AS status,barangay,latitude,longitude FROM households
        WHERE archived_at IS NULL AND latitude IS NOT NULL AND longitude IS NOT NULL";
}
foreach ($queries as $kind => $sql) {
    if ($area !== '') {
        $sql .= ' AND barangay = ?';
    }
    $rows = $pdo->prepare($sql . ' ORDER BY id');
    $rows->execute($area === '' ? [] : [$area]);

    foreach ($rows as $row) {
        $row['kind'] = $kind;
        $points[] = $row;
    }
}

$pageTitle = 'Community map';

require __DIR__ . '/../includes/header.php';
?>
<h1>Community map</h1>
<p>Open around Sayangan, Paoay. The outline is approximate.</p>
<p class="small text-secondary">Barangay and public landmark labels appear as you zoom in. Their positions are approximate; verify before relying on them.</p>
<p class="small text-secondary">Previously viewed map tiles may be reused from your browser cache to reduce data use. The browser controls how long they are kept, so offline access is not guaranteed. Place search and live records still need an internet connection.</p>
<?php require __DIR__ . '/../includes/map_icons.php'; ?>
<form class="dashboard-filter filter-panel" method="get">
    <label>Barangay
        <select class="form-select" name="barangay">
            <option value="">All barangays</option>
            <?php foreach (BARANGAYS as $name): ?>
                <option <?= $area === $name ? 'selected' : '' ?>><?= h($name) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="btn btn-primary">Apply filter</button>
</form>
<?php require __DIR__ . '/search-controls.php'; ?>
<ul class="map-legend" aria-label="Map legend">
    <li><span class="map-legend-symbol"><?= mapIcon('flood') ?></span> Flooding</li>
    <li><span class="map-legend-symbol"><?= mapIcon('fire') ?></span> Fire</li>
    <li><span class="map-legend-symbol"><?= mapIcon('landslide') ?></span> Landslide</li>
    <li><span class="map-legend-symbol"><?= mapIcon('road') ?></span> Road obstruction</li>
    <li><span class="map-legend-symbol"><?= mapIcon('emergency') ?></span> Other emergency</li>
    <li><span class="map-legend-symbol"><?= mapIcon('center') ?></span> Open evacuation center</li>
    <?php if ($user['role'] === 'staff'): ?><li><span class="map-legend-symbol"><?= mapIcon('household') ?></span> Household (staff only)</li><?php endif; ?>
</ul>
<div class="d-flex flex-wrap gap-2 mb-2">
    <button class="btn btn-outline-secondary" id="show-atok" disabled>Show all Atok</button>
    <button class="btn btn-outline-secondary" id="show-locations" disabled>Show all mapped locations</button>
</div>
<script type="application/json" id="saved-markers"><?= json_encode($points, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<div id="community-map" aria-label="Map of saved locations"></div>
<p id="map-status" role="status"></p>
<p id="empty-map" <?= $points ? 'hidden' : '' ?>>No mapped locations for <?= h($area ?: 'this selection') ?>.</p>
<link rel="stylesheet" href="../assets/vendor/leaflet/leaflet.css">
<script src="../assets/vendor/leaflet/leaflet.js"></script>
<script src="../assets/js/map.js?v=9"></script>
<script src="../assets/js/place-search.js?v=8"></script>
<script>
if (window.L) {
    const boundary = <?= json_encode(atokBoundary(), JSON_HEX_TAG) ?>;
    const map = L.map('community-map', {maxZoom: 22}).setView(boundary.properties.opening_view, 14);
    setupPlaceSearch(map, boundary, document.querySelector("[data-place-search]"));
    drawAtok(map, boundary, document.querySelector('#show-atok'));
    const placeLabels = JSON.parse(document.querySelector('[data-map-place-labels]').textContent);
    drawPublicPlaceLabels(map, boundary, placeLabels);
    const markers = L.featureGroup().addTo(map);
    const showLocations = document.querySelector('#show-locations');
    const tileKey = <?= json_encode($cartoApiKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    addCartoTiles(map, tileKey, () => {
        document.querySelector('#map-status').textContent = tileKey
            ? 'Some map tiles did not load. Check your connection; previously viewed tiles may still be available in the browser cache.'
            : 'Map tiles are not configured. Add a CARTO API key to config.local.php.';
    });
    let points = <?= json_encode($points, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    let bounds = L.latLngBounds(points.map(point => [point.latitude, point.longitude]));
    function drawMarkers() {
        markers.clearLayers();
        const groups = [];
        for (const point of points) {
            const pixel = map.project([point.latitude, point.longitude]);
            let group = groups.find(item => item.pixel.distanceTo(pixel) < 36);
            if (!group) {
                group = {pixel, points: []};
                groups.push(group);
            }
            group.points.push(point);
        }
        for (const group of groups) {
            const first = group.points[0];
            const list = document.createElement('ul');
            for (const point of group.points) {
                const row = document.createElement('li');
                row.textContent = [point.label, point.barangay, point.status].filter(Boolean).join(' · ');
                list.appendChild(row);
            }
            const count = group.points.length;
            const type = first.kind === 'centers' ? first.status : first.label;
            L.marker([first.latitude, first.longitude], {
                title: count === 1 ? list.textContent : count + ' records near this point',
                icon: recordPin(first.kind, type, count)
            }).bindPopup(list, {maxHeight: 180}).addTo(markers);
        }
    }
    document.addEventListener('atok-points', event => {
        if (JSON.stringify(event.detail) === JSON.stringify(points)) return;
        points = event.detail;
        document.querySelector('#empty-map').hidden = points.length > 0;
        bounds = L.latLngBounds(points.map(point => [point.latitude, point.longitude]));
        drawMarkers();
        showLocations.disabled = !bounds.isValid();
    });
    map.on('zoomend', drawMarkers);
    drawMarkers();
    showLocations.disabled = !bounds.isValid();
    function fitLocations() {
        map.fitBounds(bounds, {padding: [24, 24], maxZoom: 16});
    }
    showLocations.addEventListener('click', fitLocations);
    if (bounds.isValid() && <?= isset($_GET['barangay']) ? 'true' : 'false' ?>) fitLocations();
}
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
