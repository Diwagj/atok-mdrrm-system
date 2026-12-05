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
<p class="household-page-actions"><a class="btn btn-primary" href="form.php">Add household</a>
<a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="?q=<?= urlencode($search) ?>&amp;affected=<?= (int)$affected ?>&amp;barangay=<?= urlencode($area) ?>&amp;print=1">Print list</a></p>
<form method="get" class="household-filter filter-panel" data-search-results="household-list">
    <input type="hidden" name="affected" value="<?= (int)$affected ?>">
    <input type="hidden" name="barangay" value="<?= h($area) ?>">
    <h2 class="h5">Find a household</h2>
    <?php if ($affected): ?><p class="household-filter-note">Affected households · <?= h($area ?: "All barangays") ?></p><?php endif; ?>
    <div class="household-filter-controls">
        <label>Search by person, barangay or address<input class="form-control" name="q" value="<?= h($search) ?>"></label>
        <button class="btn btn-primary">Search</button>
    </div>
</form>
<div data-live="household-list">
<p class="household-results-summary" role="status"><strong><?= $total ?></strong> matching households <?php if (!$printAll): ?><span>Page <?= $page ?> of <?= $pages ?></span><?php endif; ?></p>
<?php if (!$total): ?><p class="empty-state">No households match this search. Try another name, barangay, or address.</p><?php else: ?>
    <?php $archiveType = 'households'; require __DIR__ . '/../includes/archive_selection.php'; ?>
    <?php $households = $query->fetchAll(); ?>
    <div class="household-cards" aria-label="Household search results">
        <?php foreach ($households as $row): ?>
            <article class="household-card">
                <div class="household-card-heading">
                    <label class="household-card-select">
                        <input type="checkbox" form="record-selection" name="ids[]" aria-label="Select household <?= h($row['full_name'] ?? 'Representative not selected') ?>" value="<?= (int)$row['id'] ?>" data-household-layout="cards">
                        <span class="visually-hidden">Select for archive</span>
                    </label>
                    <h2><?= h($row['full_name'] ?? 'Representative not selected') ?></h2>
                </div>
                <p><?= h($row['barangay'].' · '.$row['address']) ?></p>
                <p class="household-card-count"><?= (int)$row['people'] ?> active · <?= (int)$row['members_total'] ?> total members</p>
                <a class="btn btn-primary" href="view.php?id=<?= (int)$row['id'] ?>">Open household</a>
            </article>
        <?php endforeach; ?>
    </div>
<div class="table-responsive household-list-table">
        <table class="table household-table">
            <thead><tr><th>Select</th><th>Representative</th><th>Barangay</th><th>Address / landmark</th><th class="summary-count">Active members</th><th class="summary-count">Total members</th><th>Record</th></tr></thead>
            <tbody>
                <?php foreach ($households as $row): ?>
                    <tr>
                        <td><input type="checkbox" form="record-selection" name="ids[]" aria-label="Select record <?= (int)$row['id'] ?>" value="<?= (int)$row['id'] ?>" data-household-layout="table"></td><td><?= h($row['full_name'] ?? 'Representative not selected') ?></td>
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
<script>
    const householdLayout = window.matchMedia('(max-width: 767px)');
    function syncHouseholdSelectors() {
        const cards = new Map(Array.from(document.querySelectorAll('[data-household-layout="cards"]')).map(box => [box.value, box]));
        const tables = new Map(Array.from(document.querySelectorAll('[data-household-layout="table"]')).map(box => [box.value, box]));
        for (const [id, card] of cards) {
            const table = tables.get(id);
            if (!table) continue;
            const selected = card.checked || table.checked;
            card.disabled = !householdLayout.matches;
            table.disabled = householdLayout.matches;
            (householdLayout.matches ? card : table).checked = selected;
        }
    }
    document.addEventListener('change', event => {
        const source = event.target.closest('[data-household-layout]');
        if (!source) return;
        const counterpart = document.querySelector('[data-household-layout="' + (source.dataset.householdLayout === 'cards' ? 'table' : 'cards') + '"][value="' + CSS.escape(source.value) + '"]');
        if (counterpart) counterpart.checked = source.checked;
    });
    householdLayout.addEventListener('change', syncHouseholdSelectors);
    document.addEventListener('atok-live-updated', syncHouseholdSelectors);
    syncHouseholdSelectors();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
