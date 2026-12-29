<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$admin = requireRole(['admin']);
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_user') {
        $id = (int)($_POST['id'] ?? 0);
        $username = trim((string)($_POST['username'] ?? ''));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $role = in_array($_POST['role'] ?? '', ['user', 'staff', 'admin', 'executive'], true) ? $_POST['role'] : 'user';
        $phone = trim((string)($_POST['phone'] ?? ''));
        $age = $_POST['age'] !== '' ? (int)$_POST['age'] : null;
        $address = trim((string)($_POST['address'] ?? ''));
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $password = (string)($_POST['password'] ?? '');

        if ($fullName === '' || $phone === '' || ($id === 0 && $username === '')) {
            setFlash('danger', 'กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน');
        } elseif ($id > 0) {
            $upd = $pdo->prepare('UPDATE users SET full_name=?, role=?, phone=?, age=?, address=?, is_active=? WHERE id=?');
            $upd->execute([$fullName, $role, $phone, $age, $address ?: null, $isActive, $id]);
            if ($password !== '' && strlen($password) >= 6) {
                $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password, PASSWORD_BCRYPT), $id]);
            }
            setFlash('success', 'แก้ไขข้อมูลผู้ใช้งานเรียบร้อยแล้ว');
        } else {
            $chk = $pdo->prepare('SELECT id FROM users WHERE username = ?');
            $chk->execute([$username]);
            if ($chk->fetch()) {
                setFlash('danger', 'ชื่อผู้ใช้งานนี้มีอยู่ในระบบแล้ว');
            } else {
                $pwd = strlen($password) >= 6 ? $password : '123456';
                $ins = $pdo->prepare('INSERT INTO users (username, password_hash, role, full_name, phone, age, address, is_active, pdpa_consent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)');
                $ins->execute([$username, password_hash($pwd, PASSWORD_BCRYPT), $role, $fullName, $phone, $age, $address ?: null, $isActive]);
                setFlash('success', 'เพิ่มบัญชีผู้ใช้งานใหม่เรียบร้อยแล้ว');
            }
        }
        redirect('admin/users.php');
    }

    if ($action === 'delete_user') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$admin['id']) {
            setFlash('warning', 'ไม่สามารถลบบัญชีที่กำลังใช้งานอยู่ได้');
        } elseif ($id > 0) {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            setFlash('info', 'ลบบัญชีผู้ใช้งานเรียบร้อยแล้ว');
        }
        redirect('admin/users.php');
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$roleFilter = trim((string)($_GET['role'] ?? ''));

$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(full_name LIKE ? OR username LIKE ? OR phone LIKE ?)';
    $like = "%{$search}%";
    array_push($params, $like, $like, $like);
}
if ($roleFilter !== '') {
    $where[] = 'role = ?';
    $params[] = $roleFilter;
}

$stmt = $pdo->prepare('SELECT * FROM users WHERE ' . implode(' AND ', $where) . ' ORDER BY FIELD(role, \'admin\', \'executive\', \'staff\', \'user\'), id DESC');
$stmt->execute($params);
$usersList = $stmt->fetchAll();

// ติดตามบัญชีผู้ใช้งานที่ลงทะเบียนเข้ามาใหม่ตั้งแต่ครั้งล่าสุด
$prevSeenAdminUserId = markStaffSectionSeen($pdo, (int)$admin['id'], 'admin_users');
$nuAlertStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = \'user\' AND id > ?');
$nuAlertStmt->execute([$prevSeenAdminUserId]);
$newAdminUsersSinceSeen = (int)$nuAlertStmt->fetchColumn();

