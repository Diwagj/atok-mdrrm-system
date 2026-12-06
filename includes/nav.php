<?php
// One definition of the menu. It drives the sidebar, the highlighted "you are here" item and the location label in the top bar.
// 'paths' match one exact page; 'dirs' match every page inside a folder (for example households/view.php).

function navLink(string $label, string $href, string $icon, array $paths, array $dirs = [], string $hint = ''): array
{
    return ['label' => $label, 'href' => $href, 'icon' => $icon, 'paths' => $paths, 'dirs' => $dirs, 'hint' => $hint];
}

// Sections are always open in the sidebar, so nothing is hidden behind a dropdown.
// Each person sees only the pages their role may open.
function navMenu(array $user): array
{
    $role = (string) $user['role'];
    $allows = static fn (string $permission): bool => roleCan($role, $permission);
    $home = navLink(
        'Home',
        'index.php',
        'home',
        ['index.php', 'dashboard/staff.php', 'dashboard/resident.php', 'dashboard/reports.php', 'dashboard/weather.php']
    );

    if ($user['must_change']) {
        return [['label' => '', 'items' => [$home]]];
    }
    $respond = [];
    if ($allows('incidents.view')) {
        $respond[] = navLink('Incident reports', 'incidents/index.php', 'report', [], ['incidents']);
    } elseif ($allows('incidents.report')) {
        $respond[] = navLink('My reports', 'incidents/index.php', 'report', [], ['incidents'], 'Send and follow your reports');
    }
    if ($allows('evacuation.view')) {
        $respond[] = navLink('Evacuation centers', 'evacuation/index.php', 'shelter', [], ['evacuation']);
    }
    if ($allows('teams.view')) {
        $respond[] = navLink('Response teams', 'response_teams.php', 'team', ['response_teams.php']);
    }
    if ($allows('map.view')) {
        $respond[] = navLink('Community map', 'map/index.php', 'map', [], ['map'], 'See reports and centers');
    }
    $relief = [];
    if ($allows('relief.view')) {
        $relief[] = navLink('Relief distribution', 'relief_distribution.php', 'truck', ['relief_distribution.php']);
        $relief[] = navLink('Relief inventory', 'relief_inventory/index.php', 'box', [], ['relief_inventory']);
    }
    $records = [];
    if ($allows('households.view')) {
        $records[] = navLink('Households', 'households/index.php', 'family', [], ['households']);
    }
    if ($allows('announcements.manage')) {
        $records[] = navLink('Announcements', 'announcement.php', 'megaphone', ['announcement.php']);
    } elseif ($allows('announcements.view')) {
        $records[] = navLink('Announcements', 'dashboard/announcements.php', 'megaphone', ['dashboard/announcements.php'], [], 'Notices from the MDRRM Office');
    }
    if ($allows('archive.manage')) {
        $records[] = navLink('Archived records', 'archived.php', 'archive', ['archived.php']);
    }
    $admin = [];
    if ($allows('accounts.manage')) {
        $admin[] = navLink('Accounts', 'accounts.php', 'user', ['accounts.php'], [], 'Roles and sign-in access');
    }
    if ($allows('audit.view')) {
        $admin[] = navLink('Activity log', 'activity.php', 'archive', ['activity.php'], [], 'Everything that happened');
    }
    // Residents see one short list. Everyone else sees labelled sections.
    if ($role === 'resident') {
        return [['label' => '', 'items' => array_merge([$home], $respond, $records)]];
    }
    $sections = [['label' => '', 'items' => [$home]]];
    foreach ([['Respond', $respond], ['Relief goods', $relief], ['Records', $records], ['Administration', $admin]] as [$label, $items]) {
        if ($items) {
            $sections[] = ['label' => $label, 'items' => $items];
        }
    }
    return $sections;
}

// The page being viewed, relative to the project folder (for example "households/view.php").
function currentPagePath(): string
{
    global $baseUrl;

    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $prefix = rtrim((string) $baseUrl, '/');

    if ($prefix !== '' && str_starts_with($script, $prefix)) {
        $script = substr($script, strlen($prefix));
    }
    return ltrim($script, '/');
}

function navIsActive(array $item, string $current): bool
{
    if (in_array($current, $item['paths'], true)) {
        return true;
    }
    foreach ($item['dirs'] as $dir) {
        if (str_starts_with($current, $dir . '/')) {
            return true;
        }
    }
    return false;
}

// Labels for the location line in the top bar, for example Records > Households > Household profile.
function navTrail(array $menu, string $current, string $pageTitle): array
{
    $trail = [];

    foreach ($menu as $section) {
        foreach ($section['items'] as $item) {
            if (navIsActive($item, $current)) {
                $trail = $section['label'] !== '' ? [$section['label'], $item['label']] : [$item['label']];
                break 2;
            }
        }
    }
    if (!$trail) {
        return $pageTitle !== '' && $pageTitle !== 'Atok MDRRM System' ? [$pageTitle] : [];
    }
    if ($pageTitle !== '' && $pageTitle !== end($trail) && $pageTitle !== 'Atok MDRRM System') {
        $trail[] = $pageTitle;
    }
    return $trail;
}
