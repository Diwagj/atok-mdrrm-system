<?php
require __DIR__ . '/includes/session.php';
$user = requireRole('staff');

// Table names are chosen only from this list. The record ID is always bound.
$types = ['households'=>'Households','household_members'=>'Household members', 'response_teams'=>'Response teams', 'evacuation_centers'=>'Evacuation centers',
    'relief_goods'=>'Relief goods', 'stock_movements'=>'Stock movements', 'relief_distributions'=>'Distributions',
    'announcements'=>'Announcements', 'incidents'=>'Incident reports'];
$historyLabels = [
    'stock_movements' => "CONCAT(movement_date,' · ',direction,' · ',quantity,' · ',(SELECT name FROM relief_good_labels WHERE id=good_id))",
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
        $typePriority = $action === 'restore'
            ? ['households' => 0, 'household_members' => 1]
            : ['household_members' => 0, 'households' => 1];
        usort($items, static function (array $left, array $right) use ($typePriority): int {
            $priority = ($typePriority[$left[0]] ?? 2) <=> ($typePriority[$right[0]] ?? 2);
            return $priority !== 0 ? $priority : [$left[0], $left[1]] <=> [$right[0], $right[1]];
        });

        foreach ($items as [$type, $id]) {
            [$column, $name] = $typeMeta($type);
            $query = $pdo->prepare("SELECT *, $name AS display_name FROM $type WHERE id=? FOR UPDATE");
            $query->execute([$id]);
            $record = $query->fetch();
            $removed = $pdo->prepare('SELECT 1 FROM removed_archive_entries WHERE record_type=? AND record_id=?');
            $removed->execute([$type,$id]);
            if (!$record || $removed->fetchColumn()) {
                throw new DomainException('Record no longer exists.');
            }
            if ($type === 'households' && $action === 'archive') {
                $query = $pdo->prepare('SELECT id FROM household_members WHERE household_id=? AND archived_at IS NULL LIMIT 1 FOR UPDATE');
                $query->execute([$id]);
                if ($query->fetchColumn()) {
                    throw new DomainException('Archive all household members before archiving this household.');
                }
            }
            if ($type === 'household_members') {
                if ($action === 'archive' && !$record['archived_at']) {
                    $query = $pdo->prepare('SELECT id FROM evacuation_stays WHERE member_id=? AND left_at IS NULL LIMIT 1 FOR UPDATE');
                    $query->execute([$id]);
                    if ($query->fetchColumn()) {
                        throw new DomainException('Check this member out of the evacuation center before archiving them.');
                    }
                    $pdo->prepare('DELETE FROM household_representatives WHERE member_id=?')->execute([$id]);
                    $pdo->prepare('DELETE FROM resident_enrollments WHERE member_id=?')->execute([$id]);
                }
                if ($action === 'delete' && $record['archived_at'] && posted('confirm') === 'yes') {
                    $query = $pdo->prepare('SELECT id FROM evacuation_stays WHERE member_id=? AND left_at IS NULL LIMIT 1 FOR UPDATE');
                    $query->execute([$id]);
                    if ($query->fetchColumn()) {
                        throw new DomainException('Check this member out of the evacuation center before deleting them.');
                    }
                    $pdo->prepare('DELETE FROM household_representatives WHERE member_id=?')->execute([$id]);
                    $pdo->prepare('DELETE FROM resident_enrollments WHERE member_id=?')->execute([$id]);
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
                $sql = "UPDATE $type SET $column=NOW() WHERE id=?";
            } elseif ($action === 'restore' && $record[$column]) {
                if ($type === 'household_members') {
                    $query = $pdo->prepare('SELECT archived_at FROM households WHERE id=? FOR UPDATE');
                    $query->execute([$record['household_id']]);
                    if ($query->fetchColumn() !== null) {
                        throw new DomainException('Restore the household before restoring a member.');
                    }
                }
                $sql = "UPDATE $type SET $column=NULL WHERE id=?";
            } elseif ($action === 'delete' && $record[$column] && posted('confirm') === 'yes') {
                if ($type === 'incidents') {
                    $pdo->prepare('DELETE FROM incident_images WHERE incident_id=?')->execute([$id]);
                }
                if ($type === 'households') {
                    $query = $pdo->prepare('SELECT id FROM household_members WHERE household_id=? LIMIT 1 FOR UPDATE');
                    $query->execute([$id]);
                    if ($query->fetchColumn()) {
                        throw new DomainException('Permanently delete this household’s archived members before deleting the household.');
                    }
                }
                if ($type === 'household_members') {
                    $pdo->prepare('DELETE FROM household_representatives WHERE member_id=?')->execute([$id]);
                    $pdo->prepare('DELETE FROM resident_enrollments WHERE member_id=?')->execute([$id]);
                }
                $pdo->prepare("DELETE FROM $type WHERE id=?")->execute([$id]);
                $pdo->prepare('INSERT IGNORE INTO removed_archive_entries(record_type,record_id) VALUES(?,?)')
                    ->execute([$type, $id]);
                continue;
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
            $_SESSION['list_archive_message_type'] = 'success';
            unset($_SESSION['archive_notice']);
            go($returnPage);
        }
        go('archived.php?' . http_build_query(array_filter(['type'=>$postedType !== '' && isset($types[$postedType]) ? $postedType : '','q'=>posted('q')], fn($value) => $value !== '')));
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
            $_SESSION['list_archive_message_type'] = 'error';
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
    $where = "$column IS NOT NULL AND $name LIKE ? ESCAPE '!'";
    $parts[] = "SELECT id,'$listType' AS record_type,'{$types[$listType]}' AS type_label,$name AS name,$column AS archive_date FROM $listType WHERE $where AND NOT EXISTS (SELECT 1 FROM removed_archive_entries x WHERE x.record_type='$listType' AND x.record_id=$listType.id)";
    $args[] = searchPattern($search);
}
$union = implode(' UNION ALL ', $parts);
$query = $pdo->prepare("SELECT COUNT(*) FROM ($union) AS list");
$query->execute($args);
$total = (int) $query->fetchColumn();
$showAll = ($_GET['all'] ?? '') === '1';
$order = 'archive_date DESC,type_label,name,id';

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
$keepFilters = array_filter(['type'=>$typeFilter,'q'=>$search], fn($value) => $value !== '');
$pageTitle = 'Archived records';
require __DIR__ . '/includes/header.php';
?>
<h1>Archived records</h1>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['archive_notice'])): ?><p role="status"><?= h($_SESSION['archive_notice']) ?></p><?php unset($_SESSION['archive_notice']); endif; ?>

