<?php
// Notifications and the activity log. Call these after the database change has been committed,
// so a problem here can never undo or block the real action.

require_once __DIR__ . '/permissions.php';

function incidentReference(int $id, string $reportedAt): string
{
    return 'ATOK-IR-' . substr($reportedAt, 0, 4) . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
}

// Records who did what, for the administrator's activity log.
function auditLog(PDO $pdo, ?array $actor, string $action, string $detail): void
{
    try {
        $pdo->prepare('INSERT INTO audit_log(actor_id,actor_name,action,detail,ip) VALUES(?,?,?,?,?)')->execute([
            $actor['id'] ?? null,
            mb_substr((string) ($actor['full_name'] ?? 'System'), 0, 100),
            mb_substr($action, 0, 40),
            mb_substr($detail, 0, 400),
            substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        ]);
    } catch (PDOException $exception) {
        error_log('Audit log failed: ' . $exception->getMessage());
    }
}

// Active accounts that hold any of these roles.
function accountIdsForRoles(PDO $pdo, array $roles): array
{
    if (!$roles) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($roles), '?'));
    $query = $pdo->prepare("SELECT id FROM accounts WHERE active=1 AND role IN ($marks)");
    $query->execute(array_values($roles));

    return array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
}

// Active members of one or more teams.
function teamMemberIds(PDO $pdo, array $teamIds): array
{
    if (!$teamIds) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($teamIds), '?'));
    $query = $pdo->prepare(
        "SELECT DISTINCT m.account_id FROM team_members m JOIN accounts a ON a.id=m.account_id WHERE a.active=1 AND m.team_id IN ($marks)"
    );
    $query->execute(array_map('intval', array_values($teamIds)));

    return array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
}

// $messages is [accountId => [title, body, url, kind]]. The person who made the change is never notified about it.
function sendNotifications(PDO $pdo, array $messages, int $exceptAccountId): void
{
    try {
        $insert = $pdo->prepare('INSERT INTO notifications(recipient_id,kind,title,body,url) VALUES(?,?,?,?,?)');

        foreach ($messages as $accountId => [$title, $body, $url, $kind]) {
            if ((int) $accountId === $exceptAccountId) {
                continue;
            }
            $insert->execute([(int) $accountId, $kind, mb_substr($title, 0, 160), mb_substr($body, 0, 255), $url]);
        }
    } catch (PDOException $exception) {
        error_log('Notification failed: ' . $exception->getMessage());
    }
}

// Fills $messages for these accounts unless someone already has a more specific message.
function addAudience(array &$messages, array $accountIds, array $message): void
{
    foreach ($accountIds as $accountId) {
        $messages[(int) $accountId] ??= $message;
    }
}

function loadIncident(PDO $pdo, int $incidentId): ?array
{
    $query = $pdo->prepare('SELECT id,submitted_by,source,contact_name,incident_type,barangay,status,reported_at FROM incidents WHERE id=?');
    $query->execute([$incidentId]);
    $incident = $query->fetch();

    return is_array($incident) ? $incident : null;
}

// A new report: dispatchers (staff) and administrators are told. Residents who filed it are not.
function notifyIncidentReported(PDO $pdo, array $actor, int $incidentId): void
{
    $incident = loadIncident($pdo, $incidentId);

    if (!$incident) {
        return;
    }
    $reference = incidentReference($incidentId, $incident['reported_at']);
    $place = $incident['barangay'] ?? 'a location awaiting confirmation';
    $messages = [];
    addAudience($messages, accountIdsForRoles($pdo, array_unique(array_merge(rolesWithPermission('incidents.verify'), ['admin']))), [
        'New report: ' . $incident['incident_type'] . ' in ' . $place,
        $reference . ' · from ' . $incident['contact_name'] . ' (' . $incident['source'] . ')',
        'incidents/view.php?id=' . $incidentId,
        'incident',
    ]);
    sendNotifications($pdo, $messages, (int) $actor['id']);
    auditLog($pdo, $actor, 'incident.reported', $reference . ' · ' . $incident['incident_type'] . ' · ' . $place);
}

// A status change or team action. Each kind of person gets wording that fits them:
//   the team that was assigned     -> what they have to do
//   staff and administrators       -> the full detail, including who did it
//   the resident who filed it      -> plain language, no internal team details
function notifyIncidentUpdated(PDO $pdo, array $actor, int $incidentId, string $action, string $oldStatus, string $newStatus, ?int $teamId): void
{
    $incident = loadIncident($pdo, $incidentId);

    if (!$incident) {
        return;
    }
    $reference = incidentReference($incidentId, $incident['reported_at']);
    $place = $incident['barangay'] ?? 'location awaiting confirmation';
    $url = 'incidents/view.php?id=' . $incidentId;
    $messages = [];
    $teamName = '';

    if ($teamId) {
        $query = $pdo->prepare('SELECT name FROM response_teams WHERE id=?');
        $query->execute([$teamId]);
        $teamName = (string) $query->fetchColumn();
    }
    // 1. The team that was just assigned is told what to do.
    if ($teamId && in_array($action, ['Verify and assign', 'Assign team', 'Resume'], true)) {
        addAudience($messages, teamMemberIds($pdo, [$teamId]), [
            'Assigned to you: ' . $incident['incident_type'] . ' in ' . $place,
            $reference . ' · ' . $teamName . ' · open the report for details',
            $url,
            'assignment',
        ]);
    }
    // 2. Staff and administrators see everything.
    $detail = $actor['full_name'] . ' · ' . $action . ($teamName !== '' ? ' · ' . $teamName : '');
    $staffTitle = $newStatus === 'Resolved'
        ? 'Resolved: ' . $incident['incident_type'] . ' in ' . $place
        : $reference . ' is now ' . $newStatus;
    addAudience($messages, accountIdsForRoles($pdo, array_unique(array_merge(rolesWithPermission('incidents.verify'), ['admin']))), [
        $staffTitle,
        $reference . ' · ' . $detail,
        $url,
        'incident',
    ]);
    // 3. Other members of teams on this incident follow the progress.
    $query = $pdo->prepare('SELECT team_id FROM incident_assignments WHERE incident_id=?');
    $query->execute([$incidentId]);
    addAudience($messages, teamMemberIds($pdo, array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN))), [
        $reference . ' is now ' . $newStatus,
        $detail,
        $url,
        'incident',
    ]);
    // 4. The resident who filed it hears about it in plain language, only when the status really changed.
    if ($incident['source'] === 'Resident' && $oldStatus !== $newStatus) {
        $plain = match ($newStatus) {
            'Verified' => 'Your report ' . $reference . ' was verified by the MDRRM Office.',
            'Responding' => 'A response team is now handling your report ' . $reference . '.',
            'Resolved' => 'Your report ' . $reference . ' was marked resolved.',
            'Rejected' => 'Your report ' . $reference . ' was reviewed and could not be accepted.',
            default => 'Your report ' . $reference . ' is now ' . $newStatus . '.',
        };
        $messages[(int) $incident['submitted_by']] = ['Update on your report', $plain, $url, 'report'];
    }
    sendNotifications($pdo, $messages, (int) $actor['id']);
    auditLog($pdo, $actor, 'incident.updated', $reference . ' · ' . $action . ' · ' . $oldStatus . ' to ' . $newStatus . ($teamName !== '' ? ' · ' . $teamName : ''));
}
