<?php
require __DIR__ . '/includes/session.php';
$user = requireRole('staff');

// Table names are chosen only from this list. The record ID is always bound.
$types = ['household_members'=>'Household members', 'response_teams'=>'Response teams', 'evacuation_centers'=>'Evacuation centers',
    'relief_goods'=>'Relief goods', 'stock_movements'=>'Stock movements', 'relief_distributions'=>'Distributions',
    'evacuation_stays'=>'Completed stays', 'response_actions'=>'Response actions'];
$type = $_GET['type'] ?? null;
if (!is_string($type)) {
    $type = is_string($_POST['type'] ?? null) ? $_POST['type'] : 'response_teams';
}
if (!isset($types[$type])) {
    http_response_code(400);
    exit('Choose a listed record type.');
}
$historyLabels = [
    'stock_movements' => "CONCAT(movement_date,' · ',direction,' · ',quantity,' · ',(SELECT name FROM relief_goods WHERE id=good_id))",
    'relief_distributions' => "CONCAT(distributed_at,' · ',receiver)",
    'evacuation_stays' => "CONCAT(arrived_at,' · ',(SELECT name FROM evacuation_centers WHERE id=center_id))",
    'response_actions' => "CONCAT(recorded_at,' · Incident ',incident_id,' · ',action_taken)"
];
$isHistory = isset($historyLabels[$type]);
$column = $isHistory ? 'history_archived_at' : 'archived_at';
$name = $isHistory ? $historyLabels[$type] : ($type === 'household_members' ? 'full_name' : 'name');
$active = ($_GET['view'] ?? '') === 'active';
$filter = $active ? "$column IS NULL" : "$column IS NOT NULL";
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $action = posted('action');
    try {
        $pdo->beginTransaction();
        $query = $pdo->prepare("SELECT *, $name AS display_name FROM $type WHERE id=? FOR UPDATE");
        $query->execute([$id]);
        $record = $query->fetch();
        if (!$record) {
            throw new DomainException('Record no longer exists.');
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
                if ((string)$accountId !== posted('confirmed_account')) {
                    throw new DomainException('Refresh and confirm the current enrolled account.');
                }
                if ($accountId) {
                    $pdo->prepare('DELETE FROM resident_enrollments WHERE member_id=?')->execute([$id]);
                    $pdo->prepare("DELETE FROM accounts WHERE id=? AND role='resident'")->execute([$accountId]);
                }
            }
        }
        if ($isHistory && $action === 'delete') {
            throw new DomainException('Operational history can be restored but cannot be permanently deleted.');
        }
        if ($type === 'evacuation_stays' && !$record['left_at']) {
            throw new DomainException('Check out the evacuee before archiving this stay.');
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
            $sql = "UPDATE $type SET $column=NOW() WHERE id=?";
        } elseif ($action === 'restore' && $record[$column]) {
            $sql = "UPDATE $type SET $column=NULL WHERE id=?";
        } elseif ($action === 'delete' && $record[$column] && posted('confirm') === 'yes') {
            // Foreign keys protect historical assignments, stays, receipt lines and movements.
            if ($type === 'relief_goods' && (int)$record['balance'] !== 0) {
                throw new DomainException('Goods with remaining stock cannot be deleted.');
            }
            $sql = "DELETE FROM $type WHERE id=?";
        } else {
            throw new DomainException('Check the current record status and confirm any permanent deletion.');
        }
        $query = $pdo->prepare($sql);
        $query->execute([$id]);
        $pdo->commit();
        $_SESSION['archive_notice'] = $record['display_name'] . ' — ' . ['archive'=>'archived','restore'=>'restored','delete'=>'permanently deleted'][$action] . '.';
        go('archived.php?' . http_build_query(['type'=>$type,'view'=>$active ? 'active' : 'archived','q'=>posted('q')]));
    } catch (DomainException | PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception instanceof DomainException ? $exception->getMessage() :
            ($exception->getCode() === '23000' ? 'Operational history uses this record. It must stay archived or be restored.' : 'The change could not be saved. Refresh and try again.');
    }
}
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$where = " FROM $type WHERE $filter AND $name LIKE ? ESCAPE '!'";
if ($active && $type === 'household_members') {
    $where .= ' AND active=0 AND NOT EXISTS (SELECT 1 FROM household_representatives r WHERE r.member_id=household_members.id)';
}
$args = [searchPattern($search)];
$query = $pdo->prepare('SELECT COUNT(*)' . $where);
$query->execute($args);
$total = (int)$query->fetchColumn();
$accountField = $type === 'household_members' ? ',(SELECT account_id FROM resident_enrollments WHERE member_id=household_members.id) AS enrolled' : '';
$showAll = ($_GET['all'] ?? '') === '1';
if ($showAll) {
    $page = 1;
    $offset = 0;
    $pages = 1;
    $query = $pdo->prepare("SELECT id,$name AS name,$column AS archive_date$accountField" . $where . ' ORDER BY name,id');
} else {
    [$page,$offset,$pages] = pageWindow($total, (int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT));
    $query = $pdo->prepare("SELECT id,$name AS name,$column AS archive_date$accountField" . $where . " ORDER BY name,id LIMIT 10 OFFSET $offset");
}
$query->execute($args);
$records = $query->fetchAll();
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
           href="?<?= h(http_build_query(['type'=>$type,'view'=>$value,'q'=>$search])) ?>"><?= $label ?></a>
    <?php endforeach; ?>