<form class="filter-panel archive-filter" method="get" data-search-results="archived-records">
    <label>Record type<select class="form-select" name="type">
        <option value="">All records</option>
        <?php foreach ($types as $key=>$label): ?><option value="<?= h($key) ?>" <?= $typeFilter === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
    </select></label>
    <label>Search records<input class="form-control" name="q" value="<?= h($search) ?>"></label>
    <button class="btn btn-primary">Apply filters</button>
    <?php if ($search !== '' || $typeFilter !== ''): ?><a class="btn btn-outline-secondary" href="archived.php">Clear filters</a><?php endif; ?>
</form>
<section data-live="archived-records">
<h2 class="h4"><?= $typeFilter !== '' ? h($types[$typeFilter]) : 'All records' ?> (<?= $total ?>)</h2>
<?php if (!$records): ?><p class="empty-state"><?= $search !== '' || $typeFilter !== '' ? 'No matches. Clear the filters or choose another record type.' : 'No archived records yet.' ?></p><?php endif; ?>
<?php if ($records): ?>
<form id="archive-batch" method="post" class="archive-tabs">
    <?= csrfField() ?>
    <input type="hidden" name="q" value="<?= h($search) ?>">
    <label><input type="checkbox" id="select-page"> Select all displayed</label>
    <button class="btn btn-primary" name="action" value="restore" data-confirm="Restore the selected records?">Restore selected</button>
    <input type="hidden" name="confirm" value="yes"><button id="delete-selection" class="btn btn-outline-danger" name="action" value="delete" data-confirm="Permanently delete the selected records?">Permanently delete selected</button>
    <input type="hidden" id="selection-count" disabled name="selection_count">
    <span id="selected-count" role="status">0 selected</span>
</form>
<?php endif; ?>
<div class="table-responsive">
<table class="table log-table archive-table">
    <thead><tr><th class="archive-select">Select</th><th>Record</th><th>Type</th><th>Archived</th></tr></thead>
    <tbody>
    <?php foreach ($records as $row): ?>
        <tr>
            <td class="archive-select"><input form="archive-batch" type="checkbox" name="ids[]" aria-label="Select <?= h($row['name']) ?>" value="<?= h($row['record_type']) ?>:<?= (int)$row['id'] ?>"></td>
            <td class="archive-record"><?= h($row['name']) ?></td>
            <td><span class="status-badge status-neutral"><?= h($row['type_label']) ?></span></td>
            <td class="archive-date"><?= h($row['archive_date']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<script>
function countSelected() {
    const form = document.querySelector('#archive-batch');
    const all = document.querySelector('#select-page');
    if (!form || !all) return;
    const boxes = Array.from(document.querySelectorAll('input[type="checkbox"][form="archive-batch"]'));
    const count = boxes.filter(box => box.checked).length;
    form.querySelector('#selection-count').disabled = false;
    form.querySelector('#selection-count').value = count;
    form.querySelector('#selected-count').textContent = count + ' selected';
    form.querySelectorAll('button').forEach(button => button.disabled = !count);
    const del = document.querySelector('#delete-selection');
    if (del) del.dataset.confirm = 'Permanently delete the selected records? Historical incident, stay, distribution, and account labels will be preserved.';
    all.checked = boxes.length > 0 && count === boxes.length;
    all.indeterminate = count > 0 && count < boxes.length;
}
countSelected();
</script>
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
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
