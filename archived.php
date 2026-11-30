<?php
require __DIR__ . '/includes/session.php';
$user = requireRole('staff');

// Table names are chosen only from this list. The record ID is always bound.
$types = ['households'=>'Households','household_members'=>'Household members', 'response_teams'=>'Response teams', 'evacuation_centers'=>'Evacuation centers',
    'relief_goods'=>'Relief goods', 'stock_movements'=>'Stock movements', 'relief_distributions'=>'Distributions',
    'announcements'=>'Announcements', 'incidents'=>'Incident reports'];
$historyLabels = [
    'stock_movements' => "CONCAT(movement_date,' · ',direction,' · ',quantity,' · ',(SELECT name FROM relief_goods WHERE id=good_id))",
    'relief_distributions' => "CONCAT(distributed_at,' · ',receiver)"
];
// Per-type display expression and archive column. The type always comes from this list.
$typeMeta = function (string $type) use ($historyLabels): array {
    $isHistory = isset($historyLabels[$type]);
    $column = $isHistory ? 'history_archived_at' : 'archived_at';
    $name = $isHistory ? $historyLabels[$type] : ($type === 'household_members' ? 'full_name' : 'name');
    if ($type === 'households') {
        $name = "CONCAT(barangay,' · ',address)";
    }
    if ($type === 'incidents') {
        $name = "CONCAT('ATOK-IR-',YEAR(reported_at),'-',LPAD(id,GREATEST(4,CHAR_LENGTH(id)),'0'))";
    }
    if ($type === 'announcements') {
        $name = 'title';
    }

    return [$column, $name];
};
$active = ($_GET['view'] ?? '') === 'active';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $action = posted('action');
    $postedType = is_string($_POST['type'] ?? null) ? $_POST['type'] : '';
    $listPages = ['households'=>'households/index.php','response_teams'=>'response_teams.php','evacuation_centers'=>'evacuation/index.php','relief_goods'=>'relief_inventory/index.php','stock_movements'=>'relief_inventory/movements.php','relief_distributions'=>'relief_distribution.php','household_members'=>'households/view.php','announcements'=>'announcement.php','incidents'=>'incidents/index.php'];
    $returnPage = null;
    if (posted('return_list') === '1' && isset($listPages[$postedType]) && in_array($action, ['archive', 'restore'], true)) {
        parse_str(posted('return_query'), $filters);
        $returnPage = $listPages[$postedType] . '?' . http_build_query($filters);
    }
    try {
        $pdo->beginTransaction();
        $ids = $_POST['ids'] ?? [$id];
        if (!is_array($ids) || !$ids) {
            throw new DomainException('Select one or more records to archive.');
        }
        if (isset($_POST['selection_count']) && (int)posted('selection_count') !== count($ids)) {
            throw new DomainException('The full selection could not be received. Select fewer records.');
        }
        // Each selection is "type:id", or a plain id when a single type was posted.
        $items = [];

        foreach ($ids as $entry) {
            if (!is_scalar($entry)) {
                throw new DomainException('Invalid record selection.');
            }
            $entry = (string) $entry;

            if (str_contains($entry, ':')) {
                [$entryType, $entryId] = explode(':', $entry, 2);
                if (!isset($types[$entryType]) || !filter_var($entryId, FILTER_VALIDATE_INT)) {
                    throw new DomainException('Invalid record selection.');
                }
                $items[] = [$entryType, (int) $entryId];
            } elseif (isset($types[$postedType]) && filter_var($entry, FILTER_VALIDATE_INT)) {
                $items[] = [$postedType, (int) $entry];
            } else {
                throw new DomainException('Invalid record selection.');
            }
        }
        sort($items);

        foreach ($items as [$type, $id]) {
            [$column, $name] = $typeMeta($type);
            $query = $pdo->prepare("SELECT *, $name AS display_name FROM $type WHERE id=? FOR UPDATE");
            $query->execute([$id]);
            $record = $query->fetch();
            if (!$record) {
                throw new DomainException('Record no longer exists.');
            }
            if ($type === 'households' && $action === 'archive') {
                $query = $pdo->prepare('SELECT EXISTS(SELECT 1 FROM household_members WHERE household_id=? AND active=1) OR EXISTS(SELECT 1 FROM household_representatives WHERE household_id=?)');
                $query->execute([$id,$id]);
                if ($query->fetchColumn()) {
                    throw new DomainException('Deactivate active members and clear the household representative first.');
                }
            }
            if ($type === 'household_members') {
                $query = $pdo->prepare('SELECT member_id FROM household_representatives WHERE member_id=?');
                $query->execute([$id]);
                if ($record['active'] || $query->fetchColumn()) {
                    throw new DomainException('Only inactive members who are not representatives can be archived or removed.');
                }
                if ($action === 'delete' && $record['archived_at'] && posted('confirm') === 'yes') {
                    $query = $pdo->prepare('SELECT account_id FROM resident_enrollments WHERE member_id=? FOR UPDATE');
                    $query->execute([$id]);
                    $accountId = $query->fetchColumn();
                    $expected = (string)($postedType !== '' ? ($_POST['accounts'][$id] ?? '') : ($_POST['accounts']["$type:$id"] ?? posted('confirmed_account')));
                    if ((string)$accountId !== $expected) {
                        throw new DomainException('Refresh and confirm the current enrolled account.');
                    }
                    if ($accountId) {
                        $pdo->prepare('DELETE FROM resident_enrollments WHERE member_id=?')->execute([$id]);
                        $pdo->prepare("DELETE FROM accounts WHERE id=? AND role='resident'")->execute([$accountId]);
                    }
                }
            }
            if (isset($historyLabels[$type]) && $action === 'delete') {
                $dependencies = [
                    'stock_movements' => 'This entry supports the stock ledger or a receipt.',
                    'relief_distributions' => 'This receipt contributes to relief distribution totals.'
                ];
                if (isset($dependencies[$type])) {
                    throw new DomainException($dependencies[$type] . ' Keep it archived.');
                }
            }
            if ($action === 'archive' && !$record[$column]) {
                if ($type === 'relief_goods' && (int)$record['balance'] !== 0) {
                    throw new DomainException('Goods with remaining stock cannot be archived.');
                }
                if ($type === 'evacuation_centers') {
                    $query = $pdo->prepare('SELECT id FROM evacuation_stays WHERE center_id=? AND left_at IS NULL LIMIT 1');
                    $query->execute([$id]);
                    if ($query->fetchColumn()) {
                        throw new DomainException('This center still has occupants.');
                    }
                    if ($record['status'] === 'Open') {
                        throw new DomainException('Close the center before archiving it.');
                    }
                }
                if ($type === 'response_teams') {
                    if ($record['active']) {
                        throw new DomainException('Set the team to inactive before archiving it.');
                    }
                    $query = $pdo->prepare("SELECT id FROM incidents WHERE status NOT IN ('Resolved','Rejected') AND id IN
                        (SELECT incident_id FROM incident_assignments WHERE team_id=?
                         UNION SELECT incident_id FROM response_actions WHERE team_id=?) LIMIT 1");
                    $query->execute([$id,$id]);
                    if ($query->fetchColumn()) {
                        throw new DomainException('This team still has an open incident.');
                    }
                }
                if ($type === 'incidents' && $record['status'] !== 'Resolved') {
                    throw new DomainException('Only resolved reports can be archived.');
                }
                if ($type === 'incidents') {
                    // Archiving removes the report's response history and team links.
                    $pdo->prepare('DELETE FROM response_actions WHERE incident_id=?')->execute([$id]);
                    $pdo->prepare('DELETE FROM incident_assignments WHERE incident_id=?')->execute([$id]);
                }
                $sql = "UPDATE $type SET $column=NOW() WHERE id=?";
            } elseif ($action === 'restore' && $record[$column]) {
                $sql = "UPDATE $type SET $column=NULL WHERE id=?";
            } elseif ($action === 'delete' && $record[$column] && posted('confirm') === 'yes') {
                // Foreign keys protect historical assignments, stays, receipt lines and movements.
                if ($type === 'relief_goods' && (int)$record['balance'] !== 0) {
                    throw new DomainException('Goods with remaining stock cannot be deleted.');
                }
                if ($type === 'incidents') {
                    $pdo->prepare('DELETE FROM incident_images WHERE incident_id=?')->execute([$id]);
                    $pdo->prepare('DELETE FROM response_actions WHERE incident_id=?')->execute([$id]);
                    $pdo->prepare('DELETE FROM incident_assignments WHERE incident_id=?')->execute([$id]);
                }
                $sql = "DELETE FROM $type WHERE id=?";
            } else {
                throw new DomainException('Check the current record status and confirm any permanent deletion.');
            }
            $query = $pdo->prepare($sql);
            $query->execute([$id]);
        }
        $pdo->commit();
        $_SESSION['archive_notice'] = (count($items)>1 ? count($items).' records' : $record['display_name']) . ' — ' . ['archive'=>'archived','restore'=>'restored','delete'=>'permanently deleted'][$action] . '.';
        if ($returnPage !== null) {
            $_SESSION['list_archive_message'] = $_SESSION['archive_notice'];
            unset($_SESSION['archive_notice']);
            go($returnPage);
        }
        go('archived.php?' . http_build_query(array_filter(['type'=>$postedType !== '' && isset($types[$postedType]) ? $postedType : '','view'=>$active ? 'active' : 'archived','q'=>posted('q')], fn($value) => $value !== '')));
    } catch (DomainException | PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception instanceof DomainException ? $exception->getMessage() :
            ($exception->getCode() === '23000' ? 'Operational history uses this record. It must stay archived or be restored.' : 'The change could not be saved. Refresh and try again.');
        if (in_array($action, ['archive','delete','restore'], true)) {
            $error = ($record['display_name'] ?? 'Selection').' — '.$error.' No selected records were '.(['archive'=>'archived','delete'=>'deleted','restore'=>'restored'][$action]).'.';
        }
        if ($returnPage !== null) {
            $_SESSION['list_archive_message'] = $error;
            go($returnPage);
        }
    }
}
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$typeFilter = isset($types[$_GET['type'] ?? '']) ? $_GET['type'] : '';
// One combined list across every record type; the filters narrow it down.
$parts = [];
$args = [];

