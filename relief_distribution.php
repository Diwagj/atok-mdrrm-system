<?php
// Save the receipt, its items, and the stock deductions together.

require __DIR__ . '/includes/session.php';
require_once __DIR__ . '/map/boundary.php';

$user = requireRole('staff');
$error = '';
$household = posted('household');
$pointId = posted('point');
$receiver = trim(posted('receiver'));
$quantities = $_POST['quantities'] ?? [];
$editPoint = filter_input(INPUT_GET, 'edit_point', FILTER_VALIDATE_INT);
$addingPoint = in_array($_GET['action'] ?? '', ['point','new_point'], true) || isset($_GET['edit_point']);
$distributing = ($_GET['action'] ?? '') === 'distribute';
$pointForm = ['name' => '', 'address' => '', 'barangay' => '', 'active' => 1];

if (isset($_GET['edit_point'])) {
    $query = $pdo->prepare('SELECT * FROM relief_points WHERE archived_at IS NULL AND id=?');
    $query->execute([$editPoint]);
    $pointForm = $query->fetch();

    if (!$pointForm) {
        http_response_code(404);
        exit('Relief point not found.');
    }
}
$key = bin2hex(random_bytes(16));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (posted('action') === 'add_point') {
            $name = trim(posted('name'));
            $address = trim(posted('address'));
            $area = posted('barangay');
            $active = posted('inactive') === 'yes' ? 0 : 1;
            $pointForm = [
                'name' => $name,
                'address' => $address,
                'barangay' => $area,
                'active' => $active,
                'latitude' => posted('latitude'),
                'longitude' => posted('longitude')
            ];

            if (
                $name === '' ||
                mb_strlen($name) > 100 ||
                $address === '' ||
                mb_strlen($address) > 255 ||
                !in_array($area, BARANGAYS, true)
            ) {
                throw new DomainException('Enter a point name, barangay and written address.');
            }
            $lat = trim(posted('latitude'));
            $lng = trim(posted('longitude'));
            $problems = locationErrors($address, $lat, $lng);

            if ($problems) {
                throw new DomainException($problems[0]);
            }
            $lat = $lat === '' ? null : $lat;
            $lng = $lng === '' ? null : $lng;
            $values = [$name, $area, $address, $lat, $lng, $active];

            if ($editPoint) {
                $query = $pdo->prepare(
                    'UPDATE relief_points SET name=?,barangay=?,address=?,latitude=?,longitude=?,active=? WHERE archived_at IS NULL AND id=?'
                );
                $values[] = $editPoint;
            } else {
                $query = $pdo->prepare(
                    'INSERT INTO relief_points(name,barangay,address,latitude,longitude,active) VALUES(?,?,?,?,?,?)'
                );
            }
            $query->execute($values);
            go('relief_distribution.php');
        }
        if (
            posted('action') !== 'distribute' ||
            !ctype_xdigit(posted('submission_key')) ||
            strlen(posted('submission_key')) !== 32
        ) {
            throw new DomainException('Reopen the distribution form and try again.');
        }
        $key = posted('submission_key');

        if (
            !ctype_digit($household) ||
            ($pointId !== '' && !ctype_digit($pointId)) ||
            $receiver === '' ||
            mb_strlen($receiver) > 100
        ) {
            throw new DomainException('Choose a household and enter the actual receiver.');
        }
        $lines = [];

        if (is_array($quantities)) {
            foreach ($quantities as $good => $input) {
                if ($input === '' || $input === '0') {
                    continue;
                }
                $quantity = filter_var($input, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1, 'max_range' => 1000000000]
                ]);

                if (!is_int($good) || $good < 1 || !$quantity) {
                    throw new DomainException('Use positive whole quantities for the goods being issued.');
                }
                $lines[$good] = $quantity;
            }
        }
        if (!$lines) {
            throw new DomainException('Enter a quantity for at least one good.');
        }
        ksort($lines, SORT_NUMERIC);
        $pdo->beginTransaction();
        $query = $pdo->prepare('SELECT registry_reason,barangay FROM households WHERE id=? FOR UPDATE');
        $query->execute([$household]);
        $recipient = $query->fetch();

        if (
            !$recipient ||
            !in_array($recipient['registry_reason'], ['Affected', 'Monitored and affected'], true)
        ) {
            throw new DomainException('Select a registered affected household.');
        }
        if ($pointId !== '') {
            $query = $pdo->prepare('SELECT id FROM relief_points WHERE archived_at IS NULL AND id=? AND active=1 FOR UPDATE');
            $query->execute([$pointId]);
            if (!$query->fetchColumn()) {
                throw new DomainException('Choose an active distribution point.');
            }
        }
        $query = $pdo->prepare(
            'INSERT INTO relief_distributions(household_id,point_id,receiver,staff_id,submission_key,barangay_at_issue) VALUES(?,?,?,?,?,?)'
        );
        $query->execute([$household, $pointId === '' ? null : $pointId, $receiver, $user['id'], $key, $recipient['barangay']]);
        $distribution = $pdo->lastInsertId();
        $stock = $pdo->prepare('SELECT name,balance FROM relief_goods WHERE archived_at IS NULL AND id=? FOR UPDATE');
        $deduct = $pdo->prepare('UPDATE relief_goods SET balance=balance-? WHERE id=?');
        $movement = $pdo->prepare(
            "INSERT INTO stock_movements(good_id,direction,quantity,movement_date,reason,recorded_by) VALUES(?,'Stock-out',?,CURRENT_DATE,'Household relief distribution',?)"
        );
        $item = $pdo->prepare(
            'INSERT INTO distribution_items(distribution_id,good_id,quantity,movement_id) VALUES(?,?,?,?)'
        );

        foreach ($lines as $good => $quantity) {
            $stock->execute([$good]);
            $row = $stock->fetch();

            if (!$row || $row['balance'] < $quantity) {
                throw new DomainException(
                    'Insufficient or unavailable stock: ' .
                        ($row['name'] ?? 'unknown good') .
                        '. No goods issued.'
                );
            }
            $deduct->execute([$quantity, $good]);
            $movement->execute([$good, $quantity, $user['id']]);
            $item->execute([$distribution, $good, $quantity, $pdo->lastInsertId()]);
        }
        $pdo->commit();
        go('relief_distribution.php?receipt=' . $distribution);
    } catch (DomainException | PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error =
            $exception instanceof DomainException
                ? $exception->getMessage()
                : 'Could not save. Check the selected records and history for a duplicate.';
    }
}
$historySql = 'SELECT d.id,d.distributed_at,d.receiver,d.barangay_at_issue,h.barangay,h.address,m.full_name AS representative,p.name AS point_name,a.full_name AS encoder
    FROM relief_distributions d JOIN households h ON h.id=d.household_id
    LEFT JOIN household_representatives r ON r.household_id=h.id LEFT JOIN household_members m ON m.id=r.member_id
    LEFT JOIN relief_points p ON p.id=d.point_id JOIN accounts a ON a.id=d.staff_id';
