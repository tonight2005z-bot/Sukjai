<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Bangkok');

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/line.php';

/**
 * คำนวณ Base URL อัตโนมัติ รองรับทั้ง PHP Built-in Server (/) และ Apache Subfolder (/sukjai-klaibaan)
 */
function baseUrl(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
        if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
            $rel = trim(substr($appRoot, strlen($docRoot)), '/');
            $base = $rel === '' ? '' : '/' . $rel;
        } else {
            $base = '';
        }
    }
    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $cleanPath;
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function toThaiDigits(string|int|float $input): string
{
    $arabic = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $thai = ['๐', '๑', '๒', '๓', '๔', '๕', '๖', '๗', '๘', '๙'];
    return str_replace($arabic, $thai, (string)$input);
}

function redirect(string $path): void
{
    if (preg_match('#^https?://#i', $path)) {
        header('Location: ' . $path);
    } else {
        header('Location: ' . baseUrl($path));
    }
    exit;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        setFlash('danger', 'รหัสความปลอดภัย (CSRF Token) ไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง');
        redirect($_SERVER['HTTP_REFERER'] ?? 'index.php');
    }
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function currentUser(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = null;
    if ($cached !== null && (int)$cached['id'] === (int)$_SESSION['user_id']) {
        return $cached;
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    $cached = $user;
    return $cached;
}

function isLoggedIn(): bool
{
    return currentUser() !== null;
}

function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        setFlash('warning', 'กรุณาเข้าสู่ระบบก่อนดำเนินการ');
        redirect('auth/login.php');
    }
    return $user;
}

function requireRole(array $allowedRoles): array
{
    $user = requireLogin();
    if (!in_array($user['role'], $allowedRoles, true)) {
        setFlash('danger', 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        redirect(roleHomePath($user['role']));
    }
    return $user;
}

function roleHomePath(string $role): string
{
    switch ($role) {
        case 'admin':
            return 'admin/dashboard.php';
        case 'staff':
            return 'staff/dashboard.php';
        case 'executive':
            return 'executive/dashboard.php';
        default:
            return 'user/bookings.php';
    }
}

function roleLabel(string $role): string
{
    return [
        'user' => 'ผู้ใช้งาน (ประชาชน)',
        'staff' => 'เจ้าหน้าที่ศูนย์ฯ',
        'admin' => 'ผู้ดูแลระบบ',
        'executive' => 'ผู้บริหาร (นายกเทศมนตรี)',
    ][$role] ?? $role;
}

function thaiDayName(int $dayOfWeek): string
{
    return [
        1 => 'จันทร์',
        2 => 'อังคาร',
        3 => 'พุธ',
        4 => 'พฤหัสบดี',
        5 => 'ศุกร์',
        6 => 'เสาร์',
        7 => 'อาทิตย์',
    ][$dayOfWeek] ?? '-';
}

function thaiDate(?string $dateStr, bool $shortMonth = false): string
{
    if (!$dateStr) {
        return '-';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return e($dateStr);
    }
    $monthsFull = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
    ];
    $monthsShort = [
        1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
        5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
        9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
    ];
    $day = (int)date('j', $ts);
    $month = (int)date('n', $ts);
    $yearBe = (int)date('Y', $ts) + 543;
    $monthName = $shortMonth ? $monthsShort[$month] : $monthsFull[$month];
    return "{$day} {$monthName} {$yearBe}";
}

function officialPatientTypes(): array
{
    return [
        'กลุ่มคนพิการ',
        'กลุ่มผู้สูงอายุ',
        'กลุ่มผู้ป่วยที่อยู่ในระยะกึ่งเฉียบพลัน',
        'กลุ่มผู้ที่มีภาวะพึ่งพิง',
        'กลุ่มอื่นๆ',
    ];
}

function bookingStatusMeta(string $status, ?string $cancelReason = null): array
{
    if ($status === 'cancelled' && $cancelReason !== null && str_starts_with(trim($cancelReason), 'ยกเลิกอัตโนมัติ')) {
        return ['label' => 'ยกเลิกอัตโนมัติ', 'class' => 'bg-red-soft text-red border border-danger-subtle'];
    }
    $map = [
        'confirmed' => ['label' => 'จองสำเร็จ (ยืนยันคิว)', 'class' => 'bg-navy-soft text-navy border border-primary-subtle'],
        'waiting' => ['label' => 'รอรับการจองคิว', 'class' => 'bg-gold-soft text-gold-dark border border-warning-subtle'],
        'in_progress' => ['label' => 'กำลังรับบริการ', 'class' => 'bg-info-subtle text-info-emphasis border border-info-subtle'],
        'completed' => ['label' => 'รับบริการเสร็จสิ้น', 'class' => 'bg-green-soft text-green border border-success-subtle'],
        'cancelled' => ['label' => 'ยกเลิกการจอง', 'class' => 'bg-red-soft text-red border border-danger-subtle'],
    ];
    return $map[$status] ?? ['label' => $status, 'class' => 'bg-light text-dark'];
}

function screeningResultMeta(string $result): array
{
    $map = [
        'pass' => ['label' => 'ผ่านเกณฑ์ปกติ', 'class' => 'bg-green-soft text-green border border-success-subtle'],
        'caution' => ['label' => 'ควรเฝ้าระวังเป็นพิเศษ', 'class' => 'bg-gold-soft text-gold-dark border border-warning-subtle'],
        'fail' => ['label' => 'ไม่แนะนำให้เข้าอบสมุนไพร', 'class' => 'bg-red-soft text-red border border-danger-subtle'],
    ];
    return $map[$result] ?? ['label' => $result, 'class' => 'bg-light text-dark'];
}

function categoryBadgeClass(string $category): string
{
    return [
        'ห้องเครื่องออกกำลังกาย' => 'bg-navy-soft text-navy',
        'ห้องกายภาพบำบัด' => 'bg-indigo-soft text-indigo',
        'ตู้อบสมุนไพร' => 'bg-gold-soft text-gold-dark',
    ][$category] ?? 'bg-light text-dark';
}