foreach ($types as $listType => $label) {
    if ($typeFilter !== '' && $listType !== $typeFilter) {
        continue;
    }
    [$column, $name] = $typeMeta($listType);
    $where = "$column IS " . ($active ? 'NULL' : 'NOT NULL') . " AND $name LIKE ? ESCAPE '!'";
    if ($listType === 'household_members' && $active) {
        $where .= ' AND active=0 AND NOT EXISTS (SELECT 1 FROM household_representatives r WHERE r.member_id=household_members.id)';
    }
    $accountField = $listType === 'household_members' ? ',(SELECT account_id FROM resident_enrollments WHERE member_id=household_members.id) AS enrolled' : ", '' AS enrolled";
    $parts[] = "SELECT id,'$listType' AS record_type,'{$types[$listType]}' AS type_label,$name AS name,$column AS archive_date$accountField FROM $listType WHERE $where";
    $args[] = searchPattern($search);
}
$union = implode(' UNION ALL ', $parts);
$query = $pdo->prepare("SELECT COUNT(*) FROM ($union) AS list");
$query->execute($args);
$total = (int) $query->fetchColumn();
$showAll = ($_GET['all'] ?? '') === '1';
$order = $active ? 'type_label,name,id' : 'archive_date DESC,type_label,name,id';

