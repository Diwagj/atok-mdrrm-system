<?php
require __DIR__.'/../includes/session.php';
$user = requireRole('staff');
date_default_timezone_set('Asia/Manila');
$pdo->exec("SET time_zone = '+08:00'");
$_SESSION['sitrep_key'] ??= bin2hex(random_bytes(32));
$options = [
    'Roadlines'=>['Passable','Passable with caution','Partially blocked','Impassable'],
    'ComNet'=>['Operational','Intermittent','Unavailable'],
    'Kuryente'=>['Normal','Partial interruption','Power outage','Restored']
];
$headers = ['Incident','Reported','Pending','Responding','Resolved','Verified'];
$report = null;
function invalidReport($message)
{
    http_response_code(400);
    exit(h($message));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payload = posted('payload');
    if (!hash_equals(hash_hmac('sha256',$payload,$_SESSION['sitrep_key']), posted('signature'))) {
        invalidReport('Generate the report again before continuing.');
    }
    $report = json_decode($payload,true);
    foreach ($options as $name=>$choices) {
        $value = posted($name);
        if ($value !== 'Awaiting confirmation' && !in_array($value,$choices,true)) invalidReport('Invalid condition.');
        $report['conditions'][$name] = $value;
        $note = trim(posted($name . '_note'));
        if (mb_strlen($note) > 300) invalidReport('Keep each local note within 300 characters.');
        $report['notes'][$name] = $note;
    }
    $report['remarks'] = trim(posted('remarks'));
    if (mb_strlen($report['remarks']) > 1500) invalidReport('Keep remarks within 1,500 characters.');
    $report['staff'] = $user['full_name'];
    if (posted('action') === 'save') {
        $query = $pdo->prepare('INSERT INTO situational_reports(barangay,report_datetime,snapshot,prepared_by,request_key)
            VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $query->execute([$report['area'],$report['cutoff'].':00',json_encode($report,JSON_THROW_ON_ERROR),$user['id'],$report['key']]);
        go('dashboard/sitrep.php?id='.$pdo->lastInsertId());
    }
    if (posted('action') !== 'print') invalidReport('Choose Save or Print.');
} elseif (isset($_GET['id'])) {
    $query = $pdo->prepare('SELECT snapshot FROM situational_reports WHERE id=?');
    $query->execute([filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT)]);
    $saved = $query->fetchColumn();
    if (!$saved) invalidReport('Saved report unavailable.');
    $report = json_decode($saved,true);
}
$weatherLabels = ['Estimate time','Conditions','Temperature','Precipitation (past hour)','Humidity','Wind speed','Wind direction'];
// Earlier reports stored the weather as a single line.
if ($report && is_string($report['weather'])) {
    $parts = explode(' · ', $report['weather']);
    $report['weather'] = [];
    if (count($parts) === 9) {
        foreach (array_slice($parts, 2) as $part) {
            $report['weather'][] = str_contains($part, 'unavailable') ? 'Unavailable' :
                str_replace([' precipitation in preceding hour',' humidity',' wind direction',' wind'], '', $part);
        }
    }
}
if ($report && (isset($_GET['pdf']) || posted('action') === 'print')) {
    require __DIR__.'/../includes/report_pdf.php';
    $pdf = startOfficeReport('Barangay Situational Report');
    $pdf->fields(['Barangay'=>$report['area'],'As of (PHT)'=>$report['cutoff'],'Prepared by'=>$report['staff']]);
    $pdf->section('Weather estimate');
    if ($report['weather']) {
        $pdf->table(['Measure','Estimate'], array_map(null, $weatherLabels, $report['weather']), [75,101]);
    } else {
        $pdf->lineText('Weather estimate unavailable.');
    }
    $pdf->section('Local conditions');
    foreach (array_keys($options) as $name) {
        $pdf->fields([$name => $report['conditions'][$name], 'Location or notes' => $report['notes'][$name] ?? '']);
    }
    $pdf->section('Incidents');
    $pdf->table($headers,$report['rows'],[40,27,24,32,28,25]);
    if ($report['activity']) {
        $pdf->section('Preparedness activities and response');
        foreach ($report['activity'] as $line) $pdf->lineText($line);
    }
    $pdf->section('Field observations and remarks');
    $pdf->lineText($report['remarks'] ?: 'None supplied.');
    if ($report['weather']) {
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->Cell(0, 6, 'Open-Meteo (CC BY 4.0) | open-meteo.com', 0, 1, 'L', false, 'https://open-meteo.com/');
    }
    $pdf->Output('I','Atok-SitRep.pdf');
    exit;
}
$area = $report['area'] ?? (in_array($_GET['barangay'] ?? '',BARANGAYS,true) ? $_GET['barangay'] : '');
$date = $_GET['date'] ?? '';
if (!is_string($date) || !validDate($date)) $date = '';
$pageTitle = 'Barangay Situational Reports';
require __DIR__.'/../includes/header.php';
require __DIR__.'/tabs.php';
?>
<h2>Barangay Situational Report</h2>
<?php if ($report): ?>
    <p>Saved by <?= h($report['staff']) ?></p>
    <a class="btn btn-primary" target="_blank" href="?id=<?= (int)$_GET['id'] ?>&amp;pdf=1">Print saved PDF</a>
    <a class="btn btn-outline-secondary" href="sitrep.php?barangay=<?= h($area) ?>">Return to reports</a>
    <script id="stored" type="application/json"><?= json_encode($report,JSON_HEX_TAG) ?></script>
