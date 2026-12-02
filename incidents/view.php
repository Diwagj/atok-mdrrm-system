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
    $pdf->fields([
        'Received by office' => $report['received_at'] ?? 'Not recorded',
        'Entered in system' => $report['reported_at']
    ]);
    $pdf->fields(['Occurred (Philippine time)' => $report['occurred_at'] ?? 'Unknown']);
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
        if ($report['confirmed_by']) {
            $pdf->fields(['Containment confirmed by' => $report['confirmed_by']]);
            $pdf->fields([
                'Hazard contained' => $report['hazard_contained'] ? 'Yes' : 'Not recorded',
                'People assisted / transported' => $report['victims_assisted'] ? 'Yes' : 'Not recorded',
                'Area confirmed safe' => $report['area_confirmed_safe'] ? 'Yes' : 'Not recorded'
            ]);
            $pdf->lineText('Post-incident report: ' . ($report['post_incident_report_ref'] ?? 'Not recorded'));
        }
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
        if ($action === 'Update assessment') {
            $query = $pdo->prepare('SELECT severity,affected_count,injured_count FROM incidents WHERE id=? AND archived_at IS NULL');
            $query->execute([$id]);
            $before = $query->fetch(PDO::FETCH_NUM);
            if (!$before) {
                throw new DomainException('Choose an active report.');
            }
            $severity = trim(posted('severity'));
            if (mb_strlen($severity) > 80) {
                throw new DomainException('Limit severity to 80 characters.');
            }
            $after = [$severity === '' ? null : $severity];
            foreach (['affected_count','injured_count'] as $field) {
                $input = posted($field);
                $count = $input === '' ? null : filter_var($input, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>2147483647]]);
                if ($count === false) {
                    throw new DomainException('Use whole nonnegative counts or leave unknown counts blank.');
                }
                $after[] = $count;
            }
            $snapshots = [];
            foreach ([$before, $after] as $values) {
                $snapshots[] = 'Severity: ' . ($values[0] ?? 'Unknown') . ' · Affected: ' . ($values[1] ?? 'Unknown') . ' · Injured: ' . ($values[2] ?? 'Unknown');
            }
            if ($snapshots[0] === $snapshots[1]) {
                throw new DomainException('Change an assessment value before saving.');
            }
            $query = $pdo->prepare('UPDATE incidents SET severity=?,affected_count=?,injured_count=? WHERE id=?');
            $query->execute([$after[0], $after[1], $after[2], $id]);
            $query = $pdo->prepare('INSERT INTO incident_assessment_updates(incident_id,staff_id,previous_values,updated_values,source_reason) VALUES(?,?,?,?,?)');
            $query->execute([$id,$user['id'],$snapshots[0],$snapshots[1],$remarks]);
            $pdo->commit();
            go('incidents/view.php?id=' . $id);
        }
        if (in_array($action, ['Verify only', 'Reject'], true) && $status === 'Pending') {
            $status = $action === 'Reject' ? 'Rejected' : 'Verified';
        } elseif (
            ($action === 'Verify and assign' && $status === 'Pending') ||
            ($action === 'Assign team' && in_array($status, ['Verified', 'Responding'], true))
        ) {
            $teamId = filter_var(posted('team'), FILTER_VALIDATE_INT);
            $query = $pdo->prepare('SELECT active FROM response_teams WHERE archived_at IS NULL AND id=? FOR UPDATE');
            $query->execute([$teamId]);

            if (!$query->fetchColumn()) {
                throw new DomainException('Select an active team.');
            }
            $query = $pdo->prepare('INSERT INTO incident_assignments(incident_id,team_id) VALUES(?,?)');
            $query->execute([$id, $teamId]);
            $status = 'Responding';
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
                $leader = trim(posted('confirmed_by'));
                if ($leader === '' || mb_strlen($leader) > 100) {
                    throw new DomainException('Name the team leader who confirmed containment before final completion.');
                }
                $reportReference = trim(posted('post_incident_report_ref'));
                if (
                    posted('hazard_contained') !== 'yes' ||
                    posted('victims_assisted') !== 'yes' ||
                    posted('area_confirmed_safe') !== 'yes'
                ) {
                    throw new DomainException('Confirm that the hazard is contained, affected people are assisted or transported, and the area is safe before resolving.');
                }
                if ($reportReference === '' || mb_strlen($reportReference) > 255) {
                    throw new DomainException('Enter the submitted post-incident report reference or title.');
                }
                $pdo->prepare('UPDATE incidents SET confirmed_by=?,hazard_contained=1,victims_assisted=1,area_confirmed_safe=1,post_incident_report_ref=? WHERE id=?')
                    ->execute([$leader, $reportReference, $id]);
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
}

