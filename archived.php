<?php
require __DIR__ . '/includes/session.php';
$user = requireRole('staff');

// Table names are chosen only from this list. The record ID is always bound.
$types = ['response_teams'=>'Response teams', 'evacuation_centers'=>'Evacuation centers',
    'relief_goods'=>'Relief goods'];
$type = $_GET['type'] ?? null;
if (!is_string($type)) {
    $type = is_string($_POST['type'] ?? null) ? $_POST['type'] : 'response_teams';
}
if (!isset($types[$type])) {
    http_response_code(400);
    exit('Choose a listed record type.');
}
$active = ($_GET['view'] ?? '') === 'active';
$filter = $active ? 'archived_at IS NULL' : 'archived_at IS NOT NULL';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $action = posted('action');
    try {
        $pdo->beginTransaction();
        $query = $pdo->prepare("SELECT * FROM $type WHERE id=? FOR UPDATE");
        $query->execute([$id]);
        $record = $query->fetch();
        if (!$record) {
            throw new DomainException('Record no longer exists.');
        }
        if ($action === 'archive' && !$record['archived_at']) {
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
            $sql = "UPDATE $type SET archived_at=NOW() WHERE id=?";
        } elseif ($action === 'restore' && $record['archived_at']) {
            $sql = "UPDATE $type SET archived_at=NULL WHERE id=?";
        } elseif ($action === 'delete' && $record['archived_at'] && posted('confirm') === 'yes') {
            // Deletion needs no active work on the record; its finished history
            // is removed with it. Foreign keys remain as a safety net.
            if ($type === 'response_teams') {
                $query = $pdo->prepare("SELECT id FROM incidents WHERE status NOT IN ('Resolved','Rejected') AND id IN
                    (SELECT incident_id FROM incident_assignments WHERE team_id=?
                     UNION SELECT incident_id FROM response_actions WHERE team_id=?) LIMIT 1");
                $query->execute([$id,$id]);
                if ($query->fetchColumn()) {
                    throw new DomainException('This team still has an open incident. Resolve it before deleting.');
                }
                $pdo->prepare('DELETE FROM incident_assignments WHERE team_id=?')->execute([$id]);
                $pdo->prepare('DELETE FROM response_actions WHERE team_id=?')->execute([$id]);
            } elseif ($type === 'evacuation_centers') {
                $query = $pdo->prepare('SELECT id FROM evacuation_stays WHERE center_id=? AND left_at IS NULL LIMIT 1');
                $query->execute([$id]);
                if ($query->fetchColumn()) {
                    throw new DomainException('This center still has occupants. Check them out before deleting.');
                }
                $pdo->prepare('DELETE FROM evacuation_stays WHERE center_id=?')->execute([$id]);
            } elseif ($type === 'relief_goods') {
                if ((int)$record['balance'] !== 0) {
                    throw new DomainException('Goods with remaining stock cannot be deleted.');
                }
                $pdo->prepare('DELETE FROM distribution_items WHERE good_id=?')->execute([$id]);
                $pdo->prepare('DELETE FROM stock_movements WHERE good_id=?')->execute([$id]);
            } elseif ($type === 'relief_points') {
                $pdo->prepare('UPDATE relief_distributions SET point_id=NULL WHERE point_id=?')->execute([$id]);
            }
            $sql = "DELETE FROM $type WHERE id=?";
        } else {
            throw new DomainException('Check the current record status and confirm any permanent deletion.');
        }
        $query = $pdo->prepare($sql);
        $query->execute([$id]);
        $pdo->commit();
        $_SESSION['archive_notice'] = $record['name'] . ' — ' . ['archive'=>'archived','restore'=>'restored','delete'=>'permanently deleted'][$action] . '.';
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
$where = " FROM $type WHERE $filter AND name LIKE ? ESCAPE '!'";
$args = [searchPattern($search)];
$query = $pdo->prepare('SELECT COUNT(*)' . $where);
$query->execute($args);
$showAll = ($_GET['all'] ?? '') === '1';
if ($showAll) {
    $page = 1;
    $offset = 0;
    $pages = 1;
    $query = $pdo->prepare('SELECT id,name' . $where . ' ORDER BY name,id');
} else {
    [$page,$offset,$pages] = pageWindow((int)$query->fetchColumn(), (int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT));
    $query = $pdo->prepare('SELECT id,name' . $where . " ORDER BY name,id LIMIT 10 OFFSET $offset");
}
$query->execute($args);
$records = $query->fetchAll();
$pageTitle = 'Archived records';
require __DIR__ . '/includes/header.php';
?>
<h1>Archived records</h1>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['archive_notice'])): ?><p role="status"><?= h($_SESSION['archive_notice']) ?></p><?php unset($_SESSION['archive_notice']); endif; ?>
<form class="filter-panel mb-3" method="get">
    <label>Record type<select class="form-select" name="type">
        <?php foreach ($types as $key=>$label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
    </select></label>
    <label>Show<select class="form-select" name="view"><option value="archived">Archived records</option><option value="active" <?= $active ? 'selected' : '' ?>>Current records</option></select></label>
    <label>Search name<input class="form-control" name="q" value="<?= h($search) ?>"></label>
    <?php if ($showAll): ?><input type="hidden" name="all" value="1"><?php endif; ?>
    <button class="btn btn-primary">Apply</button>
</form>
<?php if (!$records): ?><p>No matching records.</p><?php endif; ?>
<?php foreach ($records as $row): ?>
    <section class="content-card p-3 mb-2">
        <strong><?= h($row['name']) ?></strong>
        <form method="post" class="d-flex flex-wrap gap-2 mt-2"<?= $active ? ' data-confirm="Archive this record? It will move to the archived list."' : '' ?>>
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
            <input type="hidden" name="q" value="<?= h($search) ?>">
            <?php if ($active): ?><button class="btn btn-outline-primary" name="action" value="archive">Archive</button>
            <?php else: ?><button class="btn btn-outline-primary" name="action" value="restore" formnovalidate>Restore</button>
                <input type="hidden" name="confirm" value="yes">
                <button class="btn btn-outline-danger" name="action" value="delete" data-confirm="Permanently delete this record and its finished history? This cannot be undone.">Permanently delete</button>
            <?php endif; ?>
        </form>
    </section>
<?php endforeach; ?>
<p class="mt-3">
    <?php if ($showAll): ?>
        <span><?= count($records) ?> record<?= count($records) === 1 ? '' : 's' ?> shown</span>
        <a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['type'=>$type,'view'=>$active?'active':'archived','q'=>$search])) ?>">Show pages</a>
    <?php else: ?>
        <?php foreach (['Previous'=>$page-1,'Next'=>$page+1] as $label=>$target): ?>
            <?php if ($target >= 1 && $target <= $pages): ?><a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['type'=>$type,'view'=>$active?'active':'archived','q'=>$search,'page'=>$target])) ?>"><?= $label ?></a><?php endif; ?>
        <?php endforeach; ?>
        <a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['type'=>$type,'view'=>$active?'active':'archived','q'=>$search,'all'=>'1'])) ?>">Show all</a>
    <?php endif; ?>
</p>
<?php require __DIR__ . '/includes/footer.php'; ?>