</nav>
<form class="filter-panel archive-filter" method="get">
    <input type="hidden" name="view" value="<?= $active ? 'active' : 'archived' ?>">
    <label>Record type<select class="form-select" name="type">
        <?php foreach (['Records'=>array_diff_key($types,$historyLabels),'History logs'=>array_intersect_key($types,$historyLabels)] as $group=>$options): ?>
            <optgroup label="<?= h($group) ?>">
            <?php foreach ($options as $key=>$label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
            </optgroup>
        <?php endforeach; ?>
    </select></label>
    <label>Search records<input class="form-control" name="q" value="<?= h($search) ?>"></label>
    <button class="btn btn-primary">Apply filters</button>
    <?php if ($search !== ''): ?><a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['type'=>$type,'view'=>$active?'active':'archived'])) ?>">Clear search</a><?php endif; ?>
</form>
<h2 class="h4"><?= h($types[$type]) ?> (<?= $total ?>)</h2>
<?php if (!$records): ?><p class="empty-state"><?= $search !== '' ? 'No matches. Clear the search or choose another record type.' : ($active ? 'No current entries of this type.' : 'No archived entries of this type. Choose Current to find an entry to archive.') ?></p><?php endif; ?>
<?php foreach ($records as $row): ?>
    <section class="content-card archive-entry">
        <div><strong><?= h($row['name']) ?></strong>
            <?php if (!$active): ?><div class="small">Archived <?= h($row['archive_date']) ?></div><?php endif; ?>
        </div>
        <form method="post" class="archive-actions"<?= $active ? ' data-confirm="Archive this record? It will move to the archived list."' : '' ?>>
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
            <input type="hidden" name="q" value="<?= h($search) ?>">
            <?php if ($active): ?><button class="btn btn-outline-primary" name="action" value="archive">Archive</button>
            <?php else: ?><button class="btn btn-outline-primary" name="action" value="restore" formnovalidate>Restore</button>
                <?php if (!$isHistory): ?><input type="hidden" name="confirm" value="yes">
                <?php if (!empty($row['enrolled'])): ?><label><input type="checkbox" required name="confirmed_account" value="<?= (int)$row['enrolled'] ?>"> Also delete this member’s enrolled account</label><?php endif; ?>
                <button class="btn btn-outline-danger" name="action" value="delete" data-confirm="Permanently delete this record and any confirmed enrolled account? This cannot be undone.">Permanently delete</button><?php endif; ?>
            <?php endif; ?>
        </form>
    </section>
<?php endforeach; ?>
<?php if ($total > 10): ?><nav class="archive-tabs" aria-label="Results pages">
    <?php if (!$showAll): ?><span>Page <?= $page ?> of <?= $pages ?></span><?php endif; ?>
    <?php if ($showAll): ?>
        <span><?= count($records) ?> record<?= count($records) === 1 ? '' : 's' ?> shown</span>
        <a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['type'=>$type,'view'=>$active?'active':'archived','q'=>$search])) ?>">Show pages</a>
    <?php else: ?>
        <?php foreach (['Previous'=>$page-1,'Next'=>$page+1] as $label=>$target): ?>
            <?php if ($target >= 1 && $target <= $pages): ?><a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['type'=>$type,'view'=>$active?'active':'archived','q'=>$search,'page'=>$target])) ?>"><?= $label ?></a><?php endif; ?>
        <?php endforeach; ?>
        <a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['type'=>$type,'view'=>$active?'active':'archived','q'=>$search,'all'=>'1'])) ?>">Show all</a>
    <?php endif; ?>
</nav><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
