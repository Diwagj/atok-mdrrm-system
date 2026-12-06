<?php
// Household members are registry entries; resident login accounts are managed separately.

require __DIR__ . '/household_function.php';

$id = householdId();
$household = findHousehold($id);
$editing = isset($_GET['member']);
$member = ['full_name' => '', 'representative' => null];

if ($editing) {
    $query = $pdo->prepare('SELECT m.*,r.member_id AS representative FROM household_members m
        LEFT JOIN household_representatives r ON r.member_id=m.id
        WHERE m.archived_at IS NULL AND m.household_id=? AND m.id=?');
    $query->execute([$id, filter_input(INPUT_GET, 'member', FILTER_VALIDATE_INT)]);
    $member = $query->fetch();
    if (!$member) {
        http_response_code(404);
        exit('Member not found in this household.');
    }
}

$error = '';
$name = $member['full_name'];
$represent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim(posted('name'));
    $represent = posted('represent') === 'yes';

    if ($name === '' || mb_strlen($name) > 100) {
        $error = 'Enter a member name of up to 100 characters.';
    } else {
        try {
            $pdo->beginTransaction();
            findHousehold($id, true);

            if ($editing) {
                $query = $pdo->prepare('UPDATE household_members SET full_name=? WHERE id=? AND household_id=? AND archived_at IS NULL');
                $query->execute([$name, $member['id'], $id]);
                $memberId = (int) $member['id'];
            } else {
                $query = $pdo->prepare('INSERT INTO household_members(household_id,full_name) VALUES(?,?)');
                $query->execute([$id, $name]);
                $memberId = (int) $pdo->lastInsertId();
            }

            if ($represent) {
                $query = $pdo->prepare('INSERT INTO household_representatives(household_id,member_id) VALUES(?,?)
                    ON DUPLICATE KEY UPDATE member_id=?');
                $query->execute([$id, $memberId, $memberId]);
            }

            $pdo->commit();
            go('households/view.php?id=' . $id);
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Member could not be saved. Refresh the household and try again.';
        }
    }
}

$pageTitle = $editing ? 'Edit household member' : 'Add household member';
require __DIR__ . '/../includes/header.php';
?>
<h1><?= h($pageTitle) ?></h1>
<p class="household-context"><?= h($household['barangay']) ?> · <?= h($household['address']) ?></p>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<form method="post" class="household-member-form form-panel workflow-form">
    <?= csrfField() ?>
    <label class="d-block mb-2">Full name
        <input class="form-control" name="name" maxlength="100" required value="<?= h($name) ?>">
    </label>
    <?php if ($member['representative']): ?>
        <p>This member is the household representative.</p>
    <?php else: ?>
        <label class="d-block mb-3"><input type="checkbox" name="represent" value="yes" <?= $represent ? 'checked' : '' ?>> Select as household representative</label>
    <?php endif; ?>
    <button class="btn btn-primary">Save member</button>
    <a class="btn btn-outline-secondary" href="view.php?id=<?= $id ?>">Return to household</a>
</form>
<?php if ($editing): ?>
    <form method="post" action="../archived.php" class="form-panel mt-3">
        <?= csrfField() ?>
        <input type="hidden" name="type" value="household_members">
        <input type="hidden" name="return_list" value="1">
        <input type="hidden" name="return_query" value="id=<?= $id ?>">
        <input type="hidden" name="id" value="<?= (int)$member['id'] ?>">
        <button class="btn btn-outline-secondary" name="action" value="archive" data-confirm="Archive this household member? Their account and operational history will be preserved.">Archive member</button>
    </form>
<?php endif; ?>
<p class="mt-3"><a href="../resident-accounts.php">Manage resident accounts separately</a></p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
