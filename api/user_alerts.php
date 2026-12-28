<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if (!$user || $user['role'] !== 'user') {
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = getPDO();
autoCancelNoShowBookings($pdo);

$updates = getUnreadBookingUpdateAlerts($pdo, (int)$user['id']);
$totalUnread = unreadNotificationCount($pdo, (int)$user['id']);

$items = [];
foreach ($updates['items'] as $row) {
    $bid = (int)($row['booking_id'] ?? 0);
    $items[] = [
        'id' => (int)$row['id'],
        'booking_id' => $bid,
        'title' => (string)$row['title'],
        'message' => (string)$row['message'],
        'created_at' => (string)$row['created_at'],
        'url' => baseUrl('user/bookings.php' . ($bid > 0 ? '#booking-' . $bid : '')),
    ];
}

echo json_encode([
    'ok' => true,
    'unread_booking_updates' => (int)$updates['count'],
    'unread_notifications' => $totalUnread,
    'updated_booking_ids' => $updates['booking_ids'],
    'items' => $items,
], JSON_UNESCAPED_UNICODE);
