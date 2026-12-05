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
    <h2 class="h4" id="weather-title">PAGASA forecast for Atok</h2>
    <p class="pagasa-location">Atok, Benguet · PAGASA forecast category: <?= h($forecast['area'] ?? 'Cordillera Administrative Region') ?></p>
    <?php if ($nationalIssued): ?><p class="pagasa-issued"><strong><?= h($nationalIssued) ?></strong></p><?php endif; ?>
    <?php if ($forecast): ?>
        <div class="pagasa-forecast">
            <p class="pagasa-condition"><?= h($forecast['condition']) ?></p>
            <p class="mb-2"><strong>Weather system:</strong> <?= h($forecast['cause']) ?></p>
            <p class="mb-0"><strong>Potential impacts:</strong> <?= h($forecast['impacts']) ?></p>
        </div>
    <?php else: ?>
        <p role="status">PAGASA’s forecast for the rest of the Cordillera Administrative Region is temporarily unavailable or its page format has changed.</p>
    <?php endif; ?>
    <h3 class="h5">Northern Luzon rainfall advisory</h3>
    <?php if ($regionalAdvisory !== ''): ?>
        <div class="pagasa-advisory-card">
            <p class="mb-0"><?= nl2br(h($regionalAdvisory)) ?></p>
        </div>
    <?php else: ?>
        <p role="status">PAGASA’s regional advisory is temporarily unavailable or its page format has changed.</p>
    <?php endif; ?>
    <p class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-primary" href="https://bagong.pagasa.dost.gov.ph/weather">View official PAGASA national forecast</a>
        <a class="btn btn-outline-secondary" href="https://bagong.pagasa.dost.gov.ph/regional-forecast/nlprsd">View official PAGASA regional advisories</a>
    </p>
    <p class="mb-0">Source: PAGASA. Content refreshes every 15 minutes. Follow the official pages for updates and urgent warnings.</p>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
