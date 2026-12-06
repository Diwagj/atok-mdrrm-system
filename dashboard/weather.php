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
    <?php if ($bulletin): ?>
        <?php $forecastHeading = 'weather-title'; require __DIR__.'/../includes/forecast.php'; ?>
        <?php if ($forecast): ?>
            <details class="mb-3">
                <summary>Northern Luzon day and night temperatures</summary>
                <p>Regional forecast issued <?= h($regionalIssued) ?></p>
                <?php foreach (['day'=>'Day','night'=>'Night'] as $period=>$label): ?>
                    <p><?= $label ?> · <?= h($forecast['periods'][$period]['low']) ?>–<?= h($forecast['periods'][$period]['high']) ?> °C</p>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
    <?php else: ?>
    <h2 class="h4" id="weather-title">PAGASA Northern Luzon regional forecast</h2>
    <p class="pagasa-location">Published area: Northern Luzon, including Atok. These are regional forecast values, not measurements taken in Atok.</p>
    <?php if ($regionalIssued): ?><p class="pagasa-issued"><strong>Issued at: <?= h($regionalIssued) ?></strong></p><?php endif; ?>
    <?php if ($weatherCheckedLabel): ?><p class="small">Last source check: <?= h($weatherCheckedLabel) ?> Philippine time.</p><?php endif; ?>
    <?php if ($weatherDelayed): ?><p role="status">PAGASA could not be reached on the latest check. Check the official bulletin for urgent updates.</p><?php endif; ?>
    <?php if ($forecast): ?>
        <div class="pagasa-forecast-grid">
            <?php foreach (['night' => 'Night forecast', 'day' => 'Day forecast'] as $period => $label): ?>
                <?php $periodForecast = $forecast['periods'][$period]; ?>
                <article class="pagasa-forecast">
                    <h3 class="h5"><?= h($label) ?></h3>
                    <p class="pagasa-condition"><?= h($periodForecast['condition']) ?></p>
                    <p class="mb-2"><strong>Regional temperature range:</strong> <?= h($periodForecast['low']) ?>–<?= h($periodForecast['high']) ?> °C</p>
                    <p class="mb-0"><strong>Wind:</strong> <?= h($periodForecast['wind_speed']) ?>, <?= h($periodForecast['wind_direction']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p role="status">A current PAGASA Northern Luzon regional forecast could not be verified. No forecast values are shown; check the official bulletin below.</p>
    <?php endif; ?>
    <?php endif; ?>
    <h3 class="h5">Official regional advisories</h3>
    <?php if ($regionalAdvisories): ?>
        <ul class="pagasa-advisories">
            <?php foreach ($regionalAdvisories as $advisory): ?>
                <li><strong><?= h($advisory['label']) ?>:</strong> <?= h($advisory['message']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p>The current regional advisory text could not be read here. Open PAGASA’s bulletin for the latest warnings.</p>
    <?php endif; ?>
    <p class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-primary" href="<?= h($pagasaUrl) ?>" target="_blank" rel="noopener noreferrer">Open official PAGASA Northern Luzon forecast and advisories</a>
        <a class="btn btn-outline-secondary" href="https://www.pagasa.dost.gov.ph/weather" target="_blank" rel="noopener noreferrer">Open official PAGASA national forecast</a>
    </p>
    <p class="mb-0">Source: PAGASA Northern Luzon regional forecast. While this page is open, the system checks for a new bulletin every five minutes. Use the official PAGASA page for urgent warnings and confirmation.</p>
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
<script src="../assets/js/map.js?v=10"></script>
<script src="../assets/js/place-search.js"></script>
<script type="application/json" id="weather-settings"><?= json_encode(['boundary'=>atokBoundary(),'key'=>$cartoApiKey ?? ''], JSON_HEX_TAG) ?></script>
<script src="../assets/js/point-weather.js?v=3"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
