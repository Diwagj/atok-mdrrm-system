<?php
// Resident login accounts are independent of household membership.

require __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/password.php';

requireRole('staff');
$error = '';
$formName = '';
$formEmail = '';
$formPhone = '';
$createAttempted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = posted('action');
    $temporary = null;
    $email = trim(posted('email'));
    if ($action === 'create') {
        $createAttempted = true;
        $formName = trim(posted('name'));
        $formEmail = $email;
        $formPhone = trim(posted('phone'));
    }

    try {
        $pdo->beginTransaction();
        if ($action === 'create') {
            $name = $formName;
            $phone = $formPhone;
            if ($name === '' || mb_strlen($name) > 100) {
                throw new DomainException('Enter a resident name of up to 100 characters.');
            }
            if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new DomainException('Enter a valid resident email address.');
            }
            if ($phone !== '' && !validMobileNumber($phone)) {
                throw new DomainException('Enter a valid mobile number or leave it blank.');
            }
            $temporary = temporaryPassword();
            $query = $pdo->prepare(
                "INSERT INTO accounts(full_name,email,password_hash,phone,role,must_change) VALUES(?,?,?,?, 'resident',1)"
            );
            $query->execute([$name, $email, password_hash($temporary, PASSWORD_DEFAULT), $phone ?: null]);
        } else {
            $accountId = filter_var(posted('id'), FILTER_VALIDATE_INT);
            $query = $pdo->prepare("SELECT id,email,active FROM accounts WHERE id=? AND role='resident' FOR UPDATE");
            $query->execute([$accountId]);
            $account = $query->fetch();
            if (!$account) {
                throw new DomainException('Resident account not found.');
            }
            if ($action === 'reset' && $account['active'] && posted('verified') === 'yes') {
                $temporary = temporaryPassword();
                $email = $account['email'];
                $pdo->prepare("UPDATE accounts SET password_hash=?,must_change=1,session_version=session_version+1 WHERE id=? AND role='resident' AND active=1")
                    ->execute([password_hash($temporary, PASSWORD_DEFAULT), $accountId]);
            } elseif (in_array($action, ['activate', 'deactivate'], true)) {
                if ($action === 'activate' && (!$account['active'] && posted('verified') !== 'yes')) {
                    throw new DomainException('Verify the resident’s identity before restoring sign-in access.');
                }
                $pdo->prepare("UPDATE accounts SET active=?,session_version=session_version+1 WHERE id=? AND role='resident'")
                    ->execute([(int)($action === 'activate'), $accountId]);
            } else {
                throw new DomainException('Verify the resident before issuing a password reset.');
            }
        }
        $pdo->commit();
        if ($temporary !== null) {
            $_SESSION['resident_account_notice'] = [
                'email' => $email,
                'password' => $temporary,
            ];
        } else {
            $_SESSION['resident_account_notice'] = 'Resident account updated.';
        }
        go('resident-accounts.php');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getCode() === '23000'
            ? 'That email address already belongs to an account.'
            : 'Resident account could not be saved. Try again.';
    }
}

$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$term = searchPattern($search);
$where = " WHERE role='resident' AND (full_name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
$args = [$term, $term];
$query = $pdo->prepare('SELECT COUNT(*) FROM accounts' . $where);
$query->execute($args);
$total = (int)$query->fetchColumn();
[$page, $offset, $pages] = pageWindow($total, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));
$query = $pdo->prepare('SELECT id,full_name,email,phone,active FROM accounts' . $where . " ORDER BY full_name,id LIMIT 10 OFFSET $offset");
$query->execute($args);

