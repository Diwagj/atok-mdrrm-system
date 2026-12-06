<?php
// The current role determines which navigation links appear.


$pageTitle = isset($pageTitle) && is_string($pageTitle) ? $pageTitle : 'Atok MDRRM System';
$base = h(rtrim($baseUrl, '/'));
$embedMode = ($_GET['embed'] ?? '') === '1';
$scriptPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$navCurrent = static function (string ...$paths) use ($scriptPath): string {
    foreach ($paths as $path) {
        if (str_ends_with($path, '/') ? str_contains($scriptPath, $path) : str_ends_with($scriptPath, $path)) {
            return ' aria-current="page"';
        }
    }
    return '';
};
?>
<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= h($pageTitle) ?> | Atok MDRRM System</title>
        <link rel="stylesheet" href="<?= $base ?>/assets/vendor/bootstrap.min.css">
        <link rel="stylesheet" href="<?= $base ?>/assets/css/site.css?v=34">
    </head>
    <body<?= $embedMode ? ' class="embedded-page"' : '' ?>>
        <a class="visually-hidden-focusable" href="#main">Skip to content</a>
        <header class="site-masthead">
            <div class="container py-3">
                <p class="masthead-locality mb-1">Republic of the Philippines · Province of Benguet</p>
                <div class="office-name">Municipality of Atok</div>
                <p class="masthead-office mb-0">Municipal Disaster Risk Reduction and Management Office</p>
            </div>
        </header>
        <?php if ($user): ?>
            <nav class="navbar navbar-expand-md navbar-dark" aria-label="Main navigation">
                <div class="container">
                    <a class="navbar-brand" href="<?= $base ?>/index.php">Atok MDRRM System</a>
                    <button class="navbar-toggler" type="button" id="menu-button" aria-controls="menu" aria-expanded="false" aria-label="Show navigation menu">
                        Show menu
                    </button>
                    <div id="menu" class="collapse navbar-collapse">
                        <?php if (!$user['must_change']): ?>
                            <?php if ($user['role'] === 'resident'): ?>
                                <a class="nav-link text-white" href="<?= $base ?>/dashboard/resident.php"<?= $navCurrent('/dashboard/resident.php') ?>>Home</a>
                                <a class="nav-link text-white nav-primary-action" href="<?= $base ?>/incidents/add.php"<?= $navCurrent('/incidents/add.php') ?>>Report an incident</a>
                                <a class="nav-link text-white" href="<?= $base ?>/incidents/index.php"<?= $navCurrent('/incidents/index.php','/incidents/view.php') ?>>My reports</a>
                                <a class="nav-link text-white" href="<?= $base ?>/map/index.php"<?= $navCurrent('/map/index.php') ?>>Community map</a>
                                <a class="nav-link text-white" href="<?= $base ?>/dashboard/announcements.php"<?= $navCurrent('/dashboard/announcements.php') ?>>Announcements</a>
                            <?php else: ?>
                                <a class="nav-link text-white" href="<?= $base ?>/dashboard/staff.php"<?= $navCurrent('/dashboard/staff.php') ?>>Home</a>
                                <a class="nav-link text-white nav-primary-action" href="<?= $base ?>/incidents/index.php"<?= $navCurrent('/incidents/index.php','/incidents/view.php') ?>>Incident reports</a>
                                <a class="nav-link text-white" href="<?= $base ?>/evacuation/index.php"<?= $navCurrent('/evacuation/') ?>>Evacuation centers</a>
                                <a class="nav-link text-white" href="<?= $base ?>/response_teams.php"<?= $navCurrent('/response_teams.php') ?>>Response teams</a>
                                <a class="nav-link text-white" href="<?= $base ?>/map/index.php"<?= $navCurrent('/map/index.php') ?>>Community map</a>
                                <a class="nav-link text-white" href="<?= $base ?>/households/index.php"<?= $navCurrent('/households/') ?>>Households</a>
                                <a class="nav-link text-white" href="<?= $base ?>/relief_distribution.php"<?= $navCurrent('/relief_distribution.php') ?>>Relief distribution</a>
                                <a class="nav-link text-white" href="<?= $base ?>/relief_inventory/index.php"<?= $navCurrent('/relief_inventory/') ?>>Relief inventory</a>
                                <a class="nav-link text-white" href="<?= $base ?>/announcement.php"<?= $navCurrent('/announcement.php') ?>>Announcements</a>
                                <a class="nav-link text-white" href="<?= $base ?>/resident-accounts.php"<?= $navCurrent('/resident-accounts.php') ?>>Resident accounts</a>
                                <a class="nav-link text-white" href="<?= $base ?>/archived.php"<?= $navCurrent('/archived.php') ?>>Archived records</a>
                                <a class="nav-link text-white" href="<?= $base ?>/accounts.php"<?= $navCurrent('/accounts.php') ?>>Staff accounts</a>
                            <?php endif; ?>
                        <?php else: ?>
                            <a class="nav-link text-white" href="<?= $base ?>/change_password.php">Change password</a>
                        <?php endif; ?>
                        <form method="post" action="<?= $base ?>/logout.php" class="nav-logout">
                            <?= csrfField() ?>
                            <button class="btn btn-outline-light">Log out</button>
                        </form>
                    </div>
                </div>
            </nav>
        <?php endif; ?>
        <main class="container py-3<?= $embedMode ? ' embedded-page' : '' ?>" id="main">
<?php if (isset($_SESSION['list_archive_message'])): ?>
    <?php $archiveMessage = $_SESSION['list_archive_message']; $archiveMessageIsError = ($_SESSION['list_archive_message_type'] ?? '') !== 'success'; unset($_SESSION['list_archive_message'], $_SESSION['list_archive_message_type']); ?>
    <p class="alert <?= $archiveMessageIsError ? 'alert-danger' : 'alert-success' ?>" role="<?= $archiveMessageIsError ? 'alert' : 'status' ?>"><?= h($archiveMessage) ?></p>
<?php endif; ?>
