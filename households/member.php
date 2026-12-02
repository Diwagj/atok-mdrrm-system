<?php
// Membership and login access are separate. Restoring access does not reset a password.

require __DIR__ . '/household_function.php';
require_once __DIR__ . '/../includes/password.php';

$id = householdId();
$saving = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($saving) {
    $pdo->beginTransaction();
}
$household = findHousehold($id, $saving);
$editing = isset($_GET['member']);
$member = [
    'full_name' => '',
    'active' => 1,
    'age_at_registration' => null,
    'age_recorded_on' => null,
    'sex' => null,
    'representative' => null,
    'account_id' => null,
    'account_active' => null,
    'email' => ''
];

if ($editing) {
    $query = $pdo->prepare('SELECT m.*,r.member_id AS representative,a.id AS account_id,a.email,a.active AS account_active FROM household_members m
        LEFT JOIN household_representatives r ON r.member_id=m.id
        LEFT JOIN resident_enrollments e ON e.member_id=m.id
        LEFT JOIN accounts a ON a.id=e.account_id AND a.role=\'resident\' WHERE m.archived_at IS NULL AND m.household_id=? AND m.id=?' . ($saving ? ' FOR UPDATE' : ''));
    $query->execute([$id, filter_input(INPUT_GET, 'member', FILTER_VALIDATE_INT)]);
    $member = $query->fetch();

    if (!$member) {
        http_response_code(404);
        exit('Member not found in this household.');
    }
}
$member['email'] = $member['email'] ?? '';
$error = '';
$name = '';
$email = $member['email'];
$active = (bool) $member['active'];

