<?php
declare(strict_types=1);

/**
 * LINE Messaging API Helpers (Server-Side Only)
 * - อ่าน Channel Access Token และ Channel Secret จาก Server Environment Variables เท่านั้น
 * - ห้ามส่งข้อมูลสุขภาพหรือผลคัดกรองที่ละเอียดผ่าน LINE
 * - หากส่ง LINE ไม่สำเร็จ ต้องไม่กระทบการทำงานหลักของการจอง/ยกเลิก/อัปเดตคิว
 */

function lineLoadLocalEnvFallback(): array
{
    static $envCache = null;
    if ($envCache !== null) {
        return $envCache;
    }
    $envCache = [];

    $candidates = [
        dirname(__DIR__, 2) . '/.env',
        dirname(__DIR__) . '/.env',
    ];
    foreach ($candidates as $file) {
        if (!is_file($file) || !is_readable($file)) {
            continue;
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            continue;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            if ($k === '') {
                continue;
            }
            if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                $v = substr($v, 1, -1);
            }
            if (!array_key_exists($k, $envCache)) {
                $envCache[$k] = $v;
            }
        }
    }
    return $envCache;
}

function lineGetServerEnv(string $name): string
{
    $candidates = [
        $_SERVER[$name] ?? null,
        $_SERVER['REDIRECT_' . $name] ?? null,
        $_ENV[$name] ?? null,
    ];
    foreach ($candidates as $val) {
        if (is_string($val) && trim($val) !== '') {
            return trim($val);
        }
    }
    $g = getenv($name);
    if (is_string($g) && trim($g) !== '') {
        return trim($g);
    }
    $fallback = lineLoadLocalEnvFallback();
    return isset($fallback[$name]) ? trim((string)$fallback[$name]) : '';
}

function lineGetChannelAccessToken(): string
{
    return lineGetServerEnv('LINE_CHANNEL_ACCESS_TOKEN');
}

function lineGetChannelSecret(): string
{
    return lineGetServerEnv('LINE_CHANNEL_SECRET');
}

function lineGetOaAddFriendUrl(): string
{
    $directUrl = lineGetServerEnv('LINE_OA_ADD_URL');
    if ($directUrl !== '' && preg_match('#^https://line\.me/#i', $directUrl)) {
        return $directUrl;
    }
    $basicId = lineGetServerEnv('LINE_BOT_BASIC_ID');
    if ($basicId !== '') {
        if (!str_starts_with($basicId, '@')) {
            $basicId = '@' . $basicId;
        }
        return 'https://line.me/R/ti/p/' . rawurlencode($basicId);
    }
    return '';
}

function lineGetReminderCronKey(): string
{
    return lineGetServerEnv('LINE_REMINDER_CRON_KEY');
}

function lineGetConfigStatus(): array
{
    $hasToken = lineGetChannelAccessToken() !== '';
    $hasSecret = lineGetChannelSecret() !== '';
    $oaUrl = lineGetOaAddFriendUrl();
    return [
        'has_access_token' => $hasToken,
        'has_channel_secret' => $hasSecret,
        'is_ready' => $hasToken && $hasSecret,
        'has_oa_url' => $oaUrl !== '',
        'oa_add_url' => $oaUrl,
        'curl_available' => function_exists('curl_init'),
    ];
}

function lineIsValidUserId(?string $lineUserId): bool
{
    $val = trim((string)$lineUserId);
    return $val !== '' && (bool)preg_match('/^U[0-9a-fA-F]{32}$/', $val);
}

function lineMaskUserId(?string $lineUserId): string
{
    $val = trim((string)$lineUserId);
    if ($val === '') {
        return '-';
    }
    if (strlen($val) <= 10) {
        return substr($val, 0, 3) . '••••';
    }
    return substr($val, 0, 5) . '••••••••' . substr($val, -4);
}

