<?php
// Show the regional forecast and link to the original advisory.

require __DIR__ . '/../includes/session.php';

$user = requireRole('staff');

require_once __DIR__ . '/../map/boundary.php';
$pageTitle = 'Atok weather';

require __DIR__ . '/../includes/header.php';

$area = in_array($_GET['barangay'] ?? '', BARANGAYS, true) ? $_GET['barangay'] : '';

require __DIR__ . '/tabs.php';
require __DIR__ . '/../includes/weather.php';
?>
<section class="dashboard-card pagasa-panel" data-live="weather" aria-labelledby="weather-title">
    <h2 class="h4" id="weather-title">PAGASA area forecast</h2>
    <p class="pagasa-location">Planning area: Atok, Benguet<?php if ($forecast): ?><br>Published forecast area: <?= h($forecast['area']) ?><?php endif; ?></p>
    <?php if ($nationalIssued): ?><p class="pagasa-issued"><strong><?= h($nationalIssued) ?></strong></p><?php endif; ?>
    <?php if ($weatherCheckedLabel): ?><p class="small">Last source check: <?= h($weatherCheckedLabel) ?> Philippine time.</p><?php endif; ?>
    <?php if ($weatherDelayed): ?><p role="status">PAGASA could not be reached on the latest check. Check the official bulletin for urgent updates.</p><?php endif; ?>
    <?php if ($forecast): ?>
        <div class="pagasa-forecast">
            <p class="pagasa-condition"><?= h($forecast['condition']) ?></p>
            <p class="mb-2"><strong>Weather system:</strong> <?= h($forecast['cause']) ?></p>
            <p class="mb-0"><strong>Potential impacts:</strong> <?= h($forecast['impacts']) ?></p>
        </div>
    <?php else: ?>
        <p role="status">A current, dated forecast could not be verified. Check the official bulletin below.</p>
    <?php endif; ?>
    <h3 class="h5">Northern Luzon rainfall advisory</h3>
    <p class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-primary" href="https://www.pagasa.dost.gov.ph/weather">View official PAGASA national forecast</a>
        <a class="btn btn-outline-secondary" href="https://www.pagasa.dost.gov.ph/regional-forecast/nlprsd">View official PAGASA regional advisories</a>
    </p>
    <p class="mb-0">Source: PAGASA. While this page is open, the system checks for a new bulletin every five minutes. Follow the official pages for updates and urgent warnings.</p>
</section>
<!-- This panel loads its own readings. The dashboard refresh must preserve its map and table. -->
<section class="mt-4" data-live="point-weather" aria-labelledby="local-heading">
    <h2 id="local-heading">Weather by location</h2>
    <p>Search for an Atok landmark or click the map to see hourly weather estimates.</p>
    <?php require __DIR__ . '/../map/search-controls.php'; ?>
    <button type="button" id="show-atok" class="btn btn-outline-secondary mb-2">Show all Atok</button>
    <div id="community-map" aria-label="Atok weather location map"></div>
    <small id="tile-message"></small>
    <h3 id="weather-place" class="mt-3"></h3>
    <p id="point-status" role="status"></p>
    <div id="weather-readings" hidden>
    <div class="table-responsive"><table class="table"><caption class="caption-top">Latest five weather checks · Philippine time</caption>
        <thead id="weather-columns"></thead><tbody id="weather-rows"></tbody>
    </table></div>
    <p>Source: <a href="https://open-meteo.com/">Open-Meteo</a> (<a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a>). Hourly estimates can repeat between checks. Rainfall covers the preceding hour.</p>
    <form action="point-weather.php" method="post" target="_blank">
        <?= csrfField() ?>
        <input type="hidden" name="snapshot"><input type="hidden" name="delayed">
        <button class="btn btn-outline-primary" id="weather-print" disabled>Print weather summary (PDF)</button>
    </form>
    </div>
</section>
<link rel="stylesheet" href="../assets/vendor/leaflet/leaflet.css">
<script src="../assets/vendor/leaflet/leaflet.js"></script>
<script src="../assets/js/map.js"></script>
<script src="../assets/js/place-search.js"></script>
<script type="application/json" id="weather-settings"><?= json_encode(['boundary'=>atokBoundary(),'key'=>$cartoApiKey ?? ''], JSON_HEX_TAG) ?></script>
<script src="../assets/js/point-weather.js?v=3"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
