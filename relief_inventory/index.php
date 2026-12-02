<?php
// Record a positive opening balance as the first stock movement.

require __DIR__ . '/../includes/session.php';

$user = requireRole('staff');
require_once __DIR__.'/batches.php';
$editing = isset($_GET['id']);
$adding = ($_GET['action'] ?? '') === 'add';
$managing = $editing || $adding;
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$good = ['name' => '', 'unit' => '', 'minimum_stock' => 0, 'opening_quantity' => 0];

if ($editing) {
    $query = $pdo->prepare('SELECT * FROM relief_goods WHERE archived_at IS NULL AND id=?');
    $query->execute([$id]);
    $good = $query->fetch();

    if (!$good) {
        http_response_code(404);
        exit('Good not found.');
    }
}
// Compare names without changing the label on receipts.
function goodName($text)
{
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
}

function pluralGood($name)
{
    if (preg_match('/[^aeiou]y$/', $name)) {
        return substr($name, 0, -1).'ies';
    }
    if (preg_match('/(ch|sh|ss|x|z)$/', $name)) {
        return $name.'es';
    }
    return $name.'s';
}

$units = ['bag','bottle','box','can','carton','dozen','kit','liter','pack','pair','piece','roll','sachet','set','tablet'];
function catalogUnit($value, $units)
{
    $key = goodName($value);
    foreach ($units as $unit) {
        if ($key === $unit || $key === pluralGood($unit)) return $unit;
    }
    return $key;
}
$oldUnit = $editing ? $good['unit'] : '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $good['name'] = trim(posted('name'));
    $unitIsOther = posted('unit') === 'other';
    $customUnit = $unitIsOther ? goodName(posted('unit_other')) : '';
    $good['unit'] = $unitIsOther ? $customUnit : catalogUnit(posted('unit'), $units);
    if ($editing && !$unitIsOther && $good['unit'] === catalogUnit($oldUnit, $units)) $good['unit'] = $oldUnit;
    $good['minimum_stock'] = trim(posted('minimum_stock'));
    $minimum = filter_var($good['minimum_stock'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 1000000000]
    ]);
    $opening = $editing
        ? 0
        : filter_var(posted('opening_quantity'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 1000000000]
        ]);
    $good['opening_quantity'] = $editing ? 0 : posted('opening_quantity');

    if (
        $good['name'] === '' ||
        mb_strlen($good['name']) > 100 ||
        ($unitIsOther && ($customUnit === '' || $customUnit === 'other' || mb_strlen($customUnit) > 40)) ||
        (!$unitIsOther && !in_array($good['unit'], $units, true) && (!$editing || $good['unit'] !== $oldUnit)) ||
        mb_strlen($good['unit']) > 40 ||
        $minimum === false ||
        $opening === false
    ) {
        $error = 'Enter a name and unit (type the unit when choosing Other), plus whole-number stock quantities from 0 to 1,000,000,000.';
    } else {
        try {
            $pdo->beginTransaction();
            $category = posted('classification') ?: null;
            if ($category !== null && !in_array($category,['Food','Non-food'],true)) throw new DomainException('Choose a listed classification.');
            $track = posted('track_expiry') === 'yes';
            $key = goodName($good['name']);
            $rows = $pdo->query('SELECT id,name,unit,archived_at,catalog_slot FROM relief_goods ORDER BY id FOR UPDATE');
            foreach ($rows as $row) {
                if ($row['catalog_slot'] === null || (int)$row['id'] === (int)$id) continue;
                $existing = goodName($row['name']);
                $sameName = $existing === $key || pluralGood($existing) === $key || pluralGood($key) === $existing;
                if ($sameName) {
                    throw new DomainException($row['archived_at'] ? 'This good is archived. Restore it or permanently delete it before adding it again.' : 'A good with this name already exists.');
                }
            }
            if ($editing) {
                $query = $pdo->prepare('SELECT unit,balance,track_expiry FROM relief_goods WHERE archived_at IS NULL AND id=? FOR UPDATE');
                $query->execute([$id]);
                $locked = $query->fetch();

                if (!$locked) { throw new DomainException('Restore this good before editing.'); }
                if (posted('action') === 'reconcile') {
                    $qty = filter_var(posted('verified_quantity'), FILTER_VALIDATE_INT);
                    $date = posted('verified_expiry');
                    if (!$qty || $qty < 1 || !validDate($date) || $date < '1000-01-01') throw new DomainException('Enter a verified quantity and expiry date.');
                    $move = $pdo->prepare('UPDATE inventory_batches SET remaining=remaining-? WHERE good_id=? AND id=? AND remaining>=? AND expires_on IS NULL');
                    $move->execute([$qty,$id,posted('unknown_batch'),$qty]);
                    if ($move->rowCount() !== 1) throw new DomainException('Check the remaining unknown-date batch quantity.');
                    $pdo->prepare('INSERT INTO inventory_batches(good_id,remaining,expires_on) VALUES(?,?,?)')->execute([$id,$qty,$date]);
                    $pdo->commit();
                    go('relief_inventory/index.php?id='.$id);
                }
                if ($locked['unit'] !== $good['unit']) {
                    $query = $pdo->prepare('SELECT id FROM stock_movements WHERE good_id=? LIMIT 1');
                    $query->execute([$id]);

                    if ($query->fetchColumn()) {
                        throw new DomainException(
                            'This unit has recorded movements. Register a separate good for the new unit.'
                        );
                    }
                }
                if ($locked['track_expiry'] && !$track) throw new DomainException('Keep expiry tracking enabled for this good.');
                if (!$locked['track_expiry'] && $track && $locked['balance'] > 0) {
                    $pdo->prepare('INSERT INTO inventory_batches(good_id,remaining) VALUES(?,?)')->execute([$id,$locked['balance']]);
                }
                $query = $pdo->prepare('UPDATE relief_goods SET name=?,unit=?,minimum_stock=?,classification=?,track_expiry=? WHERE id=?');
                $query->execute([$good['name'], $good['unit'], $minimum,$category,(int)$track, $id]);
                $direction = posted('direction');
                if ($direction !== '' || posted('quantity') !== '' || trim(posted('reason')) !== '') {
                    $quantity = filter_var(posted('quantity'), FILTER_VALIDATE_INT);
                    $reason = trim(posted('reason'));
                    if (!in_array($direction, ['Stock-in','Stock-out'], true) || !$quantity || $quantity < 1 || $quantity > 1000000000 || $reason === '' || mb_strlen($reason) > 200) {
                        throw new DomainException('Choose a stock change, enter a positive whole quantity and give the reason.');
                    }
                    $balance = (int)$locked['balance'] + ($direction === 'Stock-in' ? $quantity : -$quantity);
                    if ($balance < 0 || $balance > 1000000000) {
                        throw new DomainException('This quantity exceeds available stock or the inventory limit.');
                    }
                    $query = $pdo->prepare('UPDATE relief_goods SET balance=? WHERE id=?');
                    $query->execute([$balance,$id]);
                    $query = $pdo->prepare('INSERT INTO stock_movements(good_id,direction,quantity,movement_date,reason,recorded_by) VALUES(?,?,?,CURRENT_DATE,?,?)');
                    $query->execute([$id,$direction,$quantity,$reason,$user['id']]);
                    recordBatchMovement($pdo,$id,$pdo->lastInsertId(),$direction,$quantity,posted('expires_on'),(int)posted('batch'));
                }
                $pdo->commit();
            } else {
                $query = $pdo->prepare(
                    'INSERT INTO relief_goods(name,unit,minimum_stock,balance,classification,track_expiry) VALUES(?,?,?,?,?,?)'
                );
                $query->execute([$good['name'], $good['unit'], $minimum, $opening,$category,(int)$track]);

                $newId = $pdo->lastInsertId();
                if ($opening > 0) {
                    $query = $pdo->prepare("INSERT INTO stock_movements(good_id,direction,quantity,movement_date,reason,recorded_by)
                        VALUES(?,'Stock-in',?,CURRENT_DATE,'Opening stock',?)");
                    $query->execute([$newId, $opening, $user['id']]);
                    recordBatchMovement($pdo,$newId,$pdo->lastInsertId(),'Stock-in',$opening,posted('expires_on'));
                }
                $pdo->commit();
            }
            go('relief_inventory/index.php');
        } catch (DomainException | PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error =
                $exception instanceof DomainException
                    ? $exception->getMessage()
                    : 'Could not save. Check whether this name and unit already exist.';
        }
    }
}