<?php else: ?>
    <form id="period" class="row g-2 align-items-end" method="get">
        <label class="col-md-4">Barangay<select class="form-select" name="barangay" required>
            <option value="">Choose barangay</option>
            <?php foreach (BARANGAYS as $place): ?>
                <option <?= $area === $place ? 'selected' : '' ?>><?= h($place) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label class="col-md-4">Report date<input class="form-control" type="date" name="date" required max="<?= date('Y-m-d') ?>" value="<?= $date ?: date('Y-m-d') ?>"></label>
        <label class="col-md-4">As of (PHT)<input class="form-control" type="time" name="time" required value="<?= date('H:i') ?>"></label>
        <label class="col-md-7"><input type="checkbox" name="current" value="yes" checked> Use the current time for today’s updates</label>
        <div class="col-md-5 d-flex gap-2 flex-wrap">
            <button class="btn btn-primary">Generate report</button>
            <button class="btn btn-outline-secondary" type="button" id="update" disabled>Refresh data</button>
        </div>
    </form>
<?php endif; ?>
<p id="message" role="status" class="mt-2"></p>
<section id="preview" hidden class="bg-white p-3 border my-3">
    <h3 id="scope"></h3>
    <h4 class="h5 mt-4">Weather estimate <small id="weather-source" class="fs-6 fw-normal"><a href="https://open-meteo.com/">Open-Meteo</a> <a href="https://creativecommons.org/licenses/by/4.0/">(CC BY 4.0)</a></small></h4>
    <table class="table table-striped table-bordered align-middle" id="estimate">
        <tbody>
            <?php foreach ($weatherLabels as $label): ?>
                <tr><th scope="row"><?= h($label) ?></th><td></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p id="missing-weather" hidden>Weather estimate unavailable. Add field observations in remarks.</p>
    <h4 class="h5 mt-4">Local conditions</h4>
    <form method="post" id="conditions">
        <?= csrfField() ?>
        <input type="hidden" name="payload"><input type="hidden" name="signature">
        <div class="row g-2">
            <?php foreach ($options as $name=>$choices): ?>
                <div class="col-md-4">
                    <label class="d-block"><strong><?= h($name) ?></strong>
                    <select class="form-select" name="<?= h($name) ?>" <?= $report ? 'disabled' : '' ?>>
                        <option>Awaiting confirmation</option>
                        <?php foreach ($choices as $choice): ?><option><?= h($choice) ?></option><?php endforeach; ?>
                    </select>
                    </label>
                    <?php if ($report): ?>
                        <p class="mt-2 text-break"><?= nl2br(h($report['notes'][$name] ?? '')) ?></p>
                    <?php else: ?>
                        <label class="d-block mt-2">Location or notes (optional)
                            <textarea class="form-control" name="<?= h($name) ?>_note" rows="2" maxlength="300"
                                aria-label="<?= h($name) ?> location or notes"
                                placeholder="<?= h(['Roadlines'=>'Road, sitio or landmark','ComNet'=>'Network and affected area','Kuryente'=>'Area or time of outage'][$name]) ?>"></textarea>
                        </label>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div id="previous" hidden class="my-2">
            <p></p>
            <button type="button" class="btn btn-outline-secondary">Confirm unchanged conditions</button>
        </div>
        <h4 class="mt-3">Incidents</h4>
        <div style="overflow-x:auto"><table class="table table-bordered table-striped text-center">
            <thead><tr><?php foreach ($headers as $label): ?><th><?= h($label) ?></th><?php endforeach; ?></tr></thead>
            <tbody id="cases"></tbody>
        </table></div>
        <div id="activity-section" hidden>
            <h4 class="h5 mt-4">Preparedness activities and response</h4>
            <ul id="activity"></ul>
        </div>
        <?php if ($report): ?>
            <h4 class="h5 mt-4">Field observations and remarks</h4>
            <p><?= nl2br(h($report['remarks'] ?: 'None supplied.')) ?></p>
        <?php else: ?>
            <label class="d-block">Field observations and remarks (optional)
                <textarea class="form-control mb-3" rows="3" name="remarks" maxlength="1500"></textarea>
            </label>
            <button class="btn btn-primary" name="action" value="save">Save SitRep</button>
            <button class="btn btn-outline-secondary" name="action" value="print" formtarget="_blank">Print PDF</button>
        <?php endif; ?>
    </form>
