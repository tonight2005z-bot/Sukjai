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

function isTypingActive(?string $typingAt, int $ttlSeconds = 6): bool
{
    if (!$typingAt) {
        return false;
    }
    $ts = strtotime($typingAt);
    if ($ts === false) {
        return false;
    }
    return (time() - $ts) <= $ttlSeconds;
}

function formatChatMessages(PDO $pdo, array $rows, bool $isStaffOrAdmin): array
{
    $out = [];
    foreach ($rows as $row) {
        $role = (string)($row['sender_role'] ?? 'visitor');
        if ($role === 'staff') {
            $avatarUrl = userAvatarUrl($pdo, [
                'avatar_path' => $row['staff_avatar_path'] ?? null,
                'gender' => $row['staff_gender'] ?? 'หญิง',
            ]);
        } else {
            $avatarUrl = !empty($row['visitor_user_id'])
                ? userAvatarUrl($pdo, [
                    'avatar_path' => $row['visitor_avatar_path'] ?? null,
                    'gender' => $row['visitor_gender'] ?? null,
                ])
                : null;
        }
        $imageUrl = resolveStoredAssetUrl($pdo, $row['image_path'] ?? null);

        $out[] = [
            'id' => (int)$row['id'],
            'sender_role' => $role,
            'sender_display_name' => (string)$row['sender_display_name'],
            'sender_avatar_url' => $avatarUrl,
            'message' => (string)$row['message'],
            'image_url' => $imageUrl,
            'is_edited' => !empty($row['edited_at']),
            'edited_at' => $row['edited_at'] ?? null,
            'time_label' => (string)$row['time_label'],
            'created_at' => (string)$row['created_at'],
            'can_edit' => $isStaffOrAdmin ? ($role === 'staff') : ($role === 'visitor'),
            'can_delete' => $isStaffOrAdmin ? true : ($role === 'visitor'),
        ];
    }
    return $out;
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
                'staff_typing' => false,
                'staff_typing_name' => '',
            ]);
        }

        if (isset($_GET['mark_read']) && (string)$_GET['mark_read'] === '1' && (int)$chat['unread_by_user'] > 0) {
            $pdo->prepare('UPDATE support_chats SET unread_by_user = 0 WHERE id = ?')->execute([(int)$chat['id']]);
            $chat['unread_by_user'] = 0;
        }

        $mStmt = $pdo->prepare('
            SELECT m.id, m.sender_role, m.sender_display_name, m.message, m.image_path, m.edited_at,
                   DATE_FORMAT(m.created_at, \'%d/%m %H:%i\') AS time_label, m.created_at,
                   su.avatar_path AS staff_avatar_path, su.gender AS staff_gender,
                   sc.user_id AS visitor_user_id, vu.avatar_path AS visitor_avatar_path, vu.gender AS visitor_gender
            FROM support_messages m
            LEFT JOIN users su ON su.id = m.staff_user_id
            LEFT JOIN support_chats sc ON sc.id = m.chat_id
            LEFT JOIN users vu ON vu.id = sc.user_id
            WHERE m.chat_id = ?
            ORDER BY m.id ASC
            LIMIT 120
        ');
        $mStmt->execute([(int)$chat['id']]);
        $staffTyping = isTypingActive($chat['staff_typing_at'] ?? null);

        jsonOut([
            'ok' => true,
            'chat' => [
                'id' => (int)$chat['id'],
                'sender_name' => $chat['sender_name'],
                'sender_phone' => $chat['sender_phone'] ?? '',
                'status' => $chat['status'],
                'unread_by_user' => (int)$chat['unread_by_user'],
            ],
            'visitor_avatar_url' => $user ? userAvatarUrl($pdo, $user) : null,
            'messages' => formatChatMessages($pdo, $mStmt->fetchAll(), false),
            'unread_count' => (int)$chat['unread_by_user'],
            'staff_typing' => $staffTyping,
            'staff_typing_name' => $staffTyping ? (string)($chat['staff_typing_name'] ?? 'เจ้าหน้าที่ศูนย์ฯ') : '',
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
                   u.avatar_path AS member_avatar_path,
                   u.gender AS member_gender,
                   (SELECT m.message FROM support_messages m WHERE m.chat_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message,
                   (SELECT m.image_path FROM support_messages m WHERE m.chat_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_image_path,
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
            $r['avatar_url'] = $r['user_id']
                ? userAvatarUrl($pdo, [
                    'avatar_path' => $r['member_avatar_path'] ?? null,
                    'gender' => $r['member_gender'] ?? null,
                ])
                : null;
            $r['last_has_image'] = !empty($r['last_image_path']);
            unset($r['member_avatar_path'], $r['member_gender'], $r['last_image_path']);
            $r['unread_by_staff'] = (int)$r['unread_by_staff'];
            $r['visitor_typing'] = isTypingActive($r['visitor_typing_at'] ?? null);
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
            SELECT c.*, u.username AS member_username, u.role AS member_role,
                   u.avatar_path AS member_avatar_path, u.gender AS member_gender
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
            SELECT m.id, m.sender_role, m.sender_display_name, m.message, m.image_path, m.edited_at,
                   DATE_FORMAT(m.created_at, \'%d/%m %H:%i\') AS time_label, m.created_at,
                   su.avatar_path AS staff_avatar_path, su.gender AS staff_gender,
                   sc.user_id AS visitor_user_id, vu.avatar_path AS visitor_avatar_path, vu.gender AS visitor_gender
            FROM support_messages m
            LEFT JOIN users su ON su.id = m.staff_user_id
            LEFT JOIN support_chats sc ON sc.id = m.chat_id
            LEFT JOIN users vu ON vu.id = sc.user_id
            WHERE m.chat_id = ?
            ORDER BY m.id ASC
            LIMIT 200
        ');
        $mStmt->execute([$chatId]);

        $chatAvatarUrl = !empty($chat['user_id'])
            ? userAvatarUrl($pdo, [
                'avatar_path' => $chat['member_avatar_path'] ?? null,
                'gender' => $chat['member_gender'] ?? null,
            ])
            : null;

        jsonOut([
            'ok' => true,
            'chat' => [
                'id' => (int)$chat['id'],
                'user_id' => $chat['user_id'] ? (int)$chat['user_id'] : null,
                'sender_name' => $chat['sender_name'],
                'sender_phone' => $chat['sender_phone'] ?? '',
                'member_username' => $chat['member_username'] ?? null,
                'avatar_url' => $chatAvatarUrl,
                'status' => $chat['status'],
                'unread_by_staff' => (int)$chat['unread_by_staff'],
            ],
            'messages' => formatChatMessages($pdo, $mStmt->fetchAll(), true),
            'visitor_typing' => isTypingActive($chat['visitor_typing_at'] ?? null),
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
        $hasImageFile = !empty($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($message === '' && !$hasImageFile) {
            jsonOut(['ok' => false, 'message' => 'กรุณาพิมพ์ข้อความหรือแนบรูปภาพที่ต้องการสอบถาม'], 422);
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

        $storedImagePath = null;
        if ($hasImageFile) {
            $saveImg = saveUploadedImageToDb($pdo, 'chat_img', $_FILES['image'], 3 * 1024 * 1024, ['png', 'jpg', 'jpeg', 'webp'], $userId);
            if (empty($saveImg['ok'])) {
                jsonOut(['ok' => false, 'message' => (string)($saveImg['error'] ?? 'ไม่สามารถบันทึกรูปภาพได้')], 422);
            }
            $storedImagePath = (string)$saveImg['stored_path'];
        }

        if (!$chat) {
            $insChat = $pdo->prepare('
                INSERT INTO support_chats (user_id, visitor_key, sender_name, sender_phone, status, unread_by_staff, unread_by_user, visitor_typing_at, last_message_at)
                VALUES (?, ?, ?, ?, \'open\', 1, 0, NULL, NOW())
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
                    visitor_typing_at = NULL,
                    last_message_at = NOW()
                WHERE id = ?
            ')->execute([$userId, $senderName, $senderPhone, $chatId]);
        }

        $pdo->prepare('
            INSERT INTO support_messages (chat_id, sender_role, staff_user_id, sender_display_name, message, image_path)
            VALUES (?, \'visitor\', NULL, ?, ?, ?)
        ')->execute([$chatId, $senderName, $message, $storedImagePath]);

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
        $hasImageFile = !empty($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($chatId <= 0 || ($message === '' && !$hasImageFile)) {
            jsonOut(['ok' => false, 'message' => 'กรุณาระบุข้อความหรือแนบรูปภาพตอบกลับ'], 422);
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

        $storedImagePath = null;
        if ($hasImageFile) {
            $saveImg = saveUploadedImageToDb($pdo, 'chat_img', $_FILES['image'], 3 * 1024 * 1024, ['png', 'jpg', 'jpeg', 'webp'], (int)$user['id']);
            if (empty($saveImg['ok'])) {
                jsonOut(['ok' => false, 'message' => (string)($saveImg['error'] ?? 'ไม่สามารถบันทึกรูปภาพได้')], 422);
            }
            $storedImagePath = (string)$saveImg['stored_path'];
        }

        $staffName = (string)$user['full_name'];
        $pdo->prepare('
            INSERT INTO support_messages (chat_id, sender_role, staff_user_id, sender_display_name, message, image_path)
            VALUES (?, \'staff\', ?, ?, ?, ?)
        ')->execute([$chatId, (int)$user['id'], $staffName, $message, $storedImagePath]);

        $pdo->prepare('
            UPDATE support_chats
            SET status = \'open\',
                unread_by_staff = 0,
                unread_by_user = unread_by_user + 1,
                staff_typing_at = NULL,
                staff_typing_name = NULL,
                last_message_at = NOW()
            WHERE id = ?
        ')->execute([$chatId]);

        if (!empty($chat['user_id'])) {
            $notifPreview = $message !== ''
                ? mb_substr($message, 0, 120, 'UTF-8')
                : '[ส่งรูปภาพ]';
            createNotification(
                $pdo,
                (int)$chat['user_id'],
                null,
                'เจ้าหน้าที่ตอบกลับข้อความแชท',
                $staffName . ': ' . $notifPreview
            );
        }

        jsonOut([
            'ok' => true,
            'total_unread' => unreadStaffChatCount($pdo),
        ]);
    }

    if ($action === 'typing') {
        $isTyping = !empty($payload['is_typing']) && $payload['is_typing'] !== '0' && $payload['is_typing'] !== 'false';
        if ($isStaffOrAdmin && !empty($payload['chat_id'])) {
            $chatId = (int)$payload['chat_id'];
            if ($chatId > 0) {
                $staffName = (string)$user['full_name'];
                $pdo->prepare('
                    UPDATE support_chats
                    SET staff_typing_at = ?, staff_typing_name = ?
                    WHERE id = ?
                ')->execute([
                    $isTyping ? date('Y-m-d H:i:s') : null,
                    $isTyping ? $staffName : null,
                    $chatId,
                ]);
            }
            jsonOut(['ok' => true]);
        }

        $chat = findVisitorSupportChat($pdo, $user);
        if ($chat) {
            $pdo->prepare('UPDATE support_chats SET visitor_typing_at = ? WHERE id = ?')
                ->execute([$isTyping ? date('Y-m-d H:i:s') : null, (int)$chat['id']]);
        }
        jsonOut(['ok' => true]);
    }

    if ($action === 'edit_message') {
        $msgId = (int)($payload['message_id'] ?? 0);
        $newMsg = trim((string)($payload['message'] ?? ''));
        if ($msgId <= 0 || $newMsg === '') {
            jsonOut(['ok' => false, 'message' => 'กรุณาระบุข้อความที่ต้องการแก้ไข'], 422);
        }
        if (mb_strlen($newMsg, 'UTF-8') > 1500) {
            $newMsg = mb_substr($newMsg, 0, 1500, 'UTF-8');
        }

        $mStmt = $pdo->prepare('SELECT * FROM support_messages WHERE id = ? LIMIT 1');
        $mStmt->execute([$msgId]);
        $msgRow = $mStmt->fetch();
        if (!$msgRow) {
            jsonOut(['ok' => false, 'message' => 'ไม่พบข้อความที่ต้องการแก้ไข'], 404);
        }

        if ($isStaffOrAdmin) {
            if ($msgRow['sender_role'] !== 'staff') {
                jsonOut(['ok' => false, 'message' => 'ไม่สามารถแก้ไขข้อความของผู้รับบริการได้'], 403);
            }
        } else {
            $chat = findVisitorSupportChat($pdo, $user);
            if (!$chat || (int)$msgRow['chat_id'] !== (int)$chat['id'] || $msgRow['sender_role'] !== 'visitor') {
                jsonOut(['ok' => false, 'message' => 'คุณไม่มีสิทธิ์แก้ไขข้อความนี้'], 403);
            }
        }

        $pdo->prepare('UPDATE support_messages SET message = ?, edited_at = NOW() WHERE id = ?')
            ->execute([$newMsg, $msgId]);

        jsonOut([
            'ok' => true,
            'message_id' => $msgId,
            'message' => $newMsg,
        ]);
    }

    if ($action === 'delete_message') {
        $msgId = (int)($payload['message_id'] ?? 0);
        if ($msgId <= 0) {
            jsonOut(['ok' => false, 'message' => 'ไม่พบรหัสข้อความ'], 400);
        }

        $mStmt = $pdo->prepare('SELECT * FROM support_messages WHERE id = ? LIMIT 1');
        $mStmt->execute([$msgId]);
        $msgRow = $mStmt->fetch();
        if (!$msgRow) {
            jsonOut(['ok' => false, 'message' => 'ไม่พบข้อความที่ต้องการลบ'], 404);
        }

        $chatId = (int)$msgRow['chat_id'];
        if (!$isStaffOrAdmin) {
            $chat = findVisitorSupportChat($pdo, $user);
            if (!$chat || $chatId !== (int)$chat['id'] || $msgRow['sender_role'] !== 'visitor') {
                jsonOut(['ok' => false, 'message' => 'คุณไม่มีสิทธิ์ลบข้อความนี้'], 403);
            }
        }

        $pdo->prepare('DELETE FROM support_messages WHERE id = ?')->execute([$msgId]);
        if (!empty($msgRow['image_path'])) {
            deleteStoredAsset($pdo, (string)$msgRow['image_path']);
        }

        // อัปเดตสถานะอ่าน/เวลาข้อความล่าสุดให้สอดคล้องกับข้อความที่เหลือ
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM support_messages WHERE chat_id = ?');
        $cntStmt->execute([$chatId]);
        if ((int)$cntStmt->fetchColumn() === 0) {
            $pdo->prepare('UPDATE support_chats SET unread_by_staff = 0, unread_by_user = 0 WHERE id = ?')->execute([$chatId]);
        } elseif ($msgRow['sender_role'] === 'visitor') {
            $pdo->prepare('UPDATE support_chats SET unread_by_staff = GREATEST(0, unread_by_staff - 1) WHERE id = ?')->execute([$chatId]);
        } else {
            $pdo->prepare('UPDATE support_chats SET unread_by_user = GREATEST(0, unread_by_user - 1) WHERE id = ?')->execute([$chatId]);
        }

        jsonOut([
            'ok' => true,
            'deleted_id' => $msgId,
            'total_unread' => $isStaffOrAdmin ? unreadStaffChatCount($pdo) : 0,
        ]);
    }

    if ($action === 'reset_chat') {
        $targetChatId = 0;
        if ($isStaffOrAdmin) {
            $targetChatId = (int)($payload['chat_id'] ?? 0);
            if ($targetChatId <= 0) {
                jsonOut(['ok' => false, 'message' => 'กรุณาระบุบทสนทนาที่ต้องการรีเซ็ต'], 400);
            }
        } else {
            $chat = findVisitorSupportChat($pdo, $user);
            if (!$chat) {
                jsonOut(['ok' => true, 'message' => 'รีเซ็ตข้อความแชทเรียบร้อยแล้ว']);
            }
            $targetChatId = (int)$chat['id'];
        }

        $imgStmt = $pdo->prepare('SELECT image_path FROM support_messages WHERE chat_id = ? AND image_path IS NOT NULL');
        $imgStmt->execute([$targetChatId]);
        foreach ($imgStmt->fetchAll(PDO::FETCH_COLUMN) as $imgPath) {
            deleteStoredAsset($pdo, (string)$imgPath);
        }
        $pdo->prepare('DELETE FROM support_messages WHERE chat_id = ?')->execute([$targetChatId]);
        $pdo->prepare('
            UPDATE support_chats
            SET unread_by_staff = 0,
                unread_by_user = 0,
                visitor_typing_at = NULL,
                staff_typing_at = NULL,
                staff_typing_name = NULL
            WHERE id = ?
        ')->execute([$targetChatId]);

        jsonOut([
            'ok' => true,
            'chat_id' => $targetChatId,
            'total_unread' => $isStaffOrAdmin ? unreadStaffChatCount($pdo) : 0,
            'message' => 'รีเซ็ตข้อความในแชทเรียบร้อยแล้ว',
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
