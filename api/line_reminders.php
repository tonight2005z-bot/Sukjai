<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

$pdo = getPDO();
ensureLineTables($pdo);

$isCli = (PHP_SAPI === 'cli');
$user = $isCli ? null : currentUser();
$isAdmin = $user && ($user['role'] ?? '') === 'admin';

$cronKeyExpected = lineGetReminderCronKey();
$cronKeyGiven = (string)($_SERVER['HTTP_X_CRON_KEY'] ?? ($_GET['key'] ?? ''));
$isValidCronKey = ($cronKeyExpected !== '' && $cronKeyGiven !== '' && hash_equals($cronKeyExpected, $cronKeyGiven));

if (!$isCli && !$isAdmin && !$isValidCronKey) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'ไม่ได้รับอนุญาตให้เรียกใช้งาน Endpoint แจ้งเตือนล่วงหน้า (ต้องใช้สิทธิ์ผู้ดูแลระบบหรือ Cron Key)',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!$isCli && $isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
}

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
$actorId = $user ? (int)$user['id'] : null;
$stats = lineSendUpcomingReminders($pdo, $limit, $actorId);

if ($isCli) {
    echo json_encode(['ok' => true] + $stats, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit;
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true] + $stats, JSON_UNESCAPED_UNICODE);
