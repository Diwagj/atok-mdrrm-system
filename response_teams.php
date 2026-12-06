<?php
// Response teams and their members. Keep assignment history when a previously used team is deactivated.
// Everyone who may see teams can read this page; only people with teams.manage can change anything.

require __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/notify.php';

$user = requirePermission('teams.view');
$canManage = can('teams.manage');
$canArchive = can('archive.manage');
$editing = isset($_GET['id']);
$adding = ($_GET['action'] ?? '') === 'add';
if (($_GET['action'] ?? '') === 'delete') {
    go('archived.php?view=active&type=response_teams');
}
if ($adding) {
    requirePermission('teams.manage');
}
requireWritePermissionOnPost('teams.manage');
$managing = $editing || $adding;
$team = ['name' => '', 'contact_phone' => '', 'active' => 1];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($editing) {
    $query = $pdo->prepare('SELECT * FROM response_teams WHERE archived_at IS NULL AND id=?');
    $query->execute([$id]);
    $team = $query->fetch();

    if (!$team) {
        http_response_code(404);
        exit('Team not found.');
    }
}
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $memberEvent = null;

    try {
        $pdo->beginTransaction();
        if ($editing) {
            $query = $pdo->prepare('SELECT id,name FROM response_teams WHERE archived_at IS NULL AND id=? FOR UPDATE');
            $query->execute([$id]);
            $locked = $query->fetch();

            if (!$locked) {
                throw new DomainException('Team no longer exists.');
            }
        }
        if (posted('action') === 'save') {
            $team['name'] = trim(posted('name'));
            $team['contact_phone'] = trim(posted('phone'));
            $team['active'] = (int) (posted('active') === 'yes');

            if ($team['name'] === '' || mb_strlen($team['name']) > 100) {
                throw new DomainException('Enter a team name of up to 100 characters.');
            }
            if ($team['contact_phone'] !== '' && !validMobileNumber($team['contact_phone'])) {
                throw new DomainException('Enter a valid mobile number or leave it blank.');
            }
            $args = [$team['name'], $team['contact_phone'], $team['active']];

            if ($editing) {
                if (!$team['active']) {
                    $query = $pdo->prepare(
                        "SELECT COUNT(*) FROM incidents WHERE status NOT IN ('Resolved','Rejected') AND id IN
                            (SELECT incident_id FROM incident_assignments WHERE team_id=?
                             UNION SELECT incident_id FROM response_actions WHERE team_id=?)"
                    );
                    $query->execute([$id, $id]);

                    if ($query->fetchColumn() > 0) {
                        throw new DomainException('This team is linked to an incident that is not yet resolved or rejected. It must stay available.');
                    }
                }
                $query = $pdo->prepare(
                    'UPDATE response_teams SET name=?,contact_phone=?,active=? WHERE id=?'
                );
                $args[] = $id;
            } else {
                $query = $pdo->prepare('INSERT INTO response_teams(name,contact_phone,active) VALUES(?,?,?)');
            }
            $query->execute($args);
        } elseif (posted('action') === 'add_member' && $editing) {
            // Only active Responder accounts, and staff accounts that were given response duties, can join a team.
            $accountId = filter_var(posted('account'), FILTER_VALIDATE_INT);
            $query = $pdo->prepare('SELECT id,full_name,role,active,can_respond FROM accounts WHERE id=? FOR UPDATE');
            $query->execute([$accountId]);
            $candidate = $query->fetch();

            if (!$candidate || !eligibleForTeam($candidate)) {
                throw new DomainException('Only active Responder accounts and staff accounts with response duties can join a team.');
            }
            $query = $pdo->prepare('SELECT COUNT(*) FROM team_members WHERE team_id=? AND account_id=?');
            $query->execute([$id, $candidate['id']]);

            if ($query->fetchColumn() > 0) {
                throw new DomainException($candidate['full_name'] . ' is already on this team.');
            }
            $query = $pdo->prepare('INSERT INTO team_members(team_id,account_id,added_by) VALUES(?,?,?)');
            $query->execute([$id, $candidate['id'], $user['id']]);
            $memberEvent = ['added', $candidate, $locked['name']];
        } elseif (posted('action') === 'remove_member' && $editing) {
            $accountId = filter_var(posted('account'), FILTER_VALIDATE_INT);
            $query = $pdo->prepare('SELECT a.id,a.full_name FROM team_members m JOIN accounts a ON a.id=m.account_id WHERE m.team_id=? AND m.account_id=?');
            $query->execute([$id, $accountId]);
            $member = $query->fetch();

            if (!$member) {
                throw new DomainException('That person is not on this team.');
            }
            $query = $pdo->prepare('DELETE FROM team_members WHERE team_id=? AND account_id=?');
            $query->execute([$id, $accountId]);
            $memberEvent = ['removed', $member, $locked['name']];
        } else {
            throw new DomainException('Choose a listed action.');
        }
        $pdo->commit();

        if ($memberEvent) {
            [$what, $person, $teamName] = $memberEvent;
            auditLog($pdo, $user, 'team.member_' . $what, $person['full_name'] . ' · ' . $teamName);
            sendNotifications($pdo, [
                (int) $person['id'] => [
                    $what === 'added' ? 'You were added to a response team' : 'You were removed from a response team',
                    $teamName,
                    'response_teams.php?id=' . $id,
                    'team',
                ],
            ], (int) $user['id']);
            go('response_teams.php?id=' . $id);
        }
        go('response_teams.php');
    } catch (DomainException | PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error =
            $exception instanceof DomainException
                ? $exception->getMessage()
                : 'Could not save. Team names must be unique within the municipality.';
    }
}

