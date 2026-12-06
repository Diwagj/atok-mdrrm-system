<?php
// Pass the current barangay along when switching dashboard sections.


if (!isset($user) || $user['role'] !== 'staff') {
    http_response_code(403);
    exit();
}
$currentTab = basename($_SERVER['SCRIPT_NAME']);
?>
<h1><?= $currentTab === 'weather.php' ? 'PAGASA weather' : 'Staff dashboard' ?></h1>
<nav class="nav nav-tabs mb-3" aria-label="Staff dashboard sections">
    <a class="nav-link <?= $currentTab === 'staff.php' ? 'active' : '' ?>" <?= $currentTab === 'staff.php' ? 'aria-current="page"' : '' ?> href="staff.php?barangay=<?= urlencode($area) ?>">Overview</a>
    <a class="nav-link <?= $currentTab === 'reports.php' ? 'active' : '' ?>" <?= $currentTab === 'reports.php' ? 'aria-current="page"' : '' ?> href="reports.php?barangay=<?= urlencode($area) ?>">Disaster Reports</a>
    <a class="nav-link <?= $currentTab === 'weather.php' ? 'active' : '' ?>" <?= $currentTab === 'weather.php' ? 'aria-current="page"' : '' ?> href="weather.php?barangay=<?= urlencode($area) ?>">Weather</a>
    <a class="nav-link <?= $currentTab === 'sitrep.php' ? 'active' : '' ?>" <?= $currentTab === 'sitrep.php' ? 'aria-current="page"' : '' ?> href="sitrep.php?barangay=<?= urlencode($area) ?>">Situational Reports</a>
</nav>
