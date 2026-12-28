<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = getPDO();
ensureSupportChatTables($pdo);
$user = currentUser();
$isStaffOrAdmin = $user && in_array($user['role'], ['staff', 'admin'], true);

function jsonOut(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode = (string)($_GET['mode'] ?? 'my');

    if ($mode === 'my') {
        $chat = findVisitorSupportChat($pdo, $user);
        if (!$chat) {
            jsonOut([
                'ok' => true,
                'chat' => null,
                'messages' => [],
                'unread_count' => 0,
            ]);
        }

        if (isset($_GET['mark_read']) && (string)$_GET['mark_read'] === '1' && (int)$chat['unread_by_user'] > 0) {
            $pdo->prepare('UPDATE support_chats SET unread_by_user = 0 WHERE id = ?')->execute([(int)$chat['id']]);
            $chat['unread_by_user'] = 0;
        }

        $mStmt = $pdo->prepare('
            SELECT id, sender_role, sender_display_name, message, DATE_FORMAT(created_at, \'%d/%m %H:%i\') AS time_label, created_at
            FROM support_messages
            WHERE chat_id = ?
            ORDER BY id ASC
            LIMIT 120
        ');
        $mStmt->execute([(int)$chat['id']]);

        jsonOut([
            'ok' => true,
            'chat' => [
                'id' => (int)$chat['id'],
                'sender_name' => $chat['sender_name'],
                'sender_phone' => $chat['sender_phone'] ?? '',
                'status' => $chat['status'],
                'unread_by_user' => (int)$chat['unread_by_user'],
            ],
            'messages' => $mStmt->fetchAll(),
            'unread_count' => (int)$chat['unread_by_user'],
        ]);
    }

    if ($mode === 'staff_list') {
        if (!$isStaffOrAdmin) {
            jsonOut(['ok' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึงข้อความติดต่อสอบถาม'], 403);
        }

        $filter = (string)($_GET['filter'] ?? 'all');
        $q = trim((string)($_GET['q'] ?? ''));

        $sql = "
            SELECT c.*,
                   u.username AS member_username,
                   (SELECT m.message FROM support_messages m WHERE m.chat_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message,
                   (SELECT m.sender_role FROM support_messages m WHERE m.chat_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_sender_role
            FROM support_chats c
            LEFT JOIN users u ON u.id = c.user_id
            WHERE 1=1
        ";
        $params = [];
        if ($filter === 'unread') {
            $sql .= ' AND c.unread_by_staff > 0';
        } elseif ($filter === 'open') {
            $sql .= " AND c.status = 'open'";
        }
        if ($q !== '') {
            $sql .= ' AND (c.sender_name LIKE ? OR c.sender_phone LIKE ?)';
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        $sql .= ' ORDER BY c.unread_by_staff DESC, c.last_message_at DESC, c.id DESC LIMIT 100';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['user_id'] = $r['user_id'] ? (int)$r['user_id'] : null;
            $r['unread_by_staff'] = (int)$r['unread_by_staff'];
            $r['last_time_label'] = date('d/m H:i', strtotime((string)$r['last_message_at']));
        }
        unset($r);

        jsonOut([
            'ok' => true,
            'total_unread' => unreadStaffChatCount($pdo),
            'chats' => $rows,
        ]);
    }

    if ($mode === 'staff_thread') {
        if (!$isStaffOrAdmin) {
            jsonOut(['ok' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึงบทสนทนานี้'], 403);
        }

        $chatId = (int)($_GET['chat_id'] ?? 0);
        if ($chatId <= 0) {
            jsonOut(['ok' => false, 'message' => 'ไม่พบรหัสบทสนทนา'], 400);
        }

        $cStmt = $pdo->prepare('
            SELECT c.*, u.username AS member_username, u.role AS member_role
            FROM support_chats c
            LEFT JOIN users u ON u.id = c.user_id
            WHERE c.id = ?
            LIMIT 1
        ');
        $cStmt->execute([$chatId]);
        $chat = $cStmt->fetch();
        if (!$chat) {
            jsonOut(['ok' => false, 'message' => 'ไม่พบบทสนทนานี้'], 404);
        }

        if (isset($_GET['mark_read']) && (string)$_GET['mark_read'] === '1' && (int)$chat['unread_by_staff'] > 0) {
            $pdo->prepare('UPDATE support_chats SET unread_by_staff = 0 WHERE id = ?')->execute([$chatId]);
            $chat['unread_by_staff'] = 0;
        }

        $mStmt = $pdo->prepare('
            SELECT id, sender_role, sender_display_name, message, DATE_FORMAT(created_at, \'%d/%m %H:%i\') AS time_label, created_at
            FROM support_messages
            WHERE chat_id = ?
            ORDER BY id ASC
            LIMIT 200
        ');
        $mStmt->execute([$chatId]);

        jsonOut([
            'ok' => true,
            'chat' => [
                'id' => (int)$chat['id'],
                'user_id' => $chat['user_id'] ? (int)$chat['user_id'] : null,
                'sender_name' => $chat['sender_name'],
                'sender_phone' => $chat['sender_phone'] ?? '',
                'member_username' => $chat['member_username'] ?? null,
                'status' => $chat['status'],
                'unread_by_staff' => (int)$chat['unread_by_staff'],
            ],
            'messages' => $mStmt->fetchAll(),
            'total_unread' => unreadStaffChatCount($pdo),
        ]);
    }

    jsonOut(['ok' => false, 'message' => 'โหมดไม่ถูกต้อง'], 400);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $payload = $_POST;
    if (empty($payload) && is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }

    $token = (string)($payload['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        jsonOut(['ok' => false, 'message' => 'รหัสความปลอดภัยหมดอายุ กรุณารีเฟรชหน้าเว็บ'], 403);
    }

    $action = (string)($payload['action'] ?? '');

    if ($action === 'send_visitor') {
        $message = trim((string)($payload['message'] ?? ''));
        if ($message === '') {
            jsonOut(['ok' => false, 'message' => 'กรุณาพิมพ์ข้อความที่ต้องการสอบถาม'], 422);
        }
        if (mb_strlen($message, 'UTF-8') > 1500) {
            $message = mb_substr($message, 0, 1500, 'UTF-8');
        }

        $chat = findVisitorSupportChat($pdo, $user);
        $visitorKey = getChatVisitorKey();

        if ($user) {
            $senderName = (string)$user['full_name'];
            $senderPhone = trim((string)($user['phone'] ?? '')) ?: null;
            $userId = (int)$user['id'];
        } else {
            $senderName = trim((string)($payload['sender_name'] ?? ($chat['sender_name'] ?? '')));
            $senderPhone = trim((string)($payload['sender_phone'] ?? ($chat['sender_phone'] ?? ''))) ?: null;
            $userId = null;
            if ($senderName === '') {
                jsonOut(['ok' => false, 'message' => 'กรุณาระบุชื่อ-นามสกุลผู้ติดต่อก่อนส่งข้อความ'], 422);
            }
        }

        if (!$chat) {
            $insChat = $pdo->prepare('
                INSERT INTO support_chats (user_id, visitor_key, sender_name, sender_phone, status, unread_by_staff, unread_by_user, last_message_at)
                VALUES (?, ?, ?, ?, \'open\', 1, 0, NOW())
            ');
            $insChat->execute([$userId, $visitorKey, $senderName, $senderPhone]);
            $chatId = (int)$pdo->lastInsertId();
        } else {
            $chatId = (int)$chat['id'];
            $pdo->prepare('
                UPDATE support_chats
                SET user_id = COALESCE(user_id, ?),
                    sender_name = ?,
                    sender_phone = COALESCE(?, sender_phone),
                    status = \'open\',
                    unread_by_staff = unread_by_staff + 1,
                    unread_by_user = 0,
                    last_message_at = NOW()
                WHERE id = ?
            ')->execute([$userId, $senderName, $senderPhone, $chatId]);
        }

        $pdo->prepare('
            INSERT INTO support_messages (chat_id, sender_role, staff_user_id, sender_display_name, message)
            VALUES (?, \'visitor\', NULL, ?, ?)
        ')->execute([$chatId, $senderName, $message]);

        jsonOut([
            'ok' => true,
            'chat_id' => $chatId,
            'message' => 'ส่งข้อความถึงเจ้าหน้าที่เรียบร้อยแล้ว',
        ]);
    }

    if ($action === 'send_staff') {
        if (!$isStaffOrAdmin) {
            jsonOut(['ok' => false, 'message' => 'สงวนสิทธิ์เฉพาะเจ้าหน้าที่และผู้ดูแลระบบ'], 403);
        }

        $chatId = (int)($payload['chat_id'] ?? 0);
        $message = trim((string)($payload['message'] ?? ''));
        if ($chatId <= 0 || $message === '') {
            jsonOut(['ok' => false, 'message' => 'กรุณาระบุข้อความตอบกลับ'], 422);
        }
        if (mb_strlen($message, 'UTF-8') > 1500) {
            $message = mb_substr($message, 0, 1500, 'UTF-8');
        }

        $cStmt = $pdo->prepare('SELECT * FROM support_chats WHERE id = ? LIMIT 1');
        $cStmt->execute([$chatId]);
        $chat = $cStmt->fetch();
        if (!$chat) {
            jsonOut(['ok' => false, 'message' => 'ไม่พบบทสนทนาที่ระบุ'], 404);
        }

        $staffName = (string)$user['full_name'];
        $pdo->prepare('
            INSERT INTO support_messages (chat_id, sender_role, staff_user_id, sender_display_name, message)
            VALUES (?, \'staff\', ?, ?, ?)
        ')->execute([$chatId, (int)$user['id'], $staffName, $message]);

        $pdo->prepare('
            UPDATE support_chats
            SET status = \'open\',
                unread_by_staff = 0,
                unread_by_user = unread_by_user + 1,
                last_message_at = NOW()
            WHERE id = ?
        ')->execute([$chatId]);

        if (!empty($chat['user_id'])) {
            createNotification(
                $pdo,
                (int)$chat['user_id'],
                null,
                'เจ้าหน้าที่ตอบกลับข้อความแชท',
                $staffName . ': ' . mb_substr($message, 0, 120, 'UTF-8')
            );
        }

        jsonOut([
            'ok' => true,
            'total_unread' => unreadStaffChatCount($pdo),
        ]);
    }

    if ($action === 'toggle_status') {
        if (!$isStaffOrAdmin) {
            jsonOut(['ok' => false, 'message' => 'สงวนสิทธิ์เฉพาะเจ้าหน้าที่และผู้ดูแลระบบ'], 403);
        }
        $chatId = (int)($payload['chat_id'] ?? 0);
        $newStatus = ($payload['status'] ?? '') === 'closed' ? 'closed' : 'open';
        if ($chatId > 0) {
            $pdo->prepare('UPDATE support_chats SET status = ?, unread_by_staff = 0 WHERE id = ?')->execute([$newStatus, $chatId]);
        }
        jsonOut([
            'ok' => true,
            'status' => $newStatus,
            'total_unread' => unreadStaffChatCount($pdo),
        ]);
    }

    jsonOut(['ok' => false, 'message' => 'คำสั่งไม่ถูกต้อง'], 400);
}

jsonOut(['ok' => false, 'message' => 'Method not allowed'], 405);
