<?php
require __DIR__ . '/../includes/session.php';
$user = requireRole('staff');
$fields = ['weather'=>'Weather', 'roadlines'=>'Roadlines', 'comnet'=>'ComNet', 'kuryente'=>'Kuryente',
    'incidents'=>'Incidents', 'preparedness'=>'Preparedness activities/response'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $area = posted('barangay');
    $time = posted('observed_at');
    $observed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $time, new DateTimeZone('Asia/Manila'));
    if (!in_array($area, BARANGAYS, true) || !$observed || $observed->format('Y-m-d\TH:i') !== $time || $observed->getTimestamp() > time()) {
        $error = 'Choose an Atok barangay and a valid observation time in the past.';
    }
    $values = [];
    foreach ($fields as $key=>$label) {
        $value = trim(posted($key));
        if ($value === '' || mb_strlen($value) > 1500) $error = 'Complete each observation in 1–1500 characters. Use Unknown when appropriate.';
        $values[] = $value;
    }
    if ($error === '') {
        $query = $pdo->prepare('INSERT INTO barangay_sitreps (barangay,observed_at,weather,roadlines,comnet,kuryente,incidents,preparedness,recorded_by) VALUES(?,?,?,?,?,?,?,?,?)');
        $query->execute([$area,$observed->format('Y-m-d H:i:s'),...$values,$user['id']]);
        go('dashboard/sitrep.php?id='.$pdo->lastInsertId());
    }
}
$record = null;
if (isset($_GET['id'])) {
    $query = $pdo->prepare('SELECT * FROM barangay_sitreps WHERE id=?');
    $query->execute([filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT)]);
    $record = $query->fetch();
    if (!$record) { http_response_code(404); exit('SitRep not found.'); }
    if (isset($_GET['pdf'])) {
        require_once __DIR__.'/../includes/report_pdf.php';
        $pdf = startOfficeReport('Barangay Situational Report');
        $pdf->fields(['Barangay'=>$record['barangay'],'Date & Time (Philippine time)'=>$record['observed_at']]);
        foreach ($fields as $key=>$label) {
            $pdf->section($label);
            $pdf->lineText($record[$key]);
        }
        $pdf->Output('I','atok-sitrep-'.$record['id'].'.pdf');
        exit;
    }
}
$area = in_array($_GET['barangay'] ?? '', BARANGAYS, true) ? $_GET['barangay'] : '';
$date = is_string($_GET['date'] ?? '') ? ($_GET['date'] ?? '') : '';
$where = " FROM barangay_sitreps WHERE (?='' OR barangay=?) AND (?='' OR DATE(observed_at)=?)";
$args = [$area,$area,$date,$date];
$query = $pdo->prepare('SELECT COUNT(*)'.$where);
$query->execute($args);
[$page,$offset,$pages] = pageWindow((int)$query->fetchColumn(),(int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT));
$list = $pdo->prepare('SELECT id,barangay,observed_at'.$where." ORDER BY observed_at DESC,id DESC LIMIT 10 OFFSET $offset");
$list->execute($args);
$pageTitle = 'Barangay situational reports';
require __DIR__.'/../includes/header.php';
require __DIR__.'/tabs.php';
?>
<h2>Barangay situational reports</h2>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if ($record): ?>
<h3><?= h($record['barangay'].' · '.$record['observed_at']) ?> (Philippine time)</h3>
<?php foreach ($fields as $key=>$label): ?><p><strong><?= h($label) ?></strong><br><?= nl2br(h($record[$key])) ?></p><?php endforeach; ?>
<a class="btn btn-primary" target="_blank" rel="noopener" href="?id=<?= (int)$record['id'] ?>&amp;pdf=1">Print SitRep PDF</a>
<?php elseif (isset($_GET['add'])): ?>
<form method="post" class="form-panel">
<?= csrfField() ?>
<label>Barangay<select class="form-select" name="barangay" required><option value="">Choose barangay</option><?php foreach (BARANGAYS as $b): ?><option <?= posted('barangay') === $b ? 'selected' : '' ?>><?= h($b) ?></option><?php endforeach; ?></select></label>
<label>Date &amp; Time (Philippine time)<input class="form-control" name="observed_at" type="datetime-local" value="<?= h(posted('observed_at')) ?>" required></label>
<?php foreach ($fields as $key=>$label): ?><label class="d-block"><?= h($label) ?><textarea class="form-control" name="<?= $key ?>" maxlength="1500" required><?= h(posted($key)) ?></textarea></label><?php endforeach; ?>
<button class="btn btn-primary">Save observations</button>
</form>
<?php else: ?>
<a class="btn btn-primary" href="?add=1">Add SitRep</a>
<form class="filter-panel" method="get"><label>Barangay<select class="form-select" name="barangay"><option value="">All barangays</option><?php foreach (BARANGAYS as $b): ?><option <?= $area === $b ? 'selected' : '' ?>><?= h($b) ?></option><?php endforeach; ?></select></label>
<label>Observation date<input class="form-control" type="date" name="date" value="<?= h($date) ?>"></label><button class="btn btn-outline-secondary">Filter</button></form>
<?php if (!$pages || !$list->rowCount()): ?><p>No matching updates.</p><?php endif; ?>
<?php foreach ($list as $row): ?><p><a href="?id=<?= (int)$row['id'] ?>"><?= h($row['barangay'].' · '.$row['observed_at']) ?></a></p><?php endforeach; ?>
<?php foreach ([$page-1=>'Previous',$page+1=>'Next'] as $n=>$label): if ($n>=1 && $n<=$pages): ?><a class="btn btn-outline-secondary" href="?<?= h(http_build_query(['barangay'=>$area,'date'=>$date,'page'=>$n])) ?>"><?= $label ?></a><?php endif; endforeach; ?>
<?php endif; ?>
<?php if ($record || isset($_GET['add'])): ?><a class="btn btn-outline-secondary" href="sitrep.php">Return to SitReps</a><?php endif; ?>
<?php require __DIR__.'/../includes/footer.php'; ?>