if ($showAll) {
    $page = 1;
    $offset = 0;
    $pages = 1;
    $query = $pdo->prepare("SELECT * FROM ($union) AS list ORDER BY $order");
} else {
    [$page,$offset,$pages] = pageWindow($total, (int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT));
    $query = $pdo->prepare("SELECT * FROM ($union) AS list ORDER BY $order LIMIT 10 OFFSET $offset");
}
$query->execute($args);
$records = $query->fetchAll();
$keepFilters = array_filter(['type'=>$typeFilter,'view'=>$active ? 'active' : 'archived','q'=>$search], fn($value) => $value !== '');
$pageTitle = 'Archived records';
require __DIR__ . '/includes/header.php';
?>
<h1>Archived records</h1>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['archive_notice'])): ?><p role="status"><?= h($_SESSION['archive_notice']) ?></p><?php unset($_SESSION['archive_notice']); endif; ?>
<nav class="archive-tabs" aria-label="Record status">
    <?php foreach (['archived'=>'Archived','active'=>'Current'] as $value=>$label): ?>
        <?php $selected = ($value === 'active') === $active; ?>
        <a class="btn <?= $selected ? 'btn-primary' : 'btn-outline-secondary' ?>" <?= $selected ? 'aria-current="page"' : '' ?>
           href="?<?= h(http_build_query(array_filter(['type'=>$typeFilter,'view'=>$value,'q'=>$search], fn($v) => $v !== ''))) ?>"><?= $label ?></a>
    <?php endforeach; ?>
</nav>
<form class="filter-panel archive-filter" method="get">
    <input type="hidden" name="view" value="<?= $active ? 'active' : 'archived' ?>">
    <label>Record type<select class="form-select" name="type">
        <option value="">All records</option>
        <?php foreach ($types as $key=>$label): ?><option value="<?= h($key) ?>" <?= $typeFilter === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
    </select></label>
    <label>Search records<input class="form-control" name="q" value="<?= h($search) ?>"></label>
    <button class="btn btn-primary">Apply filters</button>
    <?php if ($search !== '' || $typeFilter !== ''): ?><a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['view'=>$active ? 'active' : 'archived'])) ?>">Clear filters</a><?php endif; ?>
