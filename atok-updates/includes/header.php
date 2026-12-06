<?php
// The current role determines which navigation links appear.


$pageTitle = isset($pageTitle) && is_string($pageTitle) ? $pageTitle : 'Atok MDRRM System';
$base = h(rtrim($baseUrl, '/'));
// Pages opened inside the modal dialog drop the masthead, menu and footer.
$inModal = ($_GET['modal'] ?? '') === '1';
?>
<!doctype html>
<html lang="en" data-base="<?= $base ?>">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= h($pageTitle) ?> | Atok MDRRM System</title>
        <link rel="stylesheet" href="<?= $base ?>/assets/vendor/bootstrap.min.css">
        <link rel="stylesheet" href="<?= $base ?>/assets/css/site.css?v=20">
        <link rel="stylesheet" href="<?= $base ?>/assets/css/enhance.css?v=1">
    </head>
    <body class="<?= $inModal ? 'in-modal' : '' ?>">
        <a class="visually-hidden-focusable" href="#main">Skip to content</a>
        <?php if (!$inModal): ?>
        <header class="site-masthead">
            <div class="container py-3">
                <p class="masthead-locality mb-1">Republic of the Philippines · Province of Benguet</p>
                <div class="office-name">Municipality of Atok</div>
                <p class="masthead-office mb-0">Municipal Disaster Risk Reduction and Management Office</p>
            </div>
        </header>
        <?php endif; ?>
        <?php if ($user && !$inModal): ?>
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
                        <?php if (!$user['must_change']): ?>
                            <div class="notif" data-notif data-endpoint="<?= $base ?>/notifications.php" data-user="<?= (int) $user['id'] ?>">
                                <button type="button" class="notif-bell" aria-haspopup="true" aria-expanded="false" aria-label="Notifications">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22zm7-6V11a7 7 0 0 0-5.5-6.84V3.5a1.5 1.5 0 0 0-3 0v.66A7 7 0 0 0 5 11v5l-2 2v1h18v-1l-2-2z"/></svg>
                                    <span class="notif-badge" hidden>0</span>
                                </button>
                                <div class="notif-panel" hidden>
                                    <div class="notif-head">Notifications</div>
                                    <ul class="notif-list"></ul>
                                    <p class="notif-empty" hidden>You are all caught up.</p>
                                </div>
                            </div>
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
