<?php
// The screen and PDF use the same filtered totals.

require __DIR__ . '/../includes/session.php';

$user = requireRole('staff');

// Pluralize count labels and stock units for display.
function pluralize(string $word, int $count): string
{
    if ($count === 1) {
        return $word;
    }
    return preg_match('/(s|x|ch|sh)$/i', $word) ? $word . 'es' : $word . 's';
}

$area = in_array($_GET['barangay'] ?? '', BARANGAYS, true) ? $_GET['barangay'] : '';
$export = is_string($_GET['export'] ?? null) ? $_GET['export'] : '';
$dates = [];
$error = '';

foreach (['from', 'through'] as $field) {
    $date = $_GET[$field] ?? '';
    if (!is_string($date) || ($date !== '' && !validDate($date))) {
        $date = '';
        $error = 'Enter valid dates.';
    }
    $dates[$field] = $date;
}
if ($dates['from'] && $dates['through'] && $dates['from'] > $dates['through']) {
    $error = 'The end date must be on or after the start date.';
}
function reportDateRange(string $column, array $dates): array
{
    $conditions = [];
    $arguments = [];

    if ($dates['from'] !== '') {
        $conditions[] = $column . ' >= ?';
        $arguments[] = $dates['from'] . ' 00:00:00';
    }
    if ($dates['through'] !== '') {
        $conditions[] = $column . ' <= ?';
        $arguments[] = $dates['through'] . ' 23:59:59';
    }
    return [$conditions ? implode(' AND ', $conditions) : '1=1', $arguments];
}
$affectedTotal = 0;
$householdSummary = [];
$centers = [];
$stayingTotal = 0;
$incidents = [];
$incidentTotal = 0;
$goods = [];
$distributionAreas = [];
$distributionSummary = ['receipts' => 0, 'households' => 0];
$unconfirmed = 0;
$periodLabel = ($dates['from'] ?: 'Earliest record') . ' through ' . ($dates['through'] ?: 'Latest record');
$placeLabel = $area ?: 'All barangays';

