<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$actor = requireRole(['admin', 'staff']);
$pdo = getPDO();
$settings = getSiteSettings($pdo);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'reset_logo') {
        if (!empty($settings['logo_path'])) {
            $oldAbs = __DIR__ . '/../' . ltrim($settings['logo_path'], '/');
            if (is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }
        $pdo->prepare('UPDATE site_settings SET logo_path = NULL, updated_by = ? WHERE id = 1')->execute([(int)$actor['id']]);
        setFlash('info', 'รีเซ็ตกลับไปใช้โลโก้เริ่มต้นเรียบร้อยแล้ว');
        redirect('admin/site_settings.php');
    }

    if ($action === 'reset_all') {
        if (!empty($settings['logo_path'])) {
            $oldAbs = __DIR__ . '/../' . ltrim($settings['logo_path'], '/');
            if (is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }
        $pdo->prepare('UPDATE site_settings SET app_name = ?, app_subtitle = ?, app_full_title = ?, logo_path = NULL, updated_by = ? WHERE id = 1')
            ->execute([
                'สุขใจใกล้บ้าน',
                'ทต.รังกาใหญ่ อ.พิมาย',
                'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน',
                (int)$actor['id'],
            ]);
        setFlash('info', 'รีเซ็ตโลโก้และชื่อเว็บแอปพลิเคชันกลับเป็นค่าเริ่มต้นทั้งหมดเรียบร้อยแล้ว');
        redirect('admin/site_settings.php');
    }

    $appName = trim((string)($_POST['app_name'] ?? ''));
    $appSubtitle = trim((string)($_POST['app_subtitle'] ?? ''));
    $appFullTitle = trim((string)($_POST['app_full_title'] ?? ''));

    if ($appName === '' || $appFullTitle === '') {
        $errors[] = 'กรุณากรอกชื่อย่อบนแถบเมนูและชื่อเต็มของเว็บแอปพลิเคชัน';
    }

    $newLogoPath = $settings['logo_path'];

    if (!empty($_FILES['logo_file']['name'])) {
        $file = $_FILES['logo_file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'เกิดข้อผิดพลาดในการอัปโหลดไฟล์โลโก้';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $errors[] = 'ขนาดไฟล์โลโก้ต้องไม่เกิน 2 MB';
        } else {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExt = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
            if (!in_array($ext, $allowedExt, true)) {
                $errors[] = 'รองรับเฉพาะไฟล์ภาพ PNG, JPG, WEBP หรือ SVG เท่านั้น';
            } else {
                $uploadDir = __DIR__ . '/../assets/img/uploads';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $newName = 'logo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                $destAbs = $uploadDir . '/' . $newName;
                if (move_uploaded_file($file['tmp_name'], $destAbs)) {
                    if (!empty($settings['logo_path'])) {
                        $oldAbs = __DIR__ . '/../' . ltrim($settings['logo_path'], '/');
                        if (is_file($oldAbs)) {
                            @unlink($oldAbs);
                        }
                    }
                    $newLogoPath = 'assets/img/uploads/' . $newName;
                } else {
                    $errors[] = 'ไม่สามารถบันทึกไฟล์โลโก้ได้';
                }
            }
        }
    }

    if (empty($errors)) {
        $upd = $pdo->prepare('
            UPDATE site_settings
            SET app_name = ?, app_subtitle = ?, app_full_title = ?, logo_path = ?, updated_by = ?
            WHERE id = 1
        ');
        $upd->execute([$appName, $appSubtitle, $appFullTitle, $newLogoPath, (int)$actor['id']]);
        setFlash('success', 'บันทึกการตั้งค่าโลโก้และชื่อเว็บแอปพลิเคชันเรียบร้อยแล้ว');
        redirect('admin/site_settings.php');
    }
}

$settings = getSiteSettings($pdo, true);
$pageTitle = 'ตั้งค่าโลโก้และชื่อเว็บแอป';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">ตั้งค่าโลโก้และชื่อเว็บแอปพลิเคชัน</h1>
        <p class="text-secondary mb-0">ปรับแต่งชื่อเว็บแอป โลโก้บนแถบเมนู และชื่อศูนย์ฯ (สงวนสิทธิ์เฉพาะผู้ดูแลระบบและเจ้าหน้าที่เท่านั้น)</p>
    </div>
    <a href="<?= e(baseUrl(roleHomePath($actor['role']))) ?>" class="btn btn-outline-sk">
        <i class="bi bi-arrow-left me-1"></i>กลับหน้าหลัก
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
            <h2 class="h5 fw-bold text-navy mb-4">
                <i class="bi bi-palette text-gold me-2"></i>แก้ไขข้อมูลเว็บแอปพลิเคชัน
            </h2>
            <form method="post" enctype="multipart/form-data">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save">

                <div class="mb-3">
                    <label for="appNameInput" class="form-label">ชื่อย่อบนแถบเมนู (App Short Name) <span class="text-danger">*</span></label>
                    <input type="text" id="appNameInput" name="app_name" class="form-control" value="<?= e($settings['app_name']) ?>" required maxlength="100">
                </div>

                <div class="mb-3">
                    <label for="appSubtitleInput" class="form-label">ข้อความรองใต้ชื่อ (Subtitle)</label>
                    <input type="text" id="appSubtitleInput" name="app_subtitle" class="form-control" value="<?= e($settings['app_subtitle']) ?>" maxlength="120">
                </div>

                <div class="mb-3">
                    <label for="appFullTitleInput" class="form-label">ชื่อเต็มเว็บแอปพลิเคชัน (แสดงในหน้าแรก/ส่วนท้าย) <span class="text-danger">*</span></label>
                    <input type="text" id="appFullTitleInput" name="app_full_title" class="form-control" value="<?= e($settings['app_full_title']) ?>" required maxlength="180">
                </div>

                <div class="mb-4">
                    <label for="logoFileInput" class="form-label">อัปโหลดโลโก้ใหม่ (PNG, JPG, WEBP, SVG สูงสุด 2 MB)</label>
                    <input type="file" id="logoFileInput" name="logo_file" class="form-control" accept=".png,.jpg,.jpeg,.webp,.svg">
                    <small class="text-secondary d-block mt-1">หากไม่อัปโหลดใหม่ ระบบจะคงโลโก้เดิมไว้</small>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-sk px-4">
                        <i class="bi bi-save me-2"></i>บันทึกการตั้งค่า
                    </button>
                </div>
            </form>

            <hr class="my-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="small text-secondary">
                    <i class="bi bi-arrow-counterclockwise me-1"></i>ต้องการย้อนกลับไปใช้ค่าเดิมของระบบ สามารถกดรีเซ็ตได้ที่นี่
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <?php if (!empty($settings['logo_path'])): ?>
                        <form method="post" onsubmit="return confirm('ต้องการรีเซ็ตกลับไปใช้โลโก้เริ่มต้นใช่หรือไม่?');" class="m-0">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="reset_logo">
                            <button type="submit" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-image me-1"></i>รีเซ็ตเฉพาะโลโก้เดิม
                            </button>
                        </form>
                    <?php endif; ?>
                    <form method="post" onsubmit="return confirm('ต้องการรีเซ็ตทั้งโลโก้และชื่อเว็บแอปกลับเป็นค่าเริ่มต้นทั้งหมดใช่หรือไม่?');" class="m-0">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="reset_all">
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ตโลโก้และชื่อเว็บเป็นค่าเริ่มต้นทั้งหมด
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5 animate-in stagger-2">
        <div class="card-sk p-4">
            <h2 class="h6 fw-bold text-navy mb-3">
                <i class="bi bi-eye text-gold me-2"></i>ตัวอย่างแถบเมนูด้านบน
            </h2>
            <div class="p-3 rounded-3 bg-navy text-white d-flex align-items-center gap-2 mb-3" style="border-bottom: 3px solid var(--sk-gold);">
                <?php if (!empty($settings['logo_path']) && is_file(__DIR__ . '/../' . ltrim($settings['logo_path'], '/'))): ?>
                    <img src="<?= e(baseUrl($settings['logo_path'])) ?>" alt="โลโก้" class="brand-logo-img" id="previewLogoImg">
                <?php else: ?>
                    <span class="bg-gold rounded-3 p-2 d-inline-flex align-items-center justify-content-center" style="width:40px;height:40px;">
                        <i class="bi bi-heart-pulse-fill fs-5 text-navy"></i>
                    </span>
                <?php endif; ?>
                <div class="lh-sm">
                    <div class="fw-semibold" id="previewAppName"><?= e($settings['app_name']) ?></div>
                    <small class="opacity-75" style="font-size:0.75rem;" id="previewAppSub"><?= e($settings['app_subtitle']) ?></small>
                </div>
            </div>
            <div class="small text-secondary">
                <div><strong>ชื่อเต็มที่แสดงบนหน้าแรก:</strong></div>
                <div class="fw-semibold text-navy mt-1" id="previewFullTitle"><?= e($settings['app_full_title']) ?></div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const nameIn = document.getElementById('appNameInput');
    const subIn = document.getElementById('appSubtitleInput');
    const fullIn = document.getElementById('appFullTitleInput');
    nameIn?.addEventListener('input', () => { document.getElementById('previewAppName').textContent = nameIn.value || 'สุขใจใกล้บ้าน'; });
    subIn?.addEventListener('input', () => { document.getElementById('previewAppSub').textContent = subIn.value; });
    fullIn?.addEventListener('input', () => { document.getElementById('previewFullTitle').textContent = fullIn.value || 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน'; });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
