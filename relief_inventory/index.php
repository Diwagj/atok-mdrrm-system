<?php
// Record a positive opening balance as the first stock movement.

require __DIR__ . '/../includes/session.php';

$user = requireRole('staff');
require_once __DIR__.'/batches.php';
$pdo->exec("SET time_zone = '+08:00'");
$today = (new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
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
    $good['category'] = posted('category') ?: 'Unclassified';
    $good['tracks_expiry'] = posted('tracked') === 'yes' ? 1 : 0;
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
            if (!in_array($good['category'],['Food','Non-food','Unclassified'],true)) throw new DomainException('Choose a valid category.');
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
                $query = $pdo->prepare('SELECT unit,balance,tracks_expiry FROM relief_goods WHERE archived_at IS NULL AND id=? FOR UPDATE');
                $query->execute([$id]);
                $locked = $query->fetch();

                if (!$locked) { throw new DomainException('Restore this good before editing.'); }
                if ($locked['unit'] !== $good['unit']) {
                    $query = $pdo->prepare('SELECT id FROM stock_movements WHERE good_id=? LIMIT 1');
                    $query->execute([$id]);

                    if ($query->fetchColumn()) {
                        throw new DomainException(
                            'This unit has recorded movements. Register a separate good for the new unit.'
                        );
                    }
                }
                $query = $pdo->prepare('UPDATE relief_goods SET name=?,unit=?,minimum_stock=? WHERE id=?');
                $query->execute([$good['name'], $good['unit'], $minimum, $id]);
                if ($locked['balance'] && $locked['tracks_expiry'] && !$good['tracks_expiry']) {
                    throw new DomainException('Keep expiry tracking enabled while stock remains.');
                }
                if ($locked['balance'] && !$locked['tracks_expiry'] && $good['tracks_expiry']) {
                    $verified = posted('existing_expiry');
                    if (!validDate($verified)) throw new DomainException('Verify the existing stock expiry first.');
                    $pdo->prepare('UPDATE relief_batches SET expires_on=? WHERE good_id=? AND remaining>0 AND expires_on IS NULL')->execute([$verified,$id]);
                }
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
                    recordBatch($pdo,$id,$pdo->lastInsertId(),$direction,$quantity,$today,$good['tracks_expiry']);
                }
                $pdo->prepare('UPDATE relief_goods SET category=?, tracks_expiry=? WHERE id=?')->execute([$good['category'],$good['tracks_expiry'],$id]);
                $pdo->commit();
            } else {
                $query = $pdo->prepare(
                    'INSERT INTO relief_goods(name,unit,minimum_stock,balance) VALUES(?,?,?,?)'
                );
                $query->execute([$good['name'], $good['unit'], $minimum, $opening]);

                $id = $pdo->lastInsertId();
                if ($opening > 0) {
                    $query = $pdo->prepare("INSERT INTO stock_movements(good_id,direction,quantity,movement_date,reason,recorded_by)
                        VALUES(?,'Stock-in',?,CURRENT_DATE,'Opening stock',?)");
                    $query->execute([$id, $opening, $user['id']]);
                    recordBatch($pdo,$id,$pdo->lastInsertId(),'Stock-in',$opening,$today,$good['tracks_expiry']);
                }
                $pdo->prepare('UPDATE relief_goods SET category=?, tracks_expiry=? WHERE id=?')->execute([$good['category'],$good['tracks_expiry'],$id]);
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

    // Physical stock includes expired batches until staff record disposal.
    $usable = '(SELECT COALESCE(SUM(remaining),0) FROM relief_batches b WHERE b.good_id=relief_goods.id
        AND (b.expires_on >= CURRENT_DATE OR (b.expires_on IS NULL AND relief_goods.tracks_expiry=0)))';
    if ($attention) {
        $where .= ' AND '.$usable.' <= minimum_stock';
    }
    $query = $pdo->prepare('SELECT COUNT(*) FROM relief_goods' . $where);
    $query->execute([$term,$term]);
    $total = (int)$query->fetchColumn();
    [$page, $offset, $pages] = pageWindow($total, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));
    $printList = isset($_GET['list_pdf']);
    $query = $pdo->prepare('SELECT *, '.$usable.' AS usable FROM relief_goods' . $where . ' ORDER BY name,unit,id' . ($printList ? '' : " LIMIT 10 OFFSET $offset"));
    $query->execute([$term,$term]);
    if ($printList) {
        require_once __DIR__ . '/../includes/report_pdf.php';
        $rows = [];
        $low = 0;
        $empty = 0;
        foreach ($query as $good) {
            $status = 'In stock';
            if ((int)$good['usable'] === 0) {
                $status = 'Out of stock';
                $empty++;
            } elseif ($good['usable'] <= $good['minimum_stock']) {
                $status = 'Low stock';
                $low++;
            }
            $rows[] = [$good['name'], $good['unit'], $status === 'In stock' ? $good['usable'] : $status, $good['minimum_stock']];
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
<p class="d-flex flex-wrap gap-2">
    <a class="btn btn-primary" href="?action=add">Add good</a>
    <a class="btn btn-outline-secondary" href="movements.php">Relief history</a>
</p>
<?php if (!$managing): ?>
<form method="get" class="my-3 filter-panel" data-search-results="inventory-list">
    <?php if ($attention): ?><input type="hidden" name="attention" value="1"><p>Out of stock or at minimum stock. <a href="index.php">Show all goods</a></p><?php endif; ?>
    <label>Search name or unit<input class="form-control" name="q" value="<?= h($search) ?>"></label>
    <button class="btn btn-outline-secondary">Search</button>
    <button class="btn btn-outline-secondary" name="list_pdf" value="1" formtarget="_blank">Print filtered list (PDF)</button>
</form>
<div data-live="inventory-list">
<?php if ($attention): ?><p class="results-summary"><?= $total ?> goods needing attention</p><?php else: ?><p class="results-summary"><?= $total ?> goods in inventory</p><?php endif; ?>
<?php if (!$total): ?><p class="empty-state">No goods match this search and stock filter.</p><?php else: ?>
    <?php $archiveType = 'relief_goods'; require __DIR__ . '/../includes/archive_selection.php'; ?>
<div class="table-responsive"><table class="table">
            <thead><tr><th>Select</th><th>Good</th><th>Unit</th><th>Available</th><th>Minimum</th><th>Recorded</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($query as $row): ?>
                    <tr>
                        <td><input type="checkbox" form="record-selection" name="ids[]" aria-label="Select record <?= (int)$row['id'] ?>" value="<?= (int)$row['id'] ?>"></td><td><?= h($row['name']) ?>
                        <small class="d-block"><?= h($row['category'] ?? 'Unclassified') ?></small>
                        <?php $alerts=$pdo->prepare('SELECT expires_on,remaining FROM relief_batches WHERE good_id=? AND remaining>0 AND expires_on <= DATE_ADD(CURRENT_DATE, INTERVAL 30 DAY) ORDER BY expires_on');
                        $alerts->execute([$row['id']]);
                        foreach ($alerts as $batch): ?>
                            <strong class="d-block text-danger"><?= $batch['expires_on'] < $today ? 'Expired' : 'Expiring soon' ?> · <?= h($batch['expires_on'].' · '.$batch['remaining'].' '.$row['unit']) ?></strong>
                        <?php endforeach; ?></td><td><?= h($row['unit']) ?></td>
                        <td>
                            <?php if ((int)$row['usable'] === 0): ?>
                                <span class="status-badge status-out">Out of stock</span>
                            <?php elseif ($row['usable'] <= $row['minimum_stock']): ?>
                                <span class="status-badge status-low stock-badge">Low stock</span>
                            <?php else: ?>
                                <?= (int)$row['usable'] ?>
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
</div>
<?php endif; ?>
<?php if ($managing): ?>
    <h2 id="good-form"><?= $editing ? 'Edit good' : 'Add good' ?></h2>
    <?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
    <form method="post" class="w-100 form-panel workflow-form">
        <?= csrfField() ?>
        <label>Classification<select class="form-select" name="category">
            <?php foreach (['Unclassified','Food','Non-food'] as $category): ?>
                <option <?= ($good['category'] ?? '') === $category ? 'selected' : '' ?>><?= $category ?></option>
            <?php endforeach; ?>
        </select></label>
        <label class="d-block my-2"><input type="checkbox" name="tracked" value="yes" <?= !empty($good['tracks_expiry']) ? 'checked' : '' ?>> Track expiry per delivery</label>
        <?php if ($editing && $good['balance']): ?>
            <details class="mb-2"><summary>Existing batches and expiry</summary>
                <?php $batches=$pdo->prepare('SELECT * FROM relief_batches WHERE good_id=? AND remaining>0 ORDER BY expires_on');
                $batches->execute([$id]);
                foreach ($batches as $batch): ?>
                    <p><?= h($batch['source'].' · '.($batch['received_on'] ?? 'Earlier stock').' · '.$batch['remaining'].' remaining · '.($batch['expires_on'] ?? 'Expiry unknown')) ?></p>
                <?php endforeach; ?>
                <label>Enabling tracking? Enter one verified expiry only if all existing units share it. Reconcile mixed dates separately.<input class="form-control" type="date" name="existing_expiry" value="<?= h(posted('existing_expiry')) ?>"></label>
                <label><input type="checkbox" name="dispose" value="yes"> Stock-out for expired disposal only</label>
            </details>
        <?php endif; ?>
        <?php require __DIR__.'/delivery_fields.php'; ?>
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