if ($saving) {
    $accountAction = posted('action');
    if (in_array($accountAction, ['clear_representative', 'delete_member'], true)) {
        if (!$editing) {
            $error = 'Choose a saved member first.';
        } elseif ($accountAction === 'clear_representative') {
            $query = $pdo->prepare('DELETE FROM household_representatives WHERE household_id=? AND member_id=?');
            $query->execute([$id, $member['id']]);
            $pdo->commit();
            $_SESSION['notice'] = $query->rowCount() ? 'Representative cleared. The member remains registered.' : 'This member is no longer the representative.';
            go('households/view.php?id=' . $id);
        } else {
            $error = 'Archive the inactive member first. Permanent deletion is available under Archived records.';
        }
    } elseif (in_array($accountAction, ['reset_password', 'activate_account'], true)) {
        if (empty($member['account_id']) || !$member['active']) {
            $error = 'Choose an active member with a resident account.';
        } elseif ($accountAction === 'activate_account' && $member['account_active']) {
            $error = 'Resident access is already active.';
        } elseif ($accountAction === 'reset_password' && !$member['account_active']) {
            $error = 'Restore resident access before issuing a password reset.';
        } elseif (posted('verified') !== 'yes') {
            $error = 'Verify the resident’s identity before resetting their password.';
        } elseif ($accountAction === 'activate_account') {
            try {
                $query = $pdo->prepare(
                    "UPDATE accounts SET active=1,session_version=session_version+1 WHERE id=? AND role='resident' AND active=0"
                );
                $query->execute([$member['account_id']]);

                if ($query->rowCount() === 1) {
                    $pdo->commit();
                    $_SESSION['notice'] =
                        'Resident sign-in access restored. If they do not know their password, issue a separate reset.';
                    go('households/view.php?id=' . $id);
                }
                $error = 'The resident account changed. Reload this page and try again.';
            } catch (PDOException $exception) {
                $error = 'Account reactivation failed. Reload the page and try again.';
            }
        } else {
            try {
                $temporary = temporaryPassword();
                $query = $pdo->prepare(
                    'UPDATE accounts SET password_hash=?,must_change=1,session_version=session_version+1 WHERE id=? AND role=\'resident\' AND active=1'
                );
                $query->execute([password_hash($temporary, PASSWORD_DEFAULT), $member['account_id']]);

                if ($query->rowCount() !== 1) {
                    $error = 'The resident account changed. Reload this page and try again.';
                } else {
                    $pdo->commit();
                    $_SESSION['notice'] = [
                        'login_email' => $member['email'],
                        'temporary_password' => $temporary,
                        'password_reset' => true
                    ];
                    go('households/view.php?id=' . $id);
                }
            } catch (PDOException $exception) {
                $error = 'Password reset failed. Reload the page and try again.';
            }
        }
    } else {
        $name = trim(posted('name'));
        $email = trim(posted('email'));
        $active = posted('active') === 'yes';
        $represent = posted('represent') === 'yes';
        $ageInput = posted('age_at_registration');
        $age = $ageInput === ''
            ? null
            : filter_var($ageInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 120]]);
        $member['civil_status'] = trim(posted('civil_status'));
        $member['assistance_needs'] = trim(posted('assistance_needs'));
        $member['is_head'] = posted('is_head') === 'yes';
        $sex = posted('sex');
        $today = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));

        if ($name === '' || mb_strlen($name) > 100) {
            $error = 'Enter a member name of up to 100 characters.';
        } elseif ($member['is_head'] && !$active) {
            $error = 'Clear household head before marking this member inactive.';
        } elseif (mb_strlen($member['civil_status']) > 160 || mb_strlen($member['assistance_needs']) > 160) {
            $error = 'Keep member profile entries within 160 characters.';
        } elseif ($ageInput !== '' && !is_int($age)) {
            $error = 'Enter an age from 0 to 120, or leave it unknown.';
        } elseif (!in_array($sex, ['', 'Female', 'Male', 'Prefer not to say'], true)) {
            $error = 'Choose a listed sex value or leave it unknown.';
        } elseif (
            $member['account_id'] &&
            (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))
        ) {
            $error = 'Enter a valid login email address.';
        } elseif (!$active && ($member['representative'] || $represent)) {
            $error = 'Clear the representative assignment or select another active representative first.';
        } else {
            try {
                if ($editing) {
                    $memberId = $member['id'];
                    $ageRecordedOn = $age === null
                        ? null
                        : ($age === ($member['age_at_registration'] === null ? null : (int) $member['age_at_registration'])
                            ? $member['age_recorded_on']
                            : $today->format('Y-m-d'));
                    $query = $pdo->prepare(
                        'UPDATE household_members SET full_name=?,age_at_registration=?,age_recorded_on=?,sex=?,active=? WHERE id=? AND household_id=?'
                    );
                    $query->execute([$name, $age, $ageRecordedOn, $sex === '' ? null : $sex, (int) $active, $memberId, $id]);

                    if ($member['account_id']) {
                        if ($active) {
                            $query = $pdo->prepare(
                                'UPDATE accounts SET full_name=?,email=? WHERE id=? AND role=\'resident\''
                            );
                            $query->execute([$name, $email, $member['account_id']]);
                        } else {
                            $query = $pdo->prepare(
                                'UPDATE accounts SET full_name=?,email=?,active=0,session_version=session_version+1 WHERE id=? AND role=\'resident\''
                            );
                            $query->execute([$name, $email, $member['account_id']]);
                        }
                    }
                } else {
                    $query = $pdo->prepare(
                        'INSERT INTO household_members(household_id,full_name,age_at_registration,age_recorded_on,sex,active) VALUES(?,?,?,?,?,?)'
                    );
                    $query->execute([
                        $id,
                        $name,
                        $age,
                        $age === null ? null : $today->format('Y-m-d'),
                        $sex === '' ? null : $sex,
                        (int) $active
                    ]);
                    $memberId = $pdo->lastInsertId();
                }
                if ($member['is_head']) {
                    $query = $pdo->prepare('UPDATE household_members SET is_head=NULL WHERE household_id=? AND is_head=1');
                    $query->execute([$id]);
                }
                $query = $pdo->prepare('UPDATE household_members SET civil_status=?,assistance_needs=?,is_head=? WHERE household_id=? AND id=?');
                $query->execute([$member['civil_status'] ?: null, $member['assistance_needs'] ?: null, $member['is_head'] ? 1 : null, $id, $memberId]);
                if ($represent) {
                    $query = $pdo->prepare('INSERT INTO household_representatives(household_id,member_id) VALUES(?,?)
                        ON DUPLICATE KEY UPDATE member_id=?');
                    $query->execute([$id, $memberId, $memberId]);
                }
                $pdo->commit();

                if (!$active && !empty($member['account_id'])) {
                    $_SESSION['notice'] =
                        'Member marked inactive. Their linked account was deactivated; household, stay and distribution history remain.';
                } elseif ($active && !empty($member['account_id'])) {
                    $_SESSION['notice'] = !empty($member['account_active'])
                        ? 'Member saved and resident login email updated. Account access remains active.'
                        : 'Member saved and resident login email updated. Account access remains inactive until reactivated here.';
                }
                go('households/view.php?id=' . $id);
            } catch (PDOException $exception) {
                $error =
                    $exception->getCode() === '23000'
                        ? 'That login email is already used by another account.'
                        : 'Member could not be saved. Try again.';
            }
        }
    }
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($accountAction === '') {
        $member['full_name'] = $name;
        $member['email'] = $email;
        $member['active'] = $active;
        $member['age_at_registration'] = $ageInput === '' ? null : $ageInput;
        $member['sex'] = $sex;
    }
}

$pageTitle = $editing ? 'Manage member' : 'Add member';

require __DIR__ . '/../includes/header.php';
?>
<h1><?= h($pageTitle) ?></h1>
<p class="household-context"><?= h($household['barangay']) ?> · <?= h($household['address']) ?></p>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if ($editing && !empty($member['account_id'])): ?>
    <p class="household-guidance">Deactivating this member also deactivates their linked sign-in account. Their past stays and distributions remain on record. Reactivating the member does not reactivate account access.</p>