$pageTitle = 'Resident accounts';
require __DIR__ . '/includes/header.php';
?>
<h1>Resident accounts</h1>
<p>Register and manage resident sign-in accounts here. Accounts are separate from household membership. New residents receive a temporary password and must choose a new one at first sign-in.</p>
<p class="mb-3"><button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#resident-account-modal">Create resident account</button></p>
<?php if ($error && !$createAttempted): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['resident_account_notice'])): ?>
    <?php $notice = $_SESSION['resident_account_notice']; unset($_SESSION['resident_account_notice']); ?>
    <?php if (is_array($notice) && is_string($notice['password'] ?? null)): ?>
        <section class="temporary-password-notice" role="status" aria-labelledby="resident-account-password-heading">
            <h2 class="h5" id="resident-account-password-heading">Temporary password · shown once</h2>
            <p>Login email: <strong><?= h($notice['email']) ?></strong></p>
            <p class="temporary-password-value"><code><?= h($notice['password']) ?></code></p>
            <p class="mb-0">Give the password to the resident privately. They must choose a new password after signing in.</p>
        </section>
    <?php elseif (is_string($notice)): ?>
        <p role="status"><?= h($notice) ?></p>
    <?php endif; ?>
<?php endif; ?>
<div class="modal fade" id="resident-account-modal" tabindex="-1" aria-labelledby="resident-account-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h4" id="resident-account-modal-title">Create resident account</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post">
                <?= csrfField() ?>
                <div class="modal-body">
                    <?php if ($error && $createAttempted): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
                    <label class="d-block mb-2">Full name<input class="form-control" name="name" maxlength="100" value="<?= h($formName) ?>" required></label>
                    <label class="d-block mb-2">Email address<input class="form-control" type="email" name="email" maxlength="254" autocomplete="email" value="<?= h($formEmail) ?>" required></label>
                    <label class="d-block mb-3">Mobile number (optional)<input class="form-control" name="phone" type="tel" maxlength="13" pattern="(?:09[0-9]{9}|\+639[0-9]{9})" title="Leave blank or use 09 or +639 followed by nine digits." value="<?= h($formPhone) ?>"></label>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" name="action" value="create">Create resident account</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php if ($createAttempted && $error): ?>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('resident-account-modal')).show();
        });
    </script>
<?php endif; ?>
<form method="get" class="filter-panel mb-3" data-search-results="resident-accounts">
    <label>Search resident name or email<input class="form-control" type="search" name="q" value="<?= h($search) ?>"></label>
    <button class="btn btn-outline-secondary">Search</button>
</form>
<div data-live="resident-accounts">
    <p class="results-summary"><?= $total ?> resident account<?= $total === 1 ? '' : 's' ?> · Page <?= $page ?> of <?= $pages ?></p>
    <?php if (!$total): ?><p class="empty-state">No resident accounts match this search.</p><?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Resident</th><th>Mobile</th><th>Sign-in</th><th>Account actions</th></tr></thead>
                <tbody>
                <?php foreach ($query as $account): ?>
                    <tr>
                        <td><strong><?= h($account['full_name']) ?></strong><br><?= h($account['email']) ?></td>
                        <td><?= h($account['phone'] ?? 'Not provided') ?></td>
                        <td><span class="status-badge status-<?= $account['active'] ? 'available' : 'neutral' ?>"><?= $account['active'] ? 'Active' : 'Inactive' ?></span></td>
                        <td>
                            <?php if ($account['active']): ?>
                                <form method="post" class="d-inline-flex flex-wrap gap-2">
                                    <?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
                                    <label class="account-verify"><input type="checkbox" name="verified" value="yes" required> Identity verified</label>
                                    <button class="btn btn-outline-secondary btn-sm" name="action" value="reset">Issue temporary password</button>
                                    <button class="btn btn-outline-danger btn-sm" name="action" value="deactivate" data-confirm="Deactivate this resident account? Its incident and account history will be preserved.">Deactivate</button>
                                </form>
                            <?php else: ?>
                                <form method="post" class="d-inline-flex flex-wrap gap-2">
                                    <?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
                                    <label class="account-verify"><input type="checkbox" name="verified" value="yes" required> Identity verified</label>
                                    <button class="btn btn-outline-primary btn-sm" name="action" value="activate">Restore sign-in</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
