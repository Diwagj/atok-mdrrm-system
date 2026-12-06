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

if ($editing && isset($_GET['view'])) {
    $pageTitle = 'Member details';
    require __DIR__ . '/../includes/header.php';
    $details = [
        'Household role' => $member['representative'] ? 'Household head' : 'Member',
        'Date of birth' => $member['birth_date'],
        'Age' => memberAge($member['birth_date']),
        'Sex' => $member['sex'],
        'Civil status' => $member['civil_status'],
        'Mobile number' => $member['mobile'],
        'Assistance needs' => $member['assistance'],
        'Support notes' => $member['support_notes']
    ];
    ?>
    <h1 class="h4 text-break"><?= h($member['full_name']) ?></h1>
    <p class="text-break"><?= h($household['barangay'].' · '.$household['address']) ?></p>
    <section class="household-profile" data-live="member-details">
        <dl class="household-profile-grid">
            <?php foreach ($details as $label=>$value): ?>
                <div class="text-break">
                    <dt><?= h($label) ?></dt>
                    <dd><?= nl2br(h(trim($value ?? '') === '' ? 'Not recorded' : $value)) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>
    <?php if (!$embedMode): ?>
        <a class="btn btn-outline-secondary" href="view.php?id=<?= $id ?>">Return to household</a>
    <?php endif; ?>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$error = '';
$name = $member['full_name'];
$represent = false;
$needs = ['Senior citizen','Infant or young child','Pregnant','Lactating','Disability','Chronic illness','Bedridden','Special medical assistance','Other'];
$choices = ['sex'=>['Female','Male','Prefer not to say','Other'], 'civil_status'=>['Single','Married','Widowed','Separated','Other']];
$today = (new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim(posted('name'));
    $represent = posted('represent') === 'yes';

    foreach (['birth_date','mobile','sex','civil_status','support_notes'] as $field) {
        $member[$field] = trim(posted($field));
    }
    $member['assistance'] = implode(', ',array_intersect($needs,(array)($_POST['needs'] ?? [])));
    if ($member['birth_date'] !== '' && (!validDate($member['birth_date']) || $member['birth_date'] > $today || $member['birth_date'] < '1000-01-01')) {
        $error = 'Enter a valid birth date through today.';
    } elseif ($member['mobile'] !== '' && !validMobileNumber($member['mobile'])) {
        $error = 'Use 09 or +639 followed by nine digits.';
    } elseif (mb_strlen($member['support_notes']) > 300 || !in_array($member['sex'],array_merge([''],$choices['sex']),true) || !in_array($member['civil_status'],array_merge([''],$choices['civil_status']),true)) {
        $error = 'Check member details and keep notes within 300 characters.';
    } elseif ($name === '' || mb_strlen($name) > 100) {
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

            $query = $pdo->prepare('UPDATE household_members SET birth_date=?,sex=?,civil_status=?,mobile=?,assistance=?,support_notes=? WHERE id=? AND archived_at IS NULL');
            $query->execute([$member['birth_date'] ?: null,$member['sex'],$member['civil_status'],$member['mobile'],$member['assistance'],$member['support_notes'],$memberId]);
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
    <div class="row g-2 mb-3">
        <label class="col-md-6">Date of birth<input type="date" name="birth_date" class="form-control" max="<?= $today ?>" value="<?= h($member['birth_date'] ?? '') ?>"></label>
        <label class="col-md-6">Mobile number<input name="mobile" class="form-control" maxlength="13" value="<?= h($member['mobile'] ?? '') ?>"></label>
        <?php foreach ($choices as $field=>$values): ?>
            <label class="col-md-6"><?= ucfirst(str_replace('_',' ',$field)) ?><select class="form-select" name="<?= $field ?>">
                <option value="">Unknown</option>
                <?php foreach ($values as $option): ?><option <?= ($member[$field] ?? '') === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?>
            </select></label>
        <?php endforeach; ?>
    </div>
    <details class="mb-3"><summary>Assistance needs (staff only)</summary>
        <?php foreach ($needs as $need): ?>
            <label class="d-block"><input type="checkbox" name="needs[]" value="<?= $need ?>" <?= in_array($need,explode(', ',$member['assistance'] ?? '')) ? 'checked' : '' ?>> <?= $need ?></label>
        <?php endforeach; ?>
        <label class="d-block">Support notes<textarea class="form-control" maxlength="300" name="support_notes"><?= h($member['support_notes'] ?? '') ?></textarea></label>
    </details>
    <?php if ($member['representative']): ?>
        <p>This member is the household head.</p>
    <?php else: ?>
        <label class="d-block mb-3"><input type="checkbox" name="represent" value="yes" <?= $represent ? 'checked' : '' ?>> Select as household head</label>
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
