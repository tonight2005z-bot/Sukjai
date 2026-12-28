<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireLogin();
$pdo = getPDO();
ensureLineTables($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? 'save_profile');

    if ($action === 'generate_line_code') {
        $tokenData = lineGenerateLinkToken($pdo, (int)$user['id'], 15);
        setFlash('success', 'สร้างรหัสเชื่อมต่อ LINE ใหม่แล้ว กรุณาส่งรหัส ' . $tokenData['code'] . ' ไปยังแชท LINE Official Account ของศูนย์ฯ ภายใน 15 นาที');
        redirect('user/profile.php#line-connect-section');
    }

    if ($action === 'disconnect_line') {
        lineDisconnectUser($pdo, (int)$user['id']);
        setFlash('info', 'ยกเลิกการเชื่อมต่อบัญชี LINE เรียบร้อยแล้ว');
        redirect('user/profile.php#line-connect-section');
    }

    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $age = $_POST['age'] !== '' ? max(1, min(120, (int)$_POST['age'])) : null;
    $gender = in_array($_POST['gender'] ?? '', ['ชาย', 'หญิง', 'อื่นๆ'], true) ? $_POST['gender'] : 'หญิง';
    $address = trim((string)($_POST['address'] ?? ''));
    $underlying = trim((string)($_POST['underlying_disease'] ?? ''));
    $newPass = (string)($_POST['new_password'] ?? '');

    if ($fullName === '' || $phone === '') {
        setFlash('danger', 'กรุณากรอกชื่อ-นามสกุลและเบอร์โทรศัพท์');
    } else {
        // คงค่า line_user_id ที่เชื่อมไว้อย่างปลอดภัย ไม่ให้การแก้ไขข้อมูลทั่วไปมาล้างค่า LINE User ID
        $upd = $pdo->prepare('
            UPDATE users
            SET full_name = ?, phone = ?, age = ?, gender = ?, address = ?, underlying_disease = ?
            WHERE id = ?
        ');
        $upd->execute([$fullName, $phone, $age, $gender, $address ?: null, $underlying ?: null, (int)$user['id']]);

        if ($newPass !== '' && strlen($newPass) >= 6) {
            $pUpd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $pUpd->execute([password_hash($newPass, PASSWORD_BCRYPT), (int)$user['id']]);
        }

        setFlash('success', 'บันทึกข้อมูลส่วนตัวเรียบร้อยแล้ว');
        redirect('user/profile.php');
    }
}

// ดึงข้อมูลผู้ใช้ล่าสุด (รวม line_user_id และ line_linked_at)
$uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([(int)$user['id']]);
$user = $uStmt->fetch() ?: $user;

$rawLineId = trim((string)($user['line_user_id'] ?? ''));
$isLineConnected = lineIsValidUserId($rawLineId);
$hasLegacyHandle = !$isLineConnected && $rawLineId !== '';
$activeLinkToken = lineGetActiveLinkToken($pdo, (int)$user['id']);
$lineCfg = lineGetConfigStatus();

