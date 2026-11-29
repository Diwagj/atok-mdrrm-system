<?php
require __DIR__ . '/includes/session.php';
$user = requireRole('staff');

if (isset($_GET['pdf'])) {
    $query = $pdo->prepare('SELECT document FROM history_copies WHERE id=?');
    $query->execute([filter_input(INPUT_GET, 'pdf', FILTER_VALIDATE_INT)]);
    $document = $query->fetchColumn();
    if ($document === false) {
        http_response_code(404);
        exit('Archived copy not found.');
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="archived-copy.pdf"');
    echo $document;
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (posted('action') === 'delete') {
            if (posted('confirm') !== 'yes') {
                throw new DomainException('Confirm deletion of this PDF copy.');
            }
            $query = $pdo->prepare('DELETE FROM history_copies WHERE id=?');
            $query->execute([filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT)]);
            if (!$query->rowCount()) {
                throw new DomainException('This copy has already been removed.');
            }
            $_SESSION['copy_message'] = 'Archived copy deleted.';
        } else {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $type = posted('kind');
            $sources = [
                'response' => ['Response action', 'SELECT a.incident_id AS Incident,a.recorded_at AS Recorded,a.action_taken AS Action,a.incident_status AS Status,t.name AS Team,a.remarks AS Remarks,u.full_name AS Staff FROM response_actions a LEFT JOIN response_teams t ON t.id=a.team_id JOIN accounts u ON u.id=a.staff_id WHERE a.id=?'],
                'stay' => ['Evacuation stay', 'SELECT c.name AS Center,c.barangay AS Barangay,COALESCE(m.full_name,w.name) AS Evacuee,s.arrived_at AS Arrived,COALESCE(CAST(s.left_at AS CHAR),"Currently staying") AS Checkout FROM evacuation_stays s JOIN evacuation_centers c ON c.id=s.center_id LEFT JOIN household_members m ON m.id=s.member_id LEFT JOIN evacuation_walkins w ON w.id=s.walkin_id WHERE s.id=?'],
                'movement' => ['Stock movement', 'SELECT g.name AS Good,m.direction AS Movement,m.quantity AS Quantity,g.unit AS Unit,m.movement_date AS Date,m.reason AS Reason,u.full_name AS Staff FROM stock_movements m JOIN relief_goods g ON g.id=m.good_id JOIN accounts u ON u.id=m.recorded_by WHERE m.id=?'],
                'receipt' => ['Relief receipt', 'SELECT d.distributed_at AS Issued,d.barangay_at_issue AS Barangay,h.address AS Household,d.receiver AS Receiver,u.full_name AS Staff FROM relief_distributions d JOIN households h ON h.id=d.household_id JOIN accounts u ON u.id=d.staff_id WHERE d.id=?']
            ];
            if (posted('action') !== 'save' || !isset($sources[$type]) || !$id) {
                throw new DomainException('Choose a history entry.');
            }
            [$label, $sql] = $sources[$type];
            $pdo->beginTransaction();
            $query = $pdo->prepare($sql);
            $query->execute([$id]);
            $record = $query->fetch();
            if (!$record) {
                throw new DomainException('History entry not found.');
            }
            $title = $label . ' #' . $id;
            require_once __DIR__ . '/includes/report_pdf.php';
            $pdf = startOfficeReport($title);
            foreach ($record as $field => $value) {
                $pdf->lineText($field . ': ' . ($value ?? 'Not recorded'));
            }
            if ($type === 'receipt') {
                $query = $pdo->prepare('SELECT g.name,i.quantity,g.unit FROM distribution_items i JOIN relief_goods g ON g.id=i.good_id WHERE i.distribution_id=? ORDER BY g.name');
                $query->execute([$id]);
                $pdf->table(['Good', 'Quantity', 'Unit'], $query->fetchAll(PDO::FETCH_NUM), [96,35,45]);
            }
            $query = $pdo->prepare('INSERT INTO history_copies(title,saved_by,document) VALUES(?,?,?)');
            $query->execute([$title, $user['id'], $pdf->Output('S')]);
            $pdo->commit();
            $_SESSION['copy_message'] = 'Printable history copy saved.';
        }
        go('history_copies.php');
    } catch (DomainException | PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception instanceof DomainException ? $exception->getMessage() : 'Could not update the archive.';
    }
}
$total = (int)$pdo->query('SELECT COUNT(*) FROM history_copies')->fetchColumn();
[$page,$offset,$pages] = pageWindow($total, (int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT));
$query = $pdo->query("SELECT c.id,c.title,c.saved_at,a.full_name FROM history_copies c JOIN accounts a ON a.id=c.saved_by ORDER BY c.id DESC LIMIT 10 OFFSET $offset");
$pageTitle = 'Archived history copies';
require __DIR__ . '/includes/header.php';
?>
<h1>Archived history copies</h1>
<p>Each PDF shows the record as it appeared when staff saved the copy.</p>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['copy_message'])): ?><p role="status"><?= h($_SESSION['copy_message']) ?></p><?php unset($_SESSION['copy_message']); endif; ?>
<?php if (!$total): ?><p>No copies saved yet. Choose Archive PDF copy on a history entry.</p><?php endif; ?>
<?php foreach ($query as $copy): ?>
    <section class="content-card p-3 mb-2">
        <h2 class="h5"><?= h($copy['title']) ?></h2>
        <p><?= h($copy['saved_at'].' · '.$copy['full_name']) ?></p>
        <a class="btn btn-outline-primary" href="?pdf=<?= (int)$copy['id'] ?>">Open / print PDF</a>
        <form method="post" class="mt-2">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$copy['id'] ?>">
            <label><input type="checkbox" name="confirm" value="yes" required> Confirm permanent deletion of this copy</label>
            <button class="btn btn-outline-danger btn-sm" name="action" value="delete">Delete copy</button>
        </form>
    </section>
<?php endforeach; ?>
<?php if ($page>1): ?><a href="?page=<?= $page-1 ?>">Previous</a><?php endif; ?>
<?php if ($page<$pages): ?><a href="?page=<?= $page+1 ?>">Next</a><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