$pageTitle = 'Municipal relief inventory';

if (!$managing) {
    $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $term = searchPattern($search);
    $where = " WHERE archived_at IS NULL AND (name LIKE ? ESCAPE '!' OR unit LIKE ? ESCAPE '!')";
    $attention = ($_GET['attention'] ?? '') === '1';

    if ($attention) {
        $where .= ' AND balance <= minimum_stock';
    }
    $query = $pdo->prepare('SELECT COUNT(*) FROM relief_goods' . $where);
    $query->execute([$term,$term]);
    $total = (int)$query->fetchColumn();
    [$page, $offset, $pages] = pageWindow($total, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));
    $printList = isset($_GET['list_pdf']);
    $query = $pdo->prepare('SELECT * FROM relief_goods' . $where . ' ORDER BY name,unit,id' . ($printList ? '' : " LIMIT 10 OFFSET $offset"));
    $query->execute([$term,$term]);
    if ($printList) {
        require_once __DIR__ . '/../includes/report_pdf.php';
        $rows = [];
        $low = 0;
        $empty = 0;
        foreach ($query as $good) {
            $status = 'In stock';
            if ((int)$good['balance'] === 0) {
                $status = 'Out of stock';
                $empty++;
            } elseif ($good['balance'] <= $good['minimum_stock']) {
                $status = 'Low stock';
                $low++;
            }
            $rows[] = [$good['name'], $good['unit'], $status === 'In stock' ? $good['balance'] : $status, $good['minimum_stock']];
        }
        $pdf = startOfficeReport('Municipal relief inventory');
        $pdf->lineText(($attention ? 'Goods needing attention' : 'All stock levels') . ' | Search: ' . ($search !== '' ? $search : 'All'));
        $pdf->fields(['Matching goods' => count($rows), 'Low stock' => $low, 'Out of stock' => $empty]);
        $pdf->table(['Good','Unit','Available','Minimum'], $rows, [70,32,42,32]);
        $pdf->Output('I', 'municipal-relief-inventory.pdf');
        exit;
    }
}
require __DIR__ . '/../includes/header.php';
?>
<h1>Municipal relief inventory</h1>
<?php if (!$managing):
    $dueBatches = ' FROM inventory_batches b JOIN relief_goods g ON g.id=b.good_id WHERE g.archived_at IS NULL AND b.remaining>0 AND (b.expires_on IS NULL OR b.expires_on<=DATE_ADD(CURRENT_DATE,INTERVAL 30 DAY))';
    $batchCount = (int) $pdo->query('SELECT COUNT(*)' . $dueBatches)->fetchColumn();
    [$batchPage,$batchOffset,$batchPages] = pageWindow($batchCount,(int)filter_input(INPUT_GET,'expiry_page',FILTER_VALIDATE_INT));
    $alerts = $pdo->query("SELECT g.id,g.name,g.unit,b.id AS batch,b.expires_on,b.remaining,
        CASE WHEN b.expires_on IS NULL THEN 'Unknown expiry' WHEN b.expires_on<CURRENT_DATE THEN 'Expired' ELSE 'Due within 30 days' END AS warning"
        . $dueBatches . " ORDER BY b.expires_on,b.id LIMIT 10 OFFSET $batchOffset")->fetchAll();
    if ($alerts): ?>
    <details id="expiry" <?= isset($_GET['expiry_page']) ? 'open' : '' ?>><summary>Expiry attention (<?= $batchCount ?> batches)</summary><ul>
    <?php foreach ($alerts as $alert): ?>
        <li><a href="?id=<?= (int)$alert['id'] ?>"><?= h($alert['name']) ?></a> · batch <?= (int)$alert['batch'] ?> · <?= h($alert['warning']) ?> <?= h($alert['expires_on']) ?> · <?= (int)$alert['remaining'] ?> <?= h($alert['unit']) ?> remaining</li>
    <?php endforeach; ?>
    </ul>
    <?php foreach (['Previous'=>$batchPage-1,'Next'=>$batchPage+1] as $label=>$target): ?>
        <?php if ($target >= 1 && $target <= $batchPages): ?>
            <a href="?<?= h(http_build_query(array_merge($_GET,['expiry_page'=>$target]))) ?>#expiry"><?= $label ?> batches</a>
        <?php endif; ?>
    <?php endforeach; ?>
    </details>
