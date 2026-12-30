<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$actor = requireRole(['admin']);
$pdo = getPDO();
$settings = getSiteSettings($pdo, true);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'revoke_all') {
        $newVer = max(1, (int)($settings['site_gate_version'] ?? 1)) + 1;
        $pdo->prepare('UPDATE site_settings SET site_gate_version = ?, updated_by = ? WHERE id = 1')
            ->execute([$newVer, (int)$actor['id']]);
        $_SESSION['site_gate_ver'] = $newVer;
        setFlash('success', "รีเซ็ตสิทธิ์การเข้าชมเว็บไซต์ทุกเครื่องเรียบร้อยแล้ว (เวอร์ชัน #{$newVer}) เครื่องอื่นจะต้องกรอกรหัสผ่านใหม่ทั้งหมด");
        redirect('admin/security_settings.php');
    }

    if ($action === 'reset_default_password') {
        $newVer = max(1, (int)($settings['site_gate_version'] ?? 1)) + 1;
        $defaultHash = password_hash('sukjai-2570', PASSWORD_DEFAULT);
        $pdo->prepare('
            UPDATE site_settings
            SET site_gate_enabled = 1,
                site_gate_password_hash = ?,
                site_gate_version = ?,
                updated_by = ?
            WHERE id = 1
        ')->execute([$defaultHash, $newVer, (int)$actor['id']]);
        $_SESSION['site_gate_ver'] = $newVer;
        setFlash('info', 'รีเซ็ตรหัสผ่านเข้าเว็บไซต์กลับเป็นค่าเริ่มต้น (sukjai-2570) และเปิดใช้งานประตูรหัสผ่านเรียบร้อยแล้ว');
        redirect('admin/security_settings.php');
    }

    $gateEnabled = isset($_POST['site_gate_enabled']) ? 1 : 0;
    $gateTitle = trim((string)($_POST['site_gate_title'] ?? ''));
    $gateMessage = trim((string)($_POST['site_gate_message'] ?? ''));
    $gateHint = trim((string)($_POST['site_gate_hint'] ?? ''));

    if ($gateTitle === '') {
        $gateTitle = 'จำกัดสิทธิ์การเข้าถึงเว็บไซต์';
    }
    if ($gateMessage === '') {
        $gateMessage = 'เว็บไซต์นี้อยู่ระหว่างการจำกัดสิทธิ์การเข้าถึง กรุณากรอกรหัสผ่านสำหรับเข้าชมเว็บไซต์';
    }

    $newPass = trim((string)($_POST['new_gate_password'] ?? ''));
    $confirmPass = trim((string)($_POST['confirm_gate_password'] ?? ''));
    $forceReauth = isset($_POST['force_reauth_all']);

    $newHash = (string)($settings['site_gate_password_hash'] ?? '');
    $newVer = max(1, (int)($settings['site_gate_version'] ?? 1));
    $passwordChanged = false;

    if ($newPass !== '' || $confirmPass !== '') {
        if (strlen($newPass) < 4) {
            $errors[] = 'รหัสผ่านเข้าเว็บไซต์ใหม่ต้องมีความยาวอย่างน้อย 4 ตัวอักษร';
        } elseif ($newPass !== $confirmPass) {
            $errors[] = 'รหัสผ่านใหม่และการยืนยันรหัสผ่านไม่ตรงกัน';
        } else {
            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $passwordChanged = true;
            if ($forceReauth) {
                $newVer++;
            }
        }
    } elseif ($forceReauth) {
        $newVer++;
    }

    if (empty($errors)) {
        if ($newHash === '') {
            $newHash = password_hash('sukjai-2570', PASSWORD_DEFAULT);
        }

        $pdo->prepare('
            UPDATE site_settings
            SET site_gate_enabled = ?,
                site_gate_password_hash = ?,
                site_gate_version = ?,
                site_gate_title = ?,
                site_gate_message = ?,
                site_gate_hint = ?,
                updated_by = ?
            WHERE id = 1
        ')->execute([
            $gateEnabled,
            $newHash,
            $newVer,
            $gateTitle,
            $gateMessage,
            $gateHint !== '' ? $gateHint : null,
            (int)$actor['id'],
        ]);

        $_SESSION['site_gate_ver'] = $newVer;

        $msg = 'บันทึกการตั้งค่าความปลอดภัยและรหัสผ่านเข้าเว็บไซต์เรียบร้อยแล้ว';
        if ($passwordChanged) {
            $msg .= ' (เปลี่ยนรหัสผ่านใหม่แล้ว)';
        }
        setFlash('success', $msg);
        redirect('admin/security_settings.php');
    }
}

