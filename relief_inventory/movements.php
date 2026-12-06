<?php
// Corrections add a movement so the original ledger entry stays available.

require __DIR__ . '/../includes/session.php';

$user = requireRole('staff');
$today = $pdo->query('SELECT CURRENT_DATE')->fetchColumn();
$adding = ($_GET['action'] ?? '') === 'add';
$correcting = ($_GET['action'] ?? '') === 'correct';
if ($correcting) { go('relief_inventory/movements.php'); }
$movementId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$sourceMovement = null;

if (isset($_GET['pdf'])) {
    $query = $pdo->prepare("SELECT m.*,g.name,g.unit,a.full_name AS encoder,
            EXISTS(SELECT 1 FROM stock_movements c WHERE c.corrects_movement_id=m.id) AS corrected,
            EXISTS(SELECT 1 FROM distribution_items i WHERE i.movement_id=m.id) AS distributed
        FROM stock_movements m JOIN relief_good_labels g ON g.id=m.good_id JOIN accounts_history_labels a ON a.id=m.recorded_by WHERE m.id=?");
    $query->execute([$movementId]);
    $sourceMovement = $query->fetch();

    if (!$sourceMovement) {
        http_response_code(404);
        exit('Movement not found.');
    }
}
if (isset($_GET['pdf'])) {
    require_once __DIR__ . '/../includes/report_pdf.php';
    $pdf = startOfficeReport('Relief stock movement');
    $pdf->fields(['Good'=>$sourceMovement['name'], 'Movement'=>$sourceMovement['direction'],
        'Quantity'=>$sourceMovement['quantity'].' '.$sourceMovement['unit'], 'Date'=>$sourceMovement['movement_date'],
        'Reason'=>$sourceMovement['reason'], 'Recorded by'=>$sourceMovement['encoder']]);
    $pdf->Output('I','stock-movement-'.$movementId.'.pdf');
    exit;
}
$date = $today;
$direction = $_SERVER['REQUEST_METHOD'] === 'POST' ? posted('direction') : (isset($_GET['issue']) ? 'Stock-out' : 'Stock-in');
$reason = trim(posted('reason'));
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $date = posted('movement_date');
    $quantity = filter_var(posted('quantity'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 1000000000]
    ]);
    $goodId = filter_var(posted('good'), FILTER_VALIDATE_INT);

    if (!$quantity || !$goodId || !in_array($direction, ['Stock-in', 'Stock-out'], true)) {
        $error = 'Choose a good, movement type and positive whole quantity.';
    } elseif (!validDate($date) || $date < '1000-01-01' || $date > $today) {
        $error = 'Enter a valid movement date on or before today.';
    } elseif ($reason === '' || mb_strlen($reason) > 255) {
        $error = 'Enter a reason of up to 255 characters.';
    } else {
        try {
            $pdo->beginTransaction();
            $query = $pdo->prepare('SELECT balance,tracks_expiry FROM relief_goods WHERE archived_at IS NULL AND id=? FOR UPDATE');
            $query->execute([$goodId]);
            $locked = $query->fetch();
            $balance = $locked['balance'] ?? false;

            if ($balance === false) {
                throw new DomainException('Good not found.');
            }
            if ($direction === 'Stock-out') {
                if ($quantity > $balance) {
                    throw new DomainException('Insufficient stock. No movement was recorded.');
                }
                $balance -= $quantity;
            } else {
                $balance += $quantity;
            }
            if ($balance > 1000000000) {
                throw new DomainException('The movement would exceed the supported inventory limit.');
            }
            $query = $pdo->prepare('UPDATE relief_goods SET balance=? WHERE id=?');
            $query->execute([$balance, $goodId]);
            $query = $pdo->prepare(
                'INSERT INTO stock_movements(good_id,direction,quantity,movement_date,reason,recorded_by) VALUES(?,?,?,?,?,?)'
            );
            $query->execute([$goodId, $direction, $quantity, $date, $reason, $user['id']]);
            require_once __DIR__.'/batches.php';
            recordBatch($pdo,$goodId,$pdo->lastInsertId(),$direction,$quantity,$date,$locked['tracks_expiry']);
            $pdo->commit();
            $_SESSION['inventory_notice'] = 'Movement recorded. Available stock: ' . $balance . '.';
            go('relief_inventory/movements.php');
        } catch (DomainException | PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error =
                $exception instanceof DomainException
                    ? $exception->getMessage()
                    : 'Could not record this movement. Check the quantity and retry.';
        }
    }
}

$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$term = searchPattern($search);
$from = " FROM stock_movements m JOIN relief_good_labels g ON g.id=m.good_id JOIN accounts_history_labels a ON a.id=m.recorded_by
    WHERE m.history_archived_at IS NULL AND (g.name LIKE ? ESCAPE '!' OR m.reason LIKE ? ESCAPE '!' OR a.full_name LIKE ? ESCAPE '!' OR m.direction LIKE ? ESCAPE '!')";
$args = [$term,$term,$term,$term];
if (isset($_GET['history_pdf'])) {
    require_once __DIR__ . '/../includes/report_pdf.php';
    $query = $pdo->prepare('SELECT m.movement_date,g.name,m.direction,CONCAT(m.quantity," ",g.unit),m.reason,a.full_name' . $from . ' ORDER BY m.movement_date DESC,m.id DESC');
    $query->execute($args);
    printHistoryList('Relief history', 'Search: '.($search ?: 'All movements'), ['Date','Good','Movement','Quantity','Reason','Staff'], $query->fetchAll(PDO::FETCH_NUM), [22,32,23,24,45,30]);
}
$pageTitle = 'Relief history';

