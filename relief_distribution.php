<?php
// Save the receipt, its items, and the stock deductions together.

require __DIR__ . '/includes/session.php';

$user = requireRole('staff');
if (isset($_GET['members'])) {
    $query = $pdo->prepare('SELECT m.full_name FROM household_members m JOIN households h ON h.id=m.household_id
        WHERE m.household_id=? AND m.active=1 AND h.registry_reason IN ("Affected","Monitored and affected") ORDER BY m.full_name');
    $query->execute([filter_input(INPUT_GET, 'members', FILTER_VALIDATE_INT)]);
    header('Content-Type: application/json');
    echo json_encode($query->fetchAll(PDO::FETCH_COLUMN));
    exit;
}
require_once __DIR__.'/relief_inventory/batches.php';
$error = '';
$household = posted('household');
$receiver = trim(posted('receiver'));
$issueLocation = trim(posted('issue_location'));
$eligibilityBasis = trim(posted('eligibility_basis'));
$eligibilityBasisDetail = trim(posted('eligibility_basis_detail'));
$quantities = $_POST['quantities'] ?? [];
$distributing = ($_GET['action'] ?? '') === 'distribute';
$key = bin2hex(random_bytes(16));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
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
            $receiver === '' ||
            mb_strlen($receiver) > 100
        ) {
            throw new DomainException('Choose a household and enter the actual receiver.');
        }
        if ($issueLocation === '' || mb_strlen($issueLocation) > 255) {
            throw new DomainException('Enter the distribution location (up to 255 characters).');
        }
        if (!in_array($eligibilityBasis, ['', 'RDANA', 'Evacuation center registration', 'Barangay assessment', 'Other'], true)) {
            throw new DomainException('Choose a listed staff-recorded eligibility basis.');
        }
        if (
            mb_strlen($eligibilityBasisDetail) > 90 ||
            ($eligibilityBasisDetail !== '' && $eligibilityBasis !== 'Other') ||
            ($eligibilityBasis === 'Other' && $eligibilityBasisDetail === '')
        ) {
            throw new DomainException('For Other, enter a short basis detail (up to 90 characters); leave it blank for the listed options.');
        }
        if (isset($_POST['goods'])) {
            $quantities = [];
            foreach ((array)$_POST['goods'] as $index => $id) {
                if (!is_string($id) || !ctype_digit($id) || isset($quantities[$id])) {
                    throw new DomainException('Choose a different good on each row.');
                }
                $quantities[$id] = $_POST['amounts'][$index] ?? null;
                if (!$quantities[$id]) {
                    throw new DomainException('Enter a positive quantity on each row.');
                }
            }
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
        $query = $pdo->prepare('SELECT registry_reason,barangay,address,sitio FROM households WHERE archived_at IS NULL AND id=? FOR UPDATE');
        $query->execute([$household]);
        $recipient = $query->fetch();

        if (
            !$recipient ||
            !in_array($recipient['registry_reason'], ['Affected', 'Monitored and affected'], true)
        ) {
            throw new DomainException('Select a registered affected household.');
        }
        $query = $pdo->prepare(
            'INSERT INTO relief_distributions(household_id,receiver,staff_id,submission_key,barangay_at_issue) VALUES(?,?,?,?,?)'
        );
        $query->execute([$household, $receiver, $user['id'], $key, $recipient['barangay']]);
        $distribution = $pdo->lastInsertId();
        $snapshot = $pdo->prepare('UPDATE relief_distributions_history_labels SET address_at_issue=?, issue_location=?, eligibility_basis=?, issuer_at_issue=?,
            family_size_at_issue=(SELECT COUNT(*) FROM household_members WHERE household_id=? AND active=1 AND archived_at IS NULL) WHERE id=?');
        $basisSnapshot = $eligibilityBasis === ''
            ? null
            : ($eligibilityBasis === 'Other' ? 'Other: ' . $eligibilityBasisDetail : $eligibilityBasis);
        $receiptAddress = $recipient['address'];
        if (!empty($recipient['sitio'])) {
            $receiptAddress .= ' · ' . $recipient['sitio'];
        }
        $snapshot->execute([$receiptAddress, $issueLocation, $basisSnapshot, $user['full_name'], $household, $distribution]);
        $stock = $pdo->prepare('SELECT name,unit,balance FROM relief_goods WHERE archived_at IS NULL AND id=? FOR UPDATE');
        $deduct = $pdo->prepare('UPDATE relief_goods SET balance=balance-? WHERE id=?');
        $movement = $pdo->prepare(
            "INSERT INTO stock_movements(good_id,direction,quantity,movement_date,reason,recorded_by) VALUES(?,'Stock-out',?,CURRENT_DATE,'Household relief distribution',?)"
        );
        $item = $pdo->prepare(
            'INSERT INTO distribution_items(distribution_id,good_id,quantity,movement_id,name_at_issue,unit_at_issue) VALUES(?,?,?,?,?,?)'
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
            $movementId = $pdo->lastInsertId();
            recordBatchMovement($pdo,$good,$movementId,'Stock-out',$quantity,'');
            $item->execute([$distribution, $good, $quantity, $movementId, $row['name'], $row['unit']]);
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
$historySql = 'SELECT d.address_at_issue,d.family_size_at_issue,d.issue_location,d.eligibility_basis,d.issuer_at_issue,d.id,d.distributed_at,d.receiver,d.barangay_at_issue,h.barangay,h.address,m.full_name AS representative,a.full_name AS encoder
    FROM relief_distributions_history_labels d JOIN households_history_labels h ON h.id=d.household_id
    LEFT JOIN household_representatives r ON r.household_id=h.id LEFT JOIN household_members m ON m.id=r.member_id
    JOIN accounts_history_labels a ON a.id=d.staff_id';
$receipt = null;

if (isset($_GET['receipt'])) {
    $query = $pdo->prepare($historySql . ' WHERE d.id=?');
    $query->execute([filter_input(INPUT_GET, 'receipt', FILTER_VALIDATE_INT)]);
    $receipt = $query->fetch();

    if (!$receipt) {
        http_response_code(404);
        exit('Distribution not found.');
    }
    $query = $pdo->prepare('SELECT COALESCE(i.name_at_issue,g.name) AS name,COALESCE(i.unit_at_issue,g.unit) AS unit,i.quantity,i.name_at_issue IS NULL AS legacy FROM distribution_items i JOIN relief_good_labels g ON g.id=i.good_id WHERE i.distribution_id=? ORDER BY g.name,g.unit');
    $query->execute([$receipt['id']]);
    $items = $query->fetchAll();
    $snapshotFields = [
        'Address / sitio at issue' => $receipt['address_at_issue'] ?? 'Not recorded at issue',
        'Family size (registered active members)' => $receipt['family_size_at_issue'] ?? 'Not recorded at issue',
        'Distribution location' => $receipt['issue_location'] ?? 'Not recorded at issue',
        'Staff-recorded eligibility basis' => $receipt['eligibility_basis'] ?? 'Not recorded at issue',
        'Issuing staff' => $receipt['issuer_at_issue'] ?? 'Not recorded at issue'
    ];
    $legacy = in_array(1, array_column($items, 'legacy'));
    if (isset($_GET['pdf'])) {
        require_once __DIR__ . '/includes/report_pdf.php';
        $pdf = startOfficeReport('Relief acknowledgment receipt');
        $pdf->fields(['Receipt'=>'ATOK-RD-' . $receipt['id'], 'Issued'=>$receipt['distributed_at']]);
        $pdf->fields([
            'Barangay at issue'=>$receipt['barangay_at_issue'] ?? 'Unconfirmed',
            'Received by'=>$receipt['receiver'],
            'Recorded by'=>$receipt['issuer_at_issue'] ?? $receipt['encoder']]);
        foreach ($snapshotFields as $label => $value) $pdf->fields([$label => $value]);
        $rows = [];
        foreach ($items as $item) {
            $rows[] = [$item['name'], $item['quantity'], $item['unit']];
        }
        $pdf->table(['Relief good','Quantity','Unit'], $rows, [96,35,45]);
        if ($legacy) $pdf->lineText('Older item labels are from inventory history; issue-time labels were not recorded.');
        $pdf->signatureBlock(['Recipient signature / thumbmark']);
        $pdf->Output('I','relief-receipt-' . (int)$receipt['id'] . '.pdf');
        exit;
    }
}

$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$term = searchPattern($search);
$area = is_string($_GET['area'] ?? null) ? $_GET['area'] : '';
$date = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
$filter = " WHERE d.history_archived_at IS NULL AND (d.receiver LIKE ? ESCAPE '!' OR h.address LIKE ? ESCAPE '!' OR m.full_name LIKE ? ESCAPE '!' OR CONCAT('ATOK-RD-',d.id)=?)";
$args = [$term,$term,$term,$search];
if ($area !== '') {
    $filter .= ' AND d.barangay_at_issue=?';
    $args[] = $area;
}
if ($date !== '') {
    $filter .= ' AND DATE(d.distributed_at)=?';
    $args[] = validDate($date) ? $date : null;
}
if (isset($_GET['history_pdf'])) {
    require_once __DIR__ . '/includes/report_pdf.php';
    $query = $pdo->prepare($historySql . $filter . ' ORDER BY d.id DESC');
    $query->execute($args);
    $rows = [];
    foreach ($query as $row) {
        $rows[] = ['ATOK-RD-'.$row['id'], $row['distributed_at'], ($row['representative'] ?? 'Representative not selected').' · '.$row['address'], $row['barangay_at_issue'] ?? 'Unconfirmed', $row['receiver']];
    }
    printHistoryList('Distribution history', 'Search: '.($search ?: 'All').' | Barangay: '.($area ?: 'All').' | Date: '.($date ?: 'All'), ['Receipt','Issued','Household','Barangay','Receiver'], $rows, [24,32,57,27,36]);
}
$pageTitle = 'Relief distribution';

require __DIR__ . '/includes/header.php';
?>
<h1>Relief distribution</h1>
<?php if ($receipt): ?>
    <section class="content-card p-3 mb-3"><h2 class="h4">Distribution receipt ATOK-RD-<?= (int)$receipt['id'] ?></h2>
    <p>Barangay at issue: <?= h($receipt['barangay_at_issue'] ?? 'Unconfirmed (older record)') ?></p>
    <?php foreach ($snapshotFields as $label => $value): ?><p><?= h($label) ?>: <?= h($value) ?></p><?php endforeach; ?>
    <?php if ($legacy): ?><p>Older item labels come from inventory history.</p><?php endif; ?>
    <p>Received by <?= h($receipt['receiver']) ?>.</p>
    <p>Recorded <?= h($receipt['distributed_at'].' · '.($receipt['issuer_at_issue'] ?? $receipt['encoder'])) ?></p>
    <table class="table"><thead><tr><th>Relief good</th><th>Quantity issued</th></tr></thead><tbody>
        <?php foreach ($items as $line): ?>
        <tr><td><?= h($line['name']) ?></td><td><?= h($line['quantity'].' '.$line['unit']) ?></td></tr>
    <?php endforeach; ?>
</tbody></table>
<a class="btn btn-primary" target="_blank" rel="noopener" href="?receipt=<?= (int)$receipt['id'] ?>&amp;pdf=1">Print receipt PDF</a>
</section>
<a class="btn btn-outline-secondary" href="relief_distribution.php">Return to distributions</a>
<?php elseif ($distributing): ?>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<p><a class="btn btn-outline-secondary" href="relief_distribution.php">Cancel</a></p>
<form method="post" action="?action=distribute" class="w-100 form-panel workflow-form">
    <?= csrfField() ?>
    <input type="hidden" name="submission_key" value="<?= h($key) ?>">
    <section class="form-section">
        <h2 class="h5">Receiving details</h2>
        <label class="d-block mb-2">Find household<input class="form-control mb-2" id="find-household" type="search" placeholder="Find representative or address"></label>
        <label class="d-block mb-2">Household<select class="form-select" name="household" required>
                <option value="">Choose household</option>
            <?php
            $query = $pdo->query("SELECT h.id,h.barangay,h.address,h.registry_reason,m.full_name FROM households h LEFT JOIN household_representatives r ON r.household_id=h.id
                LEFT JOIN household_members m ON m.id=r.member_id WHERE h.archived_at IS NULL ORDER BY h.barangay,m.full_name,h.address");

            foreach ($query as $row): ?>
                <option <?= $row['registry_reason'] === 'Monitored' ? 'disabled' : '' ?> value="<?= (int)$row['id'] ?>" <?= $household === (string)$row['id'] ? 'selected' : '' ?>><?= h(($row['full_name'] ?? 'Representative not selected').' · '.$row['barangay'].' · '.$row['address'].' · '.$row['registry_reason']) ?></option>
            <?php endforeach; ?>
    </select></label>
    <p class="form-text">New households appear here. Relief can be recorded only for households classified as Affected or Monitored and affected in the <a href="households/index.php">household registry</a>.</p>
    <label class="d-block mb-2">Household member<select class="form-select" id="receiver-names"><option value="">Other receiver / enter name below</option></select></label>
    <label class="d-block mb-2">Distribution location<input class="form-control" name="issue_location" maxlength="255" required value="<?= h($issueLocation) ?>"></label>
    <label class="d-block mb-2">Received by<input class="form-control" name="receiver" required maxlength="100" value="<?= h($receiver) ?>"></label>
    <label class="d-block mb-2">Staff-recorded eligibility basis (optional)
        <select class="form-select" name="eligibility_basis">
            <option value="">Not recorded</option>
            <?php foreach (['RDANA', 'Evacuation center registration', 'Barangay assessment', 'Other'] as $basis): ?>
                <option value="<?= h($basis) ?>" <?= $eligibilityBasis === $basis ? 'selected' : '' ?>><?= h($basis) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="d-block mb-2">Other basis detail (required only for Other)
        <input class="form-control" name="eligibility_basis_detail" maxlength="90" value="<?= h($eligibilityBasisDetail) ?>">
    </label>
    <p class="form-text">This records the basis staff considered; it does not determine eligibility or automatically prioritize a household. Keep the signed acknowledgement on paper; do not upload signature or proof photos.</p>

    <script>
        const householdSelect = document.querySelector('select[name="household"]');
        document.querySelector('#find-household').oninput = function () {
            for (const option of householdSelect.options) {
                option.hidden = option.value && !option.selected && !option.text.toLowerCase().includes(this.value.toLowerCase());
            }
        };
        const receiverNames = document.getElementById('receiver-names');
        receiverNames.onchange = function () {
            householdSelect.form.elements.receiver.value = this.value;
            if (!this.value) householdSelect.form.elements.receiver.focus();
        };
        async function listReceivers() {
            const household = householdSelect.value;
            receiverNames.replaceChildren(new Option('Other receiver / enter name below', ''));
            if (!household) return;
            try {
                const response = await fetch('?members=' + encodeURIComponent(household));
                if (!response.ok) return;
                const names = await response.json();
                if (householdSelect.value === household) {
                    for (const name of names) receiverNames.append(new Option(name));
                }
            } catch {
                // Staff can still type the receiver's name when suggestions are unavailable.
            }
        }
        householdSelect.addEventListener('change', () => {
            householdSelect.form.elements.receiver.value = '';
            listReceivers();
        });
        listReceivers();
    </script>
</section>
<section class="form-section">
    <h2 class="h5">Goods to issue</h2>
    <?php
    $goods = $pdo->query('SELECT id,name,balance,unit FROM relief_goods WHERE archived_at IS NULL AND balance>0 ORDER BY name,unit')->fetchAll();
    $selected = is_array($_POST['goods'] ?? null) ? $_POST['goods'] : [''];
    ?>
    <div id="goods-lines">
    <?php foreach ($selected as $index => $selectedId): ?>
        <div class="row mb-2">
            <label class="col-sm-8">Good<select class="form-select" name="goods[]" required>
                <option value="">Choose a good</option>
                <?php foreach ($goods as $good): ?>
                    <option value="<?= (int)$good['id'] ?>" <?= (string)$good['id'] === $selectedId ? 'selected' : '' ?>><?= h($good['name'].' · '.$good['balance'].' '.$good['unit'].' available') ?></option>
                <?php endforeach; ?>
            </select></label>
            <label class="col-sm-4">Quantity<input class="form-control" type="number" min="1" required name="amounts[]" value="<?= h(is_scalar($_POST['amounts'][$index] ?? '') ? ($_POST['amounts'][$index] ?? '') : '') ?>"></label>
            <button class="btn btn-sm btn-link w-auto remove-line" type="button">Remove</button>
        </div>
    <?php endforeach; ?>
    </div>
    <button class="btn btn-sm btn-outline-secondary w-auto" type="button" id="add-line">Add another good</button>
    <script>
        const lines = document.querySelector('#goods-lines');
        document.querySelector('#add-line').onclick = function () {
            const line = lines.firstElementChild.cloneNode(true);
            line.querySelector('select').value = '';
            line.querySelector('input').value = '';
            lines.append(line);
            line.querySelector('select').focus();
        };
        lines.onclick = function (event) {
            if (event.target.matches('.remove-line') && lines.children.length > 1) event.target.parentElement.remove();
        };
    </script>
</section>
<button class="btn btn-primary" name="action" value="distribute">Record distribution</button>
</form>
<?php else: ?>
<p class="d-flex flex-wrap gap-2">
    <a class="btn btn-primary" href="?action=distribute">Distribute to household</a>
</p>
<h2 id="history" class="h4 mt-4">Distribution history</h2><a class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener" href="?<?= h(http_build_query(['history_pdf'=>1,'q'=>$search,'area'=>$area,'date'=>$date])) ?>">Print history PDF</a>
    <?php
    $query = $pdo->prepare('SELECT COUNT(*) FROM (' . $historySql . $filter . ') matches_found');
    $query->execute($args);
    $total = (int)$query->fetchColumn();
    [$page, $offset, $pages] = pageWindow($total, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));
    $history = $pdo->prepare($historySql . $filter . " ORDER BY d.id DESC LIMIT 10 OFFSET $offset");
    $history->execute($args);
    ?>
<form method="get" action="#history" class="filter-panel"><label>Receipt reference, receiver or household<input class="form-control" name="q" value="<?= h($search) ?>"></label> <label>Barangay<select name="area" class="form-select"><option value="">All barangays</option><?php foreach (BARANGAYS as $name): ?><option <?= $area === $name ? 'selected' : '' ?>><?= h($name) ?></option><?php endforeach; ?></select></label> <label>Date issued<input type="date" class="form-control" name="date" value="<?= h($date) ?>"></label> <button class="btn btn-outline-secondary">Search</button></form>
<?php if (!$total): ?><p class="empty-state">No matching distributions.</p><?php endif; ?>
<?php $archiveType = 'relief_distributions'; require __DIR__ . '/includes/archive_selection.php'; ?>
<div class="table-responsive"><table class="table log-table">
        <thead><tr><th>Select</th><th>Date</th><th>Receiving household</th><th>Receiver</th><th>Receipt</th></tr></thead>
        <tbody><?php foreach ($history as $entry): ?>
                <tr>
                    <td><input type="checkbox" form="record-selection" name="ids[]" aria-label="Select record <?= (int)$entry['id'] ?>" value="<?= (int)$entry['id'] ?>"></td><td><?= h($entry['distributed_at']) ?></td>
                    <td><?= h(($entry['representative'] ?? 'Representative not selected').' · '.($entry['barangay_at_issue'] ?? 'Unconfirmed')) ?></td>
                    <td><?= h($entry['receiver']) ?></td>
                    <td><a class="btn btn-outline-secondary btn-sm" href="?receipt=<?= (int)$entry['id'] ?>">View receipt</a></td>
                </tr>
        <?php endforeach; ?></tbody>
</table></div>
<?php if ($page>1): ?><a href="?q=<?= urlencode($search) ?>&amp;area=<?= urlencode($area) ?>&amp;date=<?= urlencode($date) ?>&amp;page=<?= $page-1 ?>#history">Previous</a><?php endif; ?>
<?php if ($page<$pages): ?><a href="?q=<?= urlencode($search) ?>&amp;area=<?= urlencode($area) ?>&amp;date=<?= urlencode($date) ?>&amp;page=<?= $page+1 ?>#history">Next</a><?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
