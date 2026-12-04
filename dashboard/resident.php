<?php
// Read the signed-in resident’s reports for this dashboard.

require __DIR__ . '/../includes/session.php';

$user = requireRole('resident');

$pageTitle = 'Resident dashboard';

require __DIR__ . '/../includes/header.php';
?>
<h1>Resident dashboard</h1>
<div class="resident-actions mb-4">
    <a class="btn btn-primary" href="../incidents/add.php">Report an incident</a>
    <a class="btn btn-outline-secondary" href="../map/index.php">Community map</a>
    <a class="btn btn-outline-secondary" href="../incidents/index.php">All my reports</a>
</div>
<div data-live="overview" class="dashboard-grid"><section class="content-card p-3 p-md-4" aria-labelledby="latest-report">
    <h2 class="h4" id="latest-report">My latest report</h2>
<?php
$query = $pdo->prepare("SELECT id,incident_type,status,reported_at FROM incidents
    WHERE submitted_by=? AND source='Resident' AND archived_at IS NULL ORDER BY reported_at DESC,id DESC LIMIT 1");
$query->execute([$user['id']]);
$report = $query->fetch();
?>
    <?php if ($report): ?>
        <p><?= h($report['incident_type']) ?> · <span class="status-badge status-<?= strtolower(h($report['status'])) ?>"><?= h($report['status']) ?></span> · <?= h($report['reported_at']) ?></p>
        <a class="btn btn-outline-primary" href="../incidents/view.php?id=<?= (int)$report['id'] ?>">View report details</a>
    <?php else: ?>
        <p class="empty-state">You have no incident reports yet. Use “Report an incident” when you need to submit one.</p>
    <?php endif; ?>
    <p class="text-secondary mt-3 mb-0">Signed in as <?= h($user['full_name']) ?>.</p>
</section>
<section class="content-card p-3"><h2 class="h4">Latest announcement</h2>
<?php $latest = $pdo->query("SELECT title,message FROM announcements WHERE status='Published' AND archived_at IS NULL ORDER BY published_at DESC,id DESC LIMIT 1")->fetch(); ?>
<?php if ($latest): ?><strong><?= h($latest['title']) ?></strong><p><?= h(mb_strimwidth($latest['message'],0,200,'…')) ?></p><?php else: ?><p>No published announcements.</p><?php endif; ?>
<a class="btn btn-outline-secondary" href="announcements.php">View announcements</a></section></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
