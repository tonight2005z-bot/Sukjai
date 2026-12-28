<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody)) {
    $rawBody = '';
}
$signature = (string)($_SERVER['HTTP_X_LINE_SIGNATURE'] ?? '');

$pdo = getPDO();
ensureLineTables($pdo);

if (lineGetChannelSecret() === '') {
    $pdo->prepare('
        INSERT INTO line_message_logs (event_type, message_preview, status, error_message)
        VALUES (\'webhook_error\', \'รับ Webhook ไม่สำเร็จ\', \'failed\', \'ยังไม่ได้ตั้งค่า LINE_CHANNEL_SECRET ใน Environment Variables\')
    ')->execute();
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'LINE_CHANNEL_SECRET is not configured'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!lineVerifyWebhookSignature($rawBody, $signature)) {
    $pdo->prepare('
        INSERT INTO line_message_logs (event_type, message_preview, status, error_message)
        VALUES (\'webhook_invalid_signature\', \'ตรวจสอบลายเซ็น X-Line-Signature ไม่ผ่าน\', \'failed\', \'Invalid X-Line-Signature\')
    ')->execute();
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid signature'], JSON_UNESCAPED_UNICODE);
    exit;
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload'], JSON_UNESCAPED_UNICODE);
    exit;
}

$events = $payload['events'] ?? [];
if (!is_array($events)) {
    $events = [];
}

$settings = getSiteSettings($pdo);
$centerName = (string)($settings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน');

foreach ($events as $event) {
    if (!is_array($event)) {
        continue;
    }

    $eventType = (string)($event['type'] ?? '');
    $replyToken = (string)($event['replyToken'] ?? '');
    $sourceUserId = trim((string)($event['source']['userId'] ?? ''));
    $maskedSource = lineMaskUserId($sourceUserId);

    if ($eventType === 'follow') {
        $pdo->prepare('
            INSERT INTO line_message_logs (line_user_id_masked, event_type, message_preview, status, sent_at)
            VALUES (?, \'webhook_follow\', \'ผู้ใช้เพิ่มเพื่อน LINE Official Account\', \'sent\', NOW())
        ')->execute([$maskedSource]);

        if ($replyToken !== '' && lineGetChannelAccessToken() !== '') {
            lineReplyMessage(
                $replyToken,
                "สวัสดีค่ะ ยินดีต้อนรับสู่ {$centerName}\n"
                . "หากต้องการรับแจ้งเตือนการจองคิวและนัดหมายผ่าน LINE:\n"
                . "1. เข้าสู่ระบบเว็บไซต์ไปที่เมนู \"ข้อมูลส่วนตัว\"\n"
                . "2. กดปุ่ม \"เชื่อมต่อบัญชี LINE\" เพื่อรับรหัสยืนยัน (SKL-...)\n"
                . "3. นำรหัสดังกล่าวมาส่งในแชทนี้เพื่อยืนยันการเชื่อมต่อ"
            );
        }
        continue;
    }

    if ($eventType === 'unfollow' && lineIsValidUserId($sourceUserId)) {
        $uStmt = $pdo->prepare('SELECT id FROM users WHERE line_user_id = ? LIMIT 1');
        $uStmt->execute([$sourceUserId]);
        $unlinkedUserId = $uStmt->fetchColumn();

        $pdo->prepare('UPDATE users SET line_user_id = NULL, line_linked_at = NULL WHERE line_user_id = ?')
            ->execute([$sourceUserId]);

        $pdo->prepare('
            INSERT INTO line_message_logs (user_id, line_user_id_masked, event_type, message_preview, status, sent_at)
            VALUES (?, ?, \'webhook_unfollow\', \'ผู้ใช้ยกเลิกการติดตาม (Unfollow) ระบบยกเลิกการเชื่อมต่อ LINE แล้ว\', \'sent\', NOW())
        ')->execute([$unlinkedUserId ? (int)$unlinkedUserId : null, $maskedSource]);
        continue;
    }

    if ($eventType === 'message' && (($event['message']['type'] ?? '') === 'text')) {
        $text = trim((string)($event['message']['text'] ?? ''));
        $linkRes = lineConsumeLinkCode($pdo, $text, $sourceUserId);

        if (!empty($linkRes['ok'])) {
            $linkedUid = (int)$linkRes['user_id'];
            $linkedName = (string)$linkRes['full_name'];

            $pdo->prepare('
                INSERT INTO line_message_logs (user_id, line_user_id_masked, event_type, message_preview, status, sent_at)
                VALUES (?, ?, \'account_linked\', ?, \'sent\', NOW())
            ')->execute([$linkedUid, $maskedSource, 'เชื่อมต่อบัญชี LINE สำเร็จ: ' . $linkedName]);

            createNotification(
                $pdo,
                $linkedUid,
                null,
                'เชื่อมต่อบัญชี LINE สำเร็จ',
                'ระบบเชื่อมต่อบัญชีของคุณกับ LINE Official Account เรียบร้อยแล้ว สามารถรับแจ้งเตือนคิวบริการและนัดหมายล่วงหน้าได้ทันที',
                false
            );

            if ($replyToken !== '' && lineGetChannelAccessToken() !== '') {
                lineReplyMessage(
                    $replyToken,
                    "{$centerName}\nเชื่อมต่อบัญชี LINE สำเร็จแล้ว\nชื่อผู้ใช้งาน: {$linkedName}\n\nระบบจะแจ้งเตือนเมื่อมีการจองคิวสำเร็จ อัปเดตสถานะคิว ยกเลิกคิว และเตือนก่อนถึงวันนัด 1 วัน"
                );
            }
        } elseif (!empty($linkRes['matched_code'])) {
            $reason = (string)($linkRes['reason'] ?? 'invalid');
            $reasonTh = match ($reason) {
                'already_used' => 'รหัสเชื่อมต่อนี้ถูกใช้งานแล้ว',
                'expired' => 'รหัสเชื่อมต่อหมดอายุแล้ว (เกิน 15 นาที)',
                'not_found' => 'ไม่พบรหัสเชื่อมต่อนี้ในระบบ',
                default => 'รหัสเชื่อมต่อไม่ถูกต้อง',
            };
            $pdo->prepare('
                INSERT INTO line_message_logs (line_user_id_masked, event_type, message_preview, status, error_message)
                VALUES (?, \'account_link_failed\', \'เชื่อมต่อบัญชี LINE ไม่สำเร็จ\', \'failed\', ?)
            ')->execute([$maskedSource, $reasonTh]);

            if ($replyToken !== '' && lineGetChannelAccessToken() !== '') {
                lineReplyMessage(
                    $replyToken,
                    "ไม่สามารถเชื่อมต่อบัญชี LINE ได้ ({$reasonTh})\nกรุณากลับไปที่หน้า \"ข้อมูลส่วนตัว\" บนเว็บไซต์ แล้วกดสร้างรหัสเชื่อมต่อใหม่อีกครั้ง"
                );
            }
        } else {
            if ($replyToken !== '' && lineGetChannelAccessToken() !== '') {
                lineReplyMessage(
                    $replyToken,
                    "{$centerName}\nหากต้องการเชื่อมต่อบัญชีเพื่อรับแจ้งเตือนคิวบริการ กรุณากดปุ่ม \"เชื่อมต่อบัญชี LINE\" ในเมนู \"ข้อมูลส่วนตัว\" บนเว็บไซต์ แล้วส่งรหัส (SKL-...) กลับมาที่แชทนี้ได้เลยค่ะ"
                );
            }
        }
    }
}

echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
