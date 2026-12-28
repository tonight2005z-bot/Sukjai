<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['executive', 'admin', 'staff']);
$pdo = getPDO();

require __DIR__ . '/../includes/system_dashboard_view.php';
