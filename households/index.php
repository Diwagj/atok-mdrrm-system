<?php
// Apply the same search conditions to the total and the paginated list.

require __DIR__ . '/household_function.php';

$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$requestedPage = (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$from = ' FROM households h LEFT JOIN household_representatives r ON r.household_id=h.id
          LEFT JOIN household_members rep ON rep.id=r.member_id';
$conditions = ['h.archived_at IS NULL'];
$args = [];

if ($search !== '') {
    $term = searchPattern($search);
    $conditions[] = "(h.barangay LIKE ? ESCAPE '!' OR h.address LIKE ? ESCAPE '!' OR EXISTS
        (SELECT 1 FROM household_members m WHERE m.archived_at IS NULL AND m.household_id=h.id AND m.full_name LIKE ? ESCAPE '!'))";
    $args = [$term, $term, $term];
}
$affected = ($_GET['affected'] ?? '') === '1';
$requestedArea = $_GET['barangay'] ?? '';
$area = is_string($requestedArea) && in_array($requestedArea, BARANGAYS, true) ? $requestedArea : '';

if ($affected) {
    $conditions[] = "h.registry_reason IN ('Affected','Monitored and affected')";
}
if ($area !== '') {
    $conditions[] = 'h.barangay=?';
    $args[] = $area;
}
$printAll = ($_GET['print'] ?? '') === '1';
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$query = $pdo->prepare('SELECT COUNT(*)' . $from . $where);
$query->execute($args);
$total = (int) $query->fetchColumn();
[$page, $offset, $pages] = pageWindow($total, $requestedPage);
$limitClause = $printAll ? '' : " LIMIT 10 OFFSET $offset";
$query = $pdo->prepare(
    'SELECT h.id,h.barangay,h.address,rep.full_name,
    (SELECT COUNT(*) FROM household_members m WHERE m.household_id=h.id AND m.active=1) AS people,
    (SELECT COUNT(*) FROM household_members m WHERE m.household_id=h.id AND m.archived_at IS NULL) AS members_total' .
        $from .
        $where .
        " ORDER BY h.barangay,h.address,h.id" . $limitClause
);
$query->execute($args);

if ($printAll) {
    require_once __DIR__ . '/../includes/report_pdf.php';
    $rows = [];
    foreach ($query as $row) {
        $rows[] = [$row['full_name'] ?? 'Representative not selected', $row['barangay'], $row['address'], $row['people'], $row['members_total']];
    }
    $scope = 'Barangay: '.($area ?: 'All').' | Search: '.($search ?: 'All').' | '.($affected ? 'Affected households' : 'All households');
    printHistoryList('Household registry', $scope, ['Representative','Barangay','Address / landmark','Active','Total'], $rows, [45,30,73,14,14]);
}

$pageTitle = 'Household registry';

require __DIR__ . '/../includes/header.php';
?>
<h1>Household registry</h1>
<p class="household-intro">Search the household records by member, barangay, or address. Open a record to review household details and manage members.</p>
<p class="household-page-actions"><a class="btn btn-primary" href="form.php" data-modal data-modal-title="Add household">Add household</a>
<a class="btn btn-outline-secondary" target="_blank" rel="noopener" data-live-sync data-live-extra="print=1" href="?q=<?= urlencode($search) ?>&amp;affected=<?= (int)$affected ?>&amp;barangay=<?= urlencode($area) ?>&amp;print=1">Print list</a></p>
<form method="get" class="household-filter filter-panel" data-live>
    <input type="hidden" name="affected" value="<?= (int)$affected ?>">
    <input type="hidden" name="barangay" value="<?= h($area) ?>">
    <h2 class="h5">Find a household</h2>
    <?php if ($affected): ?><p class="household-filter-note">Affected households · <?= h($area ?: "All barangays") ?></p><?php endif; ?>
    <div class="household-filter-controls">
        <label>Search by person, barangay or address<input class="form-control" type="search" name="q" value="<?= h($search) ?>" autocomplete="off" placeholder="Start typing to filter. Press / to jump here"></label>
        <button class="btn btn-primary">Search</button>
        <a class="btn btn-outline-secondary" href="index.php">Clear search</a>
    </div>
</form>
<div data-live-results aria-live="polite">
<p class="household-results-summary" role="status"><strong><?= $total ?></strong> matching households <?php if (!$printAll): ?><span>Page <?= $page ?> of <?= $pages ?></span><?php endif; ?></p>
<?php if (!$total): ?><p class="empty-state">No households match this search. Try another name, barangay, or address.</p><?php else: ?>
    <?php $archiveType = 'households'; require __DIR__ . '/../includes/archive_selection.php'; ?>
<div class="table-responsive">
        <table class="table household-table">
            <thead><tr><th>Select</th><th>Representative</th><th>Barangay</th><th>Address / landmark</th><th class="summary-count">Active members</th><th class="summary-count">Total members</th><th>Record</th></tr></thead>
            <tbody>
                <?php foreach ($query as $row): ?>
                    <tr>
                        <td><input type="checkbox" form="record-selection" name="ids[]" aria-label="Select record <?= (int)$row['id'] ?>" value="<?= (int)$row['id'] ?>"></td><td><?= h($row['full_name'] ?? 'Representative not selected') ?></td>
                        <td><?= h($row['barangay']) ?></td><td><?= h($row['address']) ?></td><td class="summary-count"><?= (int)$row['people'] ?></td><td class="summary-count"><?= (int)$row['members_total'] ?></td>
                        <td><a class="btn btn-outline-secondary" href="view.php?id=<?= (int)$row['id'] ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<nav class="household-pagination" aria-label="Household pages">
    <?php if ($printAll): ?>
        <a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;affected=<?= (int)$affected ?>&amp;barangay=<?= urlencode($area) ?>">Back to registry</a>
    <?php else: ?>
    <?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;affected=<?= (int)$affected ?>&amp;barangay=<?= urlencode($area) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;affected=<?= (int)$affected ?>&amp;barangay=<?= urlencode($area) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?>
    <?php endif; ?>
</nav>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
