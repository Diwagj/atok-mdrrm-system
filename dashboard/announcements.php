<?php
require __DIR__ . '/../includes/session.php';
requirePermission('announcements.view');
$pageTitle = 'Announcements';
require __DIR__ . '/../includes/header.php';
?>
<h1>Announcements</h1>
<?php
$total = (int)$pdo->query("SELECT COUNT(*) FROM announcements WHERE archived_at IS NULL AND status='Published'")->fetchColumn();
[$page, $offset, $pages] = pageWindow($total, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT), 5);
$notices = $pdo->query("SELECT title,category,message,published_at FROM announcements WHERE archived_at IS NULL AND status='Published' ORDER BY published_at DESC,id DESC LIMIT 5 OFFSET $offset")->fetchAll();
?>
<?php if ($notices): ?>
    <section class="resident-announcements mt-4" aria-labelledby="notices">
        <h2 id="notices" class="h4">Published notices</h2>
        <?php foreach ($notices as $notice): ?>
            <article class="mb-3">
                <h3 class="h5"><?= h($notice['title']) ?></h3>
                <p class="mb-1"><?= h($notice['category']) ?> · <?= h($notice['published_at']) ?></p>
                <p><?= nl2br(h($notice['message'])) ?></p>
            </article>
        <?php endforeach; ?>
    </section>
    <?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?page=<?= $page - 1 ?>#notices">Previous notices</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-outline-secondary" href="?page=<?= $page + 1 ?>#notices">More notices</a><?php endif; ?>
<?php else: ?>
    <p>No published announcements.</p>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