function ensureLineTables(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $colStmt = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'line_linked_at'");
        if (!$colStmt->fetch()) {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `line_linked_at` DATETIME DEFAULT NULL AFTER `line_user_id`");
        }
    } catch (Throwable $e) {
        // คงการทำงานต่อ
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `line_link_tokens` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `user_id` INT UNSIGNED NOT NULL,
              `link_code` VARCHAR(32) NOT NULL,
              `token_hash` CHAR(64) NOT NULL,
              `expires_at` DATETIME NOT NULL,
              `used_at` DATETIME DEFAULT NULL,
              `linked_line_user_id` VARCHAR(100) DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_line_link_hash` (`token_hash`),
              KEY `idx_line_link_user` (`user_id`, `expires_at`),
              CONSTRAINT `fk_line_link_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `line_message_logs` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `user_id` INT UNSIGNED DEFAULT NULL,
              `booking_id` INT UNSIGNED DEFAULT NULL,
              `line_user_id_masked` VARCHAR(40) DEFAULT NULL,
              `event_type` VARCHAR(50) NOT NULL,
              `dedupe_key` VARCHAR(128) DEFAULT NULL,
              `message_preview` VARCHAR(500) NOT NULL,
              `status` ENUM('pending', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'pending',
              `http_status` SMALLINT UNSIGNED DEFAULT NULL,
              `line_request_id` VARCHAR(100) DEFAULT NULL,
              `error_message` TEXT DEFAULT NULL,
              `created_by_user_id` INT UNSIGNED DEFAULT NULL,
              `sent_at` DATETIME DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_line_dedupe` (`dedupe_key`),
              KEY `idx_line_log_user` (`user_id`, `created_at`),
              KEY `idx_line_log_booking` (`booking_id`, `event_type`),
              KEY `idx_line_log_status` (`status`, `created_at`),
              CONSTRAINT `fk_line_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
              CONSTRAINT `fk_line_log_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        // คงการทำงานต่อ
    }
}

function lineGenerateLinkToken(PDO $pdo, int $userId, int $ttlMinutes = 15): array
{
    ensureLineTables($pdo);

    // ทำให้รหัสเดิมที่ยังไม่ใช้หมดอายุทันที เพื่อป้องกันการใช้รหัสเก่าซ้ำ
    $pdo->prepare('
        UPDATE line_link_tokens
        SET expires_at = NOW()
        WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW()
    ')->execute([$userId]);

    $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $maxIdx = strlen($alphabet) - 1;
    $raw = '';
    for ($i = 0; $i < 8; $i++) {
        $raw .= $alphabet[random_int(0, $maxIdx)];
    }
    $code = 'SKL-' . $raw;
    $tokenHash = hash('sha256', strtoupper($code));
    $expiresAt = date('Y-m-d H:i:s', time() + (max(5, $ttlMinutes) * 60));

    $pdo->prepare('
        INSERT INTO line_link_tokens (user_id, link_code, token_hash, expires_at)
        VALUES (?, ?, ?, ?)
    ')->execute([$userId, $code, $tokenHash, $expiresAt]);

    return [
        'code' => $code,
        'expires_at' => $expiresAt,
    ];
}

function lineGetActiveLinkToken(PDO $pdo, int $userId): ?array
{
    ensureLineTables($pdo);
    $stmt = $pdo->prepare('
        SELECT id, link_code, expires_at, created_at
        FROM line_link_tokens
        WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW()
        ORDER BY id DESC
        LIMIT 1
    ');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function lineDisconnectUser(PDO $pdo, int $userId): void
{
    ensureLineTables($pdo);
    $pdo->prepare('UPDATE users SET line_user_id = NULL, line_linked_at = NULL WHERE id = ?')->execute([$userId]);
    $pdo->prepare('UPDATE line_link_tokens SET expires_at = NOW() WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW()')->execute([$userId]);
}

function lineConsumeLinkCode(PDO $pdo, string $rawMessageText, string $lineUserId): array
{
    ensureLineTables($pdo);

    if (!lineIsValidUserId($lineUserId)) {
        return ['ok' => false, 'matched_code' => false, 'reason' => 'invalid_line_user_id'];
    }

    if (!preg_match('/(?:เชื่อมบัญชี\s*)?(SKL-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{6,16})/i', trim($rawMessageText), $m)) {
        return ['ok' => false, 'matched_code' => false, 'reason' => 'no_code_pattern'];
    }

    $normalizedCode = strtoupper($m[1]);
    $tokenHash = hash('sha256', $normalizedCode);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('
            SELECT id, user_id, expires_at, used_at
            FROM line_link_tokens
            WHERE token_hash = ?
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([$tokenHash]);
        $tokenRow = $stmt->fetch();

        if (!$tokenRow) {
            $pdo->rollBack();
            return ['ok' => false, 'matched_code' => true, 'reason' => 'not_found'];
        }
        if ($tokenRow['used_at'] !== null) {
            $pdo->rollBack();
            return ['ok' => false, 'matched_code' => true, 'reason' => 'already_used'];
        }
        if (strtotime((string)$tokenRow['expires_at']) < time()) {
            $pdo->rollBack();
            return ['ok' => false, 'matched_code' => true, 'reason' => 'expired'];
        }

        $targetUserId = (int)$tokenRow['user_id'];

        // 1 LINE User ID ผูกกับ 1 บัญชีเว็บไซต์ เพื่อป้องกันการรับแจ้งเตือนข้ามบุคคล
        $pdo->prepare('UPDATE users SET line_user_id = NULL, line_linked_at = NULL WHERE line_user_id = ? AND id <> ?')
            ->execute([$lineUserId, $targetUserId]);

        $pdo->prepare('UPDATE users SET line_user_id = ?, line_linked_at = NOW() WHERE id = ?')
            ->execute([$lineUserId, $targetUserId]);

        $pdo->prepare('UPDATE line_link_tokens SET used_at = NOW(), linked_line_user_id = ? WHERE id = ?')
            ->execute([$lineUserId, (int)$tokenRow['id']]);

        $uStmt = $pdo->prepare('SELECT full_name FROM users WHERE id = ? LIMIT 1');
        $uStmt->execute([$targetUserId]);
        $fullName = (string)($uStmt->fetchColumn() ?: 'ผู้รับบริการ');

        $pdo->commit();
        return [
            'ok' => true,
            'matched_code' => true,
            'user_id' => $targetUserId,
            'full_name' => $fullName,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'matched_code' => true, 'reason' => 'db_error'];
    }
}

function lineVerifyWebhookSignature(string $rawBody, string $signatureHeader): bool
{
    $secret = lineGetChannelSecret();
    if ($secret === '' || $signatureHeader === '') {
        return false;
    }
    $expected = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
    return hash_equals($expected, trim($signatureHeader));
}

function lineHttpPostJson(string $url, array $payload, string $accessToken): array
{
    $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonBody === false) {
        return [
            'ok' => false,
            'http_status' => 0,
            'request_id' => null,
            'error' => 'ไม่สามารถแปลงข้อมูลข้อความเป็น JSON ได้',
        ];
    }

    if (function_exists('curl_init')) {
        $respHeaders = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonBody,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json; charset=UTF-8',
                'Authorization: Bearer ' . $accessToken,
            ],
            CURLOPT_HEADERFUNCTION => static function ($curl, $headerLine) use (&$respHeaders): int {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);
        $body = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $reqId = $respHeaders['x-line-request-id'] ?? null;
        if ($body === false || $curlErr !== '') {
            return [
                'ok' => false,
                'http_status' => $httpCode,
                'request_id' => $reqId,
                'error' => 'เชื่อมต่อ LINE API ไม่สำเร็จ: ' . $curlErr,
            ];
        }
        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'ok' => true,
                'http_status' => $httpCode,
                'request_id' => $reqId,
                'error' => null,
            ];
        }

        $decoded = json_decode((string)$body, true);
        $apiMsg = is_array($decoded) ? (string)($decoded['message'] ?? '') : '';
        if (is_array($decoded) && !empty($decoded['details'][0]['message'])) {
            $apiMsg .= ($apiMsg !== '' ? ' - ' : '') . (string)$decoded['details'][0]['message'];
        }
        return [
            'ok' => false,
            'http_status' => $httpCode,
            'request_id' => $reqId,
            'error' => $apiMsg !== '' ? $apiMsg : ('HTTP ' . $httpCode),
        ];
    }

    // Fallback กรณีเซิร์ฟเวอร์ไม่ได้เปิด extension php_curl
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json; charset=UTF-8\r\nAuthorization: Bearer " . $accessToken . "\r\n",
            'content' => $jsonBody,
            'timeout' => 6,
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    $httpCode = 0;
    $reqId = null;
    if (!empty($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $hdr) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $hdr, $m)) {
                $httpCode = (int)$m[1];
            } elseif (stripos($hdr, 'x-line-request-id:') === 0) {
                $reqId = trim(substr($hdr, 18));
            }
        }
    }
    if ($httpCode >= 200 && $httpCode < 300) {
        return ['ok' => true, 'http_status' => $httpCode, 'request_id' => $reqId, 'error' => null];
    }
    $decoded = json_decode((string)$body, true);
    $apiMsg = is_array($decoded) ? (string)($decoded['message'] ?? '') : '';
    return [
        'ok' => false,
        'http_status' => $httpCode,
        'request_id' => $reqId,
        'error' => $apiMsg !== '' ? $apiMsg : ($body === false ? 'HTTP stream request failed' : ('HTTP ' . $httpCode)),
    ];
}

function lineReplyMessage(string $replyToken, string $text): array
{
    $token = lineGetChannelAccessToken();
    if ($token === '' || trim($replyToken) === '') {
        return ['ok' => false, 'http_status' => 0, 'error' => 'missing_token_or_reply_token'];
    }
    $safeText = mb_substr(trim($text), 0, 4500, 'UTF-8');
    return lineHttpPostJson('https://api.line.me/v2/bot/message/reply', [
        'replyToken' => $replyToken,
        'messages' => [
            ['type' => 'text', 'text' => $safeText],
        ],
    ], $token);
}

function linePushMessage(PDO $pdo, string $toLineUserId, string $text, array $meta = []): array
{
    ensureLineTables($pdo);

    $userId = isset($meta['user_id']) ? (int)$meta['user_id'] : null;
    if ($userId !== null && $userId <= 0) {
        $userId = null;
    }
    $bookingId = isset($meta['booking_id']) ? (int)$meta['booking_id'] : null;
    if ($bookingId !== null && $bookingId <= 0) {
        $bookingId = null;
    }
    $eventType = trim((string)($meta['event_type'] ?? 'push'));
    $dedupeKey = isset($meta['dedupe_key']) && trim((string)$meta['dedupe_key']) !== ''
        ? substr(trim((string)$meta['dedupe_key']), 0, 128)
        : null;
    $createdBy = isset($meta['created_by_user_id']) ? (int)$meta['created_by_user_id'] : null;
    $safeText = mb_substr(trim($text), 0, 4500, 'UTF-8');
    $preview = mb_substr($safeText, 0, 480, 'UTF-8');
    $maskedId = lineMaskUserId($toLineUserId);

    if (!lineIsValidUserId($toLineUserId)) {
        $pdo->prepare('
            INSERT INTO line_message_logs (user_id, booking_id, line_user_id_masked, event_type, dedupe_key, message_preview, status, error_message, created_by_user_id)
            VALUES (?, ?, ?, ?, NULL, ?, \'skipped\', ?, ?)
        ')->execute([$userId, $bookingId, $maskedId, $eventType, $preview, 'รูปแบบ LINE User ID ไม่ถูกต้อง (ต้องเป็น User ID จาก LINE Messaging API)', $createdBy]);
        return ['ok' => false, 'skipped' => true, 'error' => 'รูปแบบ LINE User ID ไม่ถูกต้อง'];
    }

    $token = lineGetChannelAccessToken();
    if ($token === '') {
        $pdo->prepare('
            INSERT INTO line_message_logs (user_id, booking_id, line_user_id_masked, event_type, dedupe_key, message_preview, status, error_message, created_by_user_id)
            VALUES (?, ?, ?, ?, NULL, ?, \'skipped\', ?, ?)
        ')->execute([$userId, $bookingId, $maskedId, $eventType, $preview, 'ยังไม่ได้ตั้งค่า LINE_CHANNEL_ACCESS_TOKEN ใน Environment Variables ฝั่งเซิร์ฟเวอร์', $createdBy]);
        return ['ok' => false, 'skipped' => true, 'error' => 'ยังไม่ได้ตั้งค่า LINE_CHANNEL_ACCESS_TOKEN ใน Environment Variables'];
    }

    // จอง dedupe_key แบบ Atomic เพื่อป้องกันการส่งซ้ำ
    if ($dedupeKey !== null) {
        $chk = $pdo->prepare('SELECT id, status FROM line_message_logs WHERE dedupe_key = ? LIMIT 1');
        $chk->execute([$dedupeKey]);
        if ($chk->fetch()) {
            return ['ok' => false, 'duplicate' => true, 'error' => 'ข้ามการส่งซ้ำ (ส่งแจ้งเตือนนี้แล้ว)'];
        }
    }

    try {
        $ins = $pdo->prepare('
            INSERT INTO line_message_logs (user_id, booking_id, line_user_id_masked, event_type, dedupe_key, message_preview, status, created_by_user_id)
            VALUES (?, ?, ?, ?, ?, ?, \'pending\', ?)
        ');
        $ins->execute([$userId, $bookingId, $maskedId, $eventType, $dedupeKey, $preview, $createdBy]);
        $logId = (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return ['ok' => false, 'duplicate' => true, 'error' => 'ข้ามการส่งซ้ำ (รายการกำลังดำเนินการหรือส่งแล้ว)'];
        }
        return ['ok' => false, 'error' => 'ไม่สามารถบันทึก Log การส่ง LINE ได้'];
    }

    $res = lineHttpPostJson('https://api.line.me/v2/bot/message/push', [
        'to' => trim($toLineUserId),
        'messages' => [
            ['type' => 'text', 'text' => $safeText],
        ],
    ], $token);

    if ($res['ok']) {
        $pdo->prepare('
            UPDATE line_message_logs
            SET status = \'sent\', http_status = ?, line_request_id = ?, sent_at = NOW()
            WHERE id = ?
        ')->execute([$res['http_status'], $res['request_id'], $logId]);
        return [
            'ok' => true,
            'log_id' => $logId,
            'http_status' => $res['http_status'],
            'request_id' => $res['request_id'],
        ];
    }

    // ปลด dedupe_key เมื่อส่งไม่สำเร็จ เพื่อเปิดทางให้ส่งซ้ำในรอบถัดไปได้ (สำหรับ Reminder/Retry)
    $pdo->prepare('
        UPDATE line_message_logs
        SET status = \'failed\', dedupe_key = NULL, http_status = ?, line_request_id = ?, error_message = ?
        WHERE id = ?
    ')->execute([$res['http_status'], $res['request_id'], $res['error'], $logId]);

    return [
        'ok' => false,
        'log_id' => $logId,
        'http_status' => $res['http_status'],
        'request_id' => $res['request_id'],
        'error' => $res['error'],
    ];
}

function lineBuildSafeBookingText(PDO $pdo, string $eventType, array $bookingRow): string
{
    $settings = getSiteSettings($pdo);
    $centerTitle = (string)($settings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน');
    $bookingCode = (string)($bookingRow['booking_code'] ?? '');
    $serviceName = (string)($bookingRow['service_name'] ?? '');
    $dateThai = thaiDate((string)($bookingRow['booking_date'] ?? ''), true);
    $timeSlot = (string)($bookingRow['time_slot'] ?? '');
    $queueNum = (int)($bookingRow['queue_number'] ?? 0);
    $statusMeta = bookingStatusMeta((string)($bookingRow['status'] ?? 'confirmed'));
    $statusLabel = (string)($statusMeta['label'] ?? '');

    // ห้ามส่งข้อมูลสุขภาพ อาการป่วย โรคประจำตัว หรือผลคัดกรองละเอียดทาง LINE โดยเด็ดขาด
    switch ($eventType) {
        case 'booking_created':
    $heading = ($bookingRow['status'] === 'waiting')
        ? '⏳ รับคำขอจองคิวบริการเรียบร้อยแล้ว'
        : '✅ ยืนยันการจองคิวบริการสำเร็จ';
    return implode("\n", [
        '🏥 ' . $centerTitle,
        $heading,
        '🎫 รหัสคิว: ' . $bookingCode . ($queueNum > 0 ? ' (คิวที่ ' . $queueNum . ')' : ''),
        '💆 บริการ: ' . $serviceName,
        '📅 วันที่นัด: ' . $dateThai,
        '⏰ เวลา: ' . $timeSlot,
        '📌 สถานะ: ' . $statusLabel,
        'กรุณาตรวจสอบรายละเอียดเพิ่มเติมได้ที่เมนู "การจองของฉัน" บนเว็บไซต์',
        'https://sukjai-klaibaan.wasmer.app/index.php',
    ]);
        case 'booking_cancelled':
            return implode("\n", [
                '🏥 ' . $centerTitle,
                '❌ แจ้งยกเลิกการจองคิวบริการ',
                '🎫 รหัสคิว: ' . $bookingCode,
                '💆 บริการ: ' . $serviceName,
                '📅 วันที่นัดเดิม: ' . $dateThai,
                '⏰ เวลา: ' . $timeSlot,
                '📌 สถานะ: ยกเลิกการจอง',
                '🔄 สามารถดูรายละเอียดหรือทำรายการจองใหม่ได้ผ่านหน้าเว็บไซต์',
                'https://sukjai-klaibaan.wasmer.app/index.php',
            ]);

        case 'reminder_1d':
            return implode("\n", [
                '🏥 ' . $centerTitle,
                '🔔 แจ้งเตือนนัดหมายล่วงหน้า 1 วัน',
                '🎫 รหัสคิว: ' . $bookingCode . ($queueNum > 0 ? ' (คิวที่ ' . $queueNum . ')' : ''),
                '💆 บริการ: ' . $serviceName,
                '📅 วันที่นัด: ' . $dateThai,
                '⏰ เวลา: ' . $timeSlot,
                '📌 สถานะ: ' . $statusLabel,
                '⏱️ กรุณามาถึงก่อนเวลานัดประมาณ 10-15 นาที',
            ]);

        case 'status_updated':
        default:
            return implode("\n", [
                '🏥 ' . $centerTitle,
                '📢 อัปเดตสถานะคิวบริการ',
                '🎫 รหัสคิว: ' . $bookingCode,
                '💆 บริการ: ' . $serviceName,
                '📅 วันที่นัด: ' . $dateThai,
                '⏰ เวลา: ' . $timeSlot,
                '📌 สถานะล่าสุด: ' . $statusLabel,
                'ℹ️ กรุณาเปิดดูรายละเอียดเพิ่มเติมได้ที่เมนู "การจองของฉัน" บนเว็บไซต์',
                'https://sukjai-klaibaan.wasmer.app/index.php',
            ]);
    }
}

function lineNotifyBookingEvent(PDO $pdo, int $bookingId, string $eventType, array $extra = []): array
{
    try {
        ensureLineTables($pdo);

        $stmt = $pdo->prepare('
            SELECT b.id, b.booking_code, b.user_id, b.booking_date, b.time_slot, b.queue_number, b.status,
                   s.service_name,
                   u.line_user_id
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            JOIN users u ON u.id = b.user_id
            WHERE b.id = ?
            LIMIT 1
        ');
        $stmt->execute([$bookingId]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['ok' => false, 'skipped' => true, 'error' => 'booking_not_found'];
        }

        $lineUserId = trim((string)($row['line_user_id'] ?? ''));
        if (!lineIsValidUserId($lineUserId)) {
            return ['ok' => false, 'skipped' => true, 'error' => 'user_not_linked_to_line'];
        }

        if ($eventType === 'booking_created') {
            $dedupeKey = 'booking_created:' . $bookingId;
        } elseif ($eventType === 'booking_cancelled') {
            $dedupeKey = 'booking_cancelled:' . $bookingId;
        } elseif ($eventType === 'reminder_1d') {
            $dedupeKey = 'reminder_1d:' . $bookingId . ':' . $row['booking_date'];
        } else {
            $oldStatus = preg_replace('/[^a-z_]/', '', (string)($extra['old_status'] ?? 'any'));
            $newStatus = preg_replace('/[^a-z_]/', '', (string)($extra['new_status'] ?? $row['status']));
            // ป้องกันการกดบันทึกซ้ำหรือส่งสถานะเดิมซ้ำใน 5 นาที
            $bucket = (string)intdiv(time(), 300);
            $dedupeKey = 'status_updated:' . $bookingId . ':' . $oldStatus . ':' . $newStatus . ':' . $bucket;
        }

        $messageText = lineBuildSafeBookingText($pdo, $eventType, $row);
        return linePushMessage($pdo, $lineUserId, $messageText, [
            'user_id' => (int)$row['user_id'],
            'booking_id' => $bookingId,
            'event_type' => $eventType,
            'dedupe_key' => $dedupeKey,
            'created_by_user_id' => $extra['actor_user_id'] ?? null,
        ]);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'line_notify_exception: ' . $e->getMessage()];
    }
}

function lineSendUpcomingReminders(PDO $pdo, int $limit = 50, ?int $actorUserId = null): array
{
    try {
        ensureLineTables($pdo);
        $limit = max(1, min(200, $limit));
        $tomorrow = date('Y-m-d', strtotime('+1 day'));

        $stmt = $pdo->prepare("
            SELECT b.id
            FROM bookings b
            JOIN users u ON u.id = b.user_id
            LEFT JOIN line_message_logs l
              ON l.dedupe_key = CONCAT('reminder_1d:', b.id, ':', b.booking_date)
             AND l.status IN ('sent', 'pending')
            WHERE b.booking_date = ?
              AND b.status IN ('confirmed', 'waiting')
              AND u.line_user_id REGEXP '^U[0-9a-fA-F]{32}$'
              AND l.id IS NULL
            ORDER BY b.time_slot ASC, b.id ASC
            LIMIT " . (int)$limit . "
        ");
        $stmt->execute([$tomorrow]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $stats = [
            'target_date' => $tomorrow,
            'candidates' => count($ids),
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        foreach ($ids as $bid) {
            $res = lineNotifyBookingEvent($pdo, (int)$bid, 'reminder_1d', ['actor_user_id' => $actorUserId]);
            if (!empty($res['ok'])) {
                $stats['sent']++;
            } elseif (!empty($res['skipped']) || !empty($res['duplicate'])) {
                $stats['skipped']++;
            } else {
                $stats['failed']++;
            }
        }
        return $stats;
    } catch (Throwable $e) {
        return [
            'target_date' => date('Y-m-d', strtotime('+1 day')),
            'candidates' => 0,
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
            'error' => $e->getMessage(),
        ];
    }
}

function lineMaybeRunScheduledReminders(PDO $pdo): void
{
    static $checkedThisRequest = false;
    if ($checkedThisRequest) {
        return;
    }
    $checkedThisRequest = true;

    try {
        if (lineGetChannelAccessToken() === '') {
            return;
        }
        $stampFile = rtrim(sys_get_temp_dir(), '/\\') . '/sukjai_line_reminder_stamp.txt';
        $lastRun = is_file($stampFile) ? (int)@file_get_contents($stampFile) : 0;
        if (time() - $lastRun < 600) {
            return;
        }
        @file_put_contents($stampFile, (string)time(), LOCK_EX);
        lineSendUpcomingReminders($pdo, 5);
    } catch (Throwable $e) {
        // ไม่รบกวนหน้าเว็บหลัก
    }
}