if (!$error) {
    $query = $pdo->prepare("SELECT COUNT(*) FROM households WHERE archived_at IS NULL AND registry_reason IN ('Affected','Monitored and affected')
        AND (?='' OR barangay=?)");
    $query->execute([$area, $area]);
    $affectedTotal = (int) $query->fetchColumn();
    $query = $pdo->prepare("SELECT registry_reason,vulnerability,COUNT(*) AS total FROM households
        WHERE archived_at IS NULL AND registry_reason IN ('Affected','Monitored and affected') AND (?='' OR barangay=?)
        GROUP BY registry_reason,vulnerability ORDER BY registry_reason,vulnerability");
    $query->execute([$area, $area]);
    $householdSummary = $query->fetchAll();
    [$arrivalRange, $arrivalArgs] = reportDateRange('arrived_at', $dates);
    $query = $pdo->prepare("SELECT c.name,c.barangay,CASE WHEN c.archived_at IS NULL THEN c.status ELSE 'Archived' END AS status,c.capacity,
        COALESCE(current_stays.staying,0) AS staying,COALESCE(period_arrivals.arrivals,0) AS arrivals
        FROM evacuation_centers_history_labels c
        LEFT JOIN (SELECT center_id,COUNT(*) AS staying FROM evacuation_stays
            WHERE left_at IS NULL GROUP BY center_id) current_stays ON current_stays.center_id=c.id
        LEFT JOIN (SELECT center_id,COUNT(*) AS arrivals FROM evacuation_stays
            WHERE $arrivalRange GROUP BY center_id) period_arrivals ON period_arrivals.center_id=c.id
        WHERE (?='' OR c.barangay=?) ORDER BY c.name");
    $query->execute([...$arrivalArgs, $area, $area]);
    $centers = $query->fetchAll();
    [$incidentRange, $incidentArgs] = reportDateRange('reported_at', $dates);
    $query = $pdo->prepare("SELECT incident_type,status,COUNT(*) AS total FROM incidents_history_labels
        WHERE $incidentRange AND (?='' OR barangay=?) GROUP BY incident_type,status ORDER BY incident_type,status");
    $query->execute([...$incidentArgs, $area, $area]);
    $incidents = $query->fetchAll();
    [$goodsRange, $goodsArgs] = reportDateRange('d.distributed_at', $dates);
    $query = $pdo->prepare("SELECT g.name,g.unit,SUM(i.quantity) AS issued FROM distribution_items i
        JOIN relief_good_labels g ON g.id=i.good_id JOIN relief_distributions_history_labels d ON d.id=i.distribution_id
        WHERE $goodsRange AND (?='' OR d.barangay_at_issue=?)
        GROUP BY g.id ORDER BY g.name,g.unit");
    $query->execute([...$goodsArgs, $area, $area]);
    $goods = $query->fetchAll();
    $query = $pdo->prepare("SELECT d.barangay_at_issue AS barangay,
            COUNT(*) AS receipts,COUNT(DISTINCT d.household_id) AS households
        FROM relief_distributions_history_labels d
        WHERE $goodsRange AND (?='' OR d.barangay_at_issue=?)
        GROUP BY d.barangay_at_issue ORDER BY barangay");
    $query->execute([...$goodsArgs, $area, $area]);
    $distributionAreas = $query->fetchAll();
    [$distributionSummaryRange, $distributionSummaryArgs] = reportDateRange('distributed_at', $dates);
    $query = $pdo->prepare("SELECT COUNT(*) AS receipts,COUNT(DISTINCT household_id) AS households
        FROM relief_distributions_history_labels WHERE $distributionSummaryRange AND (?='' OR barangay_at_issue=?)");
    $query->execute([...$distributionSummaryArgs, $area, $area]);
    $distributionSummary = $query->fetch();
    $query = $pdo->prepare(
        "SELECT COUNT(*) FROM relief_distributions_history_labels WHERE barangay_at_issue IS NULL AND $distributionSummaryRange"
    );
    $query->execute($distributionSummaryArgs);
    $unconfirmed = (int) $query->fetchColumn();
    $stayingTotal = array_sum(array_column($centers, 'staying'));
    $incidentTotal = array_sum(array_column($incidents, 'total'));
}
if (!$error && $export === 'pdf') {
    require_once __DIR__ . '/../includes/report_pdf.php';
    $pdf = startOfficeReport('Disaster summary');
    $pdf->fields([
        'Report reference' => 'ATOK-SUM',
        'Barangay' => $placeLabel,
        'Selected period' => $periodLabel
    ]);
    $pdf->lineText(
        'Current registry and occupancy figures are measured at generation. Incident and distribution activity uses the selected period. This aggregate report does not include personal or household-identifying details.'
    );
    $pdf->fields([
        'Affected households' => $affectedTotal,
        'Staying now' => $stayingTotal,
        'Incidents' => $incidentTotal,
        'Receipts' => $distributionSummary['receipts']
    ]);
    $pdf->section('I. Affected households');
    $householdRows = [];

    foreach ($householdSummary as $row) {
        $householdRows[] = [$row['registry_reason'], $row['vulnerability'], (int) $row['total']];
    }
    if ($householdRows) {
        $pdf->table(['Registry classification', 'Assistance assessment', 'Households'], $householdRows, [
            66,
            78,
            32
        ]);
    } else {
        $pdf->lineText('No affected household summary for this selection.');
    }
    $pdf->section('II. Evacuation center occupancy');
    $centerRows = [];

    foreach ($centers as $center) {
        $centerRows[] = [
            $center['name'],
            $center['barangay'],
            $center['status'],
            (int) $center['capacity'],
            (int) $center['staying'],
            (int) $center['arrivals']
        ];
    }
    if ($centerRows) {
        $pdf->table(['Center', 'Barangay', 'Status', 'Capacity', 'Staying now', 'Arrivals'], $centerRows, [
            50,
            34,
            28,
            20,
            22,
            22
        ]);
    } else {
        $pdf->lineText('No centers registered for this selection.');
    }
    $pdf->section('III. Incidents reported during the period');
    $incidentRows = [];

    foreach ($incidents as $row) {
        $incidentRows[] = [$row['incident_type'], $row['status'], (int) $row['total']];
    }
    if ($incidentRows) {
        $pdf->table(['Incident type', 'Status', 'Reports'], $incidentRows, [78, 66, 32]);
    } else {
        $pdf->lineText('Reports during the period: 0');
    }
    $pdf->section('IV. Distribution activity by location');
    $pdf->fields([
        'Receipts' => $distributionSummary['receipts'],
        'Households issued aid' => $distributionSummary['households']
    ]);
    $areaRows = [];

    foreach ($distributionAreas as $row) {
        $areaRows[] = [
            $row['barangay'] ?? 'Unconfirmed',
            (int) $row['receipts'],
            (int) $row['households']
        ];
    }
    if ($areaRows) {
        $pdf->table(['Barangay at issue', 'Receipts', 'Households'], $areaRows, [
            66,
            46,
            46
        ]);
    } else {
        $pdf->lineText('No distribution receipts for this selection.');
    }
    $pdf->section('V. Relief goods distributed during the period');
    $goodRows = [];

    foreach ($goods as $row) {
        $goodRows[] = [$row['name'], (int) $row['issued'], $row['unit']];
    }
    if ($goodRows) {
        $pdf->table(['Relief good', 'Quantity', 'Unit'], $goodRows, [92, 42, 42]);
    } else {
        $pdf->lineText('Recorded distributions for this selection: 0');
    }
    if ($unconfirmed) {
        $pdf->lineText(
            'Municipal distributions with unconfirmed barangay (included only in All barangays): ' .
                $unconfirmed
        );
    }
    $pdf->signatureBlock(['Prepared by', 'Reviewed by', 'Approved by']);
    $pdf->Output('I', 'atok-disaster-summary.pdf');
    exit();
}

$pageTitle = 'Disaster Reports · Staff dashboard';

require __DIR__ . '/../includes/header.php';
?>
<?php require __DIR__ . '/tabs.php'; ?>
<p class="summary-intro">Review evacuation, incident, household, and relief activity. Choose a barangay and date range to focus the report.</p>
<p>Dates filter incidents, evacuation arrivals and relief distributions. Affected households and people staying now use current registry and occupancy records.</p>
<form method="get" class="summary-filter filter-panel">
    <h2 class="h5">Report filters</h2>
    <div class="summary-filter-grid">
        <label>From <input type="date" class="form-control" name="from" value="<?= h($dates['from']) ?>"></label>
        <label>Through (inclusive) <input type="date" class="form-control" name="through" value="<?= h($dates['through']) ?>"></label>
        <label>Barangay <select class="form-select" name="barangay">
                <option value="">All barangays</option>
                <?php foreach (BARANGAYS as $name): ?><option <?= $area === $name ? 'selected' : '' ?>><?= h($name) ?></option><?php endforeach; ?>
        </select></label>
    </div>
    <div class="summary-filter-actions">
        <button class="btn btn-primary">Apply filters</button>
        <button class="btn btn-outline-primary" name="export" value="pdf" formtarget="_blank">Print PDF</button>
        <a class="btn btn-outline-secondary" href="reports.php">Clear filters</a>
    </div>
</form>
<?php if ($error): ?>
    <p role="alert"><?= h($error) ?></p>
<?php else: ?>
    <section class="summary-selection" data-live="report-selection" aria-label="Current report selection">
        <div><span class="summary-selection-label">Barangay</span><strong><?= h($placeLabel) ?></strong></div>
        <div><span class="summary-selection-label">Activity period</span><strong><?= h($periodLabel) ?></strong></div>
    </section>
    <section class="summary-metrics" data-live="report-metrics" aria-label="Summary overview">
        <div><span class="summary-metric-value"><?= $affectedTotal ?></span><span class="summary-metric-label">Affected households</span><span class="summary-metric-note">Current registry</span></div>
        <div><span class="summary-metric-value"><?= $stayingTotal ?></span><span class="summary-metric-label">People staying in centers</span><span class="summary-metric-note">Current occupancy</span></div>
        <div><span class="summary-metric-value"><?= $incidentTotal ?></span><span class="summary-metric-label">Incident reports</span><span class="summary-metric-note">Selected period</span></div>
        <div><span class="summary-metric-value"><?= (int)$distributionSummary['receipts'] ?></span><span class="summary-metric-label">Relief distribution receipts</span><span class="summary-metric-note"><?= (int)$distributionSummary['households'] ?> unique <?= pluralize('household', (int)$distributionSummary['households']) ?> · selected period</span></div>
    </section>
<?php
    $section = 'centers';
    $expanded = ($_GET['section'] ?? '') === $section;
    [$page, $offset, $pages] = pageWindow(count($centers), $expanded ? (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) : 1, 5);
?>
    <details class="summary-section" id="centers" <?= $expanded ? 'open' : '' ?>>
        <summary>Evacuation center occupancy and arrivals</summary>
        <p class="results-summary">Capacity and people staying are current values. Arrivals use the selected date period.</p>
        <div class="table-responsive"><table class="table summary-table">
                <thead><tr><th>Center</th><th>Barangay</th><th>Status now</th><th class="summary-count">Person capacity</th><th class="summary-count">People staying now</th><th class="summary-count">Arrivals during selected period</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($centers, $offset, 5) as $row): ?>
                        <tr><td><?= h($row['name']) ?></td><td><?= h($row['barangay']) ?></td><td><span class="status-badge status-<?= strtolower(h($row['status'])) ?>"><?= h($row['status']) ?></span></td><td class="summary-count"><?= (int)$row['capacity'] ?></td><td class="summary-count"><?= (int)$row['staying'] ?></td><td class="summary-count"><?= (int)$row['arrivals'] ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
        </table></div>
        <?php if (!$centers): ?><p class="empty-state">No centers for this selection.</p><?php endif; ?>
        <?php require __DIR__ . '/report-pagination.php'; ?>
    </details>
<?php
    $section = 'incidents';
    $expanded = ($_GET['section'] ?? '') === $section;
    [$page, $offset, $pages] = pageWindow(count($incidents), $expanded ? (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) : 1, 5);
?>
    <details class="summary-section" id="incidents" <?= $expanded ? 'open' : '' ?>>
        <summary>Incidents reported during selected period</summary>
        <?php if (!$incidents): ?><p class="empty-state">No reports in this period.</p><?php endif; ?>
        <?php if ($incidents): ?><div class="table-responsive"><table class="table summary-table">
                    <thead><tr><th>Incident type</th><th>Status</th><th class="summary-count">Reports</th></tr></thead>
                    <tbody><?php foreach (array_slice($incidents, $offset, 5) as $row): ?>
                            <tr><td><?= h($row['incident_type']) ?></td><td><span class="status-badge status-<?= strtolower(h($row['status'])) ?>"><?= h($row['status']) ?></span></td><td class="summary-count"><?= (int)$row['total'] ?></td></tr>
                    <?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
        <?php require __DIR__ . '/report-pagination.php'; ?>
    </details>
<?php
    $section = 'householdSummary';
    $expanded = ($_GET['section'] ?? '') === $section;
    [$page, $offset, $pages] = pageWindow(count($householdSummary), $expanded ? (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) : 1, 5);
?>
    <details class="summary-section" id="householdSummary" <?= $expanded ? 'open' : '' ?>>
        <summary>Affected household classifications</summary>
        <p>Current registry counts, not restricted to the selected activity dates.</p>
        <?php if (!$householdSummary): ?><p class="empty-state">No affected household summary for this selection.</p><?php else: ?>
            <div class="table-responsive"><table class="table record-list-table summary-table">
                    <thead><tr><th>Registry classification</th><th>Additional assistance</th><th class="summary-count">Households</th></tr></thead>
                    <tbody><?php foreach (array_slice($householdSummary, $offset, 5) as $row): ?>
                            <tr><td><?= h($row['registry_reason']) ?></td><td><?= h($row['vulnerability']) ?></td><td class="summary-count"><?= (int)$row['total'] ?></td></tr>
                    <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
        <?php require __DIR__ . '/report-pagination.php'; ?>
    </details>
<?php
    $section = 'distributionAreas';
    $expanded = ($_GET['section'] ?? '') === $section;
    [$page, $offset, $pages] = pageWindow(count($distributionAreas), $expanded ? (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) : 1, 5);
?>
    <details class="summary-section" id="distributionAreas" <?= $expanded ? 'open' : '' ?>>
        <summary>Distribution activity by location</summary>
        <p class="results-summary">During the selected period: <?= (int)$distributionSummary['receipts'] ?> <?= pluralize('receipt', (int)$distributionSummary['receipts']) ?> · <?= (int)$distributionSummary['households'] ?> unique <?= pluralize('household', (int)$distributionSummary['households']) ?>.</p>
        <?php if (!$distributionAreas): ?><p class="empty-state">No distribution receipts for this selection.</p><?php else: ?>
            <div class="table-responsive"><table class="table record-list-table summary-table">
                    <thead><tr><th>Barangay at issue</th><th class="summary-count">Receipts</th><th class="summary-count">Households</th></tr></thead>
                    <tbody><?php foreach (array_slice($distributionAreas, $offset, 5) as $row): ?>
                            <tr><td><?= h($row['barangay'] ?? 'Unconfirmed') ?></td><td class="summary-count"><?= (int)$row['receipts'] ?></td><td class="summary-count"><?= (int)$row['households'] ?></td></tr>
                    <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
        <?php require __DIR__ . '/report-pagination.php'; ?>
    </details>
<?php
    $section = 'goods';
    $expanded = ($_GET['section'] ?? '') === $section;
    [$page, $offset, $pages] = pageWindow(count($goods), $expanded ? (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) : 1, 5);
?>
    <details class="summary-section" id="goods" <?= $expanded ? 'open' : '' ?>>
        <summary>Goods distributed during selected period</summary>
        <p>Totals grouped by good and unit, using the barangay recorded at issue. Distributions with an unconfirmed barangay appear only under All barangays.</p>
        <?php if ($unconfirmed): ?><p>Municipal distributions with unconfirmed barangay in this period: <?= $unconfirmed ?>.</p><?php endif; ?>
        <?php if (!$goods): ?><p class="empty-state">No goods distributed in this period.</p><?php else: ?>
            <div class="table-responsive"><table class="table record-list-table summary-table">
                    <thead><tr><th>Relief good</th><th class="summary-count">Quantity issued</th></tr></thead>
                    <tbody><?php foreach (array_slice($goods, $offset, 5) as $row): ?>
                            <tr><td><?= h($row['name']) ?></td><td class="summary-count"><strong><?= (int)$row['issued'] ?></strong> <?= h(pluralize($row['unit'], (int)$row['issued'])) ?></td></tr>
                    <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
        <?php require __DIR__ . '/report-pagination.php'; ?>
    </details>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
