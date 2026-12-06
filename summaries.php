<?php
// Forward older summary links to the staff dashboard and keep their filters.


require __DIR__ . '/includes/session.php';
requirePermission('reports.view');
$query = http_build_query(array_intersect_key($_GET, array_flip(['barangay', 'from', 'through', 'export'])));
header('Location: dashboard/reports.php' . ($query === '' ? '' : '?' . $query));
exit();