require __DIR__ . '/../includes/header.php';
?>
<h1>Relief history</h1>
<a class="btn btn-outline-secondary" href="index.php">Return to municipal inventory</a>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['inventory_notice'])): ?><p role="status"><?= h($_SESSION['inventory_notice']) ?></p><?php unset($_SESSION['inventory_notice']); endif; ?>
    <?php if ($adding): ?>
        <form method="post" action="?action=add" class="w-100 my-3 form-panel workflow-form">
            <?= csrfField() ?>
            <label class="d-block mb-2">Good and unit<select class="form-select" name="good" required>
                    <option value="">Select good</option>
                    <?php foreach ($pdo->query('SELECT id,name,unit,balance FROM relief_goods WHERE archived_at IS NULL ORDER BY name,unit') as $row): ?>
                        <option value="<?= (int)$row['id'] ?>" <?= posted('good') === (string)$row['id'] ? 'selected' : '' ?>><?= h($row['name'].' · '.$row['unit'].' · '.$row['balance'].' available') ?></option>
                    <?php endforeach; ?>
            </select></label>
            <p>Issuing goods to a household? <a href="../relief_distribution.php?action=distribute">Record a distribution</a> to deduct stock and create its receipt together.</p>
            <label class="d-block mb-2">Movement<select class="form-select" name="direction" required>
                    <option value="">Choose type</option><option <?= $direction === 'Stock-in' ? 'selected' : '' ?>>Stock-in</option><option <?= $direction === 'Stock-out' ? 'selected' : '' ?>>Stock-out</option>
            </select></label>
            <label class="d-block mb-2">Quantity<input class="form-control" type="number" min="1" max="1000000000" required name="quantity" value="<?= h(posted('quantity')) ?>"></label>
            <?php require __DIR__.'/delivery_fields.php'; ?>
            <label class="d-block mb-2">Movement date<input class="form-control" type="date" required name="movement_date" max="<?= $today ?>" value="<?= h($date) ?>"></label>
            <label class="d-block mb-3">Reason<input class="form-control" name="reason" maxlength="255" required value="<?= h($reason) ?>"></label>
            <button class="btn btn-primary">Record movement</button>
            <a class="btn btn-outline-secondary" href="movements.php">Cancel</a>
        </form>
    <?php else: ?>
        <h2 id="history">Stock movements</h2><a class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener" href="?<?= h(http_build_query(['history_pdf'=>1,'q'=>$search])) ?>">Print history PDF</a>
<?php
$query = $pdo->prepare('SELECT COUNT(*)' . $from);
$query->execute($args);
$total = (int)$query->fetchColumn();
[$page, $offset, $pages] = pageWindow(
    $total,
    (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)
);
$query = $pdo->prepare('SELECT m.*,g.name,g.unit,a.full_name,
        EXISTS(SELECT 1 FROM stock_movements c WHERE c.corrects_movement_id=m.id) AS corrected,
        EXISTS(SELECT 1 FROM distribution_items i WHERE i.movement_id=m.id) AS distributed' . $from . " ORDER BY m.movement_date DESC,m.id DESC LIMIT 10 OFFSET $offset");
$query->execute($args);
?>
        <form method="get" action="#history" class="mb-2" data-search-results="stock-movement-list">
            <label>Find by good, reason, type or staff<input class="form-control" name="q" value="<?= h($search) ?>"></label>
            <button class="btn btn-outline-secondary">Search history</button>
        </form>
        <div data-live="stock-movement-list">
        <p class="results-summary"><?= $total ?> matching stock movements</p>
        <?php if (!$total): ?><p class="empty-state">No stock movements match this search.</p><?php else: ?>
        <?php $archiveType = 'stock_movements'; require __DIR__ . '/../includes/archive_selection.php'; ?>
<div class="table-responsive"><table class="table log-table">
                <thead><tr><th>Select</th><th>Date</th><th>Good</th><th>Movement</th><th>Quantity</th><th>Reason</th><th>Recorded by</th></tr></thead>
                <tbody>
                    <?php foreach ($query as $row): ?>
                        <tr>
                            <td><input type="checkbox" form="record-selection" name="ids[]" aria-label="Select record <?= (int)$row['id'] ?>" value="<?= (int)$row['id'] ?>"></td><td><?= h($row['movement_date']) ?></td><td><?= h($row['name']) ?></td>
                            <td><?= h($row['direction']) ?></td><td><?= h($row['quantity'].' '.$row['unit']) ?></td>
                            <td><?= h($row['reason']) ?></td><td><?= h($row['full_name']) ?></td>

                        </tr>
                    <?php endforeach; ?>
                </tbody>
        </table></div>
        <p>Page <?= $page ?> of <?= $pages ?>
            <?php if ($page > 1): ?><a href="?q=<?= urlencode($search) ?>&amp;page=<?= $page-1 ?>#history">Previous</a><?php endif; ?>
            <?php if ($page < $pages): ?><a href="?q=<?= urlencode($search) ?>&amp;page=<?= $page+1 ?>#history">Next</a><?php endif; ?>
        </p>
        <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php require __DIR__ . '/../includes/footer.php'; ?>