<?php endif; endif; ?>
<p class="d-flex flex-wrap gap-2">
    <a class="btn btn-primary" href="?action=add">Add good</a>
    <a class="btn btn-outline-secondary" href="movements.php">Relief history</a>
</p>
<?php if (!$managing): ?>
<form method="get" class="my-3 filter-panel">
    <?php if ($attention): ?><input type="hidden" name="attention" value="1"><p>Out of stock or at minimum stock. <a href="index.php">Show all goods</a></p><?php endif; ?>
    <label>Search name or unit<input class="form-control" name="q" value="<?= h($search) ?>"></label>
    <button class="btn btn-outline-secondary">Search</button>
    <button class="btn btn-outline-secondary" name="list_pdf" value="1" formtarget="_blank">Print filtered list (PDF)</button>
</form>
<?php if ($attention): ?><p class="results-summary"><?= $total ?> goods needing attention</p><?php else: ?><p class="results-summary"><?= $total ?> goods in inventory</p><?php endif; ?>
<?php if (!$total): ?><p class="empty-state">No goods match this search and stock filter.</p><?php else: ?>
    <?php $archiveType = 'relief_goods'; require __DIR__ . '/../includes/archive_selection.php'; ?>
<div class="table-responsive"><table class="table">
            <thead><tr><th>Select</th><th>Good</th><th>Unit</th><th>Available</th><th>Minimum</th><th>Recorded</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($query as $row): ?>
                    <tr>
                        <td><input type="checkbox" form="record-selection" name="ids[]" aria-label="Select record <?= (int)$row['id'] ?>" value="<?= (int)$row['id'] ?>"></td><td><?= h($row['name']) ?></td><td><?= h($row['unit']) ?></td>
                        <td>
                            <?php if ((int)$row['balance'] === 0): ?>
                                <span class="status-badge status-out">Out of stock</span>
                            <?php elseif ($row['balance'] <= $row['minimum_stock']): ?>
                                <span class="status-badge status-low stock-badge">Low stock</span>
                            <?php else: ?>
                                <?= (int)$row['balance'] ?>
                            <?php endif; ?>
                        </td>
                        <td><?= (int)$row['minimum_stock'] ?></td>
                        <td><?= h(substr($row['created_at'] ?? '', 0, 10)) ?></td>
                        <td><a class="btn btn-outline-secondary" href="?id=<?= (int)$row['id'] ?>">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
    </table></div>
