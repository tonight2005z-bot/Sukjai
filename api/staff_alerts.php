<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if (!$user || !in_array($user['role'], ['staff', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'สงวนสิทธิ์เฉพาะเจ้าหน้าที่และผู้ดูแลระบบ'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = getPDO();
autoCancelNoShowBookings($pdo);
$alerts = getStaffIncomingAlerts($pdo, (int)$user['id'], (string)$user['role']);
$total = (int)$alerts['new_bookings'] + (int)$alerts['new_patients'] + (int)$alerts['unread_chats'] + (int)($alerts['overdue_close_count'] ?? 0);
if ($user['role'] === 'admin') {
    $total += (int)$alerts['new_admin_users'];
}

echo json_encode([
    'ok' => true,
    'new_bookings' => (int)$alerts['new_bookings'],
    'new_patients' => (int)$alerts['new_patients'],
    'new_admin_users' => (int)$alerts['new_admin_users'],
    'pending_screenings' => (int)$alerts['pending_screenings'],
    'unread_chats' => (int)$alerts['unread_chats'],
    'overdue_close_count' => (int)($alerts['overdue_close_count'] ?? 0),
    'auto_cancelled_newly' => (int)($alerts['auto_cancelled_newly'] ?? 0),
    'auto_cancelled_today_count' => (int)($alerts['auto_cancelled_today_count'] ?? 0),
    'unread_notifications' => (int)($alerts['unread_notifications'] ?? 0),
    'new_booking_items' => $alerts['new_booking_items'] ?? [],
    'new_patient_items' => $alerts['new_patient_items'] ?? [],
    'unread_chat_items' => $alerts['unread_chat_items'] ?? [],
    'overdue_close_items' => $alerts['overdue_close_items'] ?? [],
    'auto_cancelled_newly_items' => $alerts['auto_cancelled_newly_items'] ?? [],
    'auto_cancelled_today_items' => $alerts['auto_cancelled_today_items'] ?? [],
    'total' => $total,
], JSON_UNESCAPED_UNICODE);
