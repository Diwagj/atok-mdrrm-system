<?php
require __DIR__ . '/../includes/session.php';
requireRole('resident');
$pageTitle = 'Announcements';
require __DIR__ . '/../includes/header.php';
?>
<h1>Announcements</h1>
<?php
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$where = " WHERE archived_at IS NULL AND status='Published' AND title LIKE ? ESCAPE '!'";
$args = [searchPattern($search)];
$q = $pdo->prepare('SELECT COUNT(*) FROM announcements' . $where);
$q->execute($args);
[$page, $offset, $pages] = pageWindow((int)$q->fetchColumn(), (int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT),5);
$q = $pdo->prepare('SELECT title,category,message,published_at FROM announcements' . $where . " ORDER BY published_at DESC,id DESC LIMIT 5 OFFSET $offset");
$q->execute($args);
$notices = $q->fetchAll();
?>
<form method="get" data-search-results="notices"><label>Find a published notice<input class="form-control" name="q" value="<?= h($search) ?>"></label> <button class="btn btn-outline-secondary">Search</button></form>
<div data-live="notices">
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
    <?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;page=<?= $page - 1 ?>#notices">Previous notices</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;page=<?= $page + 1 ?>#notices">More notices</a><?php endif; ?>
<?php else: ?>
    <p>No published announcements.</p>
<?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
