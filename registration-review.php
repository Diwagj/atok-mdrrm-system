<?php
require __DIR__ . '/includes/session.php';
requireRole('staff');
$pageTitle = 'Resident registration requests';
$id = filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();
        $q = $pdo->prepare('SELECT * FROM registration_requests WHERE id=? FOR UPDATE');
        $q->execute([$id]);
        $request = $q->fetch();
        if (!$request) throw new DomainException('This request has already been processed.');
        if (posted('action') === 'approve') {
            if (posted('verified') !== 'yes') throw new DomainException('Confirm identity, residency and ownership of the login email first.');
            $q = $pdo->prepare('SELECT m.id,m.full_name FROM household_members m JOIN households h ON h.id=m.household_id WHERE m.id=? AND h.barangay=? AND m.active=1 AND m.archived_at IS NULL AND h.archived_at IS NULL FOR UPDATE');
            $q->execute([posted('member'),$request['barangay']]);
            $member = $q->fetch();
            if (!$member) throw new DomainException('Choose an active member in the applicant’s barangay.');
            $pdo->prepare("INSERT INTO accounts(full_name,email,phone,password_hash,role,must_change) VALUES(?,?,?,?,'resident',0)")->execute([$member['full_name'],$request['email'],$request['phone'],$request['password_hash']]);
            $pdo->prepare('INSERT INTO resident_enrollments(member_id,account_id) VALUES(?,?)')->execute([$member['id'],$pdo->lastInsertId()]);
        } elseif (posted('action') !== 'decline' || posted('confirm') !== 'yes') {
            throw new DomainException('Confirm the decision first.');
        }
        $pdo->prepare('DELETE FROM registration_requests WHERE id=?')->execute([$id]);
        $pdo->commit();
        $_SESSION['registration_result'] = posted('action') === 'approve' ? 'Account approved. The resident can now sign in.' : 'Request declined.';
        go('registration-review.php');
    } catch (DomainException | PDOException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception instanceof DomainException ? $exception->getMessage() : 'Could not approve the request. Check whether the email or member already has an account.';
    }
}
require __DIR__ . '/includes/header.php';
?>
<h1>Resident registration requests</h1>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['registration_result'])): ?><p role="status"><?= h($_SESSION['registration_result']) ?></p><?php unset($_SESSION['registration_result']); endif; ?>
<?php if (!$id):
    $total = (int)$pdo->query('SELECT COUNT(*) FROM registration_requests')->fetchColumn();
    [$page,$offset,$pages] = pageWindow($total,(int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT));
    $requests = $pdo->query("SELECT id,full_name,barangay,requested_at FROM registration_requests ORDER BY id LIMIT 10 OFFSET $offset");
?>
<p><?= $total ?> awaiting review</p>
<?php foreach ($requests as $item): ?>
<p><?= h($item['full_name'].' · '.$item['barangay'].' · '.$item['requested_at']) ?> <a class="btn btn-outline-primary" href="?id=<?= (int)$item['id'] ?>">Review request</a></p>
<?php endforeach; ?>
<?php if ($page>1): ?><a href="?page=<?= $page-1 ?>">Previous</a><?php endif; ?>
<?php if ($page<$pages): ?><a href="?page=<?= $page+1 ?>">Next</a><?php endif; ?>
<?php else:
    $q = $pdo->prepare('SELECT full_name,barangay,email,phone FROM registration_requests WHERE id=?');
    $q->execute([$id]);
    $item = $q->fetch();
    if ($item):
        $q = $pdo->prepare('SELECT m.id,m.full_name,h.address FROM household_members m JOIN households h ON h.id=m.household_id LEFT JOIN resident_enrollments e ON e.member_id=m.id WHERE h.barangay=? AND m.active=1 AND m.archived_at IS NULL AND h.archived_at IS NULL AND e.member_id IS NULL ORDER BY m.full_name,h.address');
        $q->execute([$item['barangay']]);
?>
<h2><?= h($item['full_name']) ?></h2><p><?= h(implode(' · ',[$item['barangay'],$item['email'],$item['phone']])) ?></p>
<form method="post" class="form-panel"><?= csrfField() ?>
<label>Household member<select class="form-select" required name="member"><option value="">Choose the verified member</option>
<?php foreach ($q as $m): ?><option value="<?= (int)$m['id'] ?>"><?= h($m['full_name'].' · '.$m['address']) ?></option><?php endforeach; ?></select></label>
<label class="d-block my-3"><input type="checkbox" required name="verified" value="yes"> I verified this person’s identity, residency and ownership of the requested email.</label>
<button class="btn btn-primary" name="action" value="approve">Approve resident account</button></form>
<details><summary>Decline request</summary><form method="post"><?= csrfField() ?><label><input type="checkbox" required name="confirm" value="yes"> Discard this request</label>
<button class="btn btn-outline-danger" name="action" value="decline" data-confirm="Decline this registration request?">Confirm decline</button></form></details>
<?php else: ?><p>Request no longer pending.</p><?php endif; ?>
<a href="registration-review.php">Return to requests</a>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
