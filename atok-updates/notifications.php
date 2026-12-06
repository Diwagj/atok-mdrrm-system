<?php
// Returns the signed-in person's notifications as JSON for the header bell.
// Staff see new pending reports and low relief stock; residents see updates on their own reports and new announcements.

require __DIR__ . '/includes/session.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_array($user)) {
    http_response_code(401);
    echo json_encode(['items' => [], 'alerts' => []]);
    exit();
}
if ($user['must_change']) {
    echo json_encode(['items' => [], 'alerts' => []]);
    exit();
}

function incidentReference(int $id, string $reportedAt): string
{
    return 'ATOK-IR-' . substr($reportedAt, 0, 4) . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
}

$items = [];
$alerts = [];

if ($user['role'] === 'staff') {
    $query = $pdo->query(
        "SELECT id, reported_at, incident_type, barangay, UNIX_TIMESTAMP(reported_at) AS ts
         FROM incidents
         WHERE archived_at IS NULL AND status = 'Pending'
         ORDER BY reported_at DESC, id DESC
         LIMIT 8"
    );
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $place = $row['barangay'] ?? 'a location awaiting confirmation';
        $items[] = [
            'key' => 'incident-' . $row['id'],
            'ts' => (int) $row['ts'],
            'kind' => 'incident',
            'text' => 'New report: ' . $row['incident_type'] . ' in ' . $place,
            'detail' => incidentReference((int) $row['id'], $row['reported_at']) . ' · ' . $row['reported_at'],
            'url' => 'incidents/view.php?id=' . (int) $row['id'],
        ];
    }

    $query = $pdo->query(
        'SELECT name, unit, balance
         FROM relief_goods
         WHERE archived_at IS NULL AND balance <= minimum_stock
         ORDER BY balance ASC, name ASC
         LIMIT 5'
    );
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $alerts[] = [
            'key' => 'stock-' . $row['name'],
            'ts' => 0,
            'kind' => 'alert',
            'text' => 'Low relief stock: ' . $row['name'],
            'detail' => (int) $row['balance'] . ' ' . $row['unit'] . ' left',
            'url' => 'relief_inventory/index.php',
        ];
    }
} else {
    $query = $pdo->prepare(
        'SELECT a.id, a.incident_status, a.recorded_at, UNIX_TIMESTAMP(a.recorded_at) AS ts,
                i.id AS incident_id, i.reported_at
         FROM response_actions a
         JOIN incidents i ON i.id = a.incident_id
         WHERE i.submitted_by = ? AND i.archived_at IS NULL AND a.history_archived_at IS NULL
         ORDER BY a.recorded_at DESC, a.id DESC
         LIMIT 8'
    );
    $query->execute([$user['id']]);
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $reference = incidentReference((int) $row['incident_id'], $row['reported_at']);
        $items[] = [
            'key' => 'action-' . $row['id'],
            'ts' => (int) $row['ts'],
            'kind' => 'report',
            'text' => 'Your report ' . $reference . ' is now ' . $row['incident_status'],
            'detail' => 'Updated ' . $row['recorded_at'],
            'url' => 'incidents/view.php?id=' . (int) $row['incident_id'],
        ];
    }

    $query = $pdo->query(
        "SELECT id, title, category, published_at, UNIX_TIMESTAMP(published_at) AS ts
         FROM announcements
         WHERE status = 'Published' AND archived_at IS NULL AND published_at IS NOT NULL
         ORDER BY published_at DESC, id DESC
         LIMIT 5"
    );
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $items[] = [
            'key' => 'announcement-' . $row['id'],
            'ts' => (int) $row['ts'],
            'kind' => 'announcement',
            'text' => $row['category'] . ': ' . $row['title'],
            'detail' => 'Published ' . $row['published_at'],
            'url' => 'dashboard/announcements.php',
        ];
    }
    usort($items, static fn (array $a, array $b): int => $b['ts'] <=> $a['ts']);
    $items = array_slice($items, 0, 10);
}

echo json_encode(['items' => $items, 'alerts' => $alerts], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
