<?php
// Staff-side accounts: administrators, staff, responders and officials.
// Only a System Administrator can open this page. Every change is written to the activity log.

require __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/password.php';
require_once __DIR__ . '/includes/notify.php';

$user = requirePermission('accounts.manage');
$error = '';
$adding = ($_GET['action'] ?? '') === 'add';
$editingAccount = ($_GET['action'] ?? '') === 'edit';
$confirmingDeactivation = ($_GET['action'] ?? '') === 'deactivate';
$target = null;
$rolesSql = "'" . implode("','", STAFF_SIDE_ROLES) . "'";

if ($confirmingDeactivation || $editingAccount) {
    $targetId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $query = $pdo->prepare("SELECT id,full_name,email,role,can_respond,active FROM accounts WHERE id=? AND role IN ($rolesSql)");
    $query->execute([$targetId]);
    $target = $query->fetch();

    if (!$target || ($confirmingDeactivation && !$target['active'])) {
        http_response_code(404);
        exit('Account not found.');
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = posted('action');
    $afterCommit = null;

    try {
        $pdo->beginTransaction();
        // Lock these rows first so two requests cannot remove the last administrator at the same time.
        $accounts = $pdo
            ->query("SELECT id, role, active, session_version FROM accounts WHERE role IN ($rolesSql) ORDER BY id FOR UPDATE")
            ->fetchAll(PDO::FETCH_UNIQUE);
        $activeAdmins = count(array_filter($accounts, static fn (array $a): bool => $a['role'] === 'admin' && $a['active']));

        if (
            empty($accounts[$user['id']]['active']) ||
            (int) $accounts[$user['id']]['session_version'] !== (int) $_SESSION['version']
        ) {
            throw new DomainException('Sign in again.');
        }
        if (in_array($action, ['create', 'edit'], true)) {
            $name = trim(posted('name'));
            $email = trim(posted('email'));
            $role = posted('role');
            $canRespond = $role === 'staff' && posted('can_respond') === 'yes' ? 1 : 0;

            if ($name === '' || mb_strlen($name) > 100 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new DomainException('Enter a name and a valid email.');
            }
            if (!in_array($role, STAFF_SIDE_ROLES, true)) {
                throw new DomainException('Choose a role from the list.');
            }
        }
        if ($action === 'create') {
            $temporary = temporaryPassword();
            $temporaryEmail = $email;
            $query = $pdo->prepare(
                'INSERT INTO accounts(full_name,email,password_hash,role,can_respond,must_change) VALUES(?,?,?,?,?,1)'
            );
            $query->execute([$name, $email, password_hash($temporary, PASSWORD_DEFAULT), $role, $canRespond]);
            $afterCommit = ['account.created', $name . ' · ' . roleLabel($role)];
        } else {
            $query = $pdo->prepare('SELECT * FROM accounts WHERE id=? FOR UPDATE');
            $query->execute([posted('id')]);
            $row = $query->fetch();

            if (!$row || !in_array($row['role'], STAFF_SIDE_ROLES, true)) {
                throw new DomainException('Manage resident accounts from their household record.');
            }
            if ($action === 'edit') {
                $roleChanged = $role !== $row['role'];

                if ($roleChanged && $row['id'] == $user['id']) {
                    throw new DomainException('You cannot change your own role. Ask another administrator.');
                }
                if ($roleChanged && $row['role'] === 'admin' && $row['active'] && $activeAdmins <= 1) {
                    throw new DomainException('Keep at least one active System Administrator.');
                }
                $query = $pdo->prepare(
                    'UPDATE accounts SET full_name=?,email=?,role=?,can_respond=?,session_version=session_version+? WHERE id=?'
                );
                $query->execute([$name, $email, $role, $canRespond, $roleChanged ? 1 : 0, $row['id']]);

                // Someone who can no longer respond must leave every team.
                if (!($role === 'responder' || ($role === 'staff' && $canRespond))) {
                    $query = $pdo->prepare('DELETE FROM team_members WHERE account_id=?');
                    $query->execute([$row['id']]);
                }
                $afterCommit = [
                    $roleChanged ? 'account.role_changed' : 'account.edited',
                    $name . ($roleChanged ? ' · ' . roleLabel($row['role']) . ' to ' . roleLabel($role) : ''),
                    $roleChanged ? (int) $row['id'] : null,
                    $roleChanged ? 'Your access was changed to ' . roleLabel($role) . '. Sign in again to continue.' : null,
                ];
            } elseif ($action === 'reset' && $row['active'] && posted('verified') === 'yes') {
                if ($row['id'] == $user['id']) {
                    throw new DomainException('Use Change my password for your own account.');
                }
                $temporary = temporaryPassword();
                $temporaryEmail = $row['email'];
                $query = $pdo->prepare(
                    'UPDATE accounts SET password_hash=?, must_change=1, session_version=session_version+1 WHERE id=? AND active=1'
                );
                $query->execute([password_hash($temporary, PASSWORD_DEFAULT), $row['id']]);
                $afterCommit = ['account.password_reset', $row['full_name']];
            } elseif (in_array($action, ['activate', 'deactivate'], true)) {
                if ($action === 'deactivate' && $row['id'] == $user['id']) {
                    throw new DomainException('You cannot deactivate your own account.');
                }
                if ($action === 'deactivate' && $row['role'] === 'admin' && $row['active'] && $activeAdmins <= 1) {
                    throw new DomainException('Keep at least one active System Administrator.');
                }
                $query = $pdo->prepare('UPDATE accounts SET active=?, session_version=session_version+1 WHERE id=?');
                $query->execute([(int) ($action === 'activate'), $row['id']]);
                $afterCommit = ['account.' . $action . 'd', $row['full_name']];
            } else {
                throw new DomainException(
                    'Verify the identity of an active account holder before resetting their password.'
                );
            }
        }
        $pdo->commit();

        if ($afterCommit) {
            auditLog($pdo, $user, $afterCommit[0], $afterCommit[1]);
            if (!empty($afterCommit[2]) && !empty($afterCommit[3])) {
                sendNotifications($pdo, [(int) $afterCommit[2] => ['Your access changed', $afterCommit[3], 'index.php', 'account']], (int) $user['id']);
            }
        }
        $_SESSION['notice'] = isset($temporary)
            ? ['login_email' => $temporaryEmail, 'temporary_password' => $temporary]
            : 'Account updated.';
        go('accounts.php');
    } catch (DomainException | PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error =
            $exception instanceof DomainException
                ? $exception->getMessage()
                : ($exception->getCode() === '23000'
                    ? 'Email already registered.'
                    : 'Account update failed.');
    }
}

$pageTitle = 'Accounts';
$roleHelp = [
    'admin' => 'Everything, including accounts, roles and the activity log.',
    'staff' => 'Runs daily operations: incidents, households, evacuation centers, relief goods, teams and announcements.',
    'responder' => 'Sees incidents and updates the work of their own team. Can only view relief goods and evacuation centers.',
    'official' => 'View-only access to incidents, centers, relief goods and reports. Cannot change anything.',
];

require __DIR__ . '/includes/header.php';
?>
<h1>Accounts</h1>
<p class="account-guidance">Manage who can sign in and what each person is allowed to do. Residents are managed from their household record. Accounts are never deleted, so the history stays complete.</p>
<details class="role-help">
    <summary>What can each role do?</summary>
    <dl>
        <?php foreach ($roleHelp as $key => $text): ?>
            <dt><?= h(roleLabel($key)) ?></dt><dd><?= h($text) ?></dd>
        <?php endforeach; ?>
    </dl>
</details>
<?php if ($error): ?><p class="feedback-error" role="alert"><strong>Account update failed:</strong> <?= h($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['notice'])): ?>
    <?php $notice = $_SESSION['notice']; unset($_SESSION['notice']); ?>
    <?php if (is_array($notice) && is_string($notice['temporary_password'] ?? null)): ?>
        <section class="temporary-password-notice" role="status" aria-labelledby="temporary-password-heading">
            <h2 class="h5" id="temporary-password-heading">Temporary password · shown once</h2>
            <p>Login email: <strong><?= h($notice['login_email'] ?? '') ?></strong></p>
            <p class="temporary-password-value"><code><?= h($notice['temporary_password']) ?></code></p>
            <p class="mb-0">Give this password to the account holder privately. They must choose a new password after signing in. Do not print or share it in a group message.</p>
        </section>
    <?php else: ?>
        <p class="feedback-notice" role="status"><?= h(is_string($notice) ? $notice : 'Account updated.') ?></p>
    <?php endif; ?>