$logStmt = $pdo->prepare('
    SELECT id, event_type, message_preview, status, http_status, error_message, sent_at, created_at
    FROM line_message_logs
    WHERE user_id = ?
    ORDER BY id DESC
    LIMIT 5
');
$logStmt->execute([(int)$user['id']]);
$recentLineLogs = $logStmt->fetchAll();

$pageTitle = 'ข้อมูลส่วนตัว';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center py-2 g-4">
    <div class="col-lg-8 animate-in">
        <div class="card-sk p-4 p-md-5" style="border-top: 4px solid var(--sk-navy);">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4 pb-3 border-bottom">
                <div class="d-flex align-items-center gap-3">
                    <div class="service-icon-box bg-navy-soft text-navy">
                        <i class="bi bi-person-lines-fill"></i>
                    </div>
                    <div>
                        <h1 class="h4 fw-bold text-navy mb-1">ข้อมูลส่วนตัวและการเชื่อมต่อ LINE</h1>
                        <p class="small text-secondary mb-0">
                            บทบาท: <strong class="text-navy"><?= e(roleLabel($user['role'])) ?></strong>
                            <span class="mx-2">|</span>
                            ชื่อผู้ใช้: <code class="font-mono text-navy"><?= e($user['username']) ?></code>
                        </p>
                    </div>
                </div>
                <?php if ($user['role'] === 'admin'): ?>
                    <a href="<?= e(baseUrl('admin/line_settings.php')) ?>" class="btn btn-sm btn-outline-sk">
                        <i class="bi bi-send-check me-1"></i>ทดสอบส่ง &amp; ประวัติ LINE (Admin)
                    </a>
                <?php endif; ?>
            </div>

            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save_profile">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="pfName" class="form-label">ชื่อ-นามสกุล <span class="text-danger">*</span></label>
                        <input type="text" id="pfName" name="full_name" value="<?= e($user['full_name']) ?>" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label for="pfPhone" class="form-label">เบอร์โทรศัพท์ <span class="text-danger">*</span></label>
                        <input type="text" id="pfPhone" name="phone" value="<?= e($user['phone']) ?>" class="form-control font-mono" required>
                    </div>
                    <div class="col-md-4">
                        <label for="pfAge" class="form-label">อายุ (ปี)</label>
                        <input type="number" id="pfAge" name="age" value="<?= e((string)($user['age'] ?? '')) ?>" class="form-control font-mono">
                    </div>
                    <div class="col-md-4">
                        <label for="pfGender" class="form-label">เพศ</label>
                        <select id="pfGender" name="gender" class="form-select">
                            <?php foreach (['หญิง', 'ชาย', 'อื่นๆ'] as $g): ?>
                                <option value="<?= e($g) ?>" <?= $user['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">สถานะแจ้งเตือน LINE</label>
                        <div class="form-control d-flex align-items-center justify-content-between bg-light">
                            <?php if ($isLineConnected): ?>
                                <span class="text-success fw-semibold small"><i class="bi bi-check-circle-fill me-1"></i>เชื่อมต่อแล้ว</span>
                                <a href="#line-connect-section" class="small text-navy text-decoration-none">จัดการ</a>
                            <?php else: ?>
                                <span class="text-secondary small"><i class="bi bi-dash-circle me-1"></i>ยังไม่เชื่อมต่อ</span>
                                <a href="#line-connect-section" class="small text-navy fw-semibold text-decoration-none">เชื่อมต่อ</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="pfAddress" class="form-label">ที่อยู่</label>
                        <input type="text" id="pfAddress" name="address" value="<?= e($user['address'] ?? '') ?>" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label for="pfDisease" class="form-label">โรคประจำตัว / อาการเบื้องต้น</label>
                        <input type="text" id="pfDisease" name="underlying_disease" value="<?= e($user['underlying_disease'] ?? '') ?>" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label for="pfPassword" class="form-label">เปลี่ยนรหัสผ่านใหม่ (เว้นว่างหากไม่เปลี่ยน)</label>
                        <input type="password" id="pfPassword" name="new_password" minlength="6" class="form-control" placeholder="อย่างน้อย 6 ตัวอักษร">
                    </div>
                </div>
                <div class="mt-4 pt-3 border-top text-end">
                    <button type="submit" class="btn btn-sk px-4">
                        <i class="bi bi-save me-2"></i>บันทึกการเปลี่ยนแปลง
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ส่วนเชื่อมต่อบัญชี LINE Messaging API -->
    <div class="col-lg-8 animate-in stagger-1" id="line-connect-section">
        <div class="card-sk p-4 p-md-5" style="border-top: 4px solid #06C755;">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3 pb-3 border-bottom">
                <div class="d-flex align-items-center gap-3">
                    <div class="service-icon-box" style="background: rgba(6, 199, 85, 0.12); color: #059669;">
                        <i class="bi bi-chat-dots-fill"></i>
                    </div>
                    <div>
                        <h2 class="h5 fw-bold text-navy mb-1">การแจ้งเตือนผ่าน LINE Official Account</h2>
                        <p class="small text-secondary mb-0">รับแจ้งเตือนเมื่อจองคิวสำเร็จ อัปเดตสถานะ ยกเลิกคิว และเตือนก่อนถึงวันนัด 1 วัน (ไม่ส่งข้อมูลสุขภาพที่ละเอียดทาง LINE)</p>
                    </div>
                </div>
                <div>
                    <?php if ($isLineConnected): ?>
                        <span class="badge rounded-pill px-3 py-2 text-bg-success">
                            <i class="bi bi-check-circle-fill me-1"></i>เชื่อมต่อ LINE แล้ว
                        </span>
                    <?php elseif ($activeLinkToken): ?>
                        <span class="badge rounded-pill px-3 py-2 text-bg-warning">
                            <i class="bi bi-hourglass-split me-1"></i>รอยืนยันรหัสในแชท LINE
                        </span>
                    <?php else: ?>
                        <span class="badge rounded-pill px-3 py-2 text-bg-secondary">
                            <i class="bi bi-link-45deg me-1"></i>ยังไม่เชื่อมต่อบัญชี LINE
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$lineCfg['is_ready']): ?>
                <div class="alert alert-warning small mb-3">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    เซิร์ฟเวอร์ยังไม่ได้ตั้งค่า Environment Variables ของ LINE Messaging API (<code>LINE_CHANNEL_ACCESS_TOKEN</code> / <code>LINE_CHANNEL_SECRET</code>)
                    — กรุณาติดต่อผู้ดูแลระบบให้ตั้งค่าฝั่งเซิร์ฟเวอร์ก่อนใช้งานจริง (ระบบจองคิวบนเว็บไซต์ยังคงใช้งานได้ตามปกติ)
                </div>
            <?php endif; ?>

            <?php if ($isLineConnected): ?>
                <div class="p-3 rounded-3 bg-light border mb-3">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-8">
                            <div class="small text-secondary">รหัสบัญชี LINE ที่เชื่อมต่อ (ปิดบังบางส่วนเพื่อความปลอดภัย):</div>
                            <div class="fw-bold text-navy font-mono fs-6 mt-1"><?= e(lineMaskUserId($rawLineId)) ?></div>
                            <?php if (!empty($user['line_linked_at'])): ?>
                                <div class="small text-secondary mt-1">
                                    เชื่อมต่อเมื่อ: <?= e(thaiDate(substr((string)$user['line_linked_at'], 0, 10), true)) ?>
                                    เวลา <?= e(substr((string)$user['line_linked_at'], 11, 5)) ?> น.
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-4 text-md-end d-flex flex-wrap justify-content-md-end gap-2">
                            <form method="post" class="d-inline" onsubmit="return confirm('ต้องการยกเลิกการเชื่อมต่อบัญชี LINE นี้หรือไม่?');">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="disconnect_line">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-x-circle me-1"></i>ยกเลิกการเชื่อมต่อ
                                </button>
                            </form>
                            <form method="post" class="d-inline">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="generate_line_code">
                                <button type="submit" class="btn btn-sm btn-outline-sk">
                                    <i class="bi bi-arrow-repeat me-1"></i>เปลี่ยนบัญชี LINE
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php if ($hasLegacyHandle): ?>
                    <div class="alert alert-info small mb-3">
                        <i class="bi bi-info-circle-fill me-1"></i>
                        พบข้อมูลเดิมในระบบ (<code class="font-mono"><?= e($rawLineId) ?></code>) ซึ่งยังไม่ใช่ User ID จริงของ LINE Messaging API
                        กรุณากดปุ่ม <strong>"เชื่อมต่อบัญชี LINE"</strong> ด้านล่างเพื่อยืนยันตัวตนผ่านแชท LINE OA
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <form method="post" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="generate_line_code">
                        <button type="submit" class="btn px-4 text-white fw-semibold" style="background-color:#06C755; border-color:#05b34c;">
                            <i class="bi bi-line me-2"></i><?= $activeLinkToken ? 'สร้างรหัสเชื่อมต่อ LINE ใหม่' : 'เชื่อมต่อบัญชี LINE' ?>
                        </button>
                    </form>
                    <?php if ($lineCfg['has_oa_url']): ?>
                        <a href="<?= e($lineCfg['oa_add_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-sk">
                            <i class="bi bi-person-plus me-1"></i>เปิด LINE OA ของศูนย์ฯ
                        </a>
                    <?php endif; ?>
                    <a href="<?= e(baseUrl('user/profile.php#line-connect-section')) ?>" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-clockwise me-1"></i>รีเฟรชสถานะ
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($activeLinkToken): ?>
                <div class="p-3 p-md-4 rounded-3 border border-2 mb-3" style="border-color:#06C755 !important; background: #F0FDF4;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <span class="fw-bold text-navy"><i class="bi bi-shield-lock-fill text-success me-1"></i>รหัสยืนยันการเชื่อมต่อบัญชี LINE (ใช้ได้ครั้งเดียว)</span>
                        <span class="small text-secondary">หมดอายุ: <strong class="font-mono text-danger"><?= e(substr((string)$activeLinkToken['expires_at'], 11, 5)) ?> น.</strong></span>
                    </div>
                    <div class="d-flex align-items-center flex-wrap gap-2 my-2">
                        <code id="lineLinkCodeText" class="font-mono fw-bold fs-4 px-3 py-2 bg-white border rounded-3 text-navy user-select-all"><?= e($activeLinkToken['link_code']) ?></code>
                        <button type="button" class="btn btn-sm btn-sk" id="copyLineCodeBtn">
                            <i class="bi bi-clipboard me-1"></i>คัดลอกรหัส
                        </button>
                    </div>
                    <ol class="small text-secondary mb-0 ps-3 mt-2">
                        <li>เพิ่มเพื่อน <strong>LINE Official Account</strong> ของศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน<?= $lineCfg['has_oa_url'] ? ' (<a href="' . e($lineCfg['oa_add_url']) . '" target="_blank" rel="noopener noreferrer">คลิกเพื่อเพิ่มเพื่อน</a>)' : '' ?></li>
                        <li>คัดลอกและส่งข้อความรหัส <code class="font-mono text-navy fw-bold"><?= e($activeLinkToken['link_code']) ?></code> เข้าไปในห้องแชท LINE OA ของศูนย์ฯ</li>
                        <li>เมื่อ LINE ตอบกลับว่าเชื่อมต่อสำเร็จ ให้กดปุ่ม <strong>"รีเฟรชสถานะ"</strong> เพื่อดูสถานะเชื่อมต่อล่าสุด</li>
                    </ol>
                </div>
            <?php endif; ?>

            <?php if (!empty($recentLineLogs)): ?>
                <div class="mt-3 pt-3 border-top">
                    <div class="small fw-semibold text-navy mb-2"><i class="bi bi-clock-history me-1"></i>ประวัติการแจ้งเตือน LINE ล่าสุดของคุณ</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>วัน-เวลา</th>
                                    <th>รายการ</th>
                                    <th class="text-end">สถานะ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentLineLogs as $lg): ?>
                                    <tr>
                                        <td class="font-mono text-secondary text-nowrap"><?= e(substr((string)$lg['created_at'], 0, 16)) ?></td>
                                        <td><?= e(mb_strimwidth(str_replace("\n", ' | ', (string)$lg['message_preview']), 0, 90, '...', 'UTF-8')) ?></td>
                                        <td class="text-end text-nowrap">
                                            <?php if ($lg['status'] === 'sent'): ?>
                                                <span class="badge text-bg-success">ส่งสำเร็จ</span>
                                            <?php elseif ($lg['status'] === 'failed'): ?>
                                                <span class="badge text-bg-danger" title="<?= e((string)$lg['error_message']) ?>">ส่งไม่สำเร็จ</span>
                                            <?php elseif ($lg['status'] === 'skipped'): ?>
                                                <span class="badge text-bg-secondary" title="<?= e((string)$lg['error_message']) ?>">ข้ามการส่ง</span>
                                            <?php else: ?>
                                                <span class="badge text-bg-warning">กำลังส่ง</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const copyBtn = document.getElementById('copyLineCodeBtn');
    const codeEl = document.getElementById('lineLinkCodeText');
    if (copyBtn && codeEl) {
        copyBtn.addEventListener('click', function () {
            const text = codeEl.textContent.trim();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(() => {
                    copyBtn.innerHTML = '<i class="bi bi-check2 me-1"></i>คัดลอกแล้ว';
                    setTimeout(() => {
                        copyBtn.innerHTML = '<i class="bi bi-clipboard me-1"></i>คัดลอกรหัส';
                    }, 2000);
                });
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
