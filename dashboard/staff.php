<?php
// Use the selected barangay for incident and evacuation counts. Inventory is municipal.

require __DIR__ . '/../includes/session.php';

$user = requirePermission('dashboard.view');

$pageTitle = 'Staff dashboard';

require __DIR__ . '/../includes/header.php';

$area = in_array($_GET['barangay'] ?? '', BARANGAYS, true) ? $_GET['barangay'] : '';

require __DIR__ . '/tabs.php';

$args = [$area, $area];
$query = $pdo->prepare("SELECT id,incident_type,barangay,reported_at FROM incidents
    WHERE status='Pending' AND (?='' OR barangay=?) ORDER BY reported_at,id LIMIT 5");
$query->execute($args);
$pending = $query->fetchAll();
$query = $pdo->prepare("SELECT incident_type,COUNT(*) AS total,
        SUM(status='Pending') AS pending,SUM(status='Responding') AS responding
    FROM incidents WHERE (?='' OR barangay=?) GROUP BY incident_type ORDER BY incident_type");
$query->execute($args);
$typeCounts = $query->fetchAll();
$incidentStatusTotals = [
    'pending' => array_sum(array_column($typeCounts, 'pending')),
    'responding' => array_sum(array_column($typeCounts, 'responding'))
];
$query = $pdo->prepare("SELECT COUNT(DISTINCT c.id) AS centers,COUNT(s.id) AS staying
    FROM evacuation_centers c LEFT JOIN evacuation_stays s ON s.center_id=c.id AND s.left_at IS NULL
    WHERE c.archived_at IS NULL AND c.status='Open' AND (?='' OR c.barangay=?)");
$query->execute($args);
$centerTotals = $query->fetch();
$query = $pdo->prepare("SELECT c.id,c.name,c.barangay,c.capacity,COUNT(s.id) AS staying FROM evacuation_centers c
    LEFT JOIN evacuation_stays s ON s.center_id=c.id AND s.left_at IS NULL
    WHERE c.archived_at IS NULL AND c.status='Open' AND (?='' OR c.barangay=?) GROUP BY c.id ORDER BY (COUNT(s.id) > 0) DESC, COUNT(s.id) / c.capacity DESC, c.name, c.id LIMIT 5");
$query->execute($args);
$centers = $query->fetchAll(PDO::FETCH_ASSOC);
$query = $pdo->prepare(
    "SELECT COUNT(*) FROM households WHERE archived_at IS NULL AND registry_reason IN ('Affected','Monitored and affected') AND (?='' OR barangay=?)"
);
$query->execute($args);
$affected = $query->fetchColumn();
// Distribution activity for the last seven days, inclusive of today.
$distributionFrom = date('Y-m-d', strtotime('-6 days'));
$distributionThrough = date('Y-m-d');
$query = $pdo->prepare("SELECT COUNT(*) AS receipts,COUNT(DISTINCT d.household_id) AS households
    FROM relief_distributions d
    WHERE d.distributed_at >= ? AND d.distributed_at < ? + INTERVAL 1 DAY AND (?='' OR d.barangay_at_issue=?)");
$query->execute([$distributionFrom, $distributionThrough, $area, $area]);
$recentDistribution = $query->fetch();
$query = $pdo->prepare("SELECT COALESCE(SUM(i.quantity),0) FROM distribution_items i
    JOIN relief_distributions d ON d.id=i.distribution_id
    WHERE d.distributed_at >= ? AND d.distributed_at < ? + INTERVAL 1 DAY AND (?='' OR d.barangay_at_issue=?)");
$query->execute([$distributionFrom, $distributionThrough, $area, $area]);
$recentUnits = (int) $query->fetchColumn();
?>
<div class="quick-actions quick-actions--wide">
    <?php if (can('incidents.record')): ?>
    <a class="quick-action quick-action--primary" href="../incidents/add.php" data-modal data-modal-title="Record an incident">
        <span class="quick-action__icon"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg></span>
        <span><strong>Record an incident</strong><small>Log a report from a call or walk-in</small></span>
    </a>
    <?php endif; ?>
    <?php if (can('incidents.view') && (int)$incidentStatusTotals['pending'] > 0): ?>
    <a class="quick-action quick-action--alert" href="../incidents/index.php?status=Pending&amp;barangay=<?= urlencode($area) ?>">
        <span class="quick-action__icon"><svg class="icon" aria-hidden="true"><use href="#i-report"/></svg></span>
        <span><strong><?= (int)$incidentStatusTotals['pending'] ?> waiting for review</strong><small>Open the pending reports</small></span>
    </a>
    <?php endif; ?>
    <?php if (can('households.manage')): ?>
    <a class="quick-action" href="../households/form.php" data-modal data-modal-title="Add household">
        <span class="quick-action__icon"><svg class="icon" aria-hidden="true"><use href="#i-family"/></svg></span>
        <span><strong>Add a household</strong><small>Register a family in the registry</small></span>
    </a>
    <?php endif; ?>
    <?php if (can('relief.view')): ?>
    <a class="quick-action" href="../relief_distribution.php">
        <span class="quick-action__icon"><svg class="icon" aria-hidden="true"><use href="#i-truck"/></svg></span>
        <span><strong><?= can('relief.manage') ? 'Give out relief goods' : 'Relief distribution' ?></strong><small><?= can('relief.manage') ? 'Record goods issued to households' : 'View what has been given out' ?></small></span>
    </a>
    <?php endif; ?>
    <?php if (!can('incidents.record')): ?>
    <a class="quick-action quick-action--primary" href="../incidents/index.php">
        <span class="quick-action__icon"><svg class="icon" aria-hidden="true"><use href="#i-report"/></svg></span>
        <span><strong>Incident reports</strong><small>See the latest reports and their status</small></span>
    </a>
    <a class="quick-action" href="../evacuation/index.php">
        <span class="quick-action__icon"><svg class="icon" aria-hidden="true"><use href="#i-shelter"/></svg></span>
        <span><strong>Evacuation centers</strong><small>Capacity and who is staying</small></span>
    </a>
    <?php endif; ?>
</div>
<form method="get" class="dashboard-filter filter-panel">
    <label>Barangay
        <select class="form-select" name="barangay">
            <option value="">All barangays</option>
            <?php foreach (BARANGAYS as $name): ?><option <?= $area === $name ? 'selected' : '' ?>><?= $name ?></option><?php endforeach; ?>
        </select>
    </label>
    <button class="btn btn-primary">Apply filter</button>
</form>
<section class="dashboard-metrics" aria-label="Current operational summary">
    <div><span class="metric-value"><?= (int)$incidentStatusTotals['pending'] ?></span><span class="metric-label"><a href="../incidents/index.php?status=Pending&amp;barangay=<?= urlencode($area) ?>">Awaiting review</a></span></div>
    <div><span class="metric-value"><?= (int)$incidentStatusTotals['responding'] ?></span><span class="metric-label"><a href="../incidents/index.php?status=Responding&amp;barangay=<?= urlencode($area) ?>">Under response</a></span></div>
    <div><span class="metric-value"><?= (int)$centerTotals['staying'] ?></span><span class="metric-label"><a href="reports.php?barangay=<?= urlencode($area) ?>">People staying in centers</a></span></div>
    <div><span class="metric-value"><?= (int)$affected ?></span><span class="metric-label"><a href="../households/index.php?affected=1&amp;barangay=<?= urlencode($area) ?>">Affected households</a></span></div>
</section>
<section class="dashboard-card mb-3" aria-labelledby="incident-totals">
    <h2 class="h4" id="incident-totals">Incident reports by type</h2>
    <p class="metric-label">All recorded reports · <?= h($area ?: 'All barangays') ?></p>
    <?php if (!$typeCounts): ?><p class="empty-state">No incident reports recorded for this selection.</p><?php else: ?>
        <div class="record-summary">
            <?php foreach ($typeCounts as $row): ?>
                <div>
                    <a href="../incidents/index.php?<?= h(http_build_query(['type'=>$row['incident_type'],'barangay'=>$area])) ?>">
                        <strong><?= h($row['incident_type']) ?></strong>
                    </a>
                    <span class="metric-value"><?= (int)$row['total'] ?></span>
                    <span class="metric-label"><?= (int)$row['pending'] ?> pending · <?= (int)$row['responding'] ?> responding</span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<div class="dashboard-grid">
    <section class="dashboard-card" aria-labelledby="pending-reports">
        <h2 class="h4" id="pending-reports">Oldest pending reports</h2>
        <?php if (!$pending): ?><p class="empty-state">No reports awaiting review.</p><?php endif; ?>
        <?php if ($pending): ?><p>Showing <?= count($pending) ?> of <?= (int)$incidentStatusTotals['pending'] ?> pending reports</p><?php endif; ?>
        <?php foreach ($pending as $row): ?>
            <div class="dashboard-row">
                <p><?= h($row['reported_at'].' · '.$row['incident_type'].' · '.($row['barangay'] ?? 'Awaiting confirmation')) ?></p>
                <a class="btn btn-primary btn-sm" href="../incidents/view.php?id=<?= (int)$row['id'] ?>">Review report</a>
            </div>
        <?php endforeach; ?>
        <?php if ($pending): ?><a href="../incidents/index.php?status=Pending&amp;barangay=<?= urlencode($area) ?>">View all pending reports</a><?php endif; ?>
    </section>

    <section class="dashboard-card" aria-labelledby="open-centers">
        <h2 class="h4" id="open-centers">Open evacuation centers</h2>
        <p><?= (int)$centerTotals['centers'] ?> open centers · <?= (int)$centerTotals['staying'] ?> people staying · showing <?= count($centers) ?> of <?= (int)$centerTotals['centers'] ?></p>
        <?php if (!$centers): ?><p class="empty-state">No open centers in this selection.</p><?php endif; ?>
        <?php foreach ($centers as $center): ?>
            <?php $occupancy = max(0, min(100, (int)round(100 * (int)$center['staying'] / max(1, (int)$center['capacity'])))); ?>
            <div class="dashboard-row">
                <div class="flex-grow-1 w-100">
                    <p><a href="../evacuation/view.php?id=<?= (int)$center['id'] ?>&amp;tab=current"><?= h($center['name']) ?></a>
                        <span class="text-secondary">· <?= h($center['barangay']) ?></span>
                    </p>
                    <div class="progress mt-2" role="progressbar" aria-label="<?= h($center['name']) ?> occupancy" aria-valuenow="<?= $occupancy ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar bg-success" style="width: <?= $occupancy ?>%"></div>
                    </div>
                </div>
                <strong><?= (int)$center['staying'] ?> / <?= (int)$center['capacity'] ?></strong>
            </div>
        <?php endforeach; ?>
        <?php if ((int)$centerTotals['centers'] > count($centers)): ?><a href="../evacuation/index.php?status=Open&amp;barangay=<?= urlencode($area) ?>">View all open centers</a><?php endif; ?>
    </section>

</div>
<section class="dashboard-card mt-3" aria-labelledby="distribution-activity">
    <h2 class="h4" id="distribution-activity">Relief distribution activity</h2>
    <p>
        <strong><?= (int)$recentDistribution['receipts'] ?></strong> receipt<?= (int)$recentDistribution['receipts'] === 1 ? '' : 's' ?> ·
        <strong><?= (int)$recentDistribution['households'] ?></strong> household<?= (int)$recentDistribution['households'] === 1 ? '' : 's' ?> reached ·
        <strong><?= $recentUnits ?></strong> units of goods issued
        <span class="text-secondary">· last 7 days · <?= h($area ?: 'All barangays') ?></span>
    </p>
    <?php if (!(int)$recentDistribution['receipts']): ?><p class="empty-state">No goods were distributed in the last seven days for this selection.</p><?php endif; ?>
    <a href="../relief_distribution.php#history">View distribution history</a>
    <span class="mx-1">·</span>
    <a href="reports.php">Open disaster reports</a>
</section>
<?php
require __DIR__ . '/../includes/weather.php';
$advisoryAvailable = $regionalAdvisory !== '';
?>
<section class="dashboard-card pagasa-summary mt-3" aria-labelledby="weather-summary-title">
    <h2 class="h4" id="weather-summary-title">PAGASA weather</h2>
    <p class="pagasa-location">Atok, Benguet · Regional forecast for the Cordillera Administrative Region</p>
    <?php if ($forecast): ?>
        <p class="pagasa-summary-condition"><?= h($forecast['condition']) ?></p>
        <?php if ($nationalIssued): ?><p class="pagasa-issued"><strong><?= h($nationalIssued) ?></strong></p><?php endif; ?>
    <?php else: ?>
        <p role="status">Regional forecast is temporarily unavailable.</p>
    <?php endif; ?>
    <p class="pagasa-summary-status">
        <strong>Northern Luzon rainfall advisory:</strong>
        <?= $advisoryAvailable ? 'Details available' : 'Details temporarily unavailable' ?>
    </p>
    <a class="btn btn-primary" href="weather.php?barangay=<?= urlencode($area) ?>">View full forecast and advisory</a>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
