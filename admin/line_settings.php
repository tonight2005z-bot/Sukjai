<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$admin = requireRole(['admin']);
$pdo = getPDO();
ensureLineTables($pdo);

$lineCfg = lineGetConfigStatus();
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$webhookUrl = $scheme . '://' . $host . baseUrl('api/line_webhook.php');
$reminderUrl = $scheme . '://' . $host . baseUrl('api/line_reminders.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'send_test') {
        $targetUserId = (int)($_POST['target_user_id'] ?? 0);
        $manualLineId = trim((string)($_POST['manual_line_user_id'] ?? ''));
        $testMessage = trim((string)($_POST['test_message'] ?? ''));

        if ($testMessage === '') {
            $settings = getSiteSettings($pdo);
            $testMessage = ($settings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน')
                . "\nทดสอบการส่งข้อความแจ้งเตือนผ่าน LINE Messaging API (สำเร็จ)\nเวลา: " . date('H:i:s น.');
        }

        $targetLineId = '';
        $logUserId = null;
        if ($targetUserId > 0) {
            $uStmt = $pdo->prepare('SELECT id, line_user_id FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$targetUserId]);
            $uRow = $uStmt->fetch();
            if ($uRow) {
                $targetLineId = trim((string)($uRow['line_user_id'] ?? ''));
                $logUserId = (int)$uRow['id'];
            }
        } elseif ($manualLineId !== '') {
            $targetLineId = $manualLineId;
        }

        if (!lineIsValidUserId($targetLineId)) {
            setFlash('danger', 'กรุณาเลือกบัญชีผู้ใช้ที่เชื่อมต่อ LINE แล้ว หรือระบุ LINE User ID ที่ถูกต้อง (ขึ้นต้นด้วย U ตามด้วยตัวอักษรฐาน 16 จำนวน 32 ตัว)');
            redirect('admin/line_settings.php');
        }

        $res = linePushMessage($pdo, $targetLineId, $testMessage, [
            'user_id' => $logUserId,
            'event_type' => 'admin_test',
            'created_by_user_id' => (int)$admin['id'],
        ]);

        if (!empty($res['ok'])) {
            setFlash('success', 'ส่งข้อความทดสอบ LINE สำเร็จ (HTTP ' . (int)$res['http_status'] . ')');
        } else {
            setFlash('danger', 'ส่งข้อความทดสอบ LINE ไม่สำเร็จ: ' . (string)($res['error'] ?? 'ไม่ทราบสาเหตุ'));
        }
        redirect('admin/line_settings.php');
    }

    if ($action === 'run_reminders_now') {
        $stats = lineSendUpcomingReminders($pdo, 100, (int)$admin['id']);
        setFlash(
            $stats['failed'] > 0 ? 'warning' : 'info',
            sprintf(
                'ตรวจสอบนัดหมายวันพรุ่งนี้ (%s): พบ %d รายการ | ส่งสำเร็จ %d | ข้าม %d | ล้มเหลว %d',
                thaiDate($stats['target_date'], true),
                $stats['candidates'],
                $stats['sent'],
                $stats['skipped'],
                $stats['failed']
            )
        );
        redirect('admin/line_settings.php');
    }
}

$linkedUsers = $pdo->query("
    SELECT id, username, full_name, role, line_user_id, line_linked_at
    FROM users
    WHERE line_user_id REGEXP '^U[0-9a-fA-F]{32}$'
    ORDER BY FIELD(role, 'admin', 'staff', 'user', 'executive'), full_name ASC
")->fetchAll();

$statusFilter = trim((string)($_GET['status'] ?? ''));
$eventFilter = trim((string)($_GET['event_type'] ?? ''));

$where = [];
$params = [];
if (in_array($statusFilter, ['pending', 'sent', 'failed', 'skipped'], true)) {
    $where[] = 'l.status = ?';
    $params[] = $statusFilter;
}
if ($eventFilter !== '') {
    $where[] = 'l.event_type = ?';
    $params[] = $eventFilter;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$logsStmt = $pdo->prepare("
    SELECT l.*, u.full_name AS user_full_name, b.booking_code
    FROM line_message_logs l
    LEFT JOIN users u ON u.id = l.user_id
    LEFT JOIN bookings b ON b.id = l.booking_id
    {$whereSql}
    ORDER BY l.id DESC
    LIMIT 100
");
$logsStmt->execute($params);
$logs = $logsStmt->fetchAll();

$summaryRow = $pdo->query("
    SELECT
      SUM(status = 'sent') AS sent_cnt,
      SUM(status = 'failed') AS failed_cnt,
      SUM(status = 'skipped') AS skipped_cnt,
      COUNT(*) AS total_cnt
    FROM line_message_logs
")->fetch() ?: ['sent_cnt' => 0, 'failed_cnt' => 0, 'skipped_cnt' => 0, 'total_cnt' => 0];

$eventLabels = [
    'booking_created' => 'จองคิวสำเร็จ',
    'booking_cancelled' => 'ยกเลิกคิว',
    'status_updated' => 'เปลี่ยนสถานะคิว',
    'reminder_1d' => 'เตือนล่วงหน้า 1 วัน',
    'admin_test' => 'ทดสอบส่ง (Admin)',
    'account_linked' => 'เชื่อมบัญชี LINE สำเร็จ',
    'account_link_failed' => 'เชื่อมบัญชีไม่สำเร็จ',
    'webhook_follow' => 'เพิ่มเพื่อน (Follow)',
    'webhook_unfollow' => 'เลิกติดตาม (Unfollow)',
    'webhook_invalid_signature' => 'ลายเซ็น Webhook ผิดพลาด',
    'webhook_error' => 'Webhook ผิดพลาด',
];

$pageTitle = 'ตั้งค่าและประวัติแจ้งเตือน LINE';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1"><i class="bi bi-chat-dots-fill text-success me-2"></i>ระบบแจ้งเตือน LINE Messaging API</h1>
        <p class="text-secondary mb-0">ตรวจสอบสถานะ Environment Variables ทดสอบส่งข้อความ และติดตามประวัติ/ข้อผิดพลาด (สำหรับผู้ดูแลระบบ)</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(baseUrl('user/profile.php#line-connect-section')) ?>" class="btn btn-outline-sk">
            <i class="bi bi-link-45deg me-1"></i>เชื่อมบัญชี LINE ของฉัน
        </a>
        <a href="<?= e(baseUrl('admin/dashboard.php')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>กลับแดชบอร์ด
        </a>
    </div>
</div>

<!-- การ์ดสถานะความพร้อม & Webhook -->
<div class="row g-4 mb-4 animate-in stagger-1">
    <div class="col-lg-6">
        <div class="card-sk p-4 h-100" style="border-top: 4px solid var(--sk-navy);">
            <h2 class="h5 fw-bold text-navy mb-3"><i class="bi bi-shield-lock me-2 text-gold"></i>สถานะการตั้งค่า Server Environment</h2>
            <p class="small text-secondary mb-3">
                ระบบอ่าน <code>Channel Access Token</code> และ <code>Channel Secret</code> จาก Environment Variables ฝั่งเซิร์ฟเวอร์เท่านั้น ไม่ส่งค่า Token ออกไปยัง Frontend
            </p>
            <ul class="list-group list-group-flush small mb-3">
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span><code>LINE_CHANNEL_ACCESS_TOKEN</code></span>
                    <?= $lineCfg['has_access_token']
                        ? '<span class="badge text-bg-success"><i class="bi bi-check-circle me-1"></i>ตั้งค่าแล้ว</span>'
                        : '<span class="badge text-bg-warning"><i class="bi bi-exclamation-circle me-1"></i>ยังไม่ได้ตั้งค่า</span>' ?>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span><code>LINE_CHANNEL_SECRET</code></span>
                    <?= $lineCfg['has_channel_secret']
                        ? '<span class="badge text-bg-success"><i class="bi bi-check-circle me-1"></i>ตั้งค่าแล้ว</span>'
                        : '<span class="badge text-bg-warning"><i class="bi bi-exclamation-circle me-1"></i>ยังไม่ได้ตั้งค่า</span>' ?>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span><code>LINE_OA_ADD_URL</code> / <code>LINE_BOT_BASIC_ID</code></span>
                    <?= $lineCfg['has_oa_url']
                        ? '<span class="badge text-bg-success">ตั้งค่าแล้ว</span>'
                        : '<span class="badge text-bg-secondary">ไม่ระบุ (ทางเลือก)</span>' ?>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                    <span>ผู้ใช้งานที่เชื่อม LINE แล้ว</span>
                    <span class="badge bg-navy-soft text-navy font-mono"><?= count($linkedUsers) ?> บัญชี</span>
                </li>
            </ul>

            <div class="p-3 bg-light rounded-3 border small">
                <div class="fw-semibold text-navy mb-1">Webhook URL (สำหรับ LINE Developers Console):</div>
                <div class="input-group input-group-sm mb-2">
                    <input type="text" id="webhookUrlInput" class="form-control font-mono bg-white" value="<?= e($webhookUrl) ?>" readonly>
                    <button type="button" class="btn btn-outline-sk" onclick="navigator.clipboard?.writeText(document.getElementById('webhookUrlInput').value)">
                        <i class="bi bi-clipboard"></i>
                    </button>
                </div>
                <div class="text-secondary" style="font-size:0.78rem;">
                    Endpoint แจ้งเตือนก่อนนัด 1 วัน (Cron): <code class="font-mono"><?= e($reminderUrl) ?></code>
                </div>
            </div>
        </div>
    </div>

    <!-- การ์ดทดสอบส่งข้อความ + รันแจ้งเตือน 1 วัน -->
    <div class="col-lg-6">
        <div class="card-sk p-4 h-100" style="border-top: 4px solid #06C755;">
            <h2 class="h5 fw-bold text-navy mb-3"><i class="bi bi-send-fill me-2 text-success"></i>ทดสอบส่งข้อความ LINE (ผู้ดูแลระบบ)</h2>
            <form method="post" class="mb-3">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="send_test">
                <div class="mb-2">
                    <label for="testTargetUser" class="form-label small fw-semibold">เลือกบัญชีผู้รับที่เชื่อมต่อ LINE แล้ว</label>
                    <select id="testTargetUser" name="target_user_id" class="form-select">
                        <option value="0">-- เลือกจากบัญชีที่เชื่อมต่อแล้ว (<?= count($linkedUsers) ?> ราย) หรือกรอก LINE User ID ด้านล่าง --</option>
                        <?php foreach ($linkedUsers as $lu): ?>
                            <option value="<?= (int)$lu['id'] ?>">
                                <?= e($lu['full_name']) ?> (<?= e(roleLabel($lu['role'])) ?>) — <?= e(lineMaskUserId($lu['line_user_id'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label for="manualLineId" class="form-label small fw-semibold">หรือระบุ LINE User ID ทดสอบโดยตรง</label>
                    <input type="text" id="manualLineId" name="manual_line_user_id" class="form-control font-mono" placeholder="เช่น U0123456789abcdef0123456789abcdef">
                </div>
                <div class="mb-3">
                    <label for="testMessage" class="form-label small fw-semibold">ข้อความทดสอบ (ไม่ระบุข้อมูลสุขภาพ)</label>
                    <textarea id="testMessage" name="test_message" rows="3" class="form-control" placeholder="ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน&#10;ทดสอบการส่งข้อความแจ้งเตือนผ่าน LINE Messaging API"></textarea>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-sk px-4">
                        <i class="bi bi-send me-1"></i>ทดสอบส่งข้อความ LINE
                    </button>
                </div>
            </form>

            <div class="pt-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="small text-secondary">
                    <i class="bi bi-calendar2-check text-navy me-1"></i>
                    ทดสอบส่งแจ้งเตือนคิวนัดวันพรุ่งนี้ล่วงหน้า 1 วัน (ป้องกันส่งซ้ำอัตโนมัติ)
                </div>
                <form method="post" class="d-inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="run_reminders_now">
                    <button type="submit" class="btn btn-sm btn-outline-sk">
                        <i class="bi bi-bell-fill me-1"></i>รันแจ้งเตือนพรุ่งนี้ทันที
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- สรุปและตารางประวัติการส่งข้อความ -->
<div class="card-sk p-4 animate-in stagger-2">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
        <div>
            <h2 class="h5 fw-bold text-navy mb-1">ประวัติการส่งข้อความและข้อผิดพลาด</h2>
            <div class="small text-secondary d-flex flex-wrap gap-3">
                <span>ทั้งหมด: <strong class="text-navy font-mono"><?= (int)$summaryRow['total_cnt'] ?></strong></span>
                <span class="text-success">ส่งสำเร็จ: <strong class="font-mono"><?= (int)$summaryRow['sent_cnt'] ?></strong></span>
                <span class="text-danger">ส่งไม่สำเร็จ: <strong class="font-mono"><?= (int)$summaryRow['failed_cnt'] ?></strong></span>
                <span class="text-secondary">ข้ามการส่ง: <strong class="font-mono"><?= (int)$summaryRow['skipped_cnt'] ?></strong></span>
            </div>
        </div>
        <form method="get" class="d-flex flex-wrap gap-2">
            <select name="event_type" class="form-select form-select-sm" style="width:auto;">
                <option value="">-- ทุกประเภท --</option>
                <?php foreach ($eventLabels as $k => $lbl): ?>
                    <option value="<?= e($k) ?>" <?= $eventFilter === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="form-select form-select-sm" style="width:auto;">
                <option value="">-- ทุกสถานะ --</option>
                <option value="sent" <?= $statusFilter === 'sent' ? 'selected' : '' ?>>ส่งสำเร็จ</option>
                <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>ส่งไม่สำเร็จ</option>
                <option value="skipped" <?= $statusFilter === 'skipped' ? 'selected' : '' ?>>ข้ามการส่ง</option>
                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>กำลังส่ง</option>
            </select>
            <button type="submit" class="btn btn-sm btn-sk">กรอง</button>
            <a href="<?= e(baseUrl('admin/line_settings.php')) ?>" class="btn btn-sm btn-outline-secondary">รีเซ็ต</a>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>วัน-เวลา</th>
                    <th>ประเภทเหตุการณ์</th>
                    <th>ผู้รับ / รหัสคิว</th>
                    <th>LINE ID</th>
                    <th>ข้อความที่ส่ง</th>
                    <th>สถานะ</th>
                    <th>HTTP / รายละเอียดข้อผิดพลาด</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-secondary py-4">ยังไม่มีประวัติการส่งข้อความ LINE</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $lg): ?>
                        <tr>
                            <td class="font-mono text-nowrap text-secondary"><?= e(substr((string)$lg['created_at'], 0, 19)) ?></td>
                            <td class="text-nowrap">
                                <span class="fw-semibold text-navy"><?= e($eventLabels[$lg['event_type']] ?? $lg['event_type']) ?></span>
                            </td>
                            <td>
                                <?php if (!empty($lg['user_full_name'])): ?>
                                    <div class="fw-semibold"><?= e($lg['user_full_name']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($lg['booking_code'])): ?>
                                    <code class="font-mono text-navy"><?= e($lg['booking_code']) ?></code>
                                <?php elseif (empty($lg['user_full_name'])): ?>
                                    <span class="text-secondary">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="font-mono text-secondary text-nowrap"><?= e((string)($lg['line_user_id_masked'] ?? '-')) ?></td>
                            <td style="min-width:220px; max-width:340px;">
                                <div class="text-dark" style="white-space:pre-line; font-size:0.78rem;"><?= e((string)$lg['message_preview']) ?></div>
                            </td>
                            <td class="text-nowrap">
                                <?php if ($lg['status'] === 'sent'): ?>
                                    <span class="badge text-bg-success">ส่งสำเร็จ</span>
                                <?php elseif ($lg['status'] === 'failed'): ?>
                                    <span class="badge text-bg-danger">ส่งไม่สำเร็จ</span>
                                <?php elseif ($lg['status'] === 'skipped'): ?>
                                    <span class="badge text-bg-secondary">ข้ามการส่ง</span>
                                <?php else: ?>
                                    <span class="badge text-bg-warning">กำลังดำเนินการ</span>
                                <?php endif; ?>
                            </td>
                            <td style="min-width:160px;">
                                <?php if (!empty($lg['http_status'])): ?>
                                    <span class="badge bg-light text-dark border font-mono">HTTP <?= (int)$lg['http_status'] ?></span>
                                <?php endif; ?>
                                <?php if (!empty($lg['line_request_id'])): ?>
                                    <div class="font-mono text-secondary" style="font-size:0.7rem;">Req: <?= e($lg['line_request_id']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($lg['error_message'])): ?>
                                    <div class="text-danger mt-1" style="font-size:0.76rem;"><?= e($lg['error_message']) ?></div>
                                <?php else: ?>
                                    <span class="text-secondary">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
