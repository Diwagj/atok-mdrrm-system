<?php
// Apply ownership first, then narrow the list with the search fields.

require __DIR__ . '/access.php';

$staff = $user['role'] === 'staff';
$conditions = [];
$args = [];

if (!$staff) {
    $conditions[] = "submitted_by=? AND source='Resident' AND archived_at IS NULL";
    $args[] = $user['id'];
} else {
    $conditions[] = 'archived_at IS NULL';
}
$filters = [];

foreach (['q', 'reference', 'type', 'status', 'date', 'barangay'] as $field) {
    $filters[$field] = is_string($_GET[$field] ?? null) ? trim($_GET[$field]) : '';
}
$filterError = '';

if ($filters['date'] !== '' && !validDate($filters['date'])) {
    $filters['date'] = '';
    $filterError = 'Enter a valid reported date.';
}
if ($filters['q'] !== '') {
    $pattern = searchPattern($filters['q']);
    $conditions[] = "(CONCAT('ATOK-IR-',YEAR(reported_at),'-',LPAD(id,GREATEST(4,CHAR_LENGTH(id)),'0')) LIKE ? ESCAPE '!'
        OR incident_type LIKE ? ESCAPE '!' OR location LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!')";
    array_push($args, $pattern, $pattern, $pattern, $pattern);
}
if ($filters['reference'] !== '') {
    $conditions[] = "CONCAT('ATOK-IR-',YEAR(reported_at),'-',LPAD(id,GREATEST(4,CHAR_LENGTH(id)),'0'))=?";
    $args[] = $filters['reference'];
}
foreach (['type' => 'incident_type', 'status' => 'status', 'barangay' => 'barangay'] as $field => $column) {
    if ($field === 'barangay' && $filters[$field] === 'Awaiting confirmation') {
        $conditions[] = 'barangay IS NULL';
    } elseif ($filters[$field] !== '') {
        $conditions[] = $column . '=?';
        $args[] = $filters[$field];
    }
}
if ($filters['date'] !== '') {
    $conditions[] = 'reported_at >= ? AND reported_at <= ?';
    $args[] = $filters['date'] . ' 00:00:00';
    $args[] = $filters['date'] . ' 23:59:59';
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
if (isset($_GET['list_pdf'])) {
    requireRole('staff');
    if ($filterError) {
        http_response_code(400);
        exit($filterError);
    }
    require_once __DIR__ . '/../includes/report_pdf.php';
    $query = $pdo->prepare('SELECT id,reported_at,incident_type,status,barangay FROM incidents'.$where.' ORDER BY reported_at DESC,id DESC');
    $query->execute($args);
    $rows = [];
    foreach ($query as $row) {
        $reference = 'ATOK-IR-'.substr($row['reported_at'],0,4).'-'.str_pad($row['id'],4,'0',STR_PAD_LEFT);
        $rows[] = [$reference,$row['reported_at'],$row['incident_type'],$row['barangay'] ?? 'Awaiting confirmation',$row['status']];
    }
    $scope = [];
    foreach ($filters as $key=>$value) {
        if ($value !== '') $scope[] = ucfirst($key).': '.$value;
    }
    printHistoryList('Current incident reports', implode(' | ',$scope) ?: 'All current reports', ['Reference','Reported','Type','Barangay','Status'], $rows,[36,37,36,39,28]);
}
$query = $pdo->prepare('SELECT COUNT(*) FROM incidents' . $where);
$query->execute($args);
$total = (int) $query->fetchColumn();
[$page, $offset, $pages] = pageWindow($total, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));
$query = $pdo->prepare(
    'SELECT id,reported_at,incident_type,status,barangay FROM incidents' .
        $where .
        " ORDER BY reported_at DESC,id DESC LIMIT 10 OFFSET $offset"
);
$query->execute($args);

$pageTitle = $staff ? 'Incident reports' : 'My reports';

