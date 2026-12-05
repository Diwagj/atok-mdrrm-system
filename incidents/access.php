<?php
// Staff can open all incidents. Residents can open only their own submissions.

require_once __DIR__ . '/../includes/session.php';

$user = requireLogin();
$user = requireRole($user['role']);
$types = ['Flooding', 'Fire', 'Landslide', 'Road obstruction', 'Other emergency'];

function readIncident(PDO $pdo, array $user, int|false|null $id): array
{
    $sql =
        'SELECT i.*, EXISTS(SELECT 1 FROM incident_images p WHERE p.incident_id=i.id) AS has_image FROM incidents i WHERE i.id=?';
    $args = [$id];

    if ($user['role'] === 'resident') {
        $sql .= " AND i.submitted_by=? AND i.source='Resident' AND i.archived_at IS NULL";
        $args[] = $user['id'];
    }
    $query = $pdo->prepare($sql);
    $query->execute($args);
    $report = $query->fetch();

    if (!is_array($report)) {
        if (expectsJsonResponse()) {
            jsonResponse([
                'ok' => false,
                'message' => 'This incident is no longer available. Return to the reports list and reopen an available report.'
            ], 404);
        }
        http_response_code(404);
        exit('Report not found.');
    }
    return $report;
}
