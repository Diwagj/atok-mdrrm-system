<?php
// The current role determines which navigation links appear.


$pageTitle = isset($pageTitle) && is_string($pageTitle) ? $pageTitle : 'Atok MDRRM System';
$base = h(rtrim($baseUrl, '/'));
?>
<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= h($pageTitle) ?> | Atok MDRRM System</title>
        <link rel="stylesheet" href="<?= $base ?>/assets/vendor/bootstrap.min.css">
        <link rel="stylesheet" href="<?= $base ?>/assets/css/site.css?v=20">
    </head>
    <body>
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
                    <button class="navbar-toggler" type="button" id="menu-button" aria-controls="menu" aria-expanded="false" aria-label="Toggle navigation">
                        Menu
                    </button>
                    <div id="menu" class="collapse navbar-collapse">
                        <a class="nav-link text-white" href="<?= $base ?>/index.php">Home</a>
                        <?php if (!$user['must_change']): ?>
                            <a class="nav-link text-white" href="<?= $base ?>/incidents/index.php"><?= $user['role'] === 'staff' ? 'Incident reports' : 'My reports' ?></a>
                            <?php if ($user['role'] === 'resident'): ?>
                                <a class="nav-link text-white" href="<?= $base ?>/map/index.php">Community map</a>
                                <a class="nav-link text-white" href="<?= $base ?>/dashboard/announcements.php">Announcements</a>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($user['role'] === 'staff' && !$user['must_change']): ?>
                            <details class="dropdown">
                                <summary class="nav-link text-white">Operations</summary>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="<?= $base ?>/evacuation/index.php">Evacuation centers</a></li>
                                    <li><a class="dropdown-item" href="<?= $base ?>/response_teams.php">Response teams</a></li>
                                    <li><a class="dropdown-item" href="<?= $base ?>/map/index.php">Community map</a></li>
                                </ul>
                            </details>
                            <details class="dropdown">
                                <summary class="nav-link text-white">Relief</summary>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="<?= $base ?>/relief_distribution.php">Relief distribution</a></li>
                                    <li><a class="dropdown-item" href="<?= $base ?>/relief_inventory/index.php">Relief inventory</a></li>
                                </ul>
                            </details>
                            <details class="dropdown">
                                <summary class="nav-link text-white">Registry &amp; admin</summary>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="<?= $base ?>/households/index.php">Households</a></li>
                                    <li><a class="dropdown-item" href="<?= $base ?>/announcement.php">Announcements</a></li>
                                    <li><a class="dropdown-item" href="<?= $base ?>/archived.php">Archived records</a></li>
                                    <li><a class="dropdown-item" href="<?= $base ?>/accounts.php">Staff accounts</a></li>
                                </ul>
                            </details>
                        <?php endif; ?>
                        <form method="post" action="<?= $base ?>/logout.php" class="nav-logout">
                            <?= csrfField() ?>
                            <button class="btn btn-outline-light">Log out</button>
                        </form>
                    </div>
                </div>
            </nav>
        <?php endif; ?>
        <main class="container py-3" id="main">
<?php if (isset($_SESSION['list_archive_message'])): ?><p class="alert alert-info" role="status"><?= h($_SESSION['list_archive_message']) ?></p><?php unset($_SESSION['list_archive_message']); endif; ?>
