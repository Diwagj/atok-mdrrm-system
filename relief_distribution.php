<?php
// Save the receipt, its items, and the stock deductions together.

require __DIR__ . '/includes/session.php';

$user = requireRole('staff');
if (isset($_GET['members'])) {
    $query = $pdo->prepare('SELECT m.full_name FROM household_members m JOIN households h ON h.id=m.household_id
        WHERE m.household_id=? AND m.archived_at IS NULL AND h.registry_reason IN ("Affected","Monitored and affected") ORDER BY m.full_name');
    $query->execute([filter_input(INPUT_GET, 'members', FILTER_VALIDATE_INT)]);
    header('Content-Type: application/json');
    echo json_encode($query->fetchAll(PDO::FETCH_COLUMN));
    exit;
}
$error = '';
$household = posted('household');
$receiver = trim(posted('receiver'));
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
        $query = $pdo->prepare('SELECT registry_reason,barangay FROM households WHERE archived_at IS NULL AND id=? FOR UPDATE');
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
$historySql = 'SELECT d.id,d.distributed_at,d.receiver,d.barangay_at_issue,h.barangay,h.address,m.full_name AS representative,a.full_name AS encoder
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
    $query = $pdo->prepare('SELECT g.name,g.unit,i.quantity FROM distribution_items i JOIN relief_good_labels g ON g.id=i.good_id WHERE i.distribution_id=? ORDER BY g.name,g.unit');
    $query->execute([$receipt['id']]);
    $items = $query->fetchAll();
    if (isset($_GET['pdf'])) {
        require_once __DIR__ . '/includes/report_pdf.php';
        $pdf = startOfficeReport('Relief distribution receipt');
        $pdf->fields(['Receipt'=>'ATOK-RD-' . $receipt['id'], 'Issued'=>$receipt['distributed_at']]);
        $pdf->fields([
            'Barangay at issue'=>$receipt['barangay_at_issue'] ?? 'Unconfirmed',
            'Received by'=>$receipt['receiver'],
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
    <p>Current household: <?= h(($receipt['representative'] ?? 'Representative not selected').' · '.$receipt['barangay'].' · '.$receipt['address']) ?></p>
    <p>Received by <?= h($receipt['receiver']) ?>.</p>
    <p>Recorded <?= h($receipt['distributed_at'].' · '.$receipt['encoder']) ?></p>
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
        <?php
        $households = $pdo->query("SELECT h.id,h.barangay,h.address,h.registry_reason,m.full_name FROM households h
            LEFT JOIN household_representatives r ON r.household_id=h.id
            LEFT JOIN household_members m ON m.id=r.member_id
            WHERE h.archived_at IS NULL AND h.registry_reason IN ('Affected','Monitored and affected')
            ORDER BY h.barangay,m.full_name,h.address,h.id")->fetchAll();
        $selectedHouseholdLabel = '';
        foreach ($households as $row) {
            if ((string)$row['id'] === $household) {
                $selectedHouseholdLabel = ($row['full_name'] ?? 'Representative not selected').' · '.$row['barangay'].' · '.$row['address'];
                break;
            }
        }
        ?>
        <div class="household-picker" data-household-picker>
            <label class="d-block mb-2">Search and choose an eligible household
                <input class="form-control" id="household-search" type="search" autocomplete="off"
                    role="combobox" aria-autocomplete="list" aria-expanded="false"
                    aria-controls="eligible-households" placeholder="Type a name, barangay, or address"
                    value="<?= h($selectedHouseholdLabel) ?>">
            </label>
            <input type="hidden" name="household" id="selected-household" value="<?= h($household) ?>" disabled>
            <div class="household-picker-options" id="eligible-households" role="listbox" aria-label="Eligible households">
                <?php foreach ($households as $row):
                    $label = ($row['full_name'] ?? 'Representative not selected').' · '.$row['barangay'].' · '.$row['address'];
                    ?>
                    <button type="button" class="household-picker-option" role="option" hidden
                        data-household-id="<?= (int)$row['id'] ?>" data-household-label="<?= h($label) ?>">
                        <strong><?= h($row['full_name'] ?? 'Representative not selected') ?></strong>
                        <span><?= h($row['barangay'].' · '.$row['address']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
            <p class="form-text" data-household-picker-status role="status">Choose an affected household to see available receivers.</p>
            <noscript>
                <label class="d-block mb-2">Household<select class="form-select" name="household" required>
                    <option value="">Choose household</option>
                    <?php foreach ($households as $row): ?>
                        <option value="<?= (int)$row['id'] ?>" <?= $household === (string)$row['id'] ? 'selected' : '' ?>>
                            <?= h(($row['full_name'] ?? 'Representative not selected').' · '.$row['barangay'].' · '.$row['address']) ?>
                        </option>
                    <?php endforeach; ?>
                </select></label>
            </noscript>
        </div>
    <p class="form-text">Only affected households can receive relief. To update a household’s status, use the <a href="households/index.php">household registry</a>.</p>
    <label class="d-block mb-2">Received by (choose a member or enter another name)
        <input class="form-control" list="receiver-names" name="receiver" required maxlength="100" value="<?= h($receiver) ?>">
    </label>
    <datalist id="receiver-names"></datalist>

    <script>
        const householdSearch = document.querySelector('#household-search');
        const householdInput = document.querySelector('#selected-household');
        const householdPicker = document.querySelector('[data-household-picker]');
        const householdOptions = Array.from(householdPicker.querySelectorAll('[data-household-id]'));
        const householdPickerStatus = householdPicker.querySelector('[data-household-picker-status]');
        householdInput.disabled = false;
        function filterHouseholds() {
            const term = householdSearch.value.trim().toLocaleLowerCase();
            let visible = 0;
            for (const option of householdOptions) {
                const matches = !term || option.dataset.householdLabel.toLocaleLowerCase().includes(term);
                option.hidden = !matches;
                if (matches) visible++;
            }
            householdSearch.setAttribute('aria-expanded', String(visible > 0 && householdInput.value === ''));
            householdPickerStatus.textContent = visible ? visible + ' household' + (visible === 1 ? '' : 's') + ' found. Choose one from the list.' : 'No eligible households match. Try another name, barangay, or address.';
        }
            document.querySelector('.workflow-form').addEventListener('submit', event => {
                if (householdInput.value) return;
                event.preventDefault();
                householdPickerStatus.textContent = 'Choose an eligible household from the suggestions before recording the distribution.';
                householdSearch.focus();
            });
        householdSearch.addEventListener('input', () => {
            householdInput.value = '';
            householdOptions.forEach(option => option.setAttribute('aria-selected', 'false'));
            filterHouseholds();
        });
        householdSearch.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown') {
                const first = householdOptions.find(option => !option.hidden);
                if (first) { event.preventDefault(); first.focus(); }
            }
            if (event.key === 'Escape') {
                householdOptions.forEach(option => { option.hidden = true; });
                householdSearch.setAttribute('aria-expanded', 'false');
            }
        });
        householdPicker.addEventListener('click', event => {
            const option = event.target.closest('[data-household-id]');
            if (!option) return;
            householdInput.value = option.dataset.householdId;
            householdSearch.value = option.dataset.householdLabel;
            householdOptions.forEach(item => {
                item.hidden = true;
                item.setAttribute('aria-selected', String(item === option));
            });
            householdSearch.setAttribute('aria-expanded', 'false');
            householdPickerStatus.textContent = 'Selected: ' + option.dataset.householdLabel;
            householdInput.dispatchEvent(new Event('change', {bubbles:true}));
            householdSearch.focus();
        });
        householdPicker.addEventListener('keydown', event => {
            const option = event.target.closest('[data-household-id]');
            if (!option) return;
            if (event.key === 'ArrowDown') { event.preventDefault(); (option.nextElementSibling || householdSearch).focus(); }
            if (event.key === 'ArrowUp') { event.preventDefault(); (option.previousElementSibling || householdSearch).focus(); }
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); option.click(); householdSearch.focus(); }
            if (event.key === 'Escape') { householdOptions.forEach(item => { item.hidden = true; }); householdSearch.focus(); }
        });
        householdOptions.forEach(option => {
            option.setAttribute('aria-selected', String(option.dataset.householdId === householdInput.value));
        });
        if (householdInput.value) {
            const selectedOption = householdOptions.find(option => option.dataset.householdId === householdInput.value);
            if (selectedOption) householdPickerStatus.textContent = 'Selected: ' + selectedOption.dataset.householdLabel;
        }
        const receiverNames = document.getElementById('receiver-names');
        async function listReceivers() {
            const household = householdInput.value;
            receiverNames.replaceChildren();
            if (!household) return;
            try {
                const response = await fetch('?members=' + encodeURIComponent(household));
                if (!response.ok) return;
                const names = await response.json();
                if (householdInput.value === household) {
                    for (const name of names) receiverNames.append(new Option(name));
                }
            } catch {
                // Staff can still type the receiver's name when suggestions are unavailable.
            }
        }
        householdInput.addEventListener('change', () => {
            householdInput.form.elements.receiver.value = '';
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
<form method="get" action="#history" class="filter-panel" data-search-results="distribution-history"><label>Receipt reference, receiver or household<input class="form-control" name="q" value="<?= h($search) ?>"></label> <label>Barangay<select name="area" class="form-select"><option value="">All barangays</option><?php foreach (BARANGAYS as $name): ?><option <?= $area === $name ? 'selected' : '' ?>><?= h($name) ?></option><?php endforeach; ?></select></label> <label>Date issued<input type="date" class="form-control" name="date" value="<?= h($date) ?>"></label> <button class="btn btn-outline-secondary">Search</button></form>
<div data-live="distribution-history">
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
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
