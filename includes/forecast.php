<?php if (!isset($bulletin)) return; ?>
<h2 class="h4 fw-bold mb-1" id="<?= h($forecastHeading) ?>">WEATHER FORECAST</h2>
<p class="text-secondary">Issued at <?= h($bulletin['issued']) ?> PHT</p>
<p><?= h($bulletin['synopsis']) ?></p>
<?php [$coverage, $conditions, $cause, $impacts] = $bulletin['weather']; ?>
<p><strong><?= h($coverage) ?></strong> — <?= h(rtrim($conditions, '.')) ?><?php if ($cause): ?> due to <?= h($cause) ?><?php endif; ?>.
    <?= h(rtrim($impacts, '.')) ?><?= $impacts ? '.' : '' ?></p>
<?php if (isset($bulletin['wind'])): ?>
    <?php [$windArea, $speed, $direction] = $bulletin['wind']; ?>
    <p><strong><?= h($windArea) ?></strong> — <?= h($speed) ?> winds from the <?= h($direction) ?>.</p>
<?php endif; ?>
<p class="small"><strong>Source</strong> · <a href="https://www.pagasa.dost.gov.ph/weather" target="_blank" rel="noopener">DOST-PAGASA</a></p>
<?php if (is_int($rise)): ?>
    <p class="small mb-2">Estimated sunrise in Sayangan, Atok for <?= h($now->format('j F')) ?> · <strong><?= h($now->setTimestamp($rise)->format('g:i A')) ?> PHT</strong></p>
<?php endif; ?>
<?php if (($_SESSION['pagasa_attempt']['national'] ?? 0) > ($_SESSION['pagasa_weather']['national']['fetched'] ?? 0)): ?>
    <p role="status">Showing the last available bulletin. The latest check failed.</p>
<?php endif; ?>