<?php endif; ?>
<p>Page <?= $page ?> of <?= $pages ?>
    <?php if ($page > 1): ?><a href="?q=<?= urlencode($search) ?>&amp;attention=<?= (int)$attention ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?>
    <?php if ($page < $pages): ?><a href="?q=<?= urlencode($search) ?>&amp;attention=<?= (int)$attention ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?>
</p>
<?php endif; ?>
<?php if ($managing): ?>
    <h2 id="good-form"><?= $editing ? 'Edit good' : 'Add good' ?></h2>
    <?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
    <form method="post" class="w-100 form-panel workflow-form">
        <?= csrfField() ?>
        <label>Classification<select class="form-select" name="classification"><option value="">Unclassified</option><?php foreach (['Food','Non-food'] as $choice): ?><option <?= ($good['classification'] ?? posted('classification')) === $choice ? 'selected' : '' ?>><?= $choice ?></option><?php endforeach; ?></select></label>
        <label><input type="checkbox" name="track_expiry" value="yes" <?= !empty($good['track_expiry']) || posted('track_expiry') === 'yes' ? 'checked' : '' ?>> Track expiration by delivery batch</label>
        <label>Delivery expiry (tracked stock-in)<input type="date" class="form-control" name="expires_on"></label>
        <?php if ($editing && !empty($good['track_expiry'])):
            $batchList = $pdo->prepare("SELECT *, CASE WHEN expires_on IS NULL THEN 'Unknown expiry' WHEN expires_on<CURRENT_DATE THEN 'Expired' WHEN expires_on<=DATE_ADD(CURRENT_DATE,INTERVAL 30 DAY) THEN 'Due within 30 days' ELSE 'Within date' END AS warning FROM inventory_batches WHERE good_id=? AND remaining>0 ORDER BY expires_on,id");
            $batchList->execute([$id]); ?>
            <?php $batches = $batchList->fetchAll();
            foreach ($batches as $unknown): if ($unknown['expires_on'] === null): ?>
                <fieldset><legend>Reconcile physically checked stock</legend>
                <input type="hidden" name="unknown_batch" value="<?= (int)$unknown['id'] ?>">
                <label>Verified quantity (<?= (int)$unknown['remaining'] ?> unknown)<input class="form-control" name="verified_quantity" type="number" min="1"></label>
                <label>Verified expiry<input class="form-control" name="verified_expiry" type="date"></label>
                <button name="action" value="reconcile" class="btn btn-outline-secondary">Assign verified expiry</button></fieldset>
            <?php endif; endforeach; ?>
            <label>Stock-out batch for correction or disposal<select class="form-select" name="batch"><option value="">Earliest eligible expiry first</option>
            <?php foreach ($batches as $batch): ?><option value="<?= (int)$batch['id'] ?>"><?= h('#'.$batch['id'].' · '.$batch['expires_on'].' · '.$batch['warning'].' · '.$batch['remaining'].' remaining') ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <label class="d-block mb-2">Good name<input class="form-control" name="name" required maxlength="100" value="<?= h($good['name']) ?>"></label>
        <label class="d-block mb-2">Unit<select class="form-select" name="unit" required id="unit-select">
            <option value="">Choose a unit</option>
            <?php
            $selectedCustom = $good['unit'] !== '' && !in_array(catalogUnit($good['unit'], $units), $units, true);
            foreach ($units as $unit): ?><option value="<?= h($unit) ?>" <?= !$selectedCustom && catalogUnit($good['unit'],$units) === catalogUnit($unit,$units) ? 'selected' : '' ?>><?= h($unit) ?></option><?php endforeach; ?>
            <option value="other" <?= $selectedCustom ? 'selected' : '' ?>>Other</option>
        </select></label>
        <label class="d-block mb-3 <?= $selectedCustom ? '' : 'd-none' ?>" id="unit-other-label">Specify the unit<input class="form-control" name="unit_other" maxlength="40" value="<?= h($selectedCustom ? $good['unit'] : posted('unit_other')) ?>"></label>
        <script>
            const unitSelect = document.querySelector('#unit-select');
            const unitOtherLabel = document.querySelector('#unit-other-label');
            const unitOtherInput = unitOtherLabel.querySelector('input');
            function syncUnitOther() {
                const other = unitSelect.value === 'other';
                unitOtherLabel.classList.toggle('d-none', !other);
                unitOtherInput.required = other;
            }
            unitSelect.addEventListener('change', syncUnitOther);
            syncUnitOther();
        </script>
        <label class="d-block mb-3">Minimum stock<input class="form-control" type="number" min="0" max="1000000000" name="minimum_stock" required value="<?= h($good['minimum_stock']) ?>"></label>
        <?php if ($editing): ?>
            <fieldset><legend>Stock adjustment (optional)</legend>
                <p>Current balance: <?= (int)$good['balance'] ?> <?= h($good['unit']) ?></p>
                <label>Change<select name="direction" class="form-select"><option value="">No stock change</option>
                    <?php foreach (['Stock-in','Stock-out'] as $direction): ?><option <?= posted('direction') === $direction ? 'selected' : '' ?>><?= $direction ?></option><?php endforeach; ?>
                </select></label>
                <label>Quantity<input class="form-control" type="number" min="1" name="quantity" value="<?= h(posted('quantity')) ?>"></label>
                <label>Reason<input class="form-control" maxlength="200" name="reason" value="<?= h(posted('reason')) ?>"></label>
            </fieldset>
        <?php else: ?>
            <label class="d-block mb-3">Opening stock quantity<input class="form-control" type="number" min="0" max="1000000000" name="opening_quantity" required value="<?= h($good['opening_quantity']) ?>"></label>
            <p>Positive opening stock is saved as an initial stock-in movement. Use 0 when the good starts without stock.</p>
        <?php endif; ?>
        <button class="btn btn-primary">Save good</button>
        <a class="btn btn-outline-secondary" href="index.php">Cancel</a>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
