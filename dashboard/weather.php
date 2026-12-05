<?php
// Show the regional forecast and link to the original advisory.

require __DIR__ . '/../includes/session.php';

$user = requireRole('staff');

$pageTitle = 'PAGASA weather';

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
<?php require __DIR__ . '/../includes/footer.php'; ?>