$settings = getSiteSettings($pdo, true);
$gateEnabled = (int)($settings['site_gate_enabled'] ?? 1) === 1;
$gateVer = max(1, (int)($settings['site_gate_version'] ?? 1));
$gateTitle = (string)($settings['site_gate_title'] ?? 'จำกัดสิทธิ์การเข้าถึงเว็บไซต์');
$gateMessage = (string)($settings['site_gate_message'] ?? 'เว็บไซต์นี้อยู่ระหว่างการจำกัดสิทธิ์การเข้าถึง กรุณากรอกรหัสผ่านสำหรับเข้าชมเว็บไซต์');
$gateHint = (string)($settings['site_gate_hint'] ?? '');

$pageTitle = 'ตั้งค่าความปลอดภัยและรหัสผ่านเข้าเว็บไซต์';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">ความปลอดภัยเว็บไซต์ (รหัสผ่านเข้าเว็บไซต์)</h1>
        <p class="text-secondary mb-0">เปิด/ปิด ประตูล็อกรหัสผ่านตั้งแต่เปิดหน้าเว็บครั้งแรก เปลี่ยนรหัสผ่าน และจัดการสิทธิ์ผู้เข้าชม (เฉพาะผู้ดูแลระบบ)</p>
    </div>
    <a href="<?= e(baseUrl('admin/dashboard.php')) ?>" class="btn btn-outline-sk">
        <i class="bi bi-arrow-left me-1"></i>กลับหน้าแดชบอร์ด
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert bg-red-soft text-red border-0 rounded-3 mb-4">
        <ul class="mb-0 ps-3 small">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7 animate-in stagger-1">
        <div class="card-sk p-4 p-md-5" style="border-top: 4px solid var(--sk-navy);">
            <form method="post" autocomplete="off">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save">

                <div class="d-flex justify-content-between align-items-start gap-3 p-3 rounded-3 bg-light border mb-4">
                    <div>
                        <div class="fw-bold text-navy d-flex align-items-center gap-2">
                            <i class="bi bi-shield-lock-fill text-gold"></i>
                            <span>เปิดใช้งานรหัสผ่านก่อนเข้าเว็บไซต์ (Site Access Gate)</span>
                        </div>
                        <div class="small text-secondary mt-1">
                            เมื่อเปิดไว้ ผู้เข้าชมใหม่ทุกคนจะต้องกรอกรหัสผ่านก่อนเข้าดูหน้าแรก หน้าจองคิว หรือหน้าเข้าสู่ระบบ
                        </div>
                    </div>
                    <div class="form-check form-switch m-0 flex-shrink-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="siteGateEnabled" name="site_gate_enabled" <?= $gateEnabled ? 'checked' : '' ?> style="width:2.75em;height:1.4em;">
                    </div>
                </div>

                <h2 class="h6 fw-bold text-navy mb-3">
                    <i class="bi bi-key-fill text-gold me-2"></i>เปลี่ยนรหัสผ่านเข้าเว็บไซต์
                </h2>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="newGatePassword" class="form-label small fw-semibold">รหัสผ่านใหม่</label>
                        <div class="input-group">
                            <input type="password" id="newGatePassword" name="new_gate_password" class="form-control font-mono" minlength="4" maxlength="100" placeholder="เว้นว่างหากไม่ต้องการเปลี่ยน">
                            <button type="button" class="btn btn-outline-secondary js-toggle-eye" data-target="newGatePassword" title="แสดง/ซ่อนรหัสผ่าน">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label for="confirmGatePassword" class="form-label small fw-semibold">ยืนยันรหัสผ่านใหม่</label>
                        <div class="input-group">
                            <input type="password" id="confirmGatePassword" name="confirm_gate_password" class="form-control font-mono" minlength="4" maxlength="100" placeholder="กรอกรหัสผ่านใหม่อีกครั้ง">
                            <button type="button" class="btn btn-outline-secondary js-toggle-eye" data-target="confirmGatePassword" title="แสดง/ซ่อนรหัสผ่าน">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="forceReauthAll" name="force_reauth_all" checked>
                    <label class="form-check-label small text-navy" for="forceReauthAll">
                        บังคับให้เครื่องอื่นที่เคยปลดล็อกไว้แล้ว ต้องกรอกรหัสผ่านใหม่ทั้งหมดเมื่อบันทึก
                    </label>
                </div>

                <hr class="my-4">

                <h2 class="h6 fw-bold text-navy mb-3">
                    <i class="bi bi-chat-square-text text-gold me-2"></i>ปรับแต่งข้อความบนหน้าประตูล็อก
                </h2>
                <div class="mb-3">
                    <label for="gateTitleInput" class="form-label small fw-semibold">หัวข้อหน้าล็อกเว็บไซต์</label>
                    <input type="text" id="gateTitleInput" name="site_gate_title" class="form-control" maxlength="150" value="<?= e($gateTitle) ?>" required>
                </div>
                <div class="mb-3">
                    <label for="gateMessageInput" class="form-label small fw-semibold">ข้อความแจ้งผู้เข้าชม</label>
                    <textarea id="gateMessageInput" name="site_gate_message" rows="2" class="form-control" maxlength="500" required><?= e($gateMessage) ?></textarea>
                </div>
                <div class="mb-4">
                    <label for="gateHintInput" class="form-label small fw-semibold">คำใบ้ / ช่องทางติดต่อขอรหัสผ่าน (ไม่บังคับ)</label>
                    <input type="text" id="gateHintInput" name="site_gate_hint" class="form-control" maxlength="255" value="<?= e($gateHint) ?>" placeholder="เช่น ติดต่อเจ้าหน้าที่ศูนย์สุขใจใกล้บ้าน เพื่อรับรหัสผ่านเข้าใช้งาน">
                </div>

                <button type="submit" class="btn btn-sk px-4">
                    <i class="bi bi-save me-2"></i>บันทึกการตั้งค่าความปลอดภัย
                </button>
            </form>
        </div>
    </div>

    <div class="col-lg-5 animate-in stagger-2">
        <div class="card-sk p-4 mb-4" style="border-top: 4px solid var(--sk-gold);">
            <h2 class="h5 fw-bold text-navy mb-3">
                <i class="bi bi-shield-check text-gold me-2"></i>สถานะการป้องกันปัจจุบัน
            </h2>
            <div class="p-3 rounded-3 bg-light border mb-3 small">
                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                    <span class="text-secondary">สถานะประตูล็อกเว็บไซต์</span>
                    <?php if ($gateEnabled): ?>
                        <span class="badge bg-green-soft text-green border border-success-subtle px-2 py-1">
                            <i class="bi bi-lock-fill me-1"></i>เปิดใช้งานอยู่
                        </span>
                    <?php else: ?>
                        <span class="badge bg-secondary-subtle text-secondary px-2 py-1">
                            <i class="bi bi-unlock me-1"></i>ปิดใช้งาน (สาธารณะ)
                        </span>
                    <?php endif; ?>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                    <span class="text-secondary">รอบเวอร์ชันสิทธิ์เข้าชม</span>
                    <strong class="font-mono text-navy">#<?= $gateVer ?></strong>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-secondary">การป้องกันเดารหัส (Brute-Force)</span>
                    <strong class="text-navy">ผิด 5 ครั้ง ล็อก 60 วินาที</strong>
                </div>
            </div>

            <div class="small text-secondary mb-3">
                <i class="bi bi-info-circle text-primary me-1"></i>
                ระบบยังคงอนุญาตให้การเชื่อมต่อ <strong>LINE Webhook</strong> และไฟล์รูปภาพที่บันทึกในฐานข้อมูลทำงานได้ตามปกติแม้เปิดล็อกหน้าเว็บอยู่
            </div>

            <div class="d-grid gap-2">
                <?php if ($gateEnabled): ?>
                    <form method="post" action="<?= e(baseUrl('site_gate.php')) ?>" class="m-0">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="lock_gate">
                        <button type="submit" class="btn btn-outline-sk w-100">
                            <i class="bi bi-box-arrow-left me-1"></i>ทดสอบหน้าล็อก (ล็อกเบราว์เซอร์นี้ทันที)
                        </button>
                    </form>
                <?php endif; ?>

                <form method="post" class="m-0" onsubmit="return confirm('ต้องการรีเซ็ตสิทธิ์ทุกเครื่องหรือไม่? เครื่องอื่นที่เคยใส่รหัสผ่านแล้วจะต้องกรอกรหัสผ่านใหม่อีกครั้ง');">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="revoke_all">
                    <button type="submit" class="btn btn-outline-warning text-dark w-100">
                        <i class="bi bi-arrow-repeat me-1"></i>บังคับทุกเครื่องกรอกรหัสผ่านใหม่
                    </button>
                </form>

                <form method="post" class="m-0" onsubmit="return confirm('ต้องการรีเซ็ตรหัสผ่านเข้าเว็บไซต์กลับเป็น sukjai-2570 และเปิดใช้งานระบบล็อกใช่หรือไม่?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="reset_default_password">
                    <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ตรหัสผ่านกลับเป็นค่าเริ่มต้น (sukjai-2570)
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.js-toggle-eye').forEach(btn => {
    btn.addEventListener('click', () => {
        const inp = document.getElementById(btn.dataset.target);
        const ico = btn.querySelector('i');
        if (!inp || !ico) return;
        const show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        ico.classList.toggle('bi-eye', !show);
        ico.classList.toggle('bi-eye-slash', show);
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