<?php endif; ?>
<div class="row g-3"><div class="<?= $editing && $member['account_id'] ? 'col-lg-6' : 'col-12' ?>">
<h2 class="h5">Member information</h2>
<form method="post" class="household-member-form form-panel workflow-form">
    <?= csrfField() ?>
    <label class="d-block mb-2">Full name<input class="form-control" name="name" maxlength="100" required value="<?= h($member['full_name']) ?>"></label>
    <div class="row g-2">
        <label class="col-md-6">Age when recorded (optional)
            <input class="form-control" type="number" name="age_at_registration" min="0" max="120" value="<?= h($member['age_at_registration'] ?? '') ?>">
            <span class="form-text"><?= $member['age_recorded_on'] ? 'Recorded on ' . h($member['age_recorded_on']) . '. Update only when verified.' : 'Leave blank if unknown.' ?></span>
        </label>
        <label class="col-md-6">Sex (optional)
            <select class="form-select" name="sex">
                <option value="">Not recorded</option>
                <?php foreach (['Female', 'Male', 'Prefer not to say'] as $option): ?>
                    <option value="<?= h($option) ?>" <?= ($member['sex'] ?? '') === $option ? 'selected' : '' ?>><?= h($option) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <?php if (!empty($member['account_id'])): ?>
        <label class="household-login-email d-block mb-2">Resident login email
            <input class="form-control" type="email" name="email" maxlength="254" required autocomplete="email" value="<?= h($member['email']) ?>">
        </label>
    <?php endif; ?>
    <label class="d-block mb-2"><input type="checkbox" name="active" value="yes" <?= $member['active'] ? 'checked' : '' ?>> Active member</label>
    <?php if ($member['representative']): ?>
        <p>Current representative. To replace, open another member and select them as representative.</p>
    <?php else: ?>
        <label class="d-block mb-3"><input type="checkbox" name="represent" value="yes"> Select as household representative</label>
    <?php endif; ?>
            <label class="d-block mb-2">Civil status
                <input class="form-control" name="civil_status" maxlength="160" value="<?= h($member['civil_status'] ?? '') ?>">
            </label>
            <label class="d-block mb-2">Assistance needed (record practical support only)
                <input class="form-control" name="assistance_needs" maxlength="160" value="<?= h($member['assistance_needs'] ?? '') ?>">
            </label>
    <label class="d-block mb-2"><input type="checkbox" name="is_head" value="yes" <?= !empty($member['is_head']) ? 'checked' : '' ?>> Household head (replaces any current head)</label>
    <button class="btn btn-primary">Save member</button>
    <a class="btn btn-outline-secondary" href="view.php?id=<?= $id ?>">Return to household</a>
</form>
<?php if ($editing && !$member['representative'] && !$member['active']): ?>
    <form method="post" class="form-panel mt-3">
        <?= csrfField() ?>
        <input type="hidden" name="type" value="household_members"><input type="hidden" name="return_list" value="1"><input type="hidden" name="return_query" value="id=<?= (int)$id ?>">
        <input type="hidden" name="id" value="<?= (int)$member['id'] ?>">
        <button class="btn btn-outline-secondary" formaction="../archived.php" name="action" value="archive" data-confirm="Archive this inactive member?">Archive member</button>
    </form>
<?php endif; ?>
<?php if ($editing && !empty($member['account_id'])): ?>
    </div><div class="col-lg-6">
    <section class="household-password-reset form-panel" aria-labelledby="password-reset-heading">
        <h2 class="h5" id="password-reset-heading">Resident password help</h2>
        <?php if (empty($member['account_active']) && !empty($member['active'])): ?>
            <p>This resident account is inactive. Verify the resident before restoring access. A password reset is a separate action.</p>
            <form method="post">
                <?= csrfField() ?>
                <label class="d-block mb-3"><input type="checkbox" name="verified" value="yes" required> I verified this resident’s identity.</label>
                <button class="btn btn-outline-primary" name="action" value="activate_account">Restore resident sign-in access</button>
            </form>
        <?php elseif (!empty($member['account_active']) && !empty($member['active'])): ?>
            <p>If the resident cannot sign in, verify their identity, then issue a temporary password. Their current sessions will be signed out and they must choose a new password at their next sign-in.</p>
            <form method="post">
                <?= csrfField() ?>
                <label class="d-block mb-3"><input type="checkbox" name="verified" value="yes" required> I verified this resident’s identity.</label>
                <button class="btn btn-outline-primary" name="action" value="reset_password">Issue temporary password</button>
            </form>
        <?php else: ?>
            <p>This household member is inactive. Mark the member active before managing resident sign-in access.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if ($editing && $member['representative']): ?>
    <form method="post" class="form-panel mt-3">
        <?= csrfField() ?>
        <p>Removing the assignment keeps this member in the household.</p>
        <button class="btn btn-outline-secondary" name="action" value="clear_representative">Remove representative</button>
    </form>
<?php endif; ?>
</div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