$receipt = null;

if (isset($_GET['receipt'])) {
    $query = $pdo->prepare($historySql . ' WHERE d.id=?');
    $query->execute([filter_input(INPUT_GET, 'receipt', FILTER_VALIDATE_INT)]);
    $receipt = $query->fetch();

    if (!$receipt) {
        http_response_code(404);
        exit('Distribution not found.');
    }
    $query = $pdo->prepare('SELECT g.name,g.unit,i.quantity FROM distribution_items i JOIN relief_goods g ON g.id=i.good_id WHERE i.distribution_id=? ORDER BY g.name,g.unit');
    $query->execute([$receipt['id']]);
    $items = $query->fetchAll();
    if (isset($_GET['pdf'])) {
        require_once __DIR__ . '/includes/report_pdf.php';
        $pdf = startOfficeReport('Relief distribution receipt');
        $pdf->fields(['Receipt'=>'ATOK-RD-' . $receipt['id'], 'Issued'=>$receipt['distributed_at'],
            'Barangay at issue'=>$receipt['barangay_at_issue'] ?? 'Unconfirmed',
            'Received by'=>$receipt['receiver'], 'Distribution point'=>$receipt['point_name'] ?? 'No point recorded',
            'Recorded by'=>$receipt['encoder']]);
        $rows = [];
        foreach ($items as $item) {
            $rows[] = [$item['name'], $item['quantity'], $item['unit']];
        }
        $pdf->table(['Relief good','Quantity','Unit'], $rows, [96,35,45]);
        $pdf->Output('I','relief-receipt-' . (int)$receipt['id'] . '.pdf');
        exit;
    }
}

$pageTitle = 'Relief distribution';

require __DIR__ . '/includes/header.php';
?>
<h1>Relief distribution</h1>
<?php if ($receipt): ?>
    <section class="content-card p-3 mb-3"><h2 class="h4">Distribution receipt</h2>
    <p>Barangay at issue: <?= h($receipt['barangay_at_issue'] ?? 'Unconfirmed (older record)') ?></p>
    <p>Current household: <?= h(($receipt['representative'] ?? 'Representative not selected').' · '.$receipt['barangay'].' · '.$receipt['address']) ?></p>
    <p>Received by <?= h($receipt['receiver']) ?> at <?= h($receipt['point_name'] ?? 'No point recorded') ?>.</p>
    <p>Recorded <?= h($receipt['distributed_at'].' · '.$receipt['encoder']) ?></p>
    <table class="table"><thead><tr><th>Relief good</th><th>Quantity issued</th></tr></thead><tbody>
        <?php foreach ($items as $line): ?>
        <tr><td><?= h($line['name']) ?></td><td><?= h($line['quantity'].' '.$line['unit']) ?></td></tr>
    <?php endforeach; ?>