if ($user['role'] === 'staff') {
    $assessmentHistory = $pdo->prepare('SELECT u.*,s.full_name FROM incident_assessment_updates u JOIN accounts_history_labels s ON s.id=u.staff_id WHERE u.incident_id=? ORDER BY u.id DESC');
    $assessmentHistory->execute([$id]);
    $history = $pdo->prepare('SELECT a.*,t.name,s.full_name FROM response_actions a LEFT JOIN response_teams_history_labels t ON t.id=a.team_id JOIN accounts_history_labels s ON s.id=a.staff_id WHERE incident_id=? AND a.history_archived_at IS NULL ORDER BY a.id DESC');
    $history->execute([$id]);
}
$pageTitle = $reference;

require __DIR__ . '/../includes/header.php';
?>
<h1><?= $reference ?></h1>
<div class="record-summary">
    <div><span class="metric-label">Type</span><br><strong><?= h($report['incident_type']) ?></strong></div>
    <div><span class="metric-label">Status</span><br><span class="status-badge status-<?= strtolower(h($report['status'])) ?>"><?= h($report['status']) ?></span></div>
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
            <?php endif; ?>
        </div>
    </div>
</section>
<?php if ($report['has_image']): ?><p><a class="btn btn-outline-secondary" href="image.php?id=<?= $id ?>">View attached image</a></p><?php endif; ?>
<a class="btn btn-outline-secondary" href="index.php">Return to reports</a>
<p>Occurred (Philippine time): <?= h($report['occurred_at'] ?? 'Unknown') ?></p>
<?php if ($staff): ?>
    <p>Received by office: <?= h($report['received_at'] ?? 'Not recorded') ?> · Entered in system: <?= h($report['reported_at']) ?></p>
    <p>Reported severity: <?= h($report['severity'] ?? 'Unknown') ?> · Affected: <?= h($report['affected_count'] ?? 'Unknown') ?> · Injured: <?= h($report['injured_count'] ?? 'Unknown') ?></p>
    <details><summary>Update assessment and view changes</summary>
        <form method="post" class="form-panel">
            <?= csrfField() ?>
            <label>Reported severity<input class="form-control" name="severity" maxlength="80" value="<?= h($report['severity']) ?>"></label>
            <?php foreach (['affected_count'=>'Affected people','injured_count'=>'Injured people'] as $field=>$label): ?>
                <label><?= h($label) ?><input class="form-control" type="number" min="0" max="2147483647" name="<?= $field ?>" value="<?= h($report[$field]) ?>"></label>
            <?php endforeach; ?>
            <label>Source and reason for change<input class="form-control" name="remarks" maxlength="500" required></label>
            <button class="btn btn-primary" name="action" value="Update assessment">Save assessment</button>
        </form>
        <?php foreach ($assessmentHistory as $entry): ?>
            <p><?= h($entry['recorded_at']) ?> · <?= h($entry['full_name']) ?><br>
                Before: <?= h($entry['previous_values']) ?><br>After: <?= h($entry['updated_values']) ?><br>
                <?= h($entry['source_reason']) ?></p>
        <?php endforeach; ?>
    </details>
    <?php if ($report['confirmed_by']): ?>
        <p>Final confirmation by <?= h($report['confirmed_by']) ?> · Hazard contained: Yes · People assisted/transported: Yes · Area confirmed safe: Yes</p>
        <p>Post-incident report: <?= h($report['post_incident_report_ref'] ?? 'Not recorded') ?></p>
    <?php endif; ?>
