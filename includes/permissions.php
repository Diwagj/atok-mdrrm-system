<?php
// Who may do what. This is the only place roles and permissions are defined.
// Deny by default: a role that is not listed for a permission cannot use it.
//
// Read and write are separate permissions (for example relief.view and relief.manage),
// so a role can be given read-only access to a module.

const ROLE_LABELS = [
    'admin' => 'System Administrator',
    'staff' => 'MDRRMO Staff',
    'responder' => 'Emergency Response Personnel',
    'official' => 'BDRRMC / Barangay Official',
    'resident' => 'Community Resident',
];

// Roles that are managed from the Accounts page. Residents are managed from their household record.
const STAFF_SIDE_ROLES = ['admin', 'staff', 'responder', 'official'];

const ROLE_PERMISSIONS = [
    'admin' => ['*'],
    'staff' => [
        'dashboard.view', 'reports.view', 'map.view', 'map.households', 'announcements.view', 'announcements.manage',
        'incidents.view', 'incidents.record', 'incidents.verify', 'incidents.respond', 'incidents.pdf',
        'households.view', 'households.manage',
        'evacuation.view', 'evacuation.manage',
        'relief.view', 'relief.manage',
        'teams.view', 'teams.manage',
        'archive.manage',
    ],
    'responder' => [
        'dashboard.view', 'reports.view', 'map.view', 'announcements.view',
        'incidents.view', 'incidents.respond',
        'evacuation.view', 'relief.view', 'teams.view',
    ],
    'official' => [
        'dashboard.view', 'reports.view', 'map.view', 'announcements.view',
        'incidents.view', 'evacuation.view', 'relief.view',
    ],
    'resident' => ['incidents.report', 'announcements.view', 'map.view'],
];

function roleLabel(string $role): string
{
    return ROLE_LABELS[$role] ?? ucfirst($role);
}

function roleCan(string $role, string $permission): bool
{
    $granted = ROLE_PERMISSIONS[$role] ?? [];

    return in_array('*', $granted, true) || in_array($permission, $granted, true);
}

// Roles that hold a permission. Used to decide who is notified.
function rolesWithPermission(string $permission): array
{
    return array_values(array_filter(array_keys(ROLE_PERMISSIONS), static fn (string $role): bool => roleCan($role, $permission)));
}

// True when the signed-in person may do this. Accounts that must still change their password can do nothing.
function can(string $permission): bool
{
    global $user;

    return is_array($user) && empty($user['must_change']) && roleCan((string) $user['role'], $permission);
}

// Stops the page with "Access denied" unless the signed-in person holds the permission.
function requirePermission(string $permission): array
{
    $user = requireLogin();

    if ($user['must_change']) {
        go('change_password.php');
    }
    if (!roleCan((string) $user['role'], $permission)) {
        http_response_code(403);
        exit('Access denied.');
    }
    return $user;
}

// Pages that only show data to read-only roles call this before any write, so the server refuses it too.
function requireWritePermissionOnPost(string $permission): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requirePermission($permission);
    }
}

// Only these accounts can be put on a response team.
function eligibleForTeam(array $account): bool
{
    return !empty($account['active']) &&
        ($account['role'] === 'responder' || ($account['role'] === 'staff' && !empty($account['can_respond'])));
}

// The page a signed-in person lands on.
function homePageFor(string $role): string
{
    return $role === 'resident' ? 'dashboard/resident.php' : 'dashboard/staff.php';
}

// For read-only roles: take every "make a change" control out of the page, so nobody sees a button that the
// server would refuse anyway. This is only for neatness. The real protection is requirePermission() above.
function stripWriteControls(): void
{
    ob_start(static function (string $html): string {
        foreach (headers_list() as $header) {
            if (stripos($header, 'content-type:') === 0 && stripos($header, 'text/html') === false) {
                return $html;
            }
        }
        // Forms that change data, except sign-out and the notification bell.
        $html = preg_replace_callback(
            '#<form\b[^>]*\bmethod="post"[^>]*>.*?</form>#is',
            static fn (array $m): string => str_contains($m[0], 'logout.php') ? $m[0] : '',
            $html
        ) ?? $html;
        // Links that open add, edit or action screens.
        $html = preg_replace(
            '#<a\b[^>]*>\s*(?:Edit|Add [^<]{1,40}|Record [^<]{1,40}|Distribute to household|Issue stock|Correct[^<]{0,30}|Withdraw|Archive[^<]{0,30})\s*</a>#i',
            '',
            $html
        ) ?? $html;

        return $html;
    });
}