require __DIR__ . '/../includes/header.php';
?>
<h1><?= $pageTitle ?></h1>
<?php if ($filterError): ?><p role="alert"><?= h($filterError) ?></p><?php endif; ?>
<a class="btn btn-primary mb-3" href="add.php"><?= $staff ? 'Record an incident' : 'Report an incident' ?></a>
<?php if ($staff): ?><a class="btn btn-outline-secondary mb-3" target="_blank" rel="noopener" href="?<?= h(http_build_query($filters + ['list_pdf'=>1])) ?>">Print current reports list</a><?php endif; ?>
<form method="get" class="row g-2 mb-3 filter-panel" data-search-results="incident-list">
    <label class="col-md-4"><?= $staff ? 'Search reports' : 'Search my reports' ?>
        <input class="form-control" name="q" placeholder="Reference, type, location or description" value="<?= h($filters['q']) ?>">
    </label>
    <label class="col-md-2">Reported date<input class="form-control" type="date" name="date" value="<?= h($filters['date']) ?>"></label>
    <?php foreach (['type'=>$types,'status'=>['Pending','Verified','Responding','Resolved','Rejected'],'barangay'=>array_merge(BARANGAYS, ['Awaiting confirmation'])] as $field=>$options): ?>
        <label class="col-md-2"><?= ucfirst($field) ?>
            <select class="form-select" name="<?= $field ?>">
                <option value="">All</option>
                <?php foreach ($options as $option): ?><option <?= $filters[$field] === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?>
            </select>
        </label>
    <?php endforeach; ?>
    <div><button class="btn btn-outline-secondary">Filter</button> <a class="btn btn-outline-secondary" href="index.php">Clear</a></div>
</form>
<div data-live="incident-list">
<p class="results-summary" role="status"><?= $total ?> matching reports · Page <?= $page ?> of <?= $pages ?></p>
<?php if (!$total): ?><p class="empty-state">No reports match these filters. Try changing or clearing the filters.</p><?php else: ?>
    <?php if ($staff): ?>
        <?php $archiveType = 'incidents';
        $archiveConfirm = 'Archive the selected reports? Only resolved reports can be archived, and archiving removes their response history logs and clears their map markers.';
        require __DIR__ . '/../includes/archive_selection.php'; ?>
    <?php endif; ?>
    <div class="table-responsive"><table class="table">
            <thead><tr><?php if ($staff): ?><th>Select</th><?php endif; ?><th>Reference</th><th>Type</th><th>Barangay</th><th>Status</th><th>Reported</th><?php if ($staff): ?><th>Actions</th><?php endif; ?></tr></thead>
            <tbody>
                <?php foreach ($query as $row): ?>
                    <?php $incidentReference = 'ATOK-IR-'.substr($row['reported_at'],0,4).'-'.str_pad($row['id'],4,'0',STR_PAD_LEFT); ?>
                    <tr>
                        <?php if ($staff): ?><td><input type="checkbox" form="record-selection" name="ids[]" aria-label="Select report <?= h($incidentReference) ?>" value="<?= (int)$row['id'] ?>"></td><?php endif; ?>
                        <td class="incident-reference">
                            <?php if ($staff): ?>
                                <?= h($incidentReference) ?>
                            <?php else: ?>
                                <a href="view.php?id=<?= (int)$row['id'] ?>"><?= h($incidentReference) ?></a>
                            <?php endif; ?>
                        </td>
                        <td><?= h($row['incident_type']) ?></td><td><?= h($row['barangay'] ?? 'Awaiting confirmation') ?></td>
                        <td><span class="status-badge status-<?= strtolower(h($row['status'])) ?>"><?= h($row['status']) ?></span></td><td><?= h($row['reported_at']) ?></td>
                        <?php if ($staff): ?>
                            <td>
                                <a class="btn btn-outline-primary btn-sm" href="view.php?id=<?= (int)$row['id'] ?>" data-record-modal-page data-record-modal-url="view.php?id=<?= (int)$row['id'] ?>&amp;embed=1" data-record-modal-title="<?= h($incidentReference) ?>">View</a>
                                <a class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener" href="view.php?id=<?= (int)$row['id'] ?>&amp;copy=1">Print</a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
    </table></div>
<?php endif; ?>
<?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?<?= h(http_build_query($filters + ['page'=>$page-1])) ?>">Previous</a><?php endif; ?>
<?php if ($page < $pages): ?><a class="btn btn-outline-secondary" href="?<?= h(http_build_query($filters + ['page'=>$page+1])) ?>">Next</a><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