function createNotification(PDO $pdo, int $userId, ?int $bookingId, string $title, string $message, bool $sendLineIfLinked = true): void
{
    $stmt = $pdo->prepare('INSERT INTO notifications (user_id, booking_id, channel, title, message) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $bookingId, 'web', $title, $message]);
}

function unreadNotificationCount(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

/**
 * เพิ่มคอลัมน์แบบสอบถามคัดกรองสุขภาพ (ไม่มีอาการป่วย / อื่นๆ) อัตโนมัติสำหรับตารางเดิม
 */
function ensureScreeningColumns(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $existing = [];
        $stmt = $pdo->query('SHOW COLUMNS FROM `health_screenings`');
        if ($stmt) {
            foreach ($stmt->fetchAll() as $row) {
                $existing[$row['Field']] = true;
            }
        }
        $toAdd = [
            'no_symptoms' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_pregnant`",
            'has_other_symptom' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `no_symptoms`",
            'other_symptom_detail' => "TEXT DEFAULT NULL AFTER `has_other_symptom`",
        ];
        foreach ($toAdd as $col => $def) {
            if (!isset($existing[$col])) {
                $pdo->exec("ALTER TABLE `health_screenings` ADD COLUMN `{$col}` {$def}");
            }
        }
    } catch (Throwable $e) {
        // ข้ามหากไม่สามารถปรับตารางได้
    }
}

/**
 * ดึงข้อมูลแจ้งเตือนอัปเดตสถานะการจอง/ผลคัดกรองที่ผู้ใช้ยังไม่อ่าน
 * ใช้แสดงเลขไฮไลท์ในเมนู "การจองของฉัน" และแจ้งเตือนแบบเรียลไทม์
 */
function getUnreadBookingUpdateAlerts(PDO $pdo, int $userId): array
{
    try {
        $stmt = $pdo->prepare('
            SELECT id, booking_id, title, message, created_at
            FROM notifications
            WHERE user_id = ?
              AND channel = "web"
              AND is_read = 0
              AND booking_id IS NOT NULL
              AND (
                  title LIKE "อัปเดตสถานะคิว%"
                  OR title LIKE "ผลการคัดกรองสุขภาพ%"
              )
            ORDER BY id DESC
            LIMIT 20
        ');
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();

        $bookingIds = [];
        foreach ($rows as $r) {
            $bid = (int)($r['booking_id'] ?? 0);
            if ($bid > 0) {
                $bookingIds[$bid] = $bid;
            }
        }

        return [
            'count' => count($rows),
            'booking_ids' => array_values($bookingIds),
            'items' => array_slice($rows, 0, 5),
        ];
    } catch (Throwable $e) {
        return ['count' => 0, 'booking_ids' => [], 'items' => []];
    }
}

function generateBookingCode(PDO $pdo): string
{
    $year = date('Y');
    $stmt = $pdo->query("SELECT COALESCE(MAX(id), 0) + 1 FROM bookings");
    $next = (int)$stmt->fetchColumn();
    return sprintf('SK-%s-%04d', $year, $next);
}

/**
 * ดึงค่าตั้งค่าชื่อและโลโก้ของเว็บแอปพลิเคชัน (สร้างตารางให้อัตโนมัติหากยังไม่มี)
 */
function getSiteSettings(PDO $pdo, bool $forceRefresh = false): array
{
    static $cached = null;
    if ($cached !== null && !$forceRefresh) {
        return $cached;
    }

    $defaults = [
        'id' => 1,
        'app_name' => 'สุขใจใกล้บ้าน',
        'app_subtitle' => 'ทต.รังกาใหญ่ อ.พิมาย',
        'app_full_title' => 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน',
        'logo_path' => null,
        'auto_cancel_enabled' => 1,
        'auto_cancel_minutes' => 30,
        'auto_cancel_ignore_activity' => 1,
        'overdue_alert_enabled' => 1,
        'overdue_alert_minutes' => 15,
        'survey_url' => '',
        'site_gate_enabled' => 1,
        'site_gate_password_hash' => null,
        'site_gate_version' => 1,
        'site_gate_title' => 'จำกัดสิทธิ์การเข้าถึงเว็บไซต์',
        'site_gate_message' => 'เว็บไซต์นี้อยู่ระหว่างการจำกัดสิทธิ์การเข้าถึง กรุณากรอกรหัสผ่านสำหรับเข้าชมเว็บไซต์',
        'site_gate_hint' => '',
    ];

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `site_settings` (
              `id` TINYINT UNSIGNED NOT NULL DEFAULT 1,
              `app_name` VARCHAR(100) NOT NULL DEFAULT 'สุขใจใกล้บ้าน',
              `app_subtitle` VARCHAR(120) NOT NULL DEFAULT 'ทต.รังกาใหญ่ อ.พิมาย',
              `app_full_title` VARCHAR(180) NOT NULL DEFAULT 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน',
              `logo_path` VARCHAR(255) DEFAULT NULL,
              `auto_cancel_enabled` TINYINT(1) NOT NULL DEFAULT 1,
              `auto_cancel_minutes` INT UNSIGNED NOT NULL DEFAULT 30,
              `auto_cancel_ignore_activity` TINYINT(1) NOT NULL DEFAULT 1,
              `overdue_alert_enabled` TINYINT(1) NOT NULL DEFAULT 1,
              `overdue_alert_minutes` INT UNSIGNED NOT NULL DEFAULT 15,
              `survey_url` VARCHAR(500) DEFAULT NULL,
              `site_gate_enabled` TINYINT(1) NOT NULL DEFAULT 1,
              `site_gate_password_hash` VARCHAR(255) DEFAULT NULL,
              `site_gate_version` INT UNSIGNED NOT NULL DEFAULT 1,
              `site_gate_title` VARCHAR(150) NOT NULL DEFAULT 'จำกัดสิทธิ์การเข้าถึงเว็บไซต์',
              `site_gate_message` VARCHAR(500) NOT NULL DEFAULT 'เว็บไซต์นี้อยู่ระหว่างการจำกัดสิทธิ์การเข้าถึง กรุณากรอกรหัสผ่านสำหรับเข้าชมเว็บไซต์',
              `site_gate_hint` VARCHAR(255) DEFAULT NULL,
              `updated_by` INT UNSIGNED DEFAULT NULL,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        ensureSiteAutomationColumns($pdo);
        $row = $pdo->query('SELECT * FROM site_settings WHERE id = 1 LIMIT 1')->fetch();
        if (!$row) {
            $pdo->exec("INSERT IGNORE INTO site_settings (id, app_name, app_subtitle, app_full_title, logo_path) VALUES (1, 'สุขใจใกล้บ้าน', 'ทต.รังกาใหญ่ อ.พิมาย', 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน', NULL)");
            $row = $pdo->query('SELECT * FROM site_settings WHERE id = 1 LIMIT 1')->fetch();
        }
        $cached = $row ? array_merge($defaults, $row) : $defaults;
    } catch (Throwable $e) {
        $cached = $defaults;
    }

    return $cached;
}

/**
 * ตรวจสอบและเพิ่มคอลัมน์ image_path และ icon_image_path ในตาราง services อัตโนมัติ (หากยังไม่มี)
 */
function ensureServiceImageColumn(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM `services` LIKE 'image_path'")->fetch();
        if (!$col) {
            $pdo->exec("ALTER TABLE `services` ADD COLUMN `image_path` VARCHAR(255) DEFAULT NULL AFTER `icon_class`");
        }
        $iconCol = $pdo->query("SHOW COLUMNS FROM `services` LIKE 'icon_image_path'")->fetch();
        if (!$iconCol) {
            $pdo->exec("ALTER TABLE `services` ADD COLUMN `icon_image_path` VARCHAR(255) DEFAULT NULL AFTER `image_path`");
        }
    } catch (Throwable $e) {
        // ข้ามหากไม่สามารถตรวจสอบ/ปรับโครงสร้างได้
    }
}

/**
 * สร้างตารางเก็บไฟล์ภาพอัปโหลดถาวรในฐานข้อมูล (รองรับการ Deploy บน Wasmer ที่ดิสก์ถูกรีเซ็ต)
 */
function ensureUploadedAssetsTable(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `uploaded_assets` (
              `asset_key` VARCHAR(100) NOT NULL,
              `mime_type` VARCHAR(80) NOT NULL,
              `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
              `file_data` MEDIUMBLOB NOT NULL,
              `updated_by` INT UNSIGNED DEFAULT NULL,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`asset_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        // ข้ามหากไม่สามารถสร้างตารางได้
    }
}

function uploadedAssetExists(PDO $pdo, string $assetKey, bool $forceRefresh = false): bool
{
    static $keysMap = null;
    if ($assetKey === '') {
        return false;
    }
    if ($keysMap === null || $forceRefresh) {
        ensureUploadedAssetsTable($pdo);
        $keysMap = [];
        try {
            foreach ($pdo->query('SELECT asset_key FROM uploaded_assets')->fetchAll(PDO::FETCH_COLUMN) as $k) {
                $keysMap[(string)$k] = true;
            }
        } catch (Throwable $e) {
            // คงค่าว่าง
        }
    }
    return isset($keysMap[$assetKey]);
}

/**
 * แปลงพาธรูปที่บันทึกไว้ (ทั้งแบบ db:<key> ใน MySQL และไฟล์จริงใน assets/img/) เป็น URL พร้อมใช้งาน
 */
function resolveStoredAssetUrl(PDO $pdo, ?string $storedPath): ?string
{
    if ($storedPath === null) {
        return null;
    }
    $trimmed = trim($storedPath);
    if ($trimmed === '') {
        return null;
    }
    if (str_starts_with($trimmed, 'db:')) {
        $key = substr($trimmed, 3);
        if ($key !== '' && uploadedAssetExists($pdo, $key)) {
            return baseUrl('api/asset.php?key=' . rawurlencode($key));
        }
        return null;
    }
    $rel = ltrim($trimmed, '/');
    $abs = __DIR__ . '/../' . $rel;
    if (is_file($abs)) {
        return baseUrl($rel) . '?v=' . (int)@filemtime($abs);
    }
    return null;
}

function siteLogoUrl(PDO $pdo, ?string $logoPath): ?string
{
    return resolveStoredAssetUrl($pdo, $logoPath);
}

/**
 * ตรวจสอบและเพิ่มคอลัมน์ avatar_path ในตาราง users อัตโนมัติ (หากยังไม่มี)
 */
function ensureUserAvatarColumn(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'avatar_path'")->fetch();
        if (!$col) {
            $pdo->exec("ALTER TABLE `users` ADD COLUMN `avatar_path` VARCHAR(255) DEFAULT NULL AFTER `underlying_disease`");
        }
    } catch (Throwable $e) {
        // ข้ามหากไม่สามารถปรับโครงสร้างได้
    }
}

function defaultGenderAvatarRel(?string $gender): string
{
    return match (trim((string)$gender)) {
        'ชาย' => 'assets/img/avatars/avatar_male.svg',
        'หญิง' => 'assets/img/avatars/avatar_female.svg',
        default => 'assets/img/avatars/avatar_other.svg',
    };
}

function defaultGenderAvatarUrl(?string $gender): string
{
    $rel = defaultGenderAvatarRel($gender);
    $abs = __DIR__ . '/../' . $rel;
    $ver = is_file($abs) ? ('?v=' . (int)@filemtime($abs)) : '';
    return baseUrl($rel) . $ver;
}

function userHasCustomAvatar(PDO $pdo, array $user): bool
{
    return resolveStoredAssetUrl($pdo, $user['avatar_path'] ?? null) !== null;
}

function userAvatarUrl(PDO $pdo, array $user): string
{
    $customUrl = resolveStoredAssetUrl($pdo, $user['avatar_path'] ?? null);
    if ($customUrl !== null) {
        return $customUrl;
    }
    return defaultGenderAvatarUrl($user['gender'] ?? null);
}

/**
 * บันทึกไฟล์ภาพอัปโหลดลงตาราง uploaded_assets ใน MySQL
 */
function saveUploadedImageToDb(
    PDO $pdo,
    string $keyPrefix,
    array $file,
    int $maxBytes,
    array $allowedExt,
    ?int $actorId = null
): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'เกิดข้อผิดพลาดในการอัปโหลดไฟล์ภาพ'];
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        $maxMb = (int)ceil($maxBytes / (1024 * 1024));
        return ['ok' => false, 'error' => "ขนาดไฟล์ภาพต้องไม่เกิน {$maxMb} MB"];
    }
    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'error' => 'ไม่พบไฟล์อัปโหลดที่ถูกต้อง'];
    }

    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return ['ok' => false, 'error' => 'รูปแบบไฟล์ภาพไม่รองรับ'];
    }

    $rawBytes = @file_get_contents($tmpName);
    if ($rawBytes === false || $rawBytes === '') {
        return ['ok' => false, 'error' => 'ไม่สามารถอ่านข้อมูลไฟล์ภาพได้'];
    }

    $mimeType = '';
    if ($ext === 'svg') {
        if (stripos($rawBytes, '<svg') === false || preg_match('/<script\b|javascript:|on[a-z]+\s*=/i', $rawBytes)) {
            return ['ok' => false, 'error' => 'ไฟล์ SVG ไม่ปลอดภัยหรือไม่ถูกต้อง'];
        }
        $mimeType = 'image/svg+xml';
    } else {
        $imgInfo = @getimagesize($tmpName);
        $detectedMime = is_array($imgInfo) ? (string)($imgInfo['mime'] ?? '') : '';
        $validMimes = ['image/png', 'image/jpeg', 'image/webp'];
        if (!in_array($detectedMime, $validMimes, true)) {
            return ['ok' => false, 'error' => 'รองรับเฉพาะไฟล์รูปภาพ PNG, JPG, JPEG หรือ WEBP ที่ถูกต้องเท่านั้น'];
        }
        $mimeType = $detectedMime;
    }

    ensureUploadedAssetsTable($pdo);
    $cleanPrefix = preg_replace('/[^a-zA-Z0-9_-]/', '_', $keyPrefix) ?: 'asset';
    $cleanPrefix = substr($cleanPrefix, 0, 60);
    $assetKey = $cleanPrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3));

    try {
        $stmt = $pdo->prepare('
            INSERT INTO uploaded_assets (asset_key, mime_type, file_size, file_data, updated_by)
            VALUES (?, ?, ?, ?, ?)
        ');
        $stmt->execute([$assetKey, $mimeType, strlen($rawBytes), $rawBytes, $actorId]);
        return ['ok' => true, 'stored_path' => 'db:' . $assetKey];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'ไม่สามารถบันทึกไฟล์ภาพลงฐานข้อมูลได้'];
    }
}

function deleteStoredAsset(PDO $pdo, ?string $storedPath): void
{
    if ($storedPath === null) {
        return;
    }
    $trimmed = trim($storedPath);
    if ($trimmed === '') {
        return;
    }
    if (str_starts_with($trimmed, 'db:')) {
        $key = substr($trimmed, 3);
        if ($key !== '') {
            try {
                ensureUploadedAssetsTable($pdo);
                $pdo->prepare('DELETE FROM uploaded_assets WHERE asset_key = ?')->execute([$key]);
            } catch (Throwable $e) {
                // คงการทำงานต่อ
            }
        }
        return;
    }
    $rel = ltrim($trimmed, '/');
    if (str_starts_with($rel, 'assets/img/uploads/')) {
        $abs = __DIR__ . '/../' . $rel;
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
}

/**
 * คืนค่า URL ไอคอน 3D ของบริการ (รองรับทั้งไอคอนที่ผู้ดูแล/เจ้าหน้าที่อัปโหลดแก้ไขเอง และไอคอนเริ่มต้นใน assets/img/icons/)
 */
function serviceIconUrl(int $serviceId, ?string $customIconPath = null): ?string
{
    $customUrl = resolveStoredAssetUrl(getPDO(), $customIconPath);
    if ($customUrl !== null) {
        return $customUrl;
    }

    $baseDir = __DIR__ . '/../assets/img/icons/';
    foreach (['png', 'webp', 'jpg', 'jpeg'] as $ext) {
        $file = "service_icon_{$serviceId}.{$ext}";
        $abs = $baseDir . $file;
        if (is_file($abs)) {
            return baseUrl('assets/img/icons/' . $file) . '?v=' . (int)@filemtime($abs);
        }
    }
    return null;
}

/**
 * คืนค่า URL ไอคอน 3D สำหรับกล่องแชทติดต่อสอบถาม
 */
function chatIconUrl(): ?string
{
    $rel = 'assets/img/icons/chat_icon.png';
    $abs = __DIR__ . '/../' . $rel;
    if (is_file($abs)) {
        return baseUrl($rel) . '?v=' . (int)@filemtime($abs);
    }
    return null;
}

/**
 * สร้างตารางเก็บไอคอน 3D ของหมวดหมู่บริการทั้ง 3 ประเภท (แท็บหน้าแรก) อัตโนมัติ
 */
function ensureCategoryIconTable(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `service_category_icons` (
              `category` VARCHAR(100) NOT NULL,
              `icon_image_path` VARCHAR(255) DEFAULT NULL,
              `updated_by` INT UNSIGNED DEFAULT NULL,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`category`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        // ข้ามหากไม่สามารถสร้างตารางได้
    }
}

function defaultCategoryIconRel(string $category): string
{
    return [
        'ห้องเครื่องออกกำลังกาย' => 'assets/img/icons/service_icon_1.png',
        'ห้องกายภาพบำบัด' => 'assets/img/icons/service_icon_3.png',
        'ตู้อบสมุนไพร' => 'assets/img/icons/service_icon_6.png',
    ][$category] ?? '';
}

function getCategoryIconCustomMap(PDO $pdo, bool $forceRefresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$forceRefresh) {
        return $cache;
    }
    ensureCategoryIconTable($pdo);
    $cache = [];
    try {
        foreach ($pdo->query('SELECT category, icon_image_path FROM service_category_icons')->fetchAll() as $row) {
            if (!empty($row['icon_image_path'])) {
                $cache[$row['category']] = (string)$row['icon_image_path'];
            }
        }
    } catch (Throwable $e) {
        // คงค่าว่าง
    }
    return $cache;
}

function categoryIconUrl(PDO $pdo, string $category, ?string $customPathOverride = null): ?string
{
    $customPath = $customPathOverride;
    if ($customPath === null) {
        $map = getCategoryIconCustomMap($pdo);
        $customPath = $map[$category] ?? null;
    }
    $customUrl = resolveStoredAssetUrl($pdo, $customPath);
    if ($customUrl !== null) {
        return $customUrl;
    }
    $defRel = defaultCategoryIconRel($category);
    if ($defRel !== '') {
        $abs = __DIR__ . '/../' . $defRel;
        if (is_file($abs)) {
            return baseUrl($defRel) . '?v=' . (int)@filemtime($abs);
        }
    }
    return null;
}

/**
 * คืนค่า URL ภาพประกอบจริงของบริการ (รองรับทั้งรูปที่ผู้ดูแล/เจ้าหน้าที่อัปโหลด และรูปเริ่มต้นใน assets/img/services/)
 */
function serviceImageUrl(int $serviceId, ?string $customPath = null): ?string
{
    $customUrl = resolveStoredAssetUrl(getPDO(), $customPath);
    if ($customUrl !== null) {
        return $customUrl;
    }

    $baseDir = __DIR__ . '/../assets/img/services/';
    foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
        $file = "service_{$serviceId}.{$ext}";
        $abs = $baseDir . $file;
        if (is_file($abs)) {
            return baseUrl('assets/img/services/' . $file) . '?v=' . (int)@filemtime($abs);
        }
    }
    return null;
}

function ensureSiteAutomationColumns(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    $cols = [
        'auto_cancel_enabled' => "ALTER TABLE `site_settings` ADD COLUMN `auto_cancel_enabled` TINYINT(1) NOT NULL DEFAULT 1 AFTER `logo_path`",
        'auto_cancel_minutes' => "ALTER TABLE `site_settings` ADD COLUMN `auto_cancel_minutes` INT UNSIGNED NOT NULL DEFAULT 30 AFTER `auto_cancel_enabled`",
        'auto_cancel_ignore_activity' => "ALTER TABLE `site_settings` ADD COLUMN `auto_cancel_ignore_activity` TINYINT(1) NOT NULL DEFAULT 1 AFTER `auto_cancel_minutes`",
        'overdue_alert_enabled' => "ALTER TABLE `site_settings` ADD COLUMN `overdue_alert_enabled` TINYINT(1) NOT NULL DEFAULT 1 AFTER `auto_cancel_ignore_activity`",
        'overdue_alert_minutes' => "ALTER TABLE `site_settings` ADD COLUMN `overdue_alert_minutes` INT UNSIGNED NOT NULL DEFAULT 15 AFTER `overdue_alert_enabled`",
        'survey_url' => "ALTER TABLE `site_settings` ADD COLUMN `survey_url` VARCHAR(500) DEFAULT NULL AFTER `overdue_alert_minutes`",
        'site_gate_enabled' => "ALTER TABLE `site_settings` ADD COLUMN `site_gate_enabled` TINYINT(1) NOT NULL DEFAULT 1 AFTER `survey_url`",
        'site_gate_password_hash' => "ALTER TABLE `site_settings` ADD COLUMN `site_gate_password_hash` VARCHAR(255) DEFAULT NULL AFTER `site_gate_enabled`",
        'site_gate_version' => "ALTER TABLE `site_settings` ADD COLUMN `site_gate_version` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `site_gate_password_hash`",
        'site_gate_title' => "ALTER TABLE `site_settings` ADD COLUMN `site_gate_title` VARCHAR(150) NOT NULL DEFAULT 'จำกัดสิทธิ์การเข้าถึงเว็บไซต์' AFTER `site_gate_version`",
        'site_gate_message' => "ALTER TABLE `site_settings` ADD COLUMN `site_gate_message` VARCHAR(500) NOT NULL DEFAULT 'เว็บไซต์นี้อยู่ระหว่างการจำกัดสิทธิ์การเข้าถึง กรุณากรอกรหัสผ่านสำหรับเข้าชมเว็บไซต์' AFTER `site_gate_title`",
        'site_gate_hint' => "ALTER TABLE `site_settings` ADD COLUMN `site_gate_hint` VARCHAR(255) DEFAULT NULL AFTER `site_gate_message`",
    ];
    foreach ($cols as $name => $alterSql) {
        try {
            $exists = $pdo->query("SHOW COLUMNS FROM `site_settings` LIKE '{$name}'")->fetch();
            if (!$exists) {
                $pdo->exec($alterSql);
            }
        } catch (Throwable $e) {
            // ข้ามหากปรับโครงสร้างไม่ได้
        }
    }

    // กำหนดรหัสผ่านเริ่มต้นของประตูเข้าเว็บไซต์ (sukjai-2570) หากยังไม่ได้ตั้งค่าไว้
    try {
        $hashRow = $pdo->query("SELECT site_gate_password_hash FROM `site_settings` WHERE id = 1 LIMIT 1")->fetch();
        if ($hashRow && empty($hashRow['site_gate_password_hash'])) {
            $defaultHash = password_hash('sukjai-2570', PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE `site_settings` SET `site_gate_password_hash` = ? WHERE id = 1 AND (`site_gate_password_hash` IS NULL OR `site_gate_password_hash` = '')")
                ->execute([$defaultHash]);
        }
    } catch (Throwable $e) {
        // คงการทำงานต่อ
    }
}

function formatDurationThai(int $totalMinutes): string
{
    $totalMinutes = max(1, $totalMinutes);
    $h = intdiv($totalMinutes, 60);
    $m = $totalMinutes % 60;
    if ($h > 0 && $m > 0) {
        return "{$h} ชั่วโมง {$m} นาที";
    }
    if ($h > 0) {
        return "{$h} ชั่วโมง";
    }
    return "{$m} นาที";
}

function notifyActiveStaffAndAdmins(PDO $pdo, ?int $bookingId, string $title, string $message, ?int $excludeUserId = null): void
{
    try {
        $stmt = $pdo->query("SELECT id FROM users WHERE role IN ('staff', 'admin') AND is_active = 1");
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (empty($ids)) {
            return;
        }
        $ins = $pdo->prepare('INSERT INTO notifications (user_id, booking_id, channel, title, message) VALUES (?, ?, ?, ?, ?)');
        foreach ($ids as $uid) {
            $uidInt = (int)$uid;
            if ($excludeUserId !== null && $uidInt === $excludeUserId) {
                continue;
            }
            $ins->execute([$uidInt, $bookingId, 'web', $title, $message]);
        }
    } catch (Throwable $e) {
        // คงการทำงานต่อ
    }
}

function ensureBookingCancelColumns(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        $colReason = $pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'cancel_reason'")->fetch();
        if (!$colReason) {
            $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `cancel_reason` VARCHAR(255) DEFAULT NULL AFTER `notes`");
        }
        $colAt = $pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'cancelled_at'")->fetch();
        if (!$colAt) {
            $pdo->exec("ALTER TABLE `bookings` ADD COLUMN `cancelled_at` DATETIME DEFAULT NULL AFTER `cancel_reason`");
        }
    } catch (Throwable $e) {
        // คงการทำงานต่อ
    }
}

function getLastAutoCancelledBookings(?array $setItems = null): array
{
    static $items = [];
    if ($setItems !== null) {
        $items = $setItems;
    }
    return $items;
}

function getLastAutoCancelError(?string $setError = null, bool $clear = false): ?string
{
    static $lastError = null;
    if ($clear) {
        $lastError = null;
    } elseif ($setError !== null) {
        $lastError = $setError;
    }
    return $lastError;
}

/**
 * ยกเลิกการจองคิวอัตโนมัติหากผู้รับบริการไม่มาตามนัดเกินเวลาที่ตั้งค่าไว้ (ค่าเริ่มต้น 30 นาที)
 * และยังไม่มีการเคลื่อนไหว (สถานะยังเป็น confirmed หรือ waiting, และเลือกไม่ติดเงื่อนไขผลคัดกรอง/บันทึกผลได้)
 */
function autoCancelNoShowBookings(PDO $pdo, bool $force = false): int
{
    static $alreadyRan = false;
    if ($alreadyRan && !$force) {
        return 0;
    }
    $alreadyRan = true;
    getLastAutoCancelledBookings([]);
    getLastAutoCancelError(null, true);

    try {
        ensureBookingCancelColumns($pdo);
        $settings = getSiteSettings($pdo, $force);
        if ((int)($settings['auto_cancel_enabled'] ?? 1) !== 1) {
            return 0;
        }
        $cancelMinutes = max(1, (int)($settings['auto_cancel_minutes'] ?? 30));
        $cancelSeconds = $cancelMinutes * 60;
        $durationText = formatDurationThai($cancelMinutes);
        $ignoreActivity = (int)($settings['auto_cancel_ignore_activity'] ?? 1) === 1;

        $nowTs = time();
        $todayStr = date('Y-m-d');
        $nowSql = date('Y-m-d H:i:s');

        $activityWhere = $ignoreActivity
            ? ''
            : ' AND hs.screened_by_staff_id IS NULL AND sr.id IS NULL';

        $stmt = $pdo->prepare("
            SELECT b.id, b.booking_code, b.user_id, b.booking_date, b.time_slot, b.status, b.created_at,
                   ss.start_time AS sched_start_time,
                   s.service_name,
                   u.full_name AS patient_name
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            JOIN users u ON u.id = b.user_id
            LEFT JOIN service_schedules ss ON ss.id = b.schedule_id
            LEFT JOIN health_screenings hs ON hs.booking_id = b.id
            LEFT JOIN service_records sr ON sr.booking_id = b.id
            WHERE b.status IN ('confirmed', 'waiting')
              AND b.booking_date <= ?{$activityWhere}
        ");
        $stmt->execute([$todayStr]);
        $rows = $stmt->fetchAll();
        if (empty($rows)) {
            return 0;
        }

        $cancelledCount = 0;
        $justCancelled = [];
        $rowErrors = [];

        $upd = $pdo->prepare("
            UPDATE bookings
            SET status = 'cancelled',
                cancel_reason = ?,
                cancelled_at = ?
            WHERE id = ? AND status IN ('confirmed', 'waiting')
        ");

        foreach ($rows as $row) {
            $startTime = $row['sched_start_time'] ?: null;
            if (preg_match('/(\d{1,2})[:.](\d{2})/', (string)$row['time_slot'], $m)) {
                $startTime = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
            }
            if (!$startTime) {
                $startTime = '09:00:00';
            }

            $scheduledStartTs = strtotime($row['booking_date'] . ' ' . $startTime);
            $createdTs = strtotime((string)$row['created_at']) ?: $scheduledStartTs;
            if ($scheduledStartTs === false) {
                continue;
            }

            // นับตามเวลาที่ตั้งค่าไว้หลังเวลาเริ่มนัด (หรือหลังเวลาสร้างคิว กรณีจองใกล้เวลานัด)
            $cutoffTs = max($scheduledStartTs, $createdTs) + $cancelSeconds;

            $shouldCancel = ($row['booking_date'] < $todayStr) || ($row['booking_date'] === $todayStr && $nowTs >= $cutoffTs);
            if (!$shouldCancel) {
                continue;
            }

            try {
                $reason = "ยกเลิกอัตโนมัติ: ไม่มาติดต่อรับบริการภายใน {$durationText} หลังเวลานัดหมาย";
                $upd->execute([$reason, $nowSql, (int)$row['id']]);
                if ($upd->rowCount() > 0) {
                    $cancelledCount++;
                    $bookingDateTh = thaiDate($row['booking_date'], true);
                    $justCancelled[] = [
                        'id' => (int)$row['id'],
                        'booking_code' => $row['booking_code'],
                        'booking_date' => $row['booking_date'],
                        'booking_date_th' => $bookingDateTh,
                        'time_slot' => $row['time_slot'],
                        'service_name' => $row['service_name'],
                        'patient_name' => $row['patient_name'],
                        'reason' => $reason,
                        'url' => baseUrl('staff/dashboard.php?date=' . urlencode($row['booking_date']) . '&focus_booking_id=' . (int)$row['id'] . '#booking-' . (int)$row['id']),
                    ];

                    try {
                        createNotification(
                            $pdo,
                            (int)$row['user_id'],
                            (int)$row['id'],
                            'ยกเลิกคิวอัตโนมัติ ' . $row['booking_code'],
                            sprintf(
                                'คิวบริการ "%s" วันที่ %s เวลา %s ถูกยกเลิกอัตโนมัติเนื่องจากไม่มาติดต่อรับบริการเกิน %s หลังเวลานัดหมาย',
                                $row['service_name'],
                                $bookingDateTh,
                                $row['time_slot'],
                                $durationText
                            )
                        );
                    } catch (Throwable $notifEx) {
                        @error_log('[sukjai autoCancel] createNotification failed for ' . $row['booking_code'] . ': ' . $notifEx->getMessage());
                    }

                    // แจ้งเตือนเจ้าหน้าที่/ผู้ดูแลระบบทุกคนว่ามีคิวถูกยกเลิกอัตโนมัติ
                    notifyActiveStaffAndAdmins(
                        $pdo,
                        (int)$row['id'],
                        'ยกเลิกคิวอัตโนมัติ ' . $row['booking_code'],
                        sprintf(
                            'คิวของ %s (%s) วันที่ %s เวลา %s ถูกเปลี่ยนสถานะเป็น "ยกเลิกอัตโนมัติ" เนื่องจากไม่มาติดต่อเกิน %s หลังเวลานัดหมาย',
                            $row['patient_name'],
                            $row['service_name'],
                            $bookingDateTh,
                            $row['time_slot'],
                            $durationText
                        )
                    );

                    lineNotifyBookingEvent($pdo, (int)$row['id'], 'booking_cancelled');
                }
            } catch (Throwable $rowEx) {
                $msg = $row['booking_code'] . ': ' . $rowEx->getMessage();
                $rowErrors[] = $msg;
                @error_log('[sukjai autoCancel] ' . $msg);
            }
        }

        if (!empty($rowErrors)) {
            getLastAutoCancelError(implode(' | ', $rowErrors));
        }

        getLastAutoCancelledBookings($justCancelled);
        return $cancelledCount;
    } catch (Throwable $e) {
        getLastAutoCancelError($e->getMessage());
        @error_log('[sukjai autoCancel] fatal: ' . $e->getMessage());
        return 0;
    }
}

/**
 * ตรวจสอบคิวที่ยังค้างสถานะ confirmed/waiting ตั้งแต่วันนี้ย้อนหลังไป พร้อมเหตุผลว่าทำไมยังไม่ถูกยกเลิกอัตโนมัติ
 */
function inspectAutoCancelDiagnostics(PDO $pdo): array
{
    $settings = getSiteSettings($pdo, true);
    $enabled = (int)($settings['auto_cancel_enabled'] ?? 1) === 1;
    $cancelMinutes = max(1, (int)($settings['auto_cancel_minutes'] ?? 30));
    $cancelSeconds = $cancelMinutes * 60;
    $ignoreActivity = (int)($settings['auto_cancel_ignore_activity'] ?? 1) === 1;
    $nowTs = time();
    $todayStr = date('Y-m-d');

    $items = [];
    try {
        $stmt = $pdo->prepare("
            SELECT b.id, b.booking_code, b.booking_date, b.time_slot, b.status, b.created_at,
                   ss.start_time AS sched_start_time,
                   s.service_name,
                   u.full_name AS patient_name,
                   hs.screened_by_staff_id,
                   sr.id AS service_record_id
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            JOIN users u ON u.id = b.user_id
            LEFT JOIN service_schedules ss ON ss.id = b.schedule_id
            LEFT JOIN health_screenings hs ON hs.booking_id = b.id
            LEFT JOIN service_records sr ON sr.booking_id = b.id
            WHERE b.status IN ('confirmed', 'waiting')
              AND b.booking_date <= ?
            ORDER BY b.booking_date ASC, b.time_slot ASC, b.id ASC
        ");
        $stmt->execute([$todayStr]);

        foreach ($stmt->fetchAll() as $row) {
            $startTime = $row['sched_start_time'] ?: null;
            if (preg_match('/(\d{1,2})[:.](\d{2})/', (string)$row['time_slot'], $m)) {
                $startTime = sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]);
            }
            if (!$startTime) {
                $startTime = '09:00:00';
            }

            $scheduledStartTs = strtotime($row['booking_date'] . ' ' . $startTime);
            $createdTs = strtotime((string)$row['created_at']) ?: ($scheduledStartTs ?: $nowTs);
            $baseTs = $scheduledStartTs !== false ? max($scheduledStartTs, $createdTs) : $createdTs;
            $cutoffTs = $baseTs + $cancelSeconds;

            $hasScreening = !empty($row['screened_by_staff_id']);
            $hasRecord = !empty($row['service_record_id']);
            $blockedByActivity = !$ignoreActivity && ($hasScreening || $hasRecord);
            $isPastCutoff = ($row['booking_date'] < $todayStr) || ($row['booking_date'] === $todayStr && $nowTs >= $cutoffTs);

            if (!$enabled) {
                $diagnosis = 'ปิดระบบยกเลิกคิวอัตโนมัติอยู่';
                $statusFlag = 'disabled';
            } elseif ($blockedByActivity) {
                $parts = [];
                if ($hasScreening) $parts[] = 'มีการคัดกรองโดยเจ้าหน้าที่แล้ว';
                if ($hasRecord) $parts[] = 'มีบันทึกผลบริการแล้ว';
                $diagnosis = 'ไม่ยกเลิกเพราะปิดโหมดยึดสถานะคิวเป็นหลัก (' . implode(' / ', $parts) . ')';
                $statusFlag = 'blocked_activity';
            } elseif (!$isPastCutoff) {
                $remainMin = max(1, (int)ceil(($cutoffTs - $nowTs) / 60));
                $usedCreated = ($scheduledStartTs !== false && $createdTs > $scheduledStartTs);
                $diagnosis = ($usedCreated
                    ? 'รอครบเวลาหลังสร้างคิว/ลงคิว (จะตัดรอบเวลา ' . date('H:i น.', $cutoffTs) . ')'
                    : 'ยังไม่ถึงเวลาตัดรอบ (จะตัดรอบเวลา ' . date('H:i น.', $cutoffTs) . ')')
                    . " — อีกประมาณ {$remainMin} นาที";
                $statusFlag = 'waiting_cutoff';
            } else {
                $diagnosis = 'เข้าเกณฑ์ยกเลิกอัตโนมัติแล้ว (เลยเวลาตัดรอบ ' . date('d/m H:i', $cutoffTs) . ')';
                $statusFlag = 'ready_to_cancel';
            }

            $items[] = [
                'id' => (int)$row['id'],
                'booking_code' => $row['booking_code'],
                'patient_name' => $row['patient_name'],
                'service_name' => $row['service_name'],
                'booking_date' => $row['booking_date'],
                'booking_date_th' => thaiDate($row['booking_date'], true),
                'time_slot' => $row['time_slot'],
                'status' => $row['status'],
                'created_at' => (string)$row['created_at'],
                'cutoff_at' => date('Y-m-d H:i:s', $cutoffTs),
                'has_screening' => $hasScreening,
                'has_record' => $hasRecord,
                'status_flag' => $statusFlag,
                'diagnosis' => $diagnosis,
                'url' => baseUrl('staff/dashboard.php?date=' . urlencode($row['booking_date']) . '&focus_booking_id=' . (int)$row['id'] . '#booking-' . (int)$row['id']),
            ];
        }
    } catch (Throwable $e) {
        getLastAutoCancelError($e->getMessage());
    }

    return [
        'server_time' => date('Y-m-d H:i:s'),
        'last_error' => getLastAutoCancelError(),
        'items' => $items,
    ];
}

function getStaffMarkerId(PDO $pdo, int $staffId, string $sectionKey): int
{
    ensureStaffSeenTable($pdo);
    try {
        $stmt = $pdo->prepare('SELECT last_seen_id FROM staff_seen_markers WHERE staff_id = ? AND section_key = ? LIMIT 1');
        $stmt->execute([$staffId, $sectionKey]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (int)$val : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

function setStaffMarkerId(PDO $pdo, int $staffId, string $sectionKey, int $markerId): void
{
    ensureStaffSeenTable($pdo);
    try {
        $pdo->prepare('
            INSERT INTO staff_seen_markers (staff_id, section_key, last_seen_id)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE last_seen_id = GREATEST(last_seen_id, VALUES(last_seen_id))
        ')->execute([$staffId, $sectionKey, max(0, $markerId)]);
    } catch (Throwable $e) {
        // คงการทำงานต่อ
    }
}

function getStaffClearedAutoCancelTs(PDO $pdo, int $staffId): int
{
    return getStaffMarkerId($pdo, $staffId, 'auto_cancelled_ts');
}

function clearStaffAutoCancelAlert(PDO $pdo, int $staffId): void
{
    setStaffMarkerId($pdo, $staffId, 'auto_cancelled_ts', time());
    try {
        $pdo->prepare('
            UPDATE notifications
            SET is_read = 1
            WHERE user_id = ? AND channel = "web" AND is_read = 0 AND title LIKE "ยกเลิกคิวอัตโนมัติ%"
        ')->execute([$staffId]);
    } catch (Throwable $e) {
        // คงการทำงานต่อ
    }
}

function clearStaffNewBookingAlert(PDO $pdo, int $staffId): void
{
    markStaffSectionSeen($pdo, $staffId, 'bookings');
    try {
        $todayStr = date('Y-m-d');
        $scrStmt = $pdo->prepare('
            SELECT COALESCE(MAX(b.id), 0)
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            LEFT JOIN health_screenings hs ON hs.booking_id = b.id
            WHERE b.status IN ("confirmed", "waiting")
              AND b.booking_date >= ?
              AND s.requires_screening = 1
              AND hs.screened_by_staff_id IS NULL
        ');
        $scrStmt->execute([$todayStr]);
        $maxScrId = (int)$scrStmt->fetchColumn();
        if ($maxScrId > 0) {
            setStaffMarkerId($pdo, $staffId, 'bookings_screening_ack', $maxScrId);
        }

        $pdo->prepare('
            UPDATE notifications
            SET is_read = 1
            WHERE user_id = ? AND channel = "web" AND is_read = 0 AND title LIKE "รายการจองคิวใหม่%"
        ')->execute([$staffId]);
    } catch (Throwable $e) {
        // คงการทำงานต่อ
    }
}

function clearStaffNewPatientAlert(PDO $pdo, int $staffId): void
{
    markStaffSectionSeen($pdo, $staffId, 'patients');
}

/**
 * ดึงรายการคิวที่ถูกยกเลิกอัตโนมัติประจำวันนี้ (หรือวันที่ระบุ) สำหรับแจ้งเตือนเจ้าหน้าที่
 */
function getAutoCancelledTodayBookings(PDO $pdo, ?string $dateStr = null, int $limit = 10, int $sinceTs = 0): array
{
    try {
        ensureBookingCancelColumns($pdo);
        $targetDate = $dateStr ?: date('Y-m-d');
        $limit = max(1, min(30, $limit));
        $sinceWhere = '';
        $params = [$targetDate];
        if ($sinceTs > 0) {
            $sinceWhere = ' AND COALESCE(b.cancelled_at, b.updated_at) > ?';
            $params[] = date('Y-m-d H:i:s', $sinceTs);
        }
        $stmt = $pdo->prepare("
            SELECT b.id, b.booking_code, b.booking_date, b.time_slot, b.cancel_reason, b.cancelled_at,
                   s.service_name, u.full_name AS patient_name
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            JOIN users u ON u.id = b.user_id
            WHERE b.status = 'cancelled'
              AND b.cancel_reason LIKE 'ยกเลิกอัตโนมัติ%'
              AND b.booking_date = ?{$sinceWhere}
            ORDER BY COALESCE(b.cancelled_at, b.updated_at) DESC, b.id DESC
            LIMIT " . (int)$limit . "
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            $cancelledTime = !empty($r['cancelled_at']) ? date('H:i', strtotime((string)$r['cancelled_at'])) . ' น.' : '';
            return [
                'id' => (int)$r['id'],
                'booking_code' => $r['booking_code'],
                'booking_date' => $r['booking_date'],
                'booking_date_th' => thaiDate($r['booking_date'], true),
                'time_slot' => $r['time_slot'],
                'service_name' => $r['service_name'],
                'patient_name' => $r['patient_name'],
                'cancelled_time' => $cancelledTime,
                'reason' => (string)($r['cancel_reason'] ?? 'ยกเลิกอัตโนมัติ'),
                'url' => baseUrl('staff/dashboard.php?date=' . urlencode($r['booking_date']) . '&focus_booking_id=' . (int)$r['id'] . '#booking-' . (int)$r['id']),
            ];
        }, $rows);
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * ตรวจสอบคิวบริการที่มีสถานะ "กำลังรับบริการ" (in_progress) แต่เลยเวลาสิ้นสุดรอบบริการเกินเกณฑ์ที่ตั้งค่าไว้
 * เพื่อแจ้งเตือนเจ้าหน้าที่ให้กดบันทึกผลและปิดงาน
 */
function getOverdueInProgressBookings(PDO $pdo): array
{
    try {
        $settings = getSiteSettings($pdo);
        if ((int)($settings['overdue_alert_enabled'] ?? 1) !== 1) {
            return [];
        }
        $thresholdMin = max(1, (int)($settings['overdue_alert_minutes'] ?? 15));
        $todayStr = date('Y-m-d');

        $stmt = $pdo->prepare("
            SELECT b.id, b.booking_code, b.booking_date, b.time_slot, b.status,
                   ss.end_time AS sched_end_time,
                   s.service_name,
                   u.full_name AS patient_name,
                   u.phone AS patient_phone
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            JOIN users u ON u.id = b.user_id
            LEFT JOIN service_schedules ss ON ss.id = b.schedule_id
            WHERE b.status = 'in_progress'
              AND b.booking_date <= ?
            ORDER BY b.booking_date ASC, b.time_slot ASC
        ");
        $stmt->execute([$todayStr]);
        $rows = $stmt->fetchAll();
        if (empty($rows)) {
            return [];
        }

        $nowTs = time();
        $overdue = [];
        foreach ($rows as $row) {
            $endTime = $row['sched_end_time'] ?: null;
            if (preg_match_all('/(\d{1,2})[:.](\d{2})/', (string)$row['time_slot'], $matches) && !empty($matches[0])) {
                $lastIdx = count($matches[0]) - 1;
                $endTime = sprintf('%02d:%02d:00', (int)$matches[1][$lastIdx], (int)$matches[2][$lastIdx]);
            }
            if (!$endTime) {
                $endTime = '16:00:00';
            }

            $endTs = strtotime($row['booking_date'] . ' ' . $endTime);
            if ($endTs === false) {
                continue;
            }
            $overdueSeconds = $nowTs - $endTs;
            if ($overdueSeconds < ($thresholdMin * 60)) {
                continue;
            }

            $overdueMins = (int)floor($overdueSeconds / 60);
            $overdue[] = [
                'id' => (int)$row['id'],
                'booking_code' => $row['booking_code'],
                'booking_date' => $row['booking_date'],
                'booking_date_th' => thaiDate($row['booking_date'], true),
                'time_slot' => $row['time_slot'],
                'service_name' => $row['service_name'],
                'patient_name' => $row['patient_name'],
                'patient_phone' => $row['patient_phone'],
                'overdue_minutes' => $overdueMins,
                'overdue_text' => formatDurationThai($overdueMins),
                'url' => baseUrl('staff/record_service.php?booking_id=' . (int)$row['id']),
            ];
        }
        return $overdue;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * สร้างตารางระบบแชทติดต่อเจ้าหน้าที่โดยตรงอัตโนมัติ (หากยังไม่มี)
 */
function ensureSupportChatTables(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `support_chats` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `user_id` INT UNSIGNED DEFAULT NULL,
              `visitor_key` VARCHAR(64) DEFAULT NULL,
              `sender_name` VARCHAR(150) NOT NULL,
              `sender_phone` VARCHAR(30) DEFAULT NULL,
              `status` ENUM('open', 'closed') NOT NULL DEFAULT 'open',
              `unread_by_staff` INT UNSIGNED NOT NULL DEFAULT 0,
              `unread_by_user` INT UNSIGNED NOT NULL DEFAULT 0,
              `visitor_typing_at` DATETIME DEFAULT NULL,
              `staff_typing_at` DATETIME DEFAULT NULL,
              `staff_typing_name` VARCHAR(150) DEFAULT NULL,
              `last_message_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_chat_visitor_key` (`visitor_key`),
              INDEX `idx_chat_user` (`user_id`),
              INDEX `idx_chat_last_msg` (`last_message_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `support_messages` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `chat_id` INT UNSIGNED NOT NULL,
              `sender_role` ENUM('visitor', 'staff') NOT NULL,
              `staff_user_id` INT UNSIGNED DEFAULT NULL,
              `sender_display_name` VARCHAR(150) NOT NULL,
              `message` TEXT NOT NULL,
              `image_path` VARCHAR(255) DEFAULT NULL,
              `edited_at` DATETIME DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              INDEX `idx_msg_chat_created` (`chat_id`, `created_at`),
              CONSTRAINT `fk_support_msg_chat` FOREIGN KEY (`chat_id`) REFERENCES `support_chats` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $chatExtraCols = [
            'visitor_typing_at' => "ALTER TABLE `support_chats` ADD COLUMN `visitor_typing_at` DATETIME DEFAULT NULL AFTER `unread_by_user`",
            'staff_typing_at' => "ALTER TABLE `support_chats` ADD COLUMN `staff_typing_at` DATETIME DEFAULT NULL AFTER `visitor_typing_at`",
            'staff_typing_name' => "ALTER TABLE `support_chats` ADD COLUMN `staff_typing_name` VARCHAR(150) DEFAULT NULL AFTER `staff_typing_at`",
        ];
        foreach ($chatExtraCols as $cName => $cSql) {
            if (!$pdo->query("SHOW COLUMNS FROM `support_chats` LIKE '{$cName}'")->fetch()) {
                $pdo->exec($cSql);
            }
        }
        if (!$pdo->query("SHOW COLUMNS FROM `support_messages` LIKE 'image_path'")->fetch()) {
            $pdo->exec("ALTER TABLE `support_messages` ADD COLUMN `image_path` VARCHAR(255) DEFAULT NULL AFTER `message`");
        }
        if (!$pdo->query("SHOW COLUMNS FROM `support_messages` LIKE 'edited_at'")->fetch()) {
            $pdo->exec("ALTER TABLE `support_messages` ADD COLUMN `edited_at` DATETIME DEFAULT NULL AFTER `image_path`");
        }
    } catch (Throwable $e) {
        // ข้ามหากไม่สามารถสร้างตารางได้
    }
}

function getChatVisitorKey(): string
{
    if (empty($_SESSION['chat_visitor_key']) || !is_string($_SESSION['chat_visitor_key'])) {
        $_SESSION['chat_visitor_key'] = 'v_' . bin2hex(random_bytes(16));
    }
    return $_SESSION['chat_visitor_key'];
}

function findVisitorSupportChat(PDO $pdo, ?array $user): ?array
{
    ensureSupportChatTables($pdo);
    $visitorKey = getChatVisitorKey();
    if ($user) {
        $stmt = $pdo->prepare('SELECT * FROM support_chats WHERE user_id = ? ORDER BY last_message_at DESC, id DESC LIMIT 1');
        $stmt->execute([(int)$user['id']]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }
    }
    $stmt = $pdo->prepare('SELECT * FROM support_chats WHERE visitor_key = ? LIMIT 1');
    $stmt->execute([$visitorKey]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function unreadStaffChatCount(PDO $pdo): int
{
    ensureSupportChatTables($pdo);
    try {
        return (int)$pdo->query("SELECT COALESCE(SUM(unread_by_staff), 0) FROM support_chats WHERE status = 'open'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * สร้างตารางเก็บข้อมูลใบตรวจรักษาผู้ป่วยนอก (OPD) อัตโนมัติ (หากยังไม่มี)
 */
function ensureOpdTable(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `patient_opd_records` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `user_id` INT UNSIGNED NOT NULL,
              `hn` VARCHAR(40) DEFAULT NULL,
              `an_number` VARCHAR(40) DEFAULT 'NO',
              `visit_date` DATE DEFAULT NULL,
              `visit_time` VARCHAR(20) DEFAULT NULL,
              `first_visit_date` VARCHAR(80) DEFAULT NULL,
              `age_months` TINYINT UNSIGNED DEFAULT NULL,
              `insurance_right` VARCHAR(150) DEFAULT NULL,
              `main_hospital` VARCHAR(150) DEFAULT 'โรงพยาบาลพิมาย',
              `drug_allergy` VARCHAR(150) DEFAULT 'ปฏิเสธการแพ้ยา',
              `blood_group` VARCHAR(20) DEFAULT NULL,
              `occupation` VARCHAR(100) DEFAULT NULL,
              `religion` VARCHAR(60) DEFAULT 'พุทธ',
              `referred_by` VARCHAR(150) DEFAULT NULL,
              `relative_name` VARCHAR(150) DEFAULT NULL,
              `relative_relation` VARCHAR(80) DEFAULT NULL,
              `relative_address` TEXT DEFAULT NULL,
              `urgency` VARCHAR(60) DEFAULT 'ปกติ',
              `patient_condition` VARCHAR(80) DEFAULT 'เดินมา',
              `screener_name` VARCHAR(150) DEFAULT NULL,
              `temp_c` VARCHAR(20) DEFAULT NULL,
              `pulse_bpm` VARCHAR(20) DEFAULT NULL,
              `resp_rate` VARCHAR(20) DEFAULT NULL,
              `blood_pressure` VARCHAR(30) DEFAULT NULL,
              `waist_cm` VARCHAR(20) DEFAULT NULL,
              `weight_kg` VARCHAR(20) DEFAULT NULL,
              `height_cm` VARCHAR(20) DEFAULT NULL,
              `bmi` VARCHAR(20) DEFAULT NULL,
              `fbs` VARCHAR(30) DEFAULT NULL,
              `dtx` VARCHAR(30) DEFAULT NULL,
              `pain_score` VARCHAR(20) DEFAULT NULL,
              `cc` TEXT DEFAULT NULL,
              `hpi` TEXT DEFAULT NULL,
              `pt_note` TEXT DEFAULT NULL,
              `pmh` TEXT DEFAULT NULL,
              `past_illness` TEXT DEFAULT NULL,
              `family_history` TEXT DEFAULT NULL,
              `surgery_history` TEXT DEFAULT NULL,
              `substance_history` TEXT DEFAULT NULL,
              `allergy_med_history` TEXT DEFAULT NULL,
              `vaccine_history` TEXT DEFAULT NULL,
              `lmp_history` VARCHAR(150) DEFAULT NULL,
              `ud_note` TEXT DEFAULT NULL,
              `physical_exam` TEXT DEFAULT NULL,
              `diagnosis` TEXT DEFAULT NULL,
              `diagnosis_by` VARCHAR(150) DEFAULT NULL,
              `icd10_code` VARCHAR(255) DEFAULT NULL,
              `icd10_by` VARCHAR(150) DEFAULT NULL,
              `pt_ttm_items` TEXT DEFAULT NULL,
              `medications` TEXT DEFAULT NULL,
              `signer_name` VARCHAR(150) DEFAULT NULL,
              `signer_position` VARCHAR(150) DEFAULT NULL,
              `p2_enabled` TINYINT(1) NOT NULL DEFAULT 0,
              `p2_visit_date` DATE DEFAULT NULL,
              `p2_visit_time` VARCHAR(20) DEFAULT NULL,
              `p2_exam_text` TEXT DEFAULT NULL,
              `p2_pt_note` TEXT DEFAULT NULL,
              `p2_tx` TEXT DEFAULT NULL,
              `p2_assessment` TEXT DEFAULT NULL,
              `p2_plan` TEXT DEFAULT NULL,
              `p2_signer_name` VARCHAR(150) DEFAULT NULL,
              `p2_signer_position` VARCHAR(150) DEFAULT NULL,
              `created_by` INT UNSIGNED DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              INDEX `idx_opd_user_date` (`user_id`, `visit_date`),
              INDEX `idx_opd_hn` (`hn`),
              CONSTRAINT `fk_opd_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // เพิ่มคอลัมน์ใบต่อ หน้าที่ 2 สำหรับตารางเดิมที่มีอยู่แล้ว
        $existingCols = [];
        $colStmt = $pdo->query("SHOW COLUMNS FROM `patient_opd_records`");
        if ($colStmt) {
            foreach ($colStmt->fetchAll() as $colRow) {
                $existingCols[$colRow['Field']] = true;
            }
        }
        $p2Cols = [
            'p2_enabled' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `signer_position`",
            'p2_visit_date' => "DATE DEFAULT NULL AFTER `p2_enabled`",
            'p2_visit_time' => "VARCHAR(20) DEFAULT NULL AFTER `p2_visit_date`",
            'p2_exam_text' => "TEXT DEFAULT NULL AFTER `p2_visit_time`",
            'p2_pt_note' => "TEXT DEFAULT NULL AFTER `p2_exam_text`",
            'p2_tx' => "TEXT DEFAULT NULL AFTER `p2_pt_note`",
            'p2_assessment' => "TEXT DEFAULT NULL AFTER `p2_tx`",
            'p2_plan' => "TEXT DEFAULT NULL AFTER `p2_assessment`",
            'p2_signer_name' => "VARCHAR(150) DEFAULT NULL AFTER `p2_plan`",
            'p2_signer_position' => "VARCHAR(150) DEFAULT NULL AFTER `p2_signer_name`",
        ];
        foreach ($p2Cols as $colName => $colDef) {
            if (!isset($existingCols[$colName])) {
                $pdo->exec("ALTER TABLE `patient_opd_records` ADD COLUMN `{$colName}` {$colDef}");
            }
        }
    } catch (Throwable $e) {
        // ข้ามหากไม่สามารถสร้าง/ปรับตารางได้
    }
}

/**
 * ตรวจสอบว่าใบ OPD มีข้อมูลใบต่อ หน้าที่ 2 หรือไม่
 */
function opdHasPage2(?array $opd): bool
{
    if (!$opd) {
        return false;
    }
    if ((int)($opd['p2_enabled'] ?? 0) === 1) {
        return true;
    }
    foreach (['p2_exam_text', 'p2_pt_note', 'p2_tx', 'p2_assessment', 'p2_plan'] as $k) {
        if (trim((string)($opd[$k] ?? '')) !== '') {
            return true;
        }
    }
    return false;
}

/**
 * สร้างตารางบันทึกจุดที่เจ้าหน้าที่/ผู้ดูแลเปิดดูข้อมูลใหม่ล่าสุด (staff_seen_markers)
 */
function ensureStaffSeenTable(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `staff_seen_markers` (
              `staff_id` INT UNSIGNED NOT NULL,
              `section_key` VARCHAR(40) NOT NULL,
              `last_seen_id` INT UNSIGNED NOT NULL DEFAULT 0,
              `last_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`staff_id`, `section_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        // ข้ามหากไม่สามารถสร้างตารางได้
    }
}

function getSectionMaxId(PDO $pdo, string $sectionKey): int
{
    try {
        if ($sectionKey === 'bookings') {
            return (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM bookings WHERE status <> "cancelled"')->fetchColumn();
        }
        if ($sectionKey === 'patients' || $sectionKey === 'admin_users') {
            return (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM users WHERE role = "user"')->fetchColumn();
        }
    } catch (Throwable $e) {
        return 0;
    }
    return 0;
}

function getStaffSeenId(PDO $pdo, int $staffId, string $sectionKey): int
{
    ensureStaffSeenTable($pdo);
    try {
        $stmt = $pdo->prepare('SELECT last_seen_id FROM staff_seen_markers WHERE staff_id = ? AND section_key = ? LIMIT 1');
        $stmt->execute([$staffId, $sectionKey]);
        $val = $stmt->fetchColumn();
        if ($val !== false) {
            return (int)$val;
        }
        // เปิดใช้งานครั้งแรก: ตั้งค่าเป็น MAX(id) ปัจจุบัน เพื่อให้แจ้งเตือนเฉพาะข้อมูลใหม่ที่เข้ามาหลังจากนี้
        $maxId = getSectionMaxId($pdo, $sectionKey);
        $ins = $pdo->prepare('INSERT IGNORE INTO staff_seen_markers (staff_id, section_key, last_seen_id) VALUES (?, ?, ?)');
        $ins->execute([$staffId, $sectionKey, $maxId]);
        return $maxId;
    } catch (Throwable $e) {
        return 0;
    }
}

function markStaffSectionSeen(PDO $pdo, int $staffId, string $sectionKey): int
{
    ensureStaffSeenTable($pdo);
    $prevId = getStaffSeenId($pdo, $staffId, $sectionKey);
    $maxId = getSectionMaxId($pdo, $sectionKey);
    if ($maxId > $prevId) {
        try {
            $upd = $pdo->prepare('
                INSERT INTO staff_seen_markers (staff_id, section_key, last_seen_id)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE last_seen_id = GREATEST(last_seen_id, VALUES(last_seen_id))
            ');
            $upd->execute([$staffId, $sectionKey, $maxId]);
        } catch (Throwable $e) {
            // ข้าม
        }
    }
    return $prevId;
}

/**
 * สรุปจำนวนข้อมูลใหม่ของผู้รับบริการสำหรับไฮไลท์แจ้งเตือนเจ้าหน้าที่/ผู้ดูแลระบบในทุกเมนูที่เกี่ยวข้อง
 */
function getStaffIncomingAlerts(PDO $pdo, int $staffId, string $role): array
{
    ensureStaffSeenTable($pdo);
    $alerts = [
        'new_bookings' => 0,
        'new_patients' => 0,
        'new_admin_users' => 0,
        'pending_screenings' => 0,
        'unread_chats' => unreadStaffChatCount($pdo),
        'last_seen_bookings' => 0,
        'last_seen_patients' => 0,
        'last_seen_admin_users' => 0,
    ];
    if (!in_array($role, ['staff', 'admin'], true)) {
        return $alerts;
    }

    try {
        $seenBookings = getStaffSeenId($pdo, $staffId, 'bookings');
        $seenPatients = getStaffSeenId($pdo, $staffId, 'patients');
        $seenAdminUsers = getStaffSeenId($pdo, $staffId, 'admin_users');

        $alerts['last_seen_bookings'] = $seenBookings;
        $alerts['last_seen_patients'] = $seenPatients;
        $alerts['last_seen_admin_users'] = $seenAdminUsers;

        $nbStmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE id > ? AND status <> "cancelled" AND user_id <> ?');
        $nbStmt->execute([$seenBookings, $staffId]);
        $alerts['new_bookings'] = (int)$nbStmt->fetchColumn();

        $npStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = "user" AND id > ?');
        $npStmt->execute([$seenPatients]);
        $alerts['new_patients'] = (int)$npStmt->fetchColumn();

        $nuStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = "user" AND id > ?');
        $nuStmt->execute([$seenAdminUsers]);
        $alerts['new_admin_users'] = (int)$nuStmt->fetchColumn();

        $todayStr = date('Y-m-d');
        $psStmt = $pdo->prepare('
            SELECT COUNT(*)
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            LEFT JOIN health_screenings hs ON hs.booking_id = b.id
            WHERE b.status IN ("confirmed", "waiting")
              AND b.booking_date >= ?
              AND s.requires_screening = 1
              AND hs.screened_by_staff_id IS NULL
        ');
        $psStmt->execute([$todayStr]);
        $alerts['pending_screenings'] = (int)$psStmt->fetchColumn();

        // รายละเอียดรายการใหม่เพื่อให้แสดงชื่อ/บริการ/วันเวลา และคลิกเปิดดูได้ทันที
        $nbItemsStmt = $pdo->prepare('
            SELECT b.id, b.booking_code, b.booking_date, b.time_slot, b.status,
                   s.service_name, u.full_name AS patient_name
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            JOIN users u ON u.id = b.user_id
            WHERE b.id > ? AND b.status <> "cancelled" AND b.user_id <> ?
            ORDER BY b.id DESC
            LIMIT 5
        ');
        $nbItemsStmt->execute([$seenBookings, $staffId]);
        $alerts['new_booking_items'] = array_map(static function (array $r): array {
            return [
                'id' => (int)$r['id'],
                'booking_code' => $r['booking_code'],
                'booking_date' => $r['booking_date'],
                'booking_date_th' => thaiDate($r['booking_date'], true),
                'time_slot' => $r['time_slot'],
                'service_name' => $r['service_name'],
                'patient_name' => $r['patient_name'],
                'url' => baseUrl('staff/dashboard.php?date=' . urlencode($r['booking_date']) . '&focus_booking_id=' . (int)$r['id'] . '#booking-' . (int)$r['id']),
            ];
        }, $nbItemsStmt->fetchAll());

        $npItemsStmt = $pdo->prepare('
            SELECT id, full_name, phone
            FROM users
            WHERE role = "user" AND id > ?
            ORDER BY id DESC
            LIMIT 5
        ');
        $npItemsStmt->execute([$seenPatients]);
        $alerts['new_patient_items'] = array_map(static function (array $r): array {
            return [
                'id' => (int)$r['id'],
                'full_name' => $r['full_name'],
                'phone' => $r['phone'],
                'url' => baseUrl('staff/patients.php?patient_id=' . (int)$r['id']),
            ];
        }, $npItemsStmt->fetchAll());

        ensureSupportChatTables($pdo);
        $ncItemsStmt = $pdo->query("
            SELECT c.id, c.sender_name, c.unread_by_staff,
                   (SELECT m.message FROM support_messages m WHERE m.chat_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message
            FROM support_chats c
            WHERE c.status = 'open' AND c.unread_by_staff > 0
            ORDER BY c.last_message_at DESC
            LIMIT 5
        ");
        $alerts['unread_chat_items'] = array_map(static function (array $r): array {
            return [
                'id' => (int)$r['id'],
                'sender_name' => $r['sender_name'],
                'unread_by_staff' => (int)$r['unread_by_staff'],
                'last_message' => (string)($r['last_message'] ?? ''),
                'url' => baseUrl('staff/messages.php?chat_id=' . (int)$r['id']),
            ];
        }, $ncItemsStmt->fetchAll());

        $overdueItems = getOverdueInProgressBookings($pdo);
        $alerts['overdue_close_items'] = array_slice($overdueItems, 0, 8);
        $alerts['overdue_close_count'] = count($overdueItems);

        $clearedAutoCancelTs = getStaffClearedAutoCancelTs($pdo, $staffId);
        $newlyAutoCancelled = getLastAutoCancelledBookings();
        $todayAutoCancelled = getAutoCancelledTodayBookings($pdo, date('Y-m-d'), 10, $clearedAutoCancelTs);
        $alerts['auto_cancelled_newly'] = count($newlyAutoCancelled);
        $alerts['auto_cancelled_newly_items'] = array_slice($newlyAutoCancelled, 0, 5);
        $alerts['auto_cancelled_today_count'] = count($todayAutoCancelled);
        $alerts['auto_cancelled_today_items'] = array_slice($todayAutoCancelled, 0, 5);
        $alerts['unread_notifications'] = unreadNotificationCount($pdo, $staffId);
    } catch (Throwable $e) {
        // คงค่า 0 หากเกิดข้อผิดพลาด
    }

    return $alerts;
}

/**
 * สร้างตารางเก็บ PHP Session ใน MySQL เพื่อไม่ให้หลุดออกจากระบบเมื่อ Deploy ใหม่หรือรีสตาร์ท Container บน Wasmer
 */
function ensureAppSessionsTable(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `app_sessions` (
              `id` VARCHAR(128) NOT NULL,
              `data` MEDIUMTEXT NOT NULL,
              `expires_at` INT UNSIGNED NOT NULL,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              INDEX `idx_app_sessions_expires` (`expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        // ข้ามหากไม่สามารถสร้างตารางได้
    }
}

final class MySqlSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private PDO $pdo;
    private int $lifetime;

    public function __construct(PDO $pdo, int $lifetime = 86400)
    {
        $this->pdo = $pdo;
        $this->lifetime = max(60, $lifetime);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function validateId(string $id): bool
    {
        try {
            $stmt = $this->pdo->prepare('SELECT 1 FROM app_sessions WHERE id = ? AND expires_at >= ? LIMIT 1');
            $stmt->execute([$id, time()]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        try {
            $stmt = $this->pdo->prepare('UPDATE app_sessions SET expires_at = ? WHERE id = ?');
            return $stmt->execute([time() + $this->lifetime, $id]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function read(string $id): string|false
    {
        try {
            $stmt = $this->pdo->prepare('SELECT data FROM app_sessions WHERE id = ? AND expires_at >= ? LIMIT 1');
            $stmt->execute([$id, time()]);
            $data = $stmt->fetchColumn();
            return is_string($data) ? $data : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            if ($data === '') {
                $del = $this->pdo->prepare('DELETE FROM app_sessions WHERE id = ?');
                return $del->execute([$id]);
            }
            $expiresAt = time() + $this->lifetime;
            $stmt = $this->pdo->prepare('
                INSERT INTO app_sessions (id, data, expires_at)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)
            ');
            return $stmt->execute([$id, $data, $expiresAt]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM app_sessions WHERE id = ?');
            return $stmt->execute([$id]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM app_sessions WHERE expires_at < ?');
            $stmt->execute([time()]);
            return $stmt->rowCount();
        } catch (Throwable $e) {
            return false;
        }
    }
}

function startAppSession(int $lifetimeSeconds = 86400): void
{
    if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_NONE || headers_sent()) {
        return;
    }

    $lifetimeSeconds = max(60, $lifetimeSeconds);
    @ini_set('session.gc_maxlifetime', (string)$lifetimeSeconds);
    @ini_set('session.cookie_lifetime', (string)$lifetimeSeconds);
    @ini_set('session.use_strict_mode', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

    session_set_cookie_params([
        'lifetime' => $lifetimeSeconds,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    try {
        $pdo = getPDO();
        ensureAppSessionsTable($pdo);
        $handler = new MySqlSessionHandler($pdo, $lifetimeSeconds);
        session_set_save_handler($handler, true);
    } catch (Throwable $e) {
        // Fallback ไปใช้ File Session มาตรฐานหากลงทะเบียน DB handler ไม่สำเร็จ
    }

    session_start();
}

startAppSession(86400);

function isSiteGateExemptScript(): bool
{
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $exemptSuffixes = [
        '/site_gate.php',
        '/api/line_webhook.php',
        '/api/line_reminders.php',
        '/api/asset.php',
    ];
    foreach ($exemptSuffixes as $suffix) {
        if ($script === ltrim($suffix, '/') || str_ends_with($script, $suffix)) {
            return true;
        }
    }
    return false;
}

function sanitizeSiteGateNextUrl(?string $next): string
{
    $raw = trim((string)$next);
    if ($raw === '' || str_contains($raw, "\r") || str_contains($raw, "\n")) {
        return '';
    }
    if (!str_starts_with($raw, '/') || str_starts_with($raw, '//')) {
        return '';
    }
    if (str_contains($raw, 'site_gate.php')) {
        return '';
    }
    return $raw;
}

function enforceSiteAccessGate(): void
{
    if (PHP_SAPI === 'cli' || isSiteGateExemptScript()) {
        return;
    }

    try {
        $pdo = getPDO();
        $settings = getSiteSettings($pdo);
    } catch (Throwable $e) {
        return;
    }

    if ((int)($settings['site_gate_enabled'] ?? 1) !== 1) {
        return;
    }

    $requiredVer = max(1, (int)($settings['site_gate_version'] ?? 1));
    $passedVer = (int)($_SESSION['site_gate_ver'] ?? 0);
    if ($passedVer === $requiredVer) {
        return;
    }

    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $isApiOrAjax = str_contains($script, '/api/')
        || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
        || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

    if ($isApiOrAjax) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'gate_locked' => true,
            'message' => 'เว็บไซต์ถูกจำกัดสิทธิ์การเข้าถึง กรุณากรอกรหัสผ่านเข้าชมเว็บไซต์ก่อนใช้งาน',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $nextSafe = sanitizeSiteGateNextUrl($_SERVER['REQUEST_URI'] ?? '');
    $targetUrl = baseUrl('site_gate.php') . ($nextSafe !== '' ? '?next=' . rawurlencode($nextSafe) : '');
    header('Location: ' . $targetUrl);
    exit;
}

enforceSiteAccessGate();