$pageTitle = 'Response teams';

require __DIR__ . '/includes/header.php';
?>
<h1>Response teams</h1>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if (!$managing && $canManage): ?>
    <p><a class="btn btn-primary" href="?action=add">Add response team</a></p>
<?php endif; ?>
<?php if ($managing): ?>
    <h2 class="h5"><?= $editing ? h($team['name']) : 'Add team' ?></h2>
    <?php if ($canManage): ?>
    <form method="post" class="w-100 mb-4 form-panel workflow-form">
        <?= csrfField() ?>
        <label class="d-block mb-2">Team name<input class="form-control" name="name" maxlength="100" required value="<?= h($team['name']) ?>"></label>
        <label class="d-block mb-2">Contact number (optional)<input class="form-control" name="phone" type="tel" maxlength="13" value="<?= h($team['contact_phone']) ?>"></label>
        <label class="d-block mb-2"><input name="active" type="checkbox" value="yes" <?= $team['active'] ? 'checked' : '' ?>> Available for dispatch</label>
        <div class="form-actions"><button class="btn btn-primary" name="action" value="save">Save team</button>
        <a class="btn btn-outline-secondary" href="response_teams.php">Cancel</a></div>
    </form>
    <?php else: ?>
    <p>Mobile: <?= h($team['contact_phone'] !== '' ? $team['contact_phone'] : 'Not set') ?> · <span class="status-badge status-<?= $team['active'] ? 'available' : 'neutral' ?>"><?= $team['active'] ? 'Available' : 'Inactive' ?></span></p>
    <?php endif; ?>