</tbody></table>
<a class="btn btn-primary" target="_blank" rel="noopener" href="?receipt=<?= (int)$receipt['id'] ?>&amp;pdf=1">Print receipt PDF</a>
</section>
<a class="btn btn-outline-secondary" href="relief_distribution.php">Return to distributions</a>
<?php elseif ($addingPoint): ?>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<a class="btn btn-outline-secondary mb-3" href="relief_distribution.php">Return to distributions</a>
<?php if (!$editPoint && ($_GET['action'] ?? '') === 'point'): ?>
<section class="content-card p-3 p-md-4 mb-4">
    <h2 class="h4">Relief points</h2>
    <a class="btn btn-primary" href="?action=new_point">Add relief point</a>
    <a class="btn btn-outline-secondary" href="archived.php?type=relief_points&amp;view=active">Archive relief points</a>
    <ul class="list-group mt-3">
        <?php foreach ($pdo->query('SELECT id,name,barangay,active FROM relief_points WHERE archived_at IS NULL ORDER BY barangay,name') as $listed): ?>
            <li class="list-group-item"><a href="?edit_point=<?= (int)$listed['id'] ?>"><?= h($listed['name'].' · '.$listed['barangay']) ?></a>
                <?= $listed['active'] ? '· Active' : '· Inactive' ?>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php else: ?>
<section class="form-panel w-100">
    <h2 class="h4"><?= $editPoint ? 'Edit relief point' : 'Add relief point' ?></h2>
    <form method="post" action="?action=new_point<?= $editPoint ? '&amp;edit_point='.(int)$editPoint : '' ?>" class="workflow-form">
        <?= csrfField() ?>
        <label class="d-block">Point name<input class="form-control" name="name" required maxlength="100" value="<?= h($pointForm['name']) ?>"></label>
        <label class="d-block">Barangay<select class="form-select" name="barangay" required><option value="">Choose barangay</option>
                <?php foreach (BARANGAYS as $area): ?><option <?= $pointForm['barangay'] === $area ? 'selected' : '' ?>><?= $area ?></option><?php endforeach; ?>
        </select></label>
            <?php
            $pickerKind = 'relief_locations';
            $point = $pointForm;

            require __DIR__ . '/map/picker.php';
            ?>
        <?php if ($editPoint): ?><label class="d-block mb-2"><input type="checkbox" name="inactive" value="yes" <?= $pointForm['active'] ? '' : 'checked' ?>> Inactive (closed for distribution)</label><?php endif; ?>
        <button class="btn btn-primary" name="action" value="add_point">Save relief point</button>
        <a class="btn btn-outline-secondary" href="relief_distribution.php">Cancel</a>
    </form>
