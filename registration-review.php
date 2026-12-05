<?php
require __DIR__ . '/includes/session.php';
requireRole('staff');
go('households/index.php');
