<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$actor = requireRole(['admin', 'staff']);
$pdo = getPDO();
ensureServiceImageColumn($pdo);
ensureCategoryIconTable($pdo);

$allCategories = ['ห้องเครื่องออกกำลังกาย', 'ห้องกายภาพบำบัด', 'ตู้อบสมุนไพร'];

function deleteUploadedServiceImage(?string $relPath): void
{
    if (!$relPath || !str_starts_with(ltrim($relPath, '/'), 'assets/img/uploads/')) {
        return;
    }
    $abs = __DIR__ . '/../' . ltrim($relPath, '/');
    if (is_file($abs)) {
        @unlink($abs);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_category_icon') {
        $cat = (string)($_POST['category'] ?? '');
        $resetCatIcon = isset($_POST['reset_category_icon']);
        if (!in_array($cat, $allCategories, true)) {
            setFlash('danger', 'ไม่พบประเภทโซนบริการที่เลือก');
            redirect('admin/services.php#zoneIconsSection');
        }

        $oldStmt = $pdo->prepare('SELECT icon_image_path FROM service_category_icons WHERE category = ? LIMIT 1');
        $oldStmt->execute([$cat]);
        $oldPath = $oldStmt->fetchColumn() ?: null;

        if ($resetCatIcon) {
            deleteUploadedServiceImage($oldPath);
            $pdo->prepare('DELETE FROM service_category_icons WHERE category = ?')->execute([$cat]);
            setFlash('info', "รีเซ็ตไอคอนโซน \"{$cat}\" กลับเป็นค่าเริ่มต้นเรียบร้อยแล้ว");
            redirect('admin/services.php#zoneIconsSection');
        }

        if (empty($_FILES['category_icon_file']['name'])) {
            setFlash('warning', 'กรุณาเลือกไฟล์ไอคอนที่ต้องการอัปโหลด');
            redirect('admin/services.php#zoneIconsSection');
        }

        $cf = $_FILES['category_icon_file'];
        $cext = strtolower(pathinfo($cf['name'], PATHINFO_EXTENSION));
        $allowedExt = ['png', 'jpg', 'jpeg', 'webp'];
        if ($cf['error'] !== UPLOAD_ERR_OK) {
            setFlash('danger', 'เกิดข้อผิดพลาดในการอัปโหลดไอคอนโซน');
        } elseif ($cf['size'] > 2 * 1024 * 1024) {
            setFlash('danger', 'ขนาดไฟล์ไอคอนต้องไม่เกิน 2 MB');
        } elseif (!in_array($cext, $allowedExt, true) || @getimagesize($cf['tmp_name']) === false) {
            setFlash('danger', 'รองรับเฉพาะไฟล์ PNG, JPG, JPEG หรือ WEBP เท่านั้น');
        } else {
            $uploadDir = __DIR__ . '/../assets/img/uploads';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $newName = 'zone_icon_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $cext;
            $destAbs = $uploadDir . '/' . $newName;
            if (move_uploaded_file($cf['tmp_name'], $destAbs)) {
                deleteUploadedServiceImage($oldPath);
                $rel = 'assets/img/uploads/' . $newName;
                $pdo->prepare('
                    INSERT INTO service_category_icons (category, icon_image_path, updated_by)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE icon_image_path = VALUES(icon_image_path), updated_by = VALUES(updated_by)
                ')->execute([$cat, $rel, (int)$actor['id']]);
                setFlash('success', "เปลี่ยนไอคอนโซน \"{$cat}\" เรียบร้อยแล้ว");
            } else {
                setFlash('danger', 'ไม่สามารถบันทึกไฟล์ไอคอนได้');
            }
        }
        redirect('admin/services.php#zoneIconsSection');
    }

    if ($action === 'save_service') {
        $id = (int)($_POST['id'] ?? 0);
        $category = in_array($_POST['category'] ?? '', ['ห้องเครื่องออกกำลังกาย', 'ห้องกายภาพบำบัด', 'ตู้อบสมุนไพร'], true)
            ? $_POST['category'] : 'ห้องกายภาพบำบัด';
        $name = trim((string)($_POST['service_name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $benefits = trim((string)($_POST['benefits'] ?? ''));
        $prep = trim((string)($_POST['preparation_note'] ?? ''));
        $duration = max(10, (int)($_POST['duration_minutes'] ?? 60));
        $capacity = max(1, (int)($_POST['default_capacity'] ?? 4));
        $dailyLimit = trim((string)($_POST['daily_limit'] ?? '')) !== '' ? max(1, (int)$_POST['daily_limit']) : null;
        $scheduleNote = trim((string)($_POST['schedule_note'] ?? ''));
        $reqScreen = isset($_POST['requires_screening']) ? 1 : 0;
        $icon = trim((string)($_POST['icon_class'] ?? 'bi-heart-pulse'));
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $resetImage = isset($_POST['reset_service_image']);
        $resetIcon = isset($_POST['reset_service_icon']);

        $existingImagePath = null;
        $existingIconPath = null;
        if ($id > 0) {
            $curStmt = $pdo->prepare('SELECT image_path, icon_image_path FROM services WHERE id = ? LIMIT 1');
            $curStmt->execute([$id]);
            $curRow = $curStmt->fetch();
            $existingImagePath = $curRow['image_path'] ?? null;
            $existingIconPath = $curRow['icon_image_path'] ?? null;
        }

        $newImagePath = $resetImage ? null : $existingImagePath;
        $newIconPath = $resetIcon ? null : $existingIconPath;
        $uploadError = null;
        $uploadedNewFile = false;
        $uploadedNewIconFile = false;

        if (!empty($_FILES['service_image']['name'])) {
            $file = $_FILES['service_image'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $uploadError = 'เกิดข้อผิดพลาดในการอัปโหลดรูปภาพบริการ';
            } elseif ($file['size'] > 4 * 1024 * 1024) {
                $uploadError = 'ขนาดไฟล์รูปภาพต้องไม่เกิน 4 MB';
            } else {
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $allowedExt = ['png', 'jpg', 'jpeg', 'webp'];
                if (!in_array($ext, $allowedExt, true) || @getimagesize($file['tmp_name']) === false) {
                    $uploadError = 'รองรับเฉพาะไฟล์รูปภาพ PNG, JPG, JPEG หรือ WEBP ที่ถูกต้องเท่านั้น';
                } else {
                    $uploadDir = __DIR__ . '/../assets/img/uploads';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $prefix = $id > 0 ? 'service_' . $id : 'service_new';
                    $newName = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                    $destAbs = $uploadDir . '/' . $newName;
                    if (move_uploaded_file($file['tmp_name'], $destAbs)) {
                        $newImagePath = 'assets/img/uploads/' . $newName;
                        $uploadedNewFile = true;
                    } else {
                        $uploadError = 'ไม่สามารถบันทึกรูปภาพบริการลงเซิร์ฟเวอร์ได้';
                    }
                }
            }
        }

        if ($uploadError === null && !empty($_FILES['service_icon_file']['name'])) {
            $ifile = $_FILES['service_icon_file'];
            if ($ifile['error'] !== UPLOAD_ERR_OK) {
                $uploadError = 'เกิดข้อผิดพลาดในการอัปโหลดไฟล์ไอคอน';
            } elseif ($ifile['size'] > 2 * 1024 * 1024) {
                $uploadError = 'ขนาดไฟล์ไอคอนต้องไม่เกิน 2 MB';
            } else {
                $iext = strtolower(pathinfo($ifile['name'], PATHINFO_EXTENSION));
                $allowedExt = ['png', 'jpg', 'jpeg', 'webp'];
                if (!in_array($iext, $allowedExt, true) || @getimagesize($ifile['tmp_name']) === false) {
                    $uploadError = 'ไฟล์ไอคอนรองรับเฉพาะ PNG, JPG, JPEG หรือ WEBP เท่านั้น';
                } else {
                    $uploadDir = __DIR__ . '/../assets/img/uploads';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $iprefix = $id > 0 ? 'service_icon_' . $id : 'service_icon_new';
                    $inewName = $iprefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $iext;
                    $idestAbs = $uploadDir . '/' . $inewName;
                    if (move_uploaded_file($ifile['tmp_name'], $idestAbs)) {
                        $newIconPath = 'assets/img/uploads/' . $inewName;
                        $uploadedNewIconFile = true;
                    } else {
                        $uploadError = 'ไม่สามารถบันทึกไฟล์ไอคอนลงเซิร์ฟเวอร์ได้';
                    }
                }
            }
        }

        if ($name === '' || $desc === '') {
            if ($uploadedNewFile) {
                deleteUploadedServiceImage($newImagePath);
            }
            if ($uploadedNewIconFile) {
                deleteUploadedServiceImage($newIconPath);
            }
            setFlash('danger', 'กรุณากรอกชื่อบริการและรายละเอียด');
        } elseif ($uploadError !== null) {
            if ($uploadedNewFile) {
                deleteUploadedServiceImage($newImagePath);
            }
            if ($uploadedNewIconFile) {
                deleteUploadedServiceImage($newIconPath);
            }
            setFlash('danger', $uploadError);
        } elseif ($id > 0) {
            if ($uploadedNewFile || $resetImage) {
                deleteUploadedServiceImage($existingImagePath);
            }
            if ($uploadedNewIconFile || $resetIcon) {
                deleteUploadedServiceImage($existingIconPath);
            }
            $upd = $pdo->prepare('
                UPDATE services
                SET category=?, service_name=?, description=?, benefits=?, preparation_note=?, duration_minutes=?, default_capacity=?, daily_limit=?, schedule_note=?, requires_screening=?, icon_class=?, image_path=?, icon_image_path=?, is_active=?
                WHERE id=?
            ');
            $upd->execute([$category, $name, $desc, $benefits ?: null, $prep ?: null, $duration, $capacity, $dailyLimit, $scheduleNote ?: null, $reqScreen, $icon, $newImagePath, $newIconPath, $isActive, $id]);
            setFlash('success', 'แก้ไขข้อมูลบริการ รูปภาพ และไอคอนเรียบร้อยแล้ว');
        } else {
            $ins = $pdo->prepare('
                INSERT INTO services (category, service_name, description, benefits, preparation_note, duration_minutes, default_capacity, daily_limit, schedule_note, requires_screening, icon_class, image_path, icon_image_path, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $ins->execute([$category, $name, $desc, $benefits ?: null, $prep ?: null, $duration, $capacity, $dailyLimit, $scheduleNote ?: null, $reqScreen, $icon, $newImagePath, $newIconPath, $isActive]);
            setFlash('success', 'เพิ่มบริการใหม่เรียบร้อยแล้ว');
        }
        redirect('admin/services.php');
    }

    if ($action === 'delete_service') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $curStmt = $pdo->prepare('SELECT image_path, icon_image_path FROM services WHERE id = ? LIMIT 1');
            $curStmt->execute([$id]);
            $oldRow = $curStmt->fetch();
            $pdo->prepare('DELETE FROM services WHERE id = ?')->execute([$id]);
            deleteUploadedServiceImage($oldRow['image_path'] ?? null);
            deleteUploadedServiceImage($oldRow['icon_image_path'] ?? null);
            setFlash('info', 'ลบบริการเรียบร้อยแล้ว');
        }
        redirect('admin/services.php');
    }
}

$services = $pdo->query('SELECT * FROM services ORDER BY id ASC')->fetchAll();
$editServiceId = (int)($_GET['edit_id'] ?? 0);
$highlightZone = trim((string)($_GET['zone'] ?? ''));
$catIconCustomMap = getCategoryIconCustomMap($pdo, true);

$pageTitle = 'จัดการข้อมูลบริการ';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">จัดการข้อมูลบริการและโควตาแต่ละประเภท</h1>
        <p class="text-secondary mb-0">เพิ่ม ลบ แก้ไขข้อมูลบริการทั้ง 3 โซน ปรับไอคอนแท็บหน้าแรก กำหนดจำนวนรับ และเงื่อนไขคัดกรอง</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(baseUrl('admin/schedules.php')) ?>" class="btn btn-outline-sk">
            <i class="bi bi-calendar-week me-1"></i>จัดการตารางวัน-เวลา
        </a>
        <button type="button" class="btn btn-sk" id="openAddServiceBtn">
            <i class="bi bi-plus-circle me-2"></i>เพิ่มบริการใหม่
        </button>
    </div>
</div>

<!-- ส่วนแก้ไขไอคอน 3 ประเภทบริการ (แท็บเลือกโซนบนหน้าแรก) -->
<div class="card-sk p-4 mb-4 animate-in" id="zoneIconsSection" style="border-top: 3px solid var(--sk-gold);">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h2 class="h6 fw-bold text-navy mb-0">
                <i class="bi bi-palette text-gold me-2"></i>แก้ไขไอคอน 3 ประเภทบริการ (แท็บหน้าแรก)
            </h2>
            <small class="text-secondary">อัปโหลดไฟล์ PNG/JPG/WEBP เพื่อเปลี่ยนไอคอน 3D บนปุ่มเลือกประเภทบริการทั้ง 3 โซน</small>
        </div>
        <a href="<?= e(baseUrl('index.php#servicesByZone')) ?>" class="btn btn-sm btn-outline-sk">
            <i class="bi bi-eye me-1"></i>ดูหน้าแรก
        </a>
    </div>
    <div class="row g-3">
        <?php foreach ($allCategories as $catName):
            $customPath = $catIconCustomMap[$catName] ?? null;
            $previewUrl = categoryIconUrl($pdo, $catName, $customPath);
            $isHighlighted = ($highlightZone === $catName);
        ?>
            <div class="col-md-4">
                <div class="p-3 rounded-3 border h-100 <?= $isHighlighted ? 'bg-gold-soft border-warning' : 'bg-light' ?>">
                    <div class="d-flex align-items-center gap-3 mb-2">
                        <div class="service-icon-preview-box" style="width:52px;height:52px;border-radius:12px;">
                            <?php if ($previewUrl): ?>
                                <img src="<?= e($previewUrl) ?>" alt="ไอคอน <?= e($catName) ?>" class="service-icon-img">
                            <?php else: ?>
                                <i class="bi bi-grid fs-4 text-secondary"></i>
                            <?php endif; ?>
                        </div>
                        <div class="min-w-0">
                            <div class="fw-bold text-navy small"><?= e($catName) ?></div>
                            <span class="badge <?= $customPath ? 'bg-info-subtle text-info-emphasis' : 'bg-secondary-subtle text-secondary' ?>" style="font-size:0.7rem;">
                                <?= $customPath ? 'ไอคอนกำหนดเอง' : 'ไอคอน 3D เริ่มต้น' ?>
                            </span>
                        </div>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="d-flex flex-column gap-2">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="save_category_icon">
                        <input type="hidden" name="category" value="<?= e($catName) ?>">
                        <input type="file" name="category_icon_file" class="form-control form-control-sm" accept=".png,.jpg,.jpeg,.webp">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-sk flex-grow-1">
                                <i class="bi bi-upload me-1"></i>อัปเดตไอคอน
                            </button>
                            <?php if ($customPath): ?>
                                <button type="submit" name="reset_category_icon" value="1" class="btn btn-sm btn-outline-danger" title="รีเซ็ตกลับไอคอนเริ่มต้น" onclick="return confirm('รีเซ็ตไอคอนโซนนี้กลับเป็นค่าเริ่มต้น?');">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="card-sk p-4 animate-in stagger-1">
    <?php if (empty($services)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="bi bi-list-check"></i></div>
            <div class="fw-semibold mb-1">ยังไม่มีรายการบริการในระบบ</div>
            <p class="small text-secondary mb-0">กดปุ่ม "เพิ่มบริการใหม่" เพื่อเริ่มต้นกำหนดบริการ</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>รูปภาพ / ไอคอน</th>
                        <th>ชื่อบริการ / โซน</th>
                        <th>โควตา/วัน &amp; หมายเหตุ</th>
                        <th>คัดกรองสุขภาพ</th>
                        <th>สถานะ</th>
                        <th class="text-end">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($services as $s):
                        $thumbUrl = serviceImageUrl((int)$s['id'], $s['image_path'] ?? null);
                        $iconUrl = serviceIconUrl((int)$s['id'], $s['icon_image_path'] ?? null);
                        $hasCustomImg = !empty($s['image_path']);
                        $hasCustomIcon = !empty($s['icon_image_path']);
                        $sPayload = $s;
                        $sPayload['resolved_image_url'] = $thumbUrl ?: '';
                        $sPayload['has_custom_image'] = $hasCustomImg ? 1 : 0;
                        $sPayload['resolved_icon_url'] = $iconUrl ?: '';
                        $sPayload['has_custom_icon'] = $hasCustomIcon ? 1 : 0;
                    ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="service-thumb-sm" title="<?= $hasCustomImg ? 'รูปภาพที่กำหนดเอง' : 'รูปภาพเริ่มต้น' ?>">
                                        <?php if ($thumbUrl): ?>
                                            <img src="<?= e($thumbUrl) ?>" alt="<?= e($s['service_name']) ?>">
                                        <?php else: ?>
                                            <i class="bi <?= e($s['icon_class']) ?> text-navy"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="service-icon-box service-icon-box-3d" style="width:44px;height:44px;" title="<?= $hasCustomIcon ? 'ไอคอน 3D ที่กำหนดเอง' : 'ไอคอน 3D เริ่มต้น' ?>">
                                        <?php if ($iconUrl): ?>
                                            <img src="<?= e($iconUrl) ?>" alt="ไอคอน <?= e($s['service_name']) ?>" class="service-icon-img">
                                        <?php else: ?>
                                            <i class="bi <?= e($s['icon_class']) ?> text-navy fs-6"></i>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold text-navy mb-1"><?= e($s['service_name']) ?></div>
                                <span class="badge <?= e(categoryBadgeClass($s['category'])) ?>"><?= e($s['category']) ?></span>
                                <?php if ($hasCustomImg): ?>
                                    <span class="badge bg-info-subtle text-info-emphasis ms-1">รูปกำหนดเอง</span>
                                <?php endif; ?>
                                <?php if ($hasCustomIcon): ?>
                                    <span class="badge bg-warning-subtle text-dark ms-1">ไอคอนกำหนดเอง</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <div class="fw-medium font-mono">
                                    <?= $s['daily_limit'] !== null ? 'ไม่เกิน ' . (int)$s['daily_limit'] . ' ท่าน/วัน' : 'ไม่เกิน ' . (int)$s['default_capacity'] . ' ท่าน/รอบ' ?>
                                </div>
                                <small class="text-secondary"><?= e($s['schedule_note'] ?? '-') ?></small>
                            </td>
                            <td>
                                <?= (int)$s['requires_screening'] === 1
                                    ? '<span class="badge bg-gold-soft text-gold-dark">บังคับคัดกรอง</span>'
                                    : '<span class="text-secondary small">ไม่บังคับ</span>' ?>
                            </td>
                            <td>
                                <span class="badge <?= (int)$s['is_active'] === 1 ? 'bg-green-soft text-green' : 'bg-secondary-subtle text-secondary' ?>">
                                    <?= (int)$s['is_active'] === 1 ? 'เปิดให้บริการ' : 'ปิดชั่วคราว' ?>
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-sk edit-svc-btn me-1"
                                        data-service-id="<?= (int)$s['id'] ?>"
                                        data-svc='<?= e(json_encode($sPayload, JSON_UNESCAPED_UNICODE)) ?>'>
                                    <i class="bi bi-pencil me-1"></i>แก้ไข
                                </button>
                                <form method="post" class="d-inline" onsubmit="return confirm('ยืนยันการลบบริการนี้ (จะลบตารางเวลาที่เกี่ยวข้องด้วย)?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_service">
                                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="ลบบริการ"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal เพิ่ม/แก้ไขบริการ -->
<div class="modal fade" id="serviceModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="post" enctype="multipart/form-data" class="modal-content rounded-4 border-0 shadow">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_service">
            <input type="hidden" name="id" id="sId" value="0">
            <div class="modal-header border-bottom bg-navy text-white rounded-top-4">
                <h5 class="modal-title fw-bold" id="svcModalTitle">เพิ่มบริการใหม่</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label for="sCategory" class="form-label">ประเภทโซนบริการ</label>
                        <select name="category" id="sCategory" class="form-select">
                            <option value="ห้องเครื่องออกกำลังกาย">ห้องเครื่องออกกำลังกาย</option>
                            <option value="ห้องกายภาพบำบัด">ห้องกายภาพบำบัด</option>
                            <option value="ตู้อบสมุนไพร">ตู้อบสมุนไพร</option>
                        </select>
                    </div>
                    <div class="col-md-7">
                        <label for="sName" class="form-label">ชื่อบริการ <span class="text-danger">*</span></label>
                        <input type="text" name="service_name" id="sName" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <label for="sDesc" class="form-label">รายละเอียดบริการ <span class="text-danger">*</span></label>
                        <textarea name="description" id="sDesc" rows="2" class="form-control" required></textarea>
                    </div>
                    <div class="col-md-6">
                        <label for="sBenefits" class="form-label">ประโยชน์ที่ได้รับ</label>
                        <input type="text" name="benefits" id="sBenefits" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label for="sPrep" class="form-label">คำแนะนำการเตรียมตัว</label>
                        <input type="text" name="preparation_note" id="sPrep" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label for="sDuration" class="form-label">ระยะเวลา (นาที)</label>
                        <input type="number" name="duration_minutes" id="sDuration" value="60" class="form-control font-mono">
                    </div>
                    <div class="col-md-3">
                        <label for="sCapacity" class="form-label">รับเริ่มต้น/รอบ</label>
                        <input type="number" name="default_capacity" id="sCapacity" value="4" class="form-control font-mono">
                    </div>
                    <div class="col-md-3">
                        <label for="sDailyLimit" class="form-label">จำกัดคน/วัน</label>
                        <input type="number" name="daily_limit" id="sDailyLimit" class="form-control font-mono" placeholder="ไม่จำกัด">
                    </div>
                    <div class="col-md-3">
                        <label for="sIcon" class="form-label">ไอคอนสำรอง (BI)</label>
                        <input type="text" name="icon_class" id="sIcon" value="bi-heart-pulse" class="form-control font-mono">
                    </div>
                    <div class="col-12">
                        <label for="sIconFile" class="form-label">ไอคอน 3D ประจำบริการ (แสดงในกล่องไอคอนหน้าแรก และ หน้าบริการและตารางเวลา)</label>
                        <div class="d-flex align-items-center gap-3 flex-wrap p-3 rounded-3 bg-light border">
                            <div class="service-icon-preview-box">
                                <img id="sIconPreview" src="" alt="ตัวอย่างไอคอน 3D" class="service-icon-img d-none">
                                <i id="sIconPlaceholder" class="bi bi-stars fs-3 text-secondary opacity-75"></i>
                            </div>
                            <div class="flex-grow-1" style="min-width:220px;">
                                <input type="file" name="service_icon_file" id="sIconFile" class="form-control form-control-sm mb-1" accept=".png,.jpg,.jpeg,.webp">
                                <div class="small text-secondary">
                                    แนะนำไฟล์ PNG พื้นหลังโปร่งใส (สูงสุด 2 MB) เปลี่ยนไอคอน 3D ได้ตามต้องการ
                                </div>
                                <div class="form-check mt-1 d-none" id="sResetIconWrap">
                                    <input class="form-check-input" type="checkbox" name="reset_service_icon" id="sResetIcon">
                                    <label class="form-check-label small text-danger fw-medium" for="sResetIcon">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ตกลับเป็นไอคอน 3D เริ่มต้น
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="sImageFile" class="form-label">รูปภาพประกอบบริการ (แสดงหน้าแรก และ หน้าบริการและตารางเวลา)</label>
                        <div class="row g-3 align-items-center">
                            <div class="col-sm-5">
                                <div class="service-photo-wrap">
                                    <img id="sImagePreview" src="" alt="ตัวอย่างรูปภาพบริการ" class="service-photo-img d-none">
                                    <div id="sImagePlaceholder" class="service-photo-placeholder">
                                        <i class="bi bi-image fs-2 opacity-75"></i>
                                        <span class="small opacity-75">ตัวอย่างขนาดรูปมาตรฐาน</span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-7">
                                <input type="file" name="service_image" id="sImageFile" class="form-control mb-2" accept=".png,.jpg,.jpeg,.webp">
                                <div class="small text-secondary mb-2">
                                    รองรับไฟล์ PNG, JPG, JPEG, WEBP (สูงสุด 4 MB) ระบบจะจัดสัดส่วนกรอบภาพให้ขนาดเท่ากันทุกประเภทบริการอัตโนมัติ
                                </div>
                                <div class="form-check d-none" id="sResetImageWrap">
                                    <input class="form-check-input" type="checkbox" name="reset_service_image" id="sResetImage">
                                    <label class="form-check-label small text-danger fw-medium" for="sResetImage">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ตกลับเป็นรูปภาพเริ่มต้น
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="sSchedNote" class="form-label">หมายเหตุตารางบริการ (แสดงหน้าเว็บ)</label>
                        <input type="text" name="schedule_note" id="sSchedNote" class="form-control" placeholder="เช่น วันจันทร์ | ผู้รับบริการไม่เกิน 4 ท่าน/วัน">
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="requires_screening" id="sScreening">
                            <label class="form-check-label" for="sScreening">ต้องกรอกแบบคัดกรองสุขภาพก่อนจอง</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" id="sActive" checked>
                            <label class="form-check-label" for="sActive">เปิดให้บริการ</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-sk" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-sk">บันทึกข้อมูลบริการ</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const modal = new bootstrap.Modal(document.getElementById('serviceModal'));
    const imgInput = document.getElementById('sImageFile');
    const imgPreview = document.getElementById('sImagePreview');
    const imgPlaceholder = document.getElementById('sImagePlaceholder');
    const resetImgWrap = document.getElementById('sResetImageWrap');
    const resetImgChk = document.getElementById('sResetImage');
    const iconFileInput = document.getElementById('sIconFile');
    const iconPreview = document.getElementById('sIconPreview');
    const iconPlaceholder = document.getElementById('sIconPlaceholder');
    const resetIconWrap = document.getElementById('sResetIconWrap');
    const resetIconChk = document.getElementById('sResetIcon');
    let currentBasePreviewUrl = '';
    let currentBaseIconUrl = '';

    function setPreviewUrl(url) {
        if (url) {
            imgPreview.src = url;
            imgPreview.classList.remove('d-none');
            imgPlaceholder.classList.add('d-none');
        } else {
            imgPreview.removeAttribute('src');
            imgPreview.classList.add('d-none');
            imgPlaceholder.classList.remove('d-none');
        }
    }

    function setIconPreviewUrl(url) {
        if (url) {
            iconPreview.src = url;
            iconPreview.classList.remove('d-none');
            iconPlaceholder.classList.add('d-none');
        } else {
            iconPreview.removeAttribute('src');
            iconPreview.classList.add('d-none');
            iconPlaceholder.classList.remove('d-none');
        }
    }

    imgInput.addEventListener('change', () => {
        const file = imgInput.files && imgInput.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = (ev) => {
                setPreviewUrl(ev.target.result);
                resetImgChk.checked = false;
            };
            reader.readAsDataURL(file);
        } else {
            setPreviewUrl(currentBasePreviewUrl);
        }
    });

    iconFileInput.addEventListener('change', () => {
        const file = iconFileInput.files && iconFileInput.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = (ev) => {
                setIconPreviewUrl(ev.target.result);
                resetIconChk.checked = false;
            };
            reader.readAsDataURL(file);
        } else {
            setIconPreviewUrl(currentBaseIconUrl);
        }
    });

    document.getElementById('openAddServiceBtn').addEventListener('click', () => {
        document.getElementById('svcModalTitle').textContent = 'เพิ่มบริการใหม่';
        document.getElementById('sId').value = '0';
        document.getElementById('sName').value = '';
        document.getElementById('sDesc').value = '';
        document.getElementById('sBenefits').value = '';
        document.getElementById('sPrep').value = '';
        document.getElementById('sDuration').value = '60';
        document.getElementById('sCapacity').value = '4';
        document.getElementById('sDailyLimit').value = '';
        document.getElementById('sSchedNote').value = '';
        document.getElementById('sIcon').value = 'bi-heart-pulse';
        document.getElementById('sScreening').checked = false;
        document.getElementById('sActive').checked = true;
        imgInput.value = '';
        currentBasePreviewUrl = '';
        setPreviewUrl('');
        resetImgChk.checked = false;
        resetImgWrap.classList.add('d-none');
        iconFileInput.value = '';
        currentBaseIconUrl = '';
        setIconPreviewUrl('');
        resetIconChk.checked = false;
        resetIconWrap.classList.add('d-none');
        modal.show();
    });

    function openEditModal(s) {
        document.getElementById('svcModalTitle').textContent = 'แก้ไขบริการ: ' + s.service_name;
        document.getElementById('sId').value = s.id;
        document.getElementById('sCategory').value = s.category;
        document.getElementById('sName').value = s.service_name;
        document.getElementById('sDesc').value = s.description;
        document.getElementById('sBenefits').value = s.benefits || '';
        document.getElementById('sPrep').value = s.preparation_note || '';
        document.getElementById('sDuration').value = s.duration_minutes;
        document.getElementById('sCapacity').value = s.default_capacity;
        document.getElementById('sDailyLimit').value = s.daily_limit || '';
        document.getElementById('sSchedNote').value = s.schedule_note || '';
        document.getElementById('sIcon').value = s.icon_class;
        document.getElementById('sScreening').checked = Number(s.requires_screening) === 1;
        document.getElementById('sActive').checked = Number(s.is_active) === 1;
        imgInput.value = '';
        currentBasePreviewUrl = s.resolved_image_url || '';
        setPreviewUrl(currentBasePreviewUrl);
        resetImgChk.checked = false;
        if (Number(s.has_custom_image) === 1) {
            resetImgWrap.classList.remove('d-none');
        } else {
            resetImgWrap.classList.add('d-none');
        }
        iconFileInput.value = '';
        currentBaseIconUrl = s.resolved_icon_url || '';
        setIconPreviewUrl(currentBaseIconUrl);
        resetIconChk.checked = false;
        if (Number(s.has_custom_icon) === 1) {
            resetIconWrap.classList.remove('d-none');
        } else {
            resetIconWrap.classList.add('d-none');
        }
        modal.show();
    }

    document.querySelectorAll('.edit-svc-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            openEditModal(JSON.parse(btn.dataset.svc));
        });
    });

    const editIdParam = <?= $editServiceId ?>;
    if (editIdParam > 0) {
        const targetBtn = document.querySelector(`.edit-svc-btn[data-service-id="${editIdParam}"]`);
        if (targetBtn) {
            openEditModal(JSON.parse(targetBtn.dataset.svc));
        }
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
