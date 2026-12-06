<?php
// Use the household ID to load its members and selected representative.

require __DIR__ . '/household_function.php';

$id = householdId();
$household = findHousehold($id);
$query = $pdo->prepare('SELECT m.id,m.full_name,m.birth_date,m.sex,r.member_id AS representative FROM household_members m
    LEFT JOIN household_representatives r ON r.member_id=m.id
    WHERE m.archived_at IS NULL AND m.household_id=? ORDER BY m.full_name,m.id');
$query->execute([$id]);
$members = $query->fetchAll();
$representative = 'Household head not selected';

foreach ($members as $member) {
    if ($member['representative']) {
        $representative = $member['full_name'];
    }
}

if (isset($_GET['print'])) {
    require_once __DIR__ . '/../includes/report_pdf.php';
    $pdf = startOfficeReport('Household information');
    $pdf->fields(['Household head'=>$representative,'Barangay'=>$household['barangay']]);
    $pdf->lineText('Address / landmark: '.$household['address']);
    $pdf->fields(['Emergency contact'=>$household['emergency_name'],'Phone'=>$household['emergency_phone']]);
    $pdf->fields(['Registry status'=>$household['registry_reason'],'Assistance assessment'=>$household['vulnerability']]);
    $pdf->lineText('Hazard notes: '.($household['hazard_notes'] ?: 'None recorded'));
    $pdf->section('Household members');
    $pdf->lineText(count($members).' current household member'.(count($members) === 1 ? '' : 's'));
    $rows = [];
    foreach ($members as $member) {
        $rows[] = [$member['full_name'], $member['representative'] ? 'Household head' : 'Member'];
    }
    $pdf->table(['Member','Household role'], $rows, [116,60]);
    $pdf->Output('I','household-information.pdf');
    exit;
}

$pageTitle = 'Household details';

require __DIR__ . '/../includes/header.php';
?>
<h1><?= h($representative) ?></h1>
<?php if (isset($_SESSION['notice'])): ?>
    <?php $notice = $_SESSION['notice']; unset($_SESSION['notice']); ?>
    <?php if (is_array($notice) && is_string($notice['temporary_password'] ?? null)): ?>
        <section class="temporary-password-notice" role="status" aria-labelledby="resident-password-heading">
            <h2 class="h5" id="resident-password-heading"><?= !empty($notice['password_reset']) ? 'Resident password reset · shown once' : 'Resident login created · temporary password shown once' ?></h2>
            <p>Login email: <strong><?= h($notice['login_email'] ?? '') ?></strong></p>
            <p class="temporary-password-value"><code><?= h($notice['temporary_password']) ?></code></p>
            <p class="mb-0">Give these details to the resident privately. They must choose a new password after signing in. Do not print or share them in a group message.</p>
        </section>
    <?php elseif (is_string($notice)): ?>
        <p role="status"><?= h($notice) ?></p>
    <?php endif; ?>
<?php endif; ?>
<section class="household-profile" data-live="household-profile" aria-label="Household information">
    <dl class="household-profile-grid">
        <div><dt>Barangay</dt><dd><?= h($household['barangay']) ?></dd></div>
        <div><dt>Address or landmark</dt><dd><?= h($household['address']) ?></dd></div>
        <div><dt>Emergency contact</dt><dd><?= h($household['emergency_name']) ?></dd></div>
        <div><dt>Contact number</dt><dd><?= h($household['emergency_phone']) ?></dd></div>
        <div><dt>Registry status</dt><dd><?= h($household['registry_reason']) ?></dd></div>
        <div><dt>Assistance assessment</dt><dd><?= h($household['vulnerability']) ?></dd></div>
        <?php foreach (['sitio'=>'Sitio / purok', 'construction'=>'House construction', 'livelihood'=>'Primary livelihood', 'assets'=>'Livestock, pets and vehicles'] as $field=>$label): ?>
            <?php if (trim($household[$field] ?? '') !== ''): ?>
                <div class="text-break"><dt><?= h($label) ?></dt><dd><?= h($household[$field]) ?></dd></div>
            <?php endif; ?>
        <?php endforeach; ?>
        <div class="household-profile-wide"><dt>Hazard notes</dt><dd><?= h($household['hazard_notes'] ?: 'None recorded') ?></dd></div>
    </dl>
    <div class="household-profile-actions">
        <a class="btn btn-outline-primary" href="form.php?id=<?= $id ?>">Edit household</a>
        <a class="btn btn-outline-secondary" href="index.php">Return to registry</a>
        <a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="?id=<?= (int)$id ?>&amp;print=1">Print household info</a>
        <?php if (!$members): ?>
            <form method="post" action="../archived.php" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="type" value="households">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button class="btn btn-outline-danger" name="action" value="archive" data-confirm="Archive this household? All current members must be archived first. Historical distributions and stays will be preserved.">Archive household</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<section class="household-location" aria-labelledby="household-map-heading">
    <h2 class="h5" id="household-map-heading">Location on map</h2>
    <?php if ($household['latitude'] === null): ?>
        <p class="mb-0">No map pin was recorded for this household.</p>
    <?php else: ?>
        <div id="household-map" aria-label="Map showing where this household is located"></div>
        <p id="household-map-status" role="status" class="small"></p>
    <?php endif; ?>
</section>
<section class="household-members" data-live="household-members" aria-labelledby="household-members-heading">
    <div class="household-members-heading">
        <div><h2 id="household-members-heading">Household members</h2><p><?= count($members) ?> current member<?= count($members) === 1 ? '' : 's' ?></p></div>
        <a class="btn btn-primary" href="member.php?id=<?= $id ?>">Add member</a>
    </div>
    <?php $archiveType = 'household_members'; require __DIR__ . '/../includes/archive_selection.php'; ?>
<ul class="household-member-list">
        <?php foreach ($members as $member): ?>
            <li><input type="checkbox" form="record-selection" name="ids[]" aria-label="Select record <?= (int)$member['id'] ?>" value="<?= (int)$member['id'] ?>">
                <div class="household-member-info">
                    <strong><?= h($member['full_name']) ?></strong>
                    <?php $age = memberAge($member['birth_date']); ?>
                    <small><?= h(implode(' · ', array_filter([$age, $member['sex']]))) ?></small>
                    <?php if ($member['representative']): ?><span class="household-representative-badge">Household head</span><?php endif; ?>
                </div>
                <div class="household-member-actions">
                    <?php $details = 'member.php?id='.$id.'&member='.(int)$member['id'].'&view=1'; ?>
                    <a class="btn btn-primary btn-sm" href="<?= h($details) ?>"
                       data-record-modal-page data-record-modal-url="<?= h($details) ?>&amp;embed=1"
                       data-record-modal-title="Member details" aria-label="View details for <?= h($member['full_name']) ?>">View details</a>
                    <a class="btn btn-outline-secondary btn-sm" href="member.php?id=<?= $id ?>&amp;member=<?= (int)$member['id'] ?>">Edit member</a>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php if ($household['latitude'] !== null): ?>
<link rel="stylesheet" href="../assets/vendor/leaflet/leaflet.css">
<script src="../assets/vendor/leaflet/leaflet.js"></script>
<script src="../assets/js/map.js?v=10"></script>
<script>
if (window.L) {
    const householdPin = [<?= (float)$household['latitude'] ?>, <?= (float)$household['longitude'] ?>];
    const map = L.map('household-map', {scrollWheelZoom: false, maxZoom: 22}).setView(householdPin, 16);
    const tileKey = <?= json_encode($cartoApiKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    addCartoTiles(map, tileKey, () => {
        document.querySelector('#household-map-status').textContent = tileKey
            ? 'Some map tiles did not load. Check your connection.'
            : 'Map tiles are not configured. Contact the administrator.';
    });
    L.marker(householdPin, {icon: recordPin('households', '', 1)}).addTo(map).bindPopup(
        <?= json_encode('Household · ' . $household['barangay'] . ' · ' . $household['address'], JSON_HEX_TAG) ?>
    );
}
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