<?php endif; ?>
<?php if ($staff): ?>
    <?php
    $query = $pdo->prepare('SELECT a.team_id,a.status,t.name FROM incident_assignments a JOIN response_teams_history_labels t ON t.id=a.team_id WHERE incident_id=? ORDER BY t.name');
    $query->execute([$id]);
    $assignments = $query->fetchAll();
    ?>
    <?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
    <?php if (in_array($report['status'], ['Pending','Verified','Responding'], true)): ?>
        <section aria-labelledby="incident-response">
            <h2 class="h4 mt-4" id="incident-response">Incident response</h2>
            <form method="post" class="w-100 mb-3 form-panel workflow-form">
                <?= csrfField() ?>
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
            <?php else: ?>
                <button class="btn btn-primary" name="action" value="Assign team">Assign team</button>
            <?php endif; ?>
        </form>
    </section>
<?php endif; ?>
<?php if ($assignments): ?><h2 class="h4 mt-4">Assigned response teams</h2><?php endif; ?>
<?php foreach ($assignments as $assignment): ?>
    <h3 class="h5"><?= h($assignment['name']) ?> · <?= h($assignment['status']) ?></h3>
    <?php if ($assignment['status'] !== 'Completed'): ?>
        <form method="post" class="w-100 mb-3 form-panel workflow-form">
            <?= csrfField() ?>
            <input type="hidden" name="team" value="<?= (int)$assignment['team_id'] ?>">
            <label class="d-block mb-2">Team update<input class="form-control" name="remarks" maxlength="500" required></label>
            <?php if ($assignment['status'] === 'Cancelled'): ?>
                <p>Resume this assignment when work can continue. Every assignment must complete before resolution.</p>
                <button class="btn btn-outline-primary" name="action" value="Resume">Resume assignment</button>
            <?php else: ?>
                <label>Team leader confirming final closure<input class="form-control" name="confirmed_by" maxlength="100"></label>
                <fieldset class="border rounded p-3 my-2">
                    <legend class="float-none w-auto px-1 fs-6">Final closure confirmations</legend>
                    <p class="form-text">Required only when this completion closes the last active team assignment.</p>
                    <label class="d-block"><input type="checkbox" name="hazard_contained" value="yes"> Hazard is contained</label>
                    <label class="d-block"><input type="checkbox" name="victims_assisted" value="yes"> Affected people have been assisted or transported</label>
                    <label class="d-block"><input type="checkbox" name="area_confirmed_safe" value="yes"> Area has been confirmed safe</label>
                    <label class="d-block mt-2">Submitted post-incident report reference or title
                        <input class="form-control" name="post_incident_report_ref" maxlength="255">
                    </label>
                </fieldset>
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
<?php endif; ?>
<?php if ($report['latitude'] !== null): ?>
<link rel="stylesheet" href="../assets/vendor/leaflet/leaflet.css">
<script src="../assets/vendor/leaflet/leaflet.js"></script>
<script src="../assets/js/map.js?v=4"></script>
<script>
if (window.L) {
    const incident = [<?= (float)$report['latitude'] ?>, <?= (float)$report['longitude'] ?>];
    const map = L.map('incident-map', {scrollWheelZoom: false}).setView(incident, 15);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>'
    }).addTo(map);
    L.marker(incident, {
        icon: recordPin('incidents', <?= json_encode($report['incident_type'], JSON_HEX_TAG) ?>, 1)
    }).addTo(map).bindPopup(<?= json_encode($reference . ' · ' . ($report['barangay'] ?? 'Awaiting confirmation'), JSON_HEX_TAG) ?>);
}
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