$pageTitle = 'จัดการบัญชีผู้ใช้และเจ้าหน้าที่';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($newAdminUsersSinceSeen > 0): ?>
    <div class="sk-alert-banner mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2 animate-in">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-person-plus-fill text-danger fs-5"></i>
            <div class="small">
                <strong>มีบัญชีผู้ใช้งานใหม่เข้ามา <?= $newAdminUsersSinceSeen ?> ราย</strong>
                (ไฮไลท์สีเหลืองทองพร้อมป้าย <span class="badge sk-badge-new">ใหม่</span> ในตารางด้านล่าง)
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">จัดการข้อมูลผู้ใช้งานและเจ้าหน้าที่</h1>
        <p class="text-secondary mb-0">เพิ่ม ลบ แก้ไข ค้นหาบัญชีผู้ใช้งาน เจ้าหน้าที่ ผู้บริหาร และกำหนดสถานะการใช้งาน</p>
    </div>
    <button type="button" class="btn btn-sk" id="openAddUserBtn">
        <i class="bi bi-person-plus me-2"></i>เพิ่มบัญชีใหม่
    </button>
</div>

<form method="get" class="card-sk p-4 mb-4 animate-in stagger-1">
    <div class="row g-3 align-items-end">
        <div class="col-md-6">
            <label for="uSearch" class="form-label">คำค้นหา</label>
            <input type="text" id="uSearch" name="q" value="<?= e($search) ?>" class="form-control" placeholder="ค้นหาชื่อ-นามสกุล, Username, เบอร์โทร...">
        </div>
        <div class="col-md-4">
            <label for="uRoleFilter" class="form-label">บทบาทผู้ใช้งาน</label>
            <select id="uRoleFilter" name="role" class="form-select">
                <option value="">-- ทุกบทบาท --</option>
                <?php foreach (['user', 'staff', 'admin', 'executive'] as $r): ?>
                    <option value="<?= e($r) ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= e(roleLabel($r)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-sk flex-grow-1">ค้นหา</button>
            <a href="<?= e(baseUrl('admin/users.php')) ?>" class="btn btn-outline-sk">รีเซ็ต</a>
        </div>
    </div>
</form>

