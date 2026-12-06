<?php
// The activity log: who did what, and when. Administrators only. Nothing here can be edited or deleted from the website.

require __DIR__ . '/includes/session.php';

$user = requirePermission('audit.view');
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$term = searchPattern($search);
$where = " WHERE (actor_name LIKE ? ESCAPE '!' OR action LIKE ? ESCAPE '!' OR detail LIKE ? ESCAPE '!')";
$args = [$term, $term, $term];
$query = $pdo->prepare('SELECT COUNT(*) FROM audit_log' . $where);
$query->execute($args);
$total = (int) $query->fetchColumn();
[$page, $offset, $pages] = pageWindow($total, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT), 25);
$query = $pdo->prepare('SELECT created_at,actor_name,action,detail,ip FROM audit_log' . $where . " ORDER BY id DESC LIMIT 25 OFFSET $offset");
$query->execute($args);

$pageTitle = 'Activity log';

require __DIR__ . '/includes/header.php';
?>
<h1>Activity log</h1>
<p class="account-guidance">A record of important actions: reports, status changes, team changes and account changes. It cannot be edited or deleted from this website.</p>
<form method="get" class="filter-panel mb-3">
    <label>Search the log<input class="form-control" name="q" value="<?= h($search) ?>" placeholder="Name, action or report number"></label>
    <button class="btn btn-outline-secondary">Search</button>
</form>
<p class="results-summary"><?= $total ?> entries · Page <?= $page ?> of <?= $pages ?></p>
<?php if (!$total): ?><p class="empty-state">No activity recorded yet.</p><?php else: ?>
<div class="table-responsive"><table class="table">
    <thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th><th>Device address</th></tr></thead>
    <tbody>
    <?php foreach ($query as $row): ?>
        <tr><td class="log-time"><?= h($row['created_at']) ?></td><td><?= h($row['actor_name']) ?></td><td><code><?= h($row['action']) ?></code></td><td><?= h($row['detail']) ?></td><td class="small"><?= h($row['ip']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
<?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;page=<?= $page-1 ?>">Newer</a><?php endif; ?>
<?php if ($page < $pages): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;page=<?= $page+1 ?>">Older</a><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
