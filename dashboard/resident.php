<?php
// Read the signed-in resident’s reports for this dashboard.

require __DIR__ . '/../includes/session.php';

$user = requireRole('resident');

$pageTitle = 'Resident dashboard';

require __DIR__ . '/../includes/header.php';
?>
<div class="greeting">
    <h1>Hello, <?= h(explode(' ', trim($user['full_name']))[0]) ?></h1>
    <p>What would you like to do today?</p>
</div>
<div class="quick-actions">
    <a class="quick-action quick-action--primary" href="../incidents/add.php" data-modal data-modal-title="Report an incident">
        <span class="quick-action__icon"><svg class="icon" aria-hidden="true"><use href="#i-report"/></svg></span>
        <span><strong>Report an incident</strong><small>Tell the MDRRM Office what happened</small></span>
    </a>
    <a class="quick-action" href="../incidents/index.php">
        <span class="quick-action__icon"><svg class="icon" aria-hidden="true"><use href="#i-report"/></svg></span>
        <span><strong>My reports</strong><small>See how your reports are doing</small></span>
    </a>
    <a class="quick-action" href="../map/index.php">
        <span class="quick-action__icon"><svg class="icon" aria-hidden="true"><use href="#i-map"/></svg></span>
        <span><strong>Community map</strong><small>Reports and evacuation centers</small></span>
    </a>
</div>
<div class="dashboard-grid"><section class="content-card" aria-labelledby="latest-report">
    <h2 class="h4" id="latest-report">My latest report</h2>
<?php
$query = $pdo->prepare("SELECT id,incident_type,status,reported_at FROM incidents
    WHERE submitted_by=? AND source='Resident' AND archived_at IS NULL ORDER BY reported_at DESC,id DESC LIMIT 1");
$query->execute([$user['id']]);
$report = $query->fetch();
?>
    <?php if ($report): ?>
        <p><strong><?= h($report['incident_type']) ?></strong><br><span class="status-badge status-<?= strtolower(h($report['status'])) ?>"><?= h($report['status']) ?></span> <span class="text-secondary">· <?= h($report['reported_at']) ?></span></p>
        <a class="btn btn-outline-primary" href="../incidents/view.php?id=<?= (int)$report['id'] ?>">View report details</a>
    <?php else: ?>
        <p class="empty-state">You have no incident reports yet. Use “Report an incident” when you need to submit one.</p>
    <?php endif; ?>
</section>
<section class="content-card"><h2 class="h4">Latest announcement</h2>
<?php $latest = $pdo->query("SELECT title,message FROM announcements WHERE status='Published' AND archived_at IS NULL ORDER BY published_at DESC,id DESC LIMIT 1")->fetch(); ?>
<?php if ($latest): ?><p><strong><?= h($latest['title']) ?></strong></p><p><?= h(mb_strimwidth($latest['message'],0,200,'…')) ?></p><?php else: ?><p class="empty-state">No published announcements.</p><?php endif; ?>
<a class="btn btn-outline-secondary" href="announcements.php">View announcements</a></section></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
