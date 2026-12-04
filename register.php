<?php
// Keep existing links and previously opened registration forms working.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php#registration');
    exit;
}
$legacyRegistration = true;
require __DIR__ . '/index.php';