</section>
<?php endif; ?>
<?php elseif ($distributing): ?>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<p><a class="btn btn-outline-secondary" href="relief_distribution.php">Cancel</a></p>
<form method="post" action="?action=distribute" class="col-lg-8 form-panel workflow-form">
    <?= csrfField() ?>
    <input type="hidden" name="submission_key" value="<?= h($key) ?>">
    <section class="form-section">
        <h2 class="h5">Receiving details</h2>
        <label class="d-block mb-2">Registered household<select class="form-select" name="household" required>
                <option value="">Choose household</option>
            <?php
            $query = $pdo->query("SELECT h.id,h.barangay,h.address,h.registry_reason,m.full_name FROM households h LEFT JOIN household_representatives r ON r.household_id=h.id
                LEFT JOIN household_members m ON m.id=r.member_id ORDER BY h.barangay,m.full_name,h.address");

            foreach ($query as $row): ?>
                <?php $eligible = in_array($row['registry_reason'], ['Affected','Monitored and affected'], true); ?>
                <option value="<?= (int)$row['id'] ?>" <?= $eligible ? '' : 'disabled' ?> <?= $household === (string)$row['id'] ? 'selected' : '' ?>><?= h(($row['full_name'] ?? 'Representative not selected').' · '.$row['barangay'].' · '.$row['address'].' · '.($eligible ? 'Eligible' : 'Not classified as affected')) ?></option>
            <?php endforeach; ?>
    </select></label>
    <p class="form-text">New households appear here. Relief can be recorded only for households classified as Affected or Monitored and affected in the <a href="households/index.php">household registry</a>.</p>
    <label class="d-block mb-2">Actual receiving representative<input class="form-control" name="receiver" list="receiver-names" required maxlength="100" value="<?= h($receiver) ?>"></label>
    <datalist id="receiver-names"></datalist>
    <script>
        const householdSelect = document.querySelector('select[name="household"]');
        const receiverNames = document.getElementById('receiver-names');
        const members = <?= json_encode($pdo->query('SELECT household_id,full_name FROM household_members WHERE active=1 ORDER BY full_name')->fetchAll(), JSON_HEX_TAG) ?>;
        function listReceivers() {
            receiverNames.replaceChildren();
            for (const member of members) {
                if (String(member.household_id) === householdSelect.value) {
                    receiverNames.append(new Option(member.full_name));
                }
            }
        }
        householdSelect.addEventListener('change', () => {
            householdSelect.form.elements.receiver.value = '';
            listReceivers();
        });
        listReceivers();
    </script>
    <label class="d-block mb-3">Relief point (optional)<select class="form-select" name="point">
            <option value="">No point recorded</option>
            <?php foreach ($pdo->query('SELECT * FROM relief_points WHERE archived_at IS NULL AND active=1 ORDER BY barangay,name') as $row): ?>
                <option value="<?= (int)$row['id'] ?>" <?= $pointId === (string)$row['id'] ? 'selected' : '' ?>><?= h($row['name'].' · '.$row['barangay'].' · '.$row['address']) ?></option>
            <?php endforeach; ?>
    </select></label>
</section>
<section class="form-section relief-goods-grid">
    <h2 class="h5">Goods to issue</h2>
    <?php foreach ($pdo->query('SELECT * FROM relief_goods WHERE archived_at IS NULL AND balance>0 ORDER BY name,unit') as $row): ?>
        <label class="d-block mb-2"><?= h($row['name'].' · '.$row['balance'].' '.$row['unit'].' available') ?>
            <input class="form-control" type="number" min="0" max="<?= (int)$row['balance'] ?>" name="quantities[<?= (int)$row['id'] ?>]" value="<?= h(is_string($quantities[$row['id']] ?? null) ? $quantities[$row['id']] : '') ?>">
        </label>
    <?php endforeach; ?>
</section>
<button class="btn btn-primary" name="action" value="distribute">Record distribution</button>
</form>
<?php else: ?>
<p class="d-flex flex-wrap gap-2">
    <a class="btn btn-primary" href="?action=distribute">Record distribution</a>
    <a class="btn btn-outline-primary" href="?action=point">Manage relief points</a>
    <a class="btn btn-outline-secondary" href="relief_inventory/index.php">Municipal inventory</a>
</p>
<h2 id="history" class="h4 mt-4">Distribution history</h2>
    <?php
    $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $term = searchPattern($search);
    $filter = " WHERE d.receiver LIKE ? ESCAPE '!' OR p.name LIKE ? ESCAPE '!'";
    $query = $pdo->prepare('SELECT COUNT(*) FROM relief_distributions d LEFT JOIN relief_points p ON p.id=d.point_id' . $filter);
    $query->execute([$term,$term]);
    $total = (int)$query->fetchColumn();
    [$page, $offset, $pages] = pageWindow($total, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));
    $history = $pdo->prepare($historySql . $filter . " ORDER BY d.id DESC LIMIT 10 OFFSET $offset");
    $history->execute([$term,$term]);
    ?>
<form method="get" action="#history" class="filter-panel"><label>Find receiver or relief point<input class="form-control" name="q" value="<?= h($search) ?>"></label> <button class="btn btn-outline-secondary">Search</button></form>
<?php if (!$total): ?><p class="empty-state">No matching distributions.</p><?php endif; ?>
<div class="table-responsive"><table class="table log-table">
        <thead><tr><th>Date</th><th>Receiving household</th><th>Receiver</th><th>Relief point</th><th>Receipt</th></tr></thead>
        <tbody><?php foreach ($history as $entry): ?>
                <tr>
                    <td><?= h($entry['distributed_at']) ?></td>
                    <td><?= h(($entry['representative'] ?? 'Representative not selected').' · '.($entry['barangay_at_issue'] ?? 'Unconfirmed')) ?></td>
                    <td><?= h($entry['receiver']) ?></td>
                    <td><?= h($entry['point_name'] ?? 'No point recorded') ?></td>
                    <td><a class="btn btn-outline-secondary btn-sm" href="?receipt=<?= (int)$entry['id'] ?>">View receipt</a></td>
                </tr>
        <?php endforeach; ?></tbody>
</table></div>
<?php if ($page>1): ?><a href="?q=<?= urlencode($search) ?>&amp;page=<?= $page-1 ?>#history">Previous</a><?php endif; ?>
<?php if ($page<$pages): ?><a href="?q=<?= urlencode($search) ?>&amp;page=<?= $page+1 ?>#history">Next</a><?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
