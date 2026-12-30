<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

$preservedGateVer = $_SESSION['site_gate_ver'] ?? null;
unset($_SESSION['user_id'], $_SESSION['flash']);
session_regenerate_id(true);
if ($preservedGateVer !== null) {
    $_SESSION['site_gate_ver'] = (int)$preservedGateVer;
}

setFlash('info', 'ออกจากระบบเรียบร้อยแล้ว');
redirect('index.php');
