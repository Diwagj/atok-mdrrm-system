<?php
// Use the same authorized report for its detail page and PDF.

require __DIR__ . '/access.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$report = readIncident($pdo, $user, $id);
$reference =
    'ATOK-IR-' . substr($report['reported_at'], 0, 4) . '-' . str_pad($report['id'], 4, '0', STR_PAD_LEFT);

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['copy'])) {
    requireRole('staff');
    require_once __DIR__ . '/../includes/report_pdf.php';
    $pdf = startOfficeReport('Community emergency and incident report');
    $pdf->fields([
        'Control number' => $reference,
        'Reported' => $report['reported_at'],
        'Copy' => 'Staff copy'
    ]);
    $pdf->fields([
        'Reporting source' => $report['source'],
        'Reporter' => $report['contact_name'],
        'Contact number' => $report['contact_phone']
    ]);
    $pdf->section('I. Incident location');
    $coordinates =
        $report['latitude'] === null ? 'Not recorded' : $report['latitude'] . ', ' . $report['longitude'];
    $pdf->fields([
        'Barangay' => $report['barangay'] ?? 'Awaiting confirmation',
        'Coordinates' => $coordinates
    ]);
    $pdf->lineText('Address or landmark: ' . $report['location']);
    $pdf->section('II. Nature and classification of incident');
    $pdf->fields(['Incident type' => $report['incident_type'], 'Current status' => $report['status']]);
    $pdf->section('III. Incident narrative');
    $pdf->lineText($report['description']);

    if ($user['role'] === 'staff') {
        $pdf->section('Response history');
        $query = $pdo->prepare('SELECT a.recorded_at,a.action_taken,a.remarks,t.name,s.full_name FROM response_actions a
            LEFT JOIN response_teams_history_labels t ON t.id=a.team_id JOIN accounts_history_labels s ON s.id=a.staff_id WHERE a.incident_id=? ORDER BY a.recorded_at,a.id');
        $query->execute([$id]);
        $actions = $query->fetchAll();

        if (!$actions) {
            $pdf->lineText('No response actions recorded.');
        }
        if ($actions) {
            $rows = [];
            foreach ($actions as $action) {
                $rows[] = [$action['recorded_at'],$action['action_taken'],$action['name'] ?? 'Staff review',$action['remarks'],$action['full_name']];
            }
            $pdf->table(['Recorded','Action','Team','Remarks','Staff'], $rows, [33,27,28,58,30]);
        }
    }
    if ($user['role'] === 'staff') {
        $pdf->signatureBlock(['Prepared by', 'Verified by', 'Noted by']);
    }
    $pdf->Output('I', $reference . '.pdf');
    exit();
}
$staff = $user['role'] === 'staff';
$ajaxAction = $_SERVER['REQUEST_METHOD'] === 'POST' && expectsJsonResponse();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = requireRole('staff');
    $action = posted('action');
    $remarks = trim(posted('remarks'));
    $teamId = null;

    try {
        $pdo->beginTransaction();
        $query = $pdo->prepare('SELECT status FROM incidents WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        $status = $query->fetchColumn();

        if ($remarks === '' || mb_strlen($remarks) > 500) {
            throw new DomainException('Record a short action remark (up to 500 characters).');
        }
        if (in_array($action, ['Verify only', 'Reject'], true) && $status === 'Pending') {
            $status = $action === 'Reject' ? 'Rejected' : 'Verified';
        } elseif (
            ($action === 'Verify and assign' && $status === 'Pending') ||
            ($action === 'Assign team' && in_array($status, ['Verified', 'Responding'], true))
        ) {
            $postedTeam = trim(posted('team'));
            if ($action === 'Verify and assign' && $postedTeam === '') {
                $status = 'Verified';
                $action = 'Verify only';
            } else {
                $teamId = filter_var($postedTeam, FILTER_VALIDATE_INT);
                $query = $pdo->prepare('SELECT active FROM response_teams WHERE archived_at IS NULL AND id=? FOR UPDATE');
                $query->execute([$teamId]);

                if (!$query->fetchColumn()) {
                    throw new DomainException('Select an active team.');
                }
                $query = $pdo->prepare('INSERT INTO incident_assignments(incident_id,team_id) VALUES(?,?)');
                $query->execute([$id, $teamId]);
                $status = 'Responding';
            }
        } elseif ($action === 'Update report' && in_array($status, ['Verified', 'Responding'], true)) {
            $nextStatus = posted('status');
            if (!in_array($nextStatus, ['Responding', 'Resolved'], true)) {
                throw new DomainException('Choose Responding or Resolved as the report status.');
            }
            $query = $pdo->prepare("SELECT COUNT(*) FROM incident_assignments WHERE incident_id=? AND status='Assigned'");
            $query->execute([$id]);
            if ((int)$query->fetchColumn() > 0) {
                throw new DomainException('Update the report through its assigned team while a team is active.');
            }
            $status = $nextStatus;
        } elseif (
            in_array($action, ['Complete', 'Cancel', 'Resume', 'Record progress'], true) &&
            in_array($status, ['Responding', 'Verified'], true)
        ) {
            $teamId = filter_var(posted('team'), FILTER_VALIDATE_INT);
            $query = $pdo->prepare('SELECT active FROM response_teams WHERE archived_at IS NULL AND id=? FOR UPDATE');
            $query->execute([$teamId]);

            if (!$query->fetchColumn()) {
                throw new DomainException('Activate the team before resuming dispatch.');
            }
            $query = $pdo->prepare(
                'SELECT status FROM incident_assignments WHERE incident_id=? AND team_id=?'
            );
            $query->execute([$id, $teamId]);
            $previous = $query->fetchColumn();

            if (
                ($action === 'Resume' && $previous !== 'Cancelled') ||
                ($action !== 'Resume' && $previous !== 'Assigned')
            ) {
                throw new DomainException('This assignment has changed. Review its current status.');
            }
            $next = 'Assigned';

            if ($action === 'Complete') {
                $next = 'Completed';
            } elseif ($action === 'Cancel') {
                $next = 'Cancelled';
            }
            $query = $pdo->prepare(
                'UPDATE incident_assignments SET status=? WHERE incident_id=? AND team_id=?'
            );
            $query->execute([$next, $id, $teamId]);
            $query = $pdo->prepare('SELECT status FROM incident_assignments WHERE incident_id=?');
            $query->execute([$id]);
            $statuses = $query->fetchAll(PDO::FETCH_COLUMN);

            if (in_array('Assigned', $statuses, true)) {
                $status = 'Responding';
            } elseif (in_array('Cancelled', $statuses, true)) {
                $status = 'Verified';
            } else {
                $status = 'Resolved';
            }
        } else {
            throw new DomainException('That action is unavailable for the current incident status.');
        }
        $query = $pdo->prepare('UPDATE incidents SET status=? WHERE id=?');
        $query->execute([$status, $id]);
        $query = $pdo->prepare(
            'INSERT INTO response_actions(incident_id,team_id,staff_id,action_taken,remarks,incident_status) VALUES(?,?,?,?,?,?)'
        );
        $query->execute([$id, $teamId, $user['id'], $action, $remarks, $status]);
        $pdo->commit();
        if ($ajaxAction) {
            jsonResponse(['ok' => true, 'message' => 'Response saved. The page is up to date.']);
        }
        go('incidents/view.php?id=' . $id);
    } catch (DomainException | PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error =
            $exception instanceof DomainException
                ? $exception->getMessage()
                : 'Update failed. Each team can be assigned only once per incident.';
    }
    if ($ajaxAction) {
        jsonResponse(['ok' => false, 'message' => $error], 422);
    }
}

if ($user['role'] === 'staff') {
    $history = $pdo->prepare('SELECT a.*,t.name,s.full_name FROM response_actions a LEFT JOIN response_teams_history_labels t ON t.id=a.team_id JOIN accounts_history_labels s ON s.id=a.staff_id WHERE incident_id=? AND a.history_archived_at IS NULL ORDER BY a.id DESC');
    $history->execute([$id]);
}
$pageTitle = $reference;

require __DIR__ . '/../includes/header.php';
?>
<h1><?= $reference ?></h1>
<div class="record-summary">
    <div><span class="metric-label">Type</span><br><strong><?= h($report['incident_type']) ?></strong></div>
    <div data-live="status" aria-live="polite"><span class="metric-label">Status</span><br><span class="status-badge status-<?= strtolower(h($report['status'])) ?>"><?= h($report['status']) ?></span></div>
    <div><span class="metric-label">Reported</span><br><strong><?= h($report['reported_at']) ?></strong></div>
</div>
<section class="content-card p-3 p-md-4 mb-3">
    <div class="incident-location-row">
        <div class="incident-location-details">
            <h2 class="h5">Location</h2>
            <p><?= h($report['barangay'] ?? 'Awaiting confirmation') ?> · <?= h($report['location']) ?></p>
            <h2 class="h5">Description</h2>
            <p><?= nl2br(h($report['description'])) ?></p>
            <h2 class="h5">Reporter</h2>
            <p class="mb-0"><?= h($report['contact_name']) ?> · <?= h($report['contact_phone']) ?> · <?= h($report['source']) ?></p>
        </div>
        <div class="incident-location-map">
            <h2 class="h5">Reported location on map</h2>
            <?php if ($report['latitude'] === null): ?>
                <p class="mb-0">No location pin was recorded for this report.</p>
            <?php else: ?>
                <div id="incident-map" aria-label="Map showing where this incident was reported"></div>
                <p id="incident-map-status" role="status" class="small"></p>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php if ($report['has_image']): ?><p><a class="btn btn-outline-secondary" href="image.php?id=<?= $id ?>">View attached image</a></p><?php endif; ?>
<?php if (!$embedMode): ?><a class="btn btn-outline-secondary" href="index.php">Return to reports</a><?php endif; ?>
<?php if ($staff): ?>
    <section data-live="response-management" aria-label="Incident report updates">
    <?php
    $query = $pdo->prepare('SELECT a.team_id,a.status,t.name FROM incident_assignments a JOIN response_teams_history_labels t ON t.id=a.team_id WHERE incident_id=? ORDER BY t.name');
    $query->execute([$id]);
    $assignments = $query->fetchAll();
    $hasActiveAssignments = count(array_filter(
        $assignments,
        static fn(array $assignment): bool => $assignment['status'] === 'Assigned'
    )) > 0;
    $canUpdateWithoutTeam = in_array($report['status'], ['Verified', 'Responding'], true) && !$hasActiveAssignments;

    ?>
    <?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
    <?php if ($report['status'] === 'Pending' || $canUpdateWithoutTeam): ?>
        <section aria-labelledby="report-update">
            <?php
            $sectionTitle = $report['status'] === 'Pending' ? 'Review report' : 'Update report';
            ?>
            <h2 class="h4 mt-4" id="report-update"><?= h($sectionTitle) ?></h2>
            <?php if ($canUpdateWithoutTeam): ?>
            <form method="post" action="<?= h(rtrim($baseUrl, '/')) ?>/incidents/view.php?id=<?= (int) $id ?>" data-ajax-action class="w-100 mb-3 form-panel workflow-form">
                <?= csrfField() ?>
                <p class="small" data-ajax-feedback role="status" aria-live="polite"></p>
                <label class="d-block mb-2">Team to dispatch (optional)
                    <select class="form-select" name="team">
                        <option value="">No team</option>
                        <?php
                        $teams = $pdo->prepare('SELECT id,name FROM response_teams WHERE archived_at IS NULL AND active=1 AND id NOT IN
                            (SELECT team_id FROM incident_assignments WHERE incident_id=?) ORDER BY name');
                        $teams->execute([$id]);

                        foreach ($teams as $team): ?>
                        <option value="<?= (int)$team['id'] ?>"><?= h($team['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <label class="d-block mb-2">Report status
            <select class="form-select" name="status" required>
                <option value="Responding" <?= $report['status'] === 'Responding' ? 'selected' : '' ?>>Responding</option>
                <option value="Resolved">Resolved</option>
            </select>
        </label>
        <label class="d-block mb-2">Remarks<input class="form-control" name="remarks" maxlength="500" required></label>
        <button class="btn btn-primary" name="action" value="Update report">Update report</button>
        <button class="btn btn-outline-primary" name="action" value="Assign team">Assign selected team</button>
        </form>
        <?php elseif ($report['status'] === 'Pending'): ?>
        <form method="post" action="<?= h(rtrim($baseUrl, '/')) ?>/incidents/view.php?id=<?= (int) $id ?>" data-ajax-action class="w-100 mb-3 form-panel workflow-form">
            <?= csrfField() ?>
            <p class="small" data-ajax-feedback role="status" aria-live="polite"></p>
            <label class="d-block mb-2">Available team
                <select class="form-select" name="team">
                    <option value="">Choose for dispatch</option>
                    <?php
                    $teams = $pdo->prepare('SELECT id,name FROM response_teams WHERE archived_at IS NULL AND active=1 AND id NOT IN
                        (SELECT team_id FROM incident_assignments WHERE incident_id=?) ORDER BY name');
                    $teams->execute([$id]);

                    foreach ($teams as $team): ?>
                    <option value="<?= (int)$team['id'] ?>"><?= h($team['name']) ?></option>
                <?php endforeach; ?>
                </select>
            </label>
            <label class="d-block mb-2">Action remarks<input class="form-control" name="remarks" maxlength="500" required></label>
            <?php if ($report['status'] === 'Pending'): ?>
            <button class="btn btn-primary" name="action" value="Verify and assign">Verify and assign</button>
            <button class="btn btn-outline-secondary" name="action" value="Verify only">Verify only</button>
            <button class="btn btn-outline-danger" name="action" value="Reject">Reject</button>
            <?php endif; ?>
        </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if ($assignments): ?><h2 class="h4 mt-4">Assigned response teams</h2><?php endif; ?>
<?php foreach ($assignments as $assignment): ?>
    <h3 class="h5"><?= h($assignment['name']) ?> · <?= h($assignment['status']) ?></h3>
    <?php if ($assignment['status'] !== 'Completed'): ?>
        <form method="post" action="<?= h(rtrim($baseUrl, '/')) ?>/incidents/view.php?id=<?= (int) $id ?>" data-ajax-action class="w-100 mb-3 form-panel workflow-form">
            <?= csrfField() ?>
            <p class="small" data-ajax-feedback role="status" aria-live="polite"></p>
            <input type="hidden" name="team" value="<?= (int)$assignment['team_id'] ?>">
            <label class="d-block mb-2">Team update<input class="form-control" name="remarks" maxlength="500" required></label>
            <?php if ($assignment['status'] === 'Cancelled'): ?>
                <p>Resume this assignment when work can continue. Every assignment must complete before resolution.</p>
                <button class="btn btn-outline-primary" name="action" value="Resume">Resume assignment</button>
            <?php else: ?>
                <button class="btn btn-primary" name="action" value="Complete">Complete assignment</button>
                <button class="btn btn-outline-secondary" name="action" value="Record progress">Record progress</button>
                <button class="btn btn-outline-danger" name="action" value="Cancel">Cancel assignment</button>
            <?php endif; ?>
        </form>
    <?php endif; ?>
<?php endforeach; ?>
<h2 class="h4">Response history</h2>
<ul class="response-history">
        <?php
        foreach ($history as $entry): ?>
    <li>
        <strong><?= h($entry['action_taken']) ?></strong>
        <?php if ($entry['name']): ?> · <?= h($entry['name']) ?><?php endif; ?>
        · <span class="status-badge status-<?= strtolower(h($entry['incident_status'])) ?>"><?= h($entry['incident_status']) ?></span>
        <p><span class="log-time"><?= h($entry['recorded_at']) ?></span> · Recorded by <?= h($entry['full_name']) ?></p>
        <p><?= h($entry['remarks']) ?></p>
    </li>
<?php endforeach; ?>
</ul>
    </section>
<?php endif; ?>
<?php if ($report['latitude'] !== null): ?>
<link rel="stylesheet" href="../assets/vendor/leaflet/leaflet.css">
<script src="../assets/vendor/leaflet/leaflet.js"></script>
<script src="../assets/js/map.js?v=9"></script>
<script>
if (window.L) {
    const incident = [<?= (float)$report['latitude'] ?>, <?= (float)$report['longitude'] ?>];
    const map = L.map('incident-map', {scrollWheelZoom: false, maxZoom: 22}).setView(incident, 15);
    const tileKey = <?= json_encode($cartoApiKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    addCartoTiles(map, tileKey, () => {
        document.querySelector('#incident-map-status').textContent = tileKey
            ? 'Some map tiles did not load. Check your connection.'
            : 'Map tiles are not configured. Contact the administrator.';
    });
    L.marker(incident, {
        icon: recordPin('incidents', <?= json_encode($report['incident_type'], JSON_HEX_TAG) ?>, 1)
    }).addTo(map).bindPopup(<?= json_encode($reference . ' · ' . ($report['barangay'] ?? 'Awaiting confirmation'), JSON_HEX_TAG) ?>);
}
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
