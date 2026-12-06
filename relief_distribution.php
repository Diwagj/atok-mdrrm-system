<?php
// Save the receipt, its items, and the stock deductions together.

require __DIR__ . '/includes/session.php';

$user = requireRole('staff');
require_once __DIR__.'/relief_inventory/batches.php';
$pdo->exec("SET time_zone = '+08:00'");
$today = (new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$bases = ['RDANA assessment','Registered evacuee','Directly affected','Displaced household','Vulnerable household','Other verified basis'];
function beneficiary($pdo,$id,$lock=false)
{
    $query = $pdo->prepare("SELECT * FROM households WHERE archived_at IS NULL AND id=?" . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$id]);
    $house = $query->fetch();
    if (!$house) throw new DomainException('Choose a current household.');
    $query = $pdo->prepare("SELECT m.full_name,r.member_id AS head,s.id AS staying,m.assistance
        FROM household_members m LEFT JOIN household_representatives r ON r.member_id=m.id
        LEFT JOIN evacuation_stays s ON s.member_id=m.id AND s.left_at IS NULL
        WHERE m.household_id=? AND m.archived_at IS NULL ORDER BY m.full_name");
    $query->execute([$id]);
    $members = $query->fetchAll();
    $head = null;
    foreach ($members as $member) {
        if ($member['head']) $head = $member['full_name'];
    }
    $query = $pdo->prepare('SELECT MAX(distributed_at) FROM relief_distributions_history_labels WHERE household_id=?');
    $query->execute([$id]);
    return ['head'=>$head,'names'=>array_column($members,'full_name'),'barangay'=>$house['barangay'],
        'address'=>implode(', ',array_filter([$house['sitio'],$house['address']])),
        'size'=>count($members),'staying'=>count(array_filter(array_column($members,'staying'))),
        'needs'=>count(array_filter(array_column($members,'assistance'))),
        'reason'=>$house['registry_reason'],'last'=>$query->fetchColumn()];
}
if (isset($_GET['members'])) {
    try {
        jsonResponse(beneficiary($pdo,filter_input(INPUT_GET,'members',FILTER_VALIDATE_INT)));
    } catch (DomainException $error) {
        jsonResponse(['error'=>$error->getMessage()],404);
    }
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
        $recipient = beneficiary($pdo,$household,true);
        $location = trim(posted('issue_location'));
        if (!$location || mb_strlen($location)>200 || !in_array(posted('basis'),$bases,true)) {
            throw new DomainException('Confirm eligibility and enter the distribution location.');
        }
        if (!$recipient['size']) throw new DomainException('Register the household members before issuing goods.');
        if ($recipient['last'] && substr($recipient['last'],0,10)===$today && posted('repeat') !== 'yes') {
            throw new DomainException('This household already received relief today. Review the previous receipt and confirm another issue.');
        }
        $query = $pdo->prepare(
            'INSERT INTO relief_distributions(household_id,receiver,staff_id,submission_key,barangay_at_issue) VALUES(?,?,?,?,?)'
        );
        $query->execute([$household, $receiver, $user['id'], $key, $recipient['barangay']]);
        $distribution = $pdo->lastInsertId();
        $query = $pdo->prepare('INSERT INTO relief_acknowledgments(distribution_id,household_head,address,family_size,issue_date,issue_location,basis,issuer) VALUES(?,?,?,?,?,?,?,?)');
        $query->execute([$distribution,$recipient['head'],$recipient['address'],$recipient['size'],$today,$location,posted('basis'),$user['full_name']]);
        $stock = $pdo->prepare('SELECT name,unit,balance,tracks_expiry FROM relief_goods WHERE archived_at IS NULL AND id=? FOR UPDATE');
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
            recordBatch($pdo,$good,$movementId,'Stock-out',$quantity,$today,$row['tracks_expiry'],true);
            $item->execute([$distribution,$good,$quantity,$movementId,$row['name'],$row['unit']]);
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
$historySql = 'SELECT d.id,d.distributed_at,d.receiver,d.barangay_at_issue,h.barangay,COALESCE(x.address,h.address) AS address,IF(x.distribution_id IS NULL,m.full_name,x.household_head) AS representative,COALESCE(x.issuer,a.full_name) AS encoder,x.issue_location,x.family_size,x.basis,x.distribution_id AS snapshot_id
    FROM relief_distributions_history_labels d LEFT JOIN relief_acknowledgments x ON x.distribution_id=d.id JOIN households_history_labels h ON h.id=d.household_id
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
    $query = $pdo->prepare('SELECT COALESCE(i.name_at_issue,g.name) AS name,COALESCE(i.unit_at_issue,g.unit) AS unit,i.quantity FROM distribution_items i JOIN relief_good_labels g ON g.id=i.good_id WHERE i.distribution_id=? ORDER BY g.name,g.unit');
    $query->execute([$receipt['id']]);
    $items = $query->fetchAll();
    if (isset($_GET['pdf'])) {
        require_once __DIR__ . '/includes/report_pdf.php';
        $pdf = startOfficeReport('Relief acknowledgment receipt');
        $pdf->fields(['Household head'=>$receipt['snapshot_id'] ? ($receipt['representative'] ?? 'Unassigned') : 'Unavailable','Family size'=>$receipt['family_size'] ?? 'Unavailable']);
        $pdf->lineText('Address at issue: '.($receipt['snapshot_id'] ? $receipt['address'] : 'Unavailable'));
        $pdf->lineText('Distribution location: '.($receipt['issue_location'] ?? 'Unavailable'));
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
        if ($pdf->GetY()>228) $pdf->AddPage();
        $pdf->lineText('I acknowledge receipt of the goods listed above.');
        $pdf->Ln(16);
        $pdf->fields(['Recipient signature or thumbmark'=>$receipt['receiver'],'Issued by'=>$receipt['encoder']]);
        $pdf->Output('I','relief-receipt-' . (int)$receipt['id'] . '.pdf');
        exit;
    }
}

$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$term = searchPattern($search);
$area = is_string($_GET['area'] ?? null) ? $_GET['area'] : '';
$date = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
$filter = " WHERE d.history_archived_at IS NULL AND (d.receiver LIKE ? ESCAPE '!' OR COALESCE(x.address,h.address) LIKE ? ESCAPE '!' OR IF(x.distribution_id IS NULL,m.full_name,x.household_head) LIKE ? ESCAPE '!' OR CONCAT('ATOK-RD-',d.id)=?)";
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
        $rows[] = ['ATOK-RD-'.$row['id'], $row['distributed_at'], ($row['representative'] ?? 'Household head not selected').' · '.$row['address'], $row['barangay_at_issue'] ?? 'Unconfirmed', $row['receiver']];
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
    <?php if ($receipt['snapshot_id']): ?>
        <p>Household head: <?= h($receipt['representative'] ?? 'Unassigned') ?> · <?= h($receipt['address']) ?> · Family size: <?= (int)$receipt['family_size'] ?></p>
        <p><?= h($receipt['issue_location'].' · '.$receipt['basis']) ?></p>
    <?php else: ?><p>Earlier receipt. Household and distribution details at issue unavailable.</p><?php endif; ?>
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
<form method="post" action="?action=distribute" class="w-100 form-panel workflow-form" data-modal-title="Distribute relief goods">
    <?= csrfField() ?>
    <input type="hidden" name="submission_key" value="<?= h($key) ?>">
    <section class="form-section">
        <h2 class="h5">Receiving details</h2>
        <?php
        $households = $pdo->query("SELECT h.id,h.barangay,CONCAT_WS(', ',NULLIF(h.sitio,''),h.address) AS address,h.registry_reason,m.full_name,
            (SELECT GROUP_CONCAT(full_name) FROM household_members WHERE household_id=h.id AND archived_at IS NULL) AS names FROM households h
            LEFT JOIN household_representatives r ON r.household_id=h.id
            LEFT JOIN household_members m ON m.id=r.member_id
            WHERE h.archived_at IS NULL AND EXISTS (SELECT 1 FROM household_members hm WHERE hm.household_id=h.id AND hm.archived_at IS NULL)
            ORDER BY h.barangay,m.full_name,h.address,h.id")->fetchAll();
        $selectedHouseholdLabel = '';
        foreach ($households as $row) {
            if ((string)$row['id'] === $household) {
                $selectedHouseholdLabel = ($row['full_name'] ?? 'Household head not selected').' · '.$row['barangay'].' · '.$row['address'];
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
                    $label = ($row['full_name'] ?? 'Household head not selected').' · '.$row['barangay'].' · '.$row['address'];
                    ?>
                    <button type="button" class="household-picker-option" role="option" hidden
                        data-names="<?= h($row['names'] ?? '') ?>" data-household-id="<?= (int)$row['id'] ?>" data-household-label="<?= h($label) ?>">
                        <strong><?= h($row['full_name'] ?? 'Household head not selected') ?></strong>
                        <span><?= h($row['barangay'].' · '.$row['address']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
            <p class="form-text" data-household-picker-status role="status">Choose a household to see available receivers.</p>
            <noscript>
                <label class="d-block mb-2">Household<select class="form-select" name="household" required>
                    <option value="">Choose household</option>
                    <?php foreach ($households as $row): ?>
                        <option value="<?= (int)$row['id'] ?>" <?= $household === (string)$row['id'] ? 'selected' : '' ?>>
                            <?= h(($row['full_name'] ?? 'Household head not selected').' · '.$row['barangay'].' · '.$row['address']) ?>
                        </option>
                    <?php endforeach; ?>
                </select></label>
            </noscript>
        </div>
    <p>Issue date <?= h($today) ?> · Issued by <?= h($user['full_name']) ?></p>
    <p id="family" role="status"></p>
    <label class="d-block">Verified eligibility basis<select class="form-select" name="basis" required>
        <option value="">Confirm eligibility</option>
        <?php foreach ($bases as $basis): ?><option <?= posted('basis')===$basis ? 'selected' : '' ?>><?= h($basis) ?></option><?php endforeach; ?>
    </select></label>
    <label class="d-block">Distribution location<input name="issue_location" maxlength="200" class="form-control" required value="<?= h(posted('issue_location')) ?>"></label>
    <label id="repeat-warning"><input type="checkbox" name="repeat" value="yes"> I verified an additional issue to this household today</label>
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
                const matches = !term || (option.dataset.householdLabel+' '+option.dataset.names).toLocaleLowerCase().includes(term);
                option.hidden = !matches;
                if (matches) visible++;
            }
            householdSearch.setAttribute('aria-expanded', String(visible > 0 && householdInput.value === ''));
            householdPickerStatus.textContent = visible ? visible + ' household' + (visible === 1 ? '' : 's') + ' found. Choose one from the list.' : 'No eligible households match. Try another name, barangay, or address.';
        }
            householdInput.form.addEventListener('submit', event => {
                if (householdInput.value) {
                    const goods = Array.from(document.querySelectorAll('#goods-lines select')).map(select =>
                        select.selectedOptions[0].textContent.split(' · ')[0]+' × '+select.closest('.row').querySelector('input').value);
                    householdInput.form.dataset.confirm = 'Issue to '+householdInput.form.elements.receiver.value+' at '+
                        householdInput.form.elements.issue_location.value+'? '+goods.join(', ');
                    return;
                }
                event.preventDefault();
                householdPickerStatus.textContent = 'Choose an eligible household from the suggestions before recording the distribution.';
                householdSearch.focus();
            });
        householdSearch.addEventListener('input', () => {
            householdInput.value = '';
            householdInput.dispatchEvent(new Event('change'));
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
            document.getElementById('family').textContent = '';
            householdInput.form.elements.repeat.checked = false;
            document.getElementById('repeat-warning').hidden = !household;
            if (!household) return;
            try {
                const response = await fetch('?members=' + encodeURIComponent(household));
                if (!response.ok) return;
                const info = await response.json();
                if (householdInput.value === household) {
                    for (const name of info.names) receiverNames.append(new Option(name));
                    const fields = householdInput.form.elements;
                    if (!fields.receiver.value) fields.receiver.value = info.head || '';
                    const suggested = info.staying ? 'Registered evacuee' :
                        info.reason.includes('ffected') ? 'Directly affected' : info.needs ? 'Vulnerable household' : '';
                    const hint = suggested ? ' · Suggested basis: ' + suggested : '';
                    document.getElementById('family').textContent = info.reason+' · Family size: '+info.size+
                        ' · Staying in centers: '+info.staying+' · Assistance needs recorded: '+info.needs+
                        ' · Previous issue: '+(info.last || 'None recorded') + hint;
                    document.getElementById('repeat-warning').hidden = !info.last?.startsWith('<?= $today ?>');
                }
            } catch {
                // Staff can still type the receiver's name when suggestions are unavailable.
            }
        }
        householdInput.addEventListener('change', () => {
            householdInput.form.elements.receiver.value = '';
            householdInput.form.elements.basis.value = '';
            listReceivers();
        });
        listReceivers();
    </script>
</section>
<section class="form-section">
    <h2 class="h5">Goods to issue</h2>
    <?php
    $goods = $pdo->query('SELECT id,name,unit,(SELECT SUM(remaining) FROM relief_batches WHERE good_id=g.id AND (expires_on>=CURRENT_DATE OR (expires_on IS NULL AND g.tracks_expiry=0))) AS balance FROM relief_goods g WHERE archived_at IS NULL HAVING balance>0 ORDER BY name,unit')->fetchAll();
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
                    <td><?= h(($entry['representative'] ?? 'Household head not selected').' · '.($entry['barangay_at_issue'] ?? 'Unconfirmed')) ?></td>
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