<div class="card-sk p-4 animate-in stagger-2">
    <?php if (empty($usersList)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="bi bi-person-x"></i></div>
            <div class="fw-semibold mb-1">ไม่พบข้อมูลบัญชีผู้ใช้งาน</div>
            <p class="small text-secondary mb-0">ลองเปลี่ยนคำค้นหาหรือเลือกบทบาทอื่น</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ชื่อ-นามสกุล / Username</th>
                        <th>บทบาท</th>
                        <th>เบอร์โทร / อายุ</th>
                        <th>สถานะ</th>
                        <th class="text-end">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usersList as $u):
                        $isNewUser = ($u['role'] === 'user') && ((int)$u['id'] > $prevSeenAdminUserId);
                        $uAvatarUrl = userAvatarUrl($pdo, $u);
                    ?>
                        <tr class="<?= $isNewUser ? 'sk-row-new' : '' ?>">
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= e($uAvatarUrl) ?>" alt="โปรไฟล์ <?= e($u['full_name']) ?>" class="sk-avatar sk-avatar-sm flex-shrink-0">
                                    <div>
                                        <div class="fw-semibold text-navy">
                                            <?= e($u['full_name']) ?>
                                            <?php if ($isNewUser): ?>
                                                <span class="badge sk-badge-new ms-1">ใหม่</span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-secondary"><code class="font-mono"><?= e($u['username']) ?></code></small>
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge bg-navy-soft text-navy"><?= e(roleLabel($u['role'])) ?></span></td>
                            <td class="small">
                                <div class="font-mono"><?= e($u['phone']) ?></div>
                                <small class="text-secondary"><?= $u['age'] ? 'อายุ ' . (int)$u['age'] . ' ปี' : '-' ?></small>
                            </td>
                            <td>
                                <span class="badge <?= (int)$u['is_active'] === 1 ? 'bg-green-soft text-green' : 'bg-secondary-subtle text-secondary' ?>">
                                    <?= (int)$u['is_active'] === 1 ? 'เปิดใช้งาน' : 'ระงับ' ?>
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-sk edit-user-btn me-1"
                                        data-user='<?= e(json_encode($u, JSON_UNESCAPED_UNICODE)) ?>'>
                                    <i class="bi bi-pencil me-1"></i>แก้ไข
                                </button>
                                <?php if ((int)$u['id'] !== (int)$admin['id']): ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('ยืนยันการลบบัญชีนี้?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="ลบบัญชี"><i class="bi bi-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal เพิ่ม/แก้ไขผู้ใช้ -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="post" class="modal-content rounded-4 border-0 shadow">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_user">
            <input type="hidden" name="id" id="uId" value="0">
            <div class="modal-header border-bottom bg-navy text-white rounded-top-4">
                <h5 class="modal-title fw-bold" id="userModalTitle">เพิ่มบัญชีผู้ใช้งาน</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="uUsername" class="form-label">ชื่อผู้ใช้งาน (Username) <span class="text-danger">*</span></label>
                        <input type="text" name="username" id="uUsername" class="form-control font-mono" required>
                    </div>
                    <div class="col-md-6">
                        <label for="uRole" class="form-label">บทบาท (Role)</label>
                        <select name="role" id="uRole" class="form-select">
                            <option value="user">ผู้ใช้งาน (ประชาชน)</option>
                            <option value="staff">เจ้าหน้าที่ศูนย์ฯ</option>
                            <option value="admin">ผู้ดูแลระบบ</option>
                            <option value="executive">ผู้บริหาร (นายกเทศมนตรี)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="uFullName" class="form-label">ชื่อ-นามสกุล <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" id="uFullName" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label for="uPhone" class="form-label">เบอร์โทรศัพท์ <span class="text-danger">*</span></label>
                        <input type="text" name="phone" id="uPhone" class="form-control font-mono" required>
                    </div>
                    <div class="col-md-4">
                        <label for="uAge" class="form-label">อายุ (ปี)</label>
                        <input type="number" name="age" id="uAge" class="form-control font-mono">
                    </div>
                    <div class="col-md-8">
                        <label for="uAddress" class="form-label">ที่อยู่</label>
                        <input type="text" name="address" id="uAddress" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label for="uPassword" class="form-label">รหัสผ่าน (ค่าเริ่มต้น 123456 หรือเว้นว่างหากไม่เปลี่ยน)</label>
                        <input type="password" name="password" id="uPassword" class="form-control">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="is_active" id="uActive" checked>
                            <label class="form-check-label" for="uActive">เปิดใช้งานบัญชี</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-sk" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-sk">บันทึกข้อมูล</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const modal = new bootstrap.Modal(document.getElementById('userModal'));
    document.getElementById('openAddUserBtn').addEventListener('click', () => {
        document.getElementById('userModalTitle').textContent = 'เพิ่มบัญชีผู้ใช้งาน / เจ้าหน้าที่ใหม่';
        document.getElementById('uId').value = '0';
        document.getElementById('uUsername').value = '';
        document.getElementById('uUsername').readOnly = false;
        document.getElementById('uRole').value = 'staff';
        document.getElementById('uFullName').value = '';
        document.getElementById('uPhone').value = '';
        document.getElementById('uAge').value = '';
        document.getElementById('uAddress').value = '';
        document.getElementById('uPassword').value = '';
        document.getElementById('uActive').checked = true;
        modal.show();
    });

    document.querySelectorAll('.edit-user-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const u = JSON.parse(btn.dataset.user);
            document.getElementById('userModalTitle').textContent = 'แก้ไขข้อมูล: ' + u.full_name;
            document.getElementById('uId').value = u.id;
            document.getElementById('uUsername').value = u.username;
            document.getElementById('uUsername').readOnly = true;
            document.getElementById('uRole').value = u.role;
            document.getElementById('uFullName').value = u.full_name;
            document.getElementById('uPhone').value = u.phone;
            document.getElementById('uAge').value = u.age || '';
            document.getElementById('uAddress').value = u.address || '';
            document.getElementById('uPassword').value = '';
            document.getElementById('uActive').checked = Number(u.is_active) === 1;
            modal.show();
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