</form>
<h2 class="h4"><?= $typeFilter !== '' ? h($types[$typeFilter]) : 'All records' ?> (<?= $total ?>)</h2>
<?php if (!$records): ?><p class="empty-state"><?= $search !== '' || $typeFilter !== '' ? 'No matches. Clear the filters or choose another record type.' : ($active ? 'No current entries to archive.' : 'No archived records yet.') ?></p><?php endif; ?>
<?php if ($records): ?>
<form id="archive-batch" method="post" class="archive-tabs">
    <?= csrfField() ?>
    <input type="hidden" name="q" value="<?= h($search) ?>">
    <label><input type="checkbox" id="select-page"> Select all displayed</label>
    <?php if ($active): ?><button class="btn btn-primary" name="action" value="archive" data-confirm="Archive the selected records?">Archive selected</button>
    <?php else: ?><button class="btn btn-primary" name="action" value="restore" data-confirm="Restore the selected records?">Restore selected</button>
    <input type="hidden" name="confirm" value="yes"><button id="delete-selection" class="btn btn-outline-danger" name="action" value="delete" data-confirm="Permanently delete the selected records?">Permanently delete selected</button><?php endif; ?>
    <input type="hidden" id="selection-count" disabled name="selection_count">
    <span id="selected-count" role="status">0 selected</span>
</form>
<?php endif; ?>
<div class="table-responsive">
<table class="table log-table archive-table">
    <thead><tr><th class="archive-select">Select</th><th>Record</th><th>Type</th><?php if (!$active): ?><th>Archived</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($records as $row): ?>
        <tr>
            <td class="archive-select"><input form="archive-batch" type="checkbox" name="ids[]" aria-label="Select <?= h($row['name']) ?>" data-enrolled="<?= !empty($row['enrolled']) ? 1 : 0 ?>" value="<?= h($row['record_type']) ?>:<?= (int)$row['id'] ?>"></td>
            <td class="archive-record"><?= h($row['name']) ?><?= !empty($row['enrolled']) ? ' <span class="status-badge status-neutral">Enrolled resident</span>' : '' ?><?php if (!empty($row['enrolled'])): ?><input form="archive-batch" type="hidden" name="accounts[<?= h($row['record_type']) ?>:<?= (int)$row['id'] ?>]" value="<?= (int)$row['enrolled'] ?>"><?php endif; ?></td>
            <td><span class="status-badge status-neutral"><?= h($row['type_label']) ?></span></td>
            <?php if (!$active): ?><td class="archive-date"><?= h($row['archive_date']) ?></td><?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php if ($records): ?>
<script>
const boxes = Array.from(document.querySelectorAll('input[form="archive-batch"]'));
const all = document.querySelector('#select-page');
function countSelected() {
    const count = boxes.filter(box => box.checked).length;
    document.querySelector('#selection-count').disabled = false;
    document.querySelector('#selection-count').value = count;
    document.querySelector('#selected-count').textContent = count + ' selected';
    document.querySelectorAll('#archive-batch button').forEach(button => button.disabled = !count);
    const del = document.querySelector('#delete-selection');
    if (del) del.dataset.confirm = boxes.some(box => box.checked && box.dataset.enrolled === '1')
        ? 'Permanently delete the selected records and their enrolled accounts?' : 'Permanently delete the selected records?';
    all.checked = count === boxes.length;
    all.indeterminate = count > 0 && count < boxes.length;
}
all.onchange = () => { boxes.forEach(box => box.checked = all.checked); countSelected(); };
boxes.forEach(box => box.onchange = countSelected);
countSelected();
</script>
<?php endif; ?>
<?php if ($total > 10): ?><nav class="archive-tabs" aria-label="Results pages">
    <?php if (!$showAll): ?><span>Page <?= $page ?> of <?= $pages ?></span><?php endif; ?>
    <?php if ($showAll): ?>
        <span><?= count($records) ?> record<?= count($records) === 1 ? '' : 's' ?> shown</span>
        <a class="btn btn-outline-secondary" href="?<?= h(http_build_query($keepFilters)) ?>">Show pages</a>
    <?php else: ?>
        <?php foreach (['Previous'=>$page-1,'Next'=>$page+1] as $label=>$target): ?>
            <?php if ($target >= 1 && $target <= $pages): ?><a class="btn btn-outline-secondary" href="?<?= h(http_build_query($keepFilters + ['page'=>$target])) ?>"><?= $label ?></a><?php endif; ?>
        <?php endforeach; ?>
        <a class="btn btn-outline-secondary" href="?<?= h(http_build_query($keepFilters + ['all'=>'1'])) ?>">Show all</a>
    <?php endif; ?>
</nav><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