<?php if ($editing): ?>
    <?php
    $query = $pdo->prepare(
        'SELECT a.id,a.full_name,a.email,a.role,a.active,a.can_respond,m.added_at
         FROM team_members m JOIN accounts a ON a.id=m.account_id WHERE m.team_id=? ORDER BY a.full_name'
    );
    $query->execute([$id]);
    $members = $query->fetchAll();
    $candidates = [];

    if ($canManage) {
        $query = $pdo->prepare(
            "SELECT id,full_name,email,role FROM accounts
             WHERE active=1 AND (role='responder' OR (role='staff' AND can_respond=1))
               AND id NOT IN (SELECT account_id FROM team_members WHERE team_id=?)
             ORDER BY full_name"
        );
        $query->execute([$id]);
        $candidates = $query->fetchAll();
    }
    ?>
    <section class="content-card mb-4" aria-labelledby="team-members">
        <h2 class="h4" id="team-members">Team members (<?= count($members) ?>)</h2>
        <?php if (!$members): ?>
            <p class="empty-state">No members yet. A team with no members cannot receive assignment notifications.</p>
        <?php else: ?>
            <ul class="team-member-list">
                <?php foreach ($members as $member): ?>
                    <li>
                        <span class="team-member-info">
                            <strong><?= h($member['full_name']) ?></strong>
                            <span class="text-secondary"><?= h(roleLabel($member['role'])) ?><?= $member['role'] === 'staff' ? ' with response duties' : '' ?> · <?= h($member['email']) ?></span>
                            <?php if (!eligibleForTeam($member)): ?>
                                <span class="status-badge status-rejected">Not active or no longer eligible. Remove this person.</span>
                            <?php endif; ?>
                        </span>
                        <?php if ($canManage): ?>
                            <form method="post">
                                <?= csrfField() ?>
                                <input type="hidden" name="account" value="<?= (int) $member['id'] ?>">
                                <button class="btn btn-outline-danger btn-sm" name="action" value="remove_member" aria-label="Remove <?= h($member['full_name']) ?> from this team">Remove</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($canManage): ?>
            <h3 class="h5 mt-3">Add a member</h3>
            <?php if (!$candidates): ?>
                <p class="mb-0">No one else is available. Only active Responder accounts, and staff accounts given response duties on the Accounts page, can be added.</p>
            <?php else: ?>
                <form method="post" class="inline-form">
                    <?= csrfField() ?>
                    <label>Person
                        <select class="form-select" name="account" required>
                            <option value="">Choose a responder</option>
                            <?php foreach ($candidates as $candidate): ?>
                                <option value="<?= (int) $candidate['id'] ?>"><?= h($candidate['full_name']) ?> · <?= h(roleLabel($candidate['role'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button class="btn btn-primary" name="action" value="add_member">Add to team</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
    <?php if (!$canManage): ?><a class="btn btn-outline-secondary" href="response_teams.php">Back to teams</a><?php endif; ?>
<?php else: ?>

<?php
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$term = searchPattern($search);
$where = " WHERE archived_at IS NULL AND name LIKE ? ESCAPE '!'";
$args = [$term];
$query = $pdo->prepare('SELECT COUNT(*) FROM response_teams' . $where);
$query->execute($args);
$total = (int)$query->fetchColumn();
[$page, $offset, $pages] = pageWindow($total, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT));
$query = $pdo->prepare(
    'SELECT t.*, (SELECT COUNT(*) FROM team_members m WHERE m.team_id=t.id) AS member_count FROM response_teams t'
    . str_replace(['archived_at', 'name LIKE'], ['t.archived_at', 't.name LIKE'], $where)
    . " ORDER BY t.name LIMIT 10 OFFSET $offset"
);
$query->execute($args);
?>
    <form method="get" class="mb-3">
        <label>Search team name<input class="form-control" name="q" value="<?= h($search) ?>"></label>
        <button class="btn btn-outline-secondary">Search</button>
    </form>
    <p><?= $total ?> matching records · Page <?= $page ?> of <?= $pages ?></p>
    <?php if ($canArchive): ?><?php $archiveType = 'response_teams'; require __DIR__ . '/includes/archive_selection.php'; ?><?php endif; ?>
<div class="table-responsive"><table class="table"><thead><tr><?php if ($canArchive): ?><th>Select</th><?php endif; ?><th>Team</th><th>Members</th><th>Mobile</th><th>Availability</th><th>Action</th></tr></thead><tbody>
                <?php foreach ($query as $row): ?>
                    <tr><?php if ($canArchive): ?><td><input type="checkbox" form="record-selection" name="ids[]" aria-label="Select record <?= (int)$row['id'] ?>" value="<?= (int)$row['id'] ?>"></td><?php endif; ?><td><?= h($row['name']) ?></td><td><?= (int) $row['member_count'] ?></td><td><?= h($row['contact_phone']) ?></td><td><span class="status-badge status-<?= $row['active'] ? 'available' : 'neutral' ?>"><?= $row['active'] ? 'Available' : 'Inactive' ?></span></td>
                    <td><a class="btn btn-outline-secondary" href="?id=<?= (int)$row['id'] ?>"><?= $canManage ? 'Edit and members' : 'View members' ?></a></td></tr>
                <?php endforeach; ?>
    </tbody></table></div>
    <?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-outline-secondary" href="?q=<?= urlencode($search) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?>

<?php endif; ?>
<a class="btn btn-outline-secondary my-2" href="dashboard/staff.php">Return to dashboard</a>
<?php require __DIR__ . '/includes/footer.php'; ?>
