<?php
// Page shell: sidebar menu for signed-in users, top bar with location and emergency number.

require_once __DIR__ . '/nav.php';

$pageTitle = isset($pageTitle) && is_string($pageTitle) ? $pageTitle : 'Atok MDRRM System';
$base = h(rtrim($baseUrl, '/'));
// Pages opened inside the modal dialog drop the sidebar, top bar and footer.
$inModal = ($_GET['modal'] ?? '') === '1';
$currentPath = currentPagePath();
$menu = $user ? navMenu($user) : [];
$trail = $user && !$inModal ? navTrail($menu, $currentPath, $pageTitle) : [];
$textSizeButtons = static function (): void {
    ?>
    <div class="text-size" role="group" aria-label="Text size">
        <span class="text-size__label">Text size</span>
        <button type="button" data-text-size="md" aria-pressed="true" aria-label="Normal text size">A</button>
        <button type="button" data-text-size="lg" aria-pressed="false" aria-label="Large text size">A+</button>
        <button type="button" data-text-size="xl" aria-pressed="false" aria-label="Extra large text size">A++</button>
    </div>
    <?php
};
?>
<!doctype html>
<html lang="en" data-base="<?= $base ?>">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0a3b31">
        <title><?= h($pageTitle) ?> | Atok MDRRM System</title>
        <script>
            // Apply the saved text size before the page paints, so it does not jump.
            try {
                var savedSize = window.localStorage.getItem('atok.textsize');
                if (savedSize === 'lg' || savedSize === 'xl') { document.documentElement.className += ' ts-' + savedSize; }
            } catch (e) { /* storage may be blocked */ }
        </script>
        <link rel="stylesheet" href="<?= $base ?>/assets/vendor/bootstrap.min.css">
        <link rel="stylesheet" href="<?= $base ?>/assets/css/app.css?v=1">
    </head>
    <body class="<?= $inModal ? 'in-modal' : ($user ? 'has-sidebar' : 'is-public') ?>">
        <?php require __DIR__ . '/icons.php'; ?>
        <a class="skip-link" href="#main">Skip to main content</a>
        <?php if (!$inModal): ?>
        <?php if ($user): ?>
            <aside class="sidebar" id="sidebar" aria-label="Main menu">
                <div class="sidebar__head">
                    <a class="brand" href="<?= $base ?>/index.php">
                        <span class="brand__mark"><svg class="icon icon--fill" aria-hidden="true"><use href="#i-brand"/></svg></span>
                        <span class="brand__text"><strong>Atok MDRRMO</strong><small>Disaster response system</small></span>
                    </a>
                    <button type="button" class="icon-btn sidebar__close" data-sidebar-close aria-label="Close menu"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg></button>
                </div>
                <?php if (!$user['must_change'] && (can('incidents.record') || can('incidents.report'))): ?>
                    <?php $addLabel = can('incidents.record') ? 'Record an incident' : 'Report an incident'; ?>
                    <a class="sidebar__cta" href="<?= $base ?>/incidents/add.php" data-modal data-modal-title="<?= h($addLabel) ?>">
                        <svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg>
                        <?= h($addLabel) ?>
                    </a>
                <?php endif; ?>
                <nav class="sidebar__nav" aria-label="Pages">
                    <?php foreach ($menu as $section): ?>
                        <div class="sidebar__section">
                            <?php if ($section['label'] !== ''): ?><p class="sidebar__label"><?= h($section['label']) ?></p><?php endif; ?>
                            <ul>
                                <?php foreach ($section['items'] as $item): ?>
                                    <?php $active = navIsActive($item, $currentPath); ?>
                                    <li>
                                        <a class="sidebar__link<?= $active ? ' is-active' : '' ?>" href="<?= $base ?>/<?= h($item['href']) ?>"<?= $active ? ' aria-current="page"' : '' ?>>
                                            <svg class="icon" aria-hidden="true"><use href="#i-<?= h($item['icon']) ?>"/></svg>
                                            <span><?= h($item['label']) ?></span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                </nav>
                <div class="sidebar__foot">
                    <div class="show-sm"><?php $textSizeButtons(); ?></div>
                    <div class="sidebar__account">
                        <div class="sidebar__user">
                            <span class="avatar" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($user['full_name'], 0, 1))) ?></span>
                            <span class="sidebar__who"><strong><?= h($user['full_name']) ?></strong><small><?= h(roleLabel((string) $user['role'])) ?></small></span>
                        </div>
                        <form method="post" action="<?= $base ?>/logout.php" class="nav-logout">
                            <?= csrfField() ?>
                            <button class="btn btn-outline-light"><svg class="icon" aria-hidden="true"><use href="#i-signout"/></svg> Sign out</button>
                        </form>
                    </div>
                </div>
            </aside>
            <div class="scrim" data-sidebar-close hidden></div>
        <?php endif; ?>
        <div class="app-main">
            <header class="topbar">
                <?php if ($user): ?>
                    <button type="button" class="menu-toggle" id="menu-button" aria-controls="sidebar" aria-expanded="false">
                        <svg class="icon" aria-hidden="true"><use href="#i-menu"/></svg><span>Menu</span>
                    </button>
                    <?php if ($trail): ?>
                        <nav class="where" aria-label="You are here">
                            <ol>
                                <?php foreach ($trail as $position => $label): ?>
                                    <li<?= $position === count($trail) - 1 ? ' aria-current="page"' : '' ?>><?= h($label) ?></li>
                                <?php endforeach; ?>
                            </ol>
                        </nav>
                    <?php endif; ?>
                <?php else: ?>
                    <a class="brand brand--bar" href="<?= $base ?>/index.php">
                        <span class="brand__mark"><svg class="icon icon--fill" aria-hidden="true"><use href="#i-brand"/></svg></span>
                        <span class="brand__text"><strong>Atok MDRRMO</strong><small>Municipality of Atok, Benguet</small></span>
                    </a>
                <?php endif; ?>
                <div class="topbar__tools">
                    <?php if ($user): ?><div class="show-lg"><?php $textSizeButtons(); ?></div><?php else: ?><a class="topbar-link" href="#contact">Contact</a><?php $textSizeButtons(); ?><?php endif; ?>
                    <?php if ($user && !$user['must_change']): ?>
                        <div class="notif" data-notif data-endpoint="<?= $base ?>/notifications.php" data-user="<?= (int) $user['id'] ?>" data-token="<?= h($_SESSION['token']) ?>">
                            <button type="button" class="notif-bell" aria-haspopup="true" aria-expanded="false" aria-label="Notifications">
                                <svg class="icon" aria-hidden="true"><use href="#i-bell"/></svg>
                                <span class="notif-label" aria-hidden="true">Notifications</span>
                                <span class="notif-badge" hidden>0</span>
                            </button>
                            <div class="notif-panel" hidden>
                                <div class="notif-head">Notifications</div>
                                <ul class="notif-list"></ul>
                                <p class="notif-empty" hidden>You are all caught up.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                    <a class="sos" href="tel:+639218717244" aria-label="Emergency: call the MDRRM Office at 0921 871 7244">
                        <svg class="icon" aria-hidden="true"><use href="#i-phone"/></svg>
                        <span><small>Emergency</small><strong>0921 871 7244</strong></span>
                    </a>
                </div>
            </header>
        <?php endif; ?>
            <div class="offline-banner" id="offline-banner" role="status" hidden>
                No internet connection. Please stay on this page. Saving will work again when the signal returns.
            </div>
            <main class="page" id="main">
<?php if (isset($_SESSION['list_archive_message'])): ?><p class="alert alert-info" role="status"><?= h($_SESSION['list_archive_message']) ?></p><?php unset($_SESSION['list_archive_message']); endif; ?>
