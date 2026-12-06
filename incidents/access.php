<?php
// Staff, responders and officials can read all incidents. Residents can open only their own submissions.

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/notify.php';

$user = requireLogin();

if ($user['must_change']) {
    go('change_password.php');
}
if (!can('incidents.view') && !can('incidents.report')) {
    http_response_code(403);
    exit('Access denied.');
}
$types = ['Flooding', 'Fire', 'Landslide', 'Road obstruction', 'Other emergency'];

function readIncident(PDO $pdo, array $user, int|false|null $id): array
{
    $sql =
        'SELECT i.*, EXISTS(SELECT 1 FROM incident_images p WHERE p.incident_id=i.id) AS has_image FROM incidents i WHERE i.id=?';
    $args = [$id];

    if (!can('incidents.view')) {
        $sql .= " AND i.submitted_by=? AND i.source='Resident' AND i.archived_at IS NULL";
        $args[] = $user['id'];
    }
    $query = $pdo->prepare($sql);
    $query->execute($args);
    $report = $query->fetch();

    if (!is_array($report)) {
        http_response_code(404);
        exit('Report not found.');
    }
    return $report;
}

// Team ids this person belongs to (used to limit what a responder can update).
function myTeamIds(PDO $pdo, int $accountId): array
{
    $query = $pdo->prepare('SELECT team_id FROM team_members WHERE account_id=?');
    $query->execute([$accountId]);

    return array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
}
