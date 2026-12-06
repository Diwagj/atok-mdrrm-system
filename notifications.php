<?php
// Feed for the notification bell. Each person only ever receives their own notifications.
// GET returns them; POST (action=read) marks them as read. POST requests need the page token like every other form.

require __DIR__ . '/includes/session.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_array($user)) {
    http_response_code(401);
    echo json_encode(['items' => [], 'alerts' => [], 'unread' => 0]);
    exit();
}
if ($user['must_change']) {
    echo json_encode(['items' => [], 'alerts' => [], 'unread' => 0]);
    exit();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (posted('action') === 'read') {
        $pdo->prepare('UPDATE notifications SET read_at=NOW() WHERE recipient_id=? AND read_at IS NULL')->execute([$user['id']]);
    }
    echo json_encode(['ok' => true]);
    exit();
}

$query = $pdo->prepare(
    'SELECT id, kind, title, body, url, created_at, read_at FROM notifications WHERE recipient_id=? ORDER BY id DESC LIMIT 15'
);
$query->execute([$user['id']]);
$items = [];

foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $items[] = [
        'id' => (int) $row['id'],
        'kind' => $row['kind'],
        'read' => $row['read_at'] !== null,
        'text' => $row['title'],
        'detail' => $row['body'] . ($row['body'] !== '' ? ' · ' : '') . $row['created_at'],
        'url' => $row['url'],
    ];
}
$query = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE recipient_id=? AND read_at IS NULL');
$query->execute([$user['id']]);
$unread = (int) $query->fetchColumn();

// Standing notices that are not events: low stock for people who can see relief goods,
// and the latest published announcements for people who do not write them.
$alerts = [];

if (can('relief.view')) {
    $stock = $pdo->query(
        'SELECT name, unit, balance FROM relief_goods WHERE archived_at IS NULL AND balance <= minimum_stock ORDER BY balance ASC, name ASC LIMIT 5'
    );
    foreach ($stock->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $alerts[] = [
            'kind' => 'alert',
            'text' => 'Low relief stock: ' . $row['name'],
            'detail' => (int) $row['balance'] . ' ' . $row['unit'] . ' left',
            'url' => 'relief_inventory/index.php',
        ];
    }
}
if (can('announcements.view') && !can('announcements.manage')) {
    $notices = $pdo->query(
        "SELECT title, category, published_at FROM announcements
         WHERE status='Published' AND archived_at IS NULL AND published_at IS NOT NULL
         ORDER BY published_at DESC, id DESC LIMIT 3"
    );
    foreach ($notices->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $alerts[] = [
            'kind' => 'notice',
            'text' => $row['category'] . ': ' . $row['title'],
            'detail' => 'Published ' . $row['published_at'],
            'url' => 'dashboard/announcements.php',
        ];
    }
}

echo json_encode(['items' => $items, 'alerts' => $alerts, 'unread' => $unread], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