<?php endif; ?>
<a class="account-link" href="change_password.php">Change my password</a>
<?php
$roleFields = static function (string $selected, bool $canRespond): void {
    ?>
        <label class="d-block mb-3">Role
            <select class="form-select" name="role" required>
                <?php foreach (STAFF_SIDE_ROLES as $key): ?>
                    <option value="<?= h($key) ?>" <?= $selected === $key ? 'selected' : '' ?>><?= h(roleLabel($key)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="d-block mb-3"><input type="checkbox" name="can_respond" value="yes" <?= $canRespond ? 'checked' : '' ?>> This staff member has response duties and can be added to response teams <span class="small">(Staff role only)</span></label>
    <?php
};
?>
<?php if (!$adding && !$editingAccount && !$confirmingDeactivation): ?><p><a class="btn btn-primary" href="?action=add">Add account</a></p><?php elseif ($adding): ?>
    <h2 class="h4 mt-4">Add account</h2>
    <form method="post" class="form-panel w-100">
        <?= csrfField() ?>
        <label class="d-block mb-3">Full name<input name="name" class="form-control" maxlength="100" required></label>
        <label class="d-block mb-3">Email<input name="email" class="form-control" type="email" required></label>
        <?php $roleFields('staff', false); ?>
        <div class="form-actions"><button class="btn btn-primary" name="action" value="create">Create account</button>
        <a class="btn btn-outline-secondary" href="accounts.php">Cancel</a></div>
    </form>
<?php endif; ?>
<?php if ($editingAccount): ?>
    <h2 class="h4 mt-4">Edit account</h2>
    <form method="post" class="form-panel w-100">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$target['id'] ?>">
        <label class="d-block mb-3">Full name
            <input name="name" class="form-control" maxlength="100" required value="<?= h($target['full_name']) ?>">
        </label>
        <label class="d-block mb-3">Login email
            <input name="email" class="form-control" type="email" maxlength="254" required autocomplete="email" value="<?= h($target['email']) ?>">
        </label>
        <?php $roleFields($target['role'], (bool) $target['can_respond']); ?>
        <?php if ($target['id'] == $user['id']): ?><p class="small">You cannot change your own role.</p><?php endif; ?>
        <div class="form-actions"><button class="btn btn-primary" name="action" value="edit">Save account</button>
        <a class="btn btn-outline-secondary" href="accounts.php">Cancel</a></div>
    </form>
<?php endif; ?>
<?php if ($confirmingDeactivation): ?>
    <section class="form-panel w-100">
        <h2 class="h4">Confirm account deactivation</h2>
        <p>Deactivate <strong><?= h($target['full_name']) ?></strong> (<?= h($target['email']) ?>)? This blocks sign-in and preserves the account and its history.</p>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$target['id'] ?>">
            <div class="form-actions"><button class="btn btn-danger" name="action" value="deactivate">Deactivate account</button>
            <a class="btn btn-outline-secondary" href="accounts.php">Cancel</a></div>
        </form>
    </section>
<?php endif; ?>
<?php if (!$adding && !$editingAccount && !$confirmingDeactivation): ?>
    <h2 class="h4 mt-4">Accounts</h2>
<?php
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$roleFilter = in_array($_GET['role'] ?? '', STAFF_SIDE_ROLES, true) ? $_GET['role'] : '';
$term = searchPattern($search);
$where = " WHERE role IN ($rolesSql) AND (full_name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
$args = [$term, $term];

if ($roleFilter !== '') {
    $where .= ' AND role=?';
    $args[] = $roleFilter;
}
$query = $pdo->prepare('SELECT COUNT(*) FROM accounts' . $where);
$query->execute($args);
$total = (int)$query->fetchColumn();
[$page, $offset, $pages] = pageWindow($total, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));
$query = $pdo->prepare('SELECT id,full_name,email,role,can_respond,active FROM accounts' . $where . " ORDER BY full_name,id LIMIT 10 OFFSET $offset");
$query->execute($args);
?>
    <form method="get" class="filter-panel mb-3">
        <label>Search name or email<input class="form-control" name="q" value="<?= h($search) ?>"></label>
        <label>Role
            <select class="form-select" name="role">
                <option value="">All roles</option>
                <?php foreach (STAFF_SIDE_ROLES as $key): ?><option value="<?= h($key) ?>" <?= $roleFilter === $key ? 'selected' : '' ?>><?= h(roleLabel($key)) ?></option><?php endforeach; ?>
            </select>
        </label>
        <button class="btn btn-outline-secondary">Search</button>
    </form>
    <p class="results-summary"><?= $total ?> matching accounts · Page <?= $page ?> of <?= $pages ?></p>
    <?php if (!$total): ?><p class="empty-state">No accounts match this search.</p><?php else: ?>
        <div class="table-responsive">
            <table class="table account-table">
                <thead><tr><th>Name and email</th><th>Role</th><th>Status</th><th>Actions</th><th>Password reset</th></tr></thead>
                <tbody>
                    <?php foreach ($query as $row): ?>
                        <tr>
                            <td><strong><?= h($row['full_name']) ?></strong><br><span class="text-secondary"><?= h($row['email']) ?></span></td>
                            <td><?= h(roleLabel($row['role'])) ?><?= $row['role'] === 'staff' && $row['can_respond'] ? '<br><span class="small">Response duties</span>' : '' ?></td>
                            <td><span class="status-badge status-<?= $row['active'] ? 'available' : 'neutral' ?>"><?= $row['active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td class="account-buttons"><a class="btn btn-outline-primary btn-sm" href="?action=edit&amp;id=<?= (int)$row['id'] ?>">Edit</a>
                                <?php if ($row['active'] && $row['id'] != $user['id']): ?>
                                    <a class="btn btn-outline-danger btn-sm" href="?action=deactivate&amp;id=<?= (int)$row['id'] ?>">Deactivate</a>
                                <?php elseif (!$row['active']): ?>
                                    <form method="post">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <button class="btn btn-outline-secondary btn-sm" name="action" value="activate">Activate</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-secondary">Current account</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['active'] && $row['id'] != $user['id']): ?>
                                    <form method="post" class="account-actions">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <label class="account-verify"><input type="checkbox" name="verified" value="yes"> Identity verified</label>
                                        <button class="btn btn-outline-secondary btn-sm" name="action" value="reset">Issue temporary password</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-secondary">Not available</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;role=<?= urlencode($roleFilter) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;role=<?= urlencode($roleFilter) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?>
    <a class="btn btn-outline-secondary my-2" href="dashboard/staff.php">Return to dashboard</a>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