</section>
<?php if (!$report):
    $page = max(1, (int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT));
    $offset = min($page-1, 1000000)*10;
    $query = $pdo->prepare("SELECT id,barangay,report_datetime FROM situational_reports
        WHERE (?='' OR barangay=?) AND (?='' OR DATE(report_datetime)=?) ORDER BY report_datetime DESC,id DESC LIMIT 11 OFFSET $offset");
    $query->execute([$area,$area,$date,$date]);
?>
<details class="mt-4" <?= isset($_GET['date']) || isset($_GET['page']) ? 'open' : '' ?>>
<summary class="mb-2">Find past SitReps</summary>
<form class="d-flex gap-2 flex-wrap align-items-end mb-2">
    <label>Barangay<select name="barangay" class="form-select"><option value="">All barangays</option>
        <?php foreach (BARANGAYS as $place): ?><option <?= $area === $place ? 'selected' : '' ?>><?= h($place) ?></option><?php endforeach; ?>
    </select></label>
    <label>Date<input type="date" name="date" class="form-control" value="<?= h($date) ?>"></label>
    <button class="btn btn-outline-secondary">Find saved reports</button>
</form>
<?php $items = $query->fetchAll(); foreach (array_slice($items,0,10) as $item): ?>
    <a class="btn btn-outline-primary mb-2" href="?id=<?= (int)$item['id'] ?>"><?= h($item['barangay'].' · '.$item['report_datetime']) ?></a>
<?php endforeach; ?>
<?php if (!$items): ?><p>No matching reports.</p><?php endif; ?>
<div>
    <?php foreach (['Previous'=>$page-1,'Next'=>$page+1] as $label=>$number): ?>
        <?php if ($number > 0 && ($number < $page || count($items)>10)): ?>
            <a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['barangay'=>$area,'date'=>$date,'page'=>$number])) ?>"><?= $label ?></a>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
</details>
<?php endif; ?>
<script src="../assets/js/sitrep.js?v=4" defer></script>
<?php require __DIR__.'/../includes/footer.php'; ?>
