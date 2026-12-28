<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

if (isLoggedIn()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'กรุณากรอกชื่อผู้ใช้งานและรหัสผ่าน';
    } else {
        $pdo = getPDO();
        $user = null;

        // 1. ค้นหาจากชื่อผู้ใช้งาน (Username)
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$username]);
        $candidate = $stmt->fetch();
        if ($candidate && password_verify($password, $candidate['password_hash'])) {
            $user = $candidate;
        }

        // 2. หากไม่พบ ให้รองรับการเข้าสู่ระบบด้วยเบอร์โทรศัพท์ (ตัดขีด/เว้นวรรคอัตโนมัติ)
        if (!$user) {
            $digitsOnly = preg_replace('/[^0-9]/', '', $username) ?? '';
            if (str_starts_with($digitsOnly, '66') && strlen($digitsOnly) === 11) {
                $digitsOnly = '0' . substr($digitsOnly, 2);
            }
            if (strlen($digitsOnly) >= 9) {
                $pStmt = $pdo->prepare("
                    SELECT *
                    FROM users
                    WHERE is_active = 1
                      AND (
                          phone = ?
                          OR REPLACE(REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '.', ''), '+', '') = ?
                      )
                    ORDER BY id ASC
                ");
                $pStmt->execute([$username, $digitsOnly]);
                foreach ($pStmt->fetchAll() as $pRow) {
                    if (password_verify($password, $pRow['password_hash'])) {
                        $user = $pRow;
                        break;
                    }
                }
            }
        }

        if ($user) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            setFlash('success', 'ยินดีต้อนรับคุณ ' . $user['full_name']);
            redirect('index.php');
        } else {
            $error = 'ชื่อผู้ใช้งาน เบอร์โทรศัพท์ หรือรหัสผ่านไม่ถูกต้อง';
        }
    }
}

$pageTitle = 'เข้าสู่ระบบ';
$isFullBleedPage = true;
$bodyClass = 'sk-login-page';
require_once __DIR__ . '/../includes/header.php';

$loginBgRel = is_file(__DIR__ . '/../assets/img/login_center_bg.jpg')
    ? 'assets/img/login_center_bg.jpg'
    : 'assets/img/hero_center.jpg';
$loginBgUrl = baseUrl($loginBgRel) . '?v=' . (int)@filemtime(__DIR__ . '/../' . $loginBgRel);
?>

<!-- Split-screen Layout: ฝั่งซ้าย ~45% (Login Form) | ฝั่งขวา ~55% (Branding & Visual พร้อมเฟดสีขาวขอบซ้าย 15-25%) -->
<section class="sk-login-split-wrap">
    <!-- ฝั่งซ้าย (45%): ฟอร์มเข้าสู่ระบบบนพื้นขาวสะอาด -->
    <div class="sk-login-split-left">
        <div class="sk-login-col-form animate-in">
            <div class="sk-login-card p-4 p-xl-4">
                <div class="text-center mb-3">
                    <?php if ($hasCustomLogo): ?>
                        <img src="<?= e(baseUrl($siteSettings['logo_path'])) ?>" alt="โลโก้ <?= e($siteSettings['app_name']) ?>" class="mx-auto mb-2 d-block" style="width:56px;height:56px;object-fit:contain;border-radius:14px;">
                    <?php else: ?>
                        <div class="service-icon-box bg-navy-soft text-navy mx-auto mb-2">
                            <i class="bi bi-shield-lock-fill"></i>
                        </div>
                    <?php endif; ?>
                    <h1 class="h4 fw-bold text-navy mb-1">เข้าสู่ระบบ</h1>
                    <p class="small text-secondary mb-0"><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?> เทศบาลตำบลรังกาใหญ่</p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert bg-red-soft text-red border border-danger-subtle py-2 px-3 small rounded-3 mb-3">
                        <i class="bi bi-exclamation-circle-fill me-1"></i><?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post">
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <label for="loginUsername" class="form-label">ชื่อผู้ใช้งาน (Username) หรือเบอร์โทรศัพท์</label>
                        <div class="input-group input-group-lg sk-login-user-group">
                            <span class="input-group-text sk-login-input-icon" aria-hidden="true">
                                <i class="bi bi-person"></i>
                            </span>
                            <input type="text"
                                   name="username"
                                   id="loginUsername"
                                   value="<?= e((string)($_POST['username'] ?? '')) ?>"
                                   class="form-control"
                                   required
                                   autofocus
                                   autocomplete="username"
                                   placeholder="เช่น user1 หรือเบอร์โทรศัพท์">
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="loginPassword" class="form-label">รหัสผ่าน (Password)</label>
                        <div class="input-group input-group-lg sk-login-pass-group">
                            <input type="password"
                                   name="password"
                                   id="loginPassword"
                                   class="form-control"
                                   required
                                   autocomplete="current-password"
                                   placeholder="กรอกรหัสผ่าน">
                            <button type="button"
                                    id="toggleLoginPassword"
                                    class="btn sk-login-pass-toggle"
                                    aria-label="แสดงหรือซ่อนรหัสผ่าน"
                                    aria-pressed="false"
                                    title="แสดง/ซ่อนรหัสผ่าน">
                                <i class="bi bi-eye" id="toggleLoginPasswordIcon"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-sk btn-lg w-100 rounded-pill mb-3 shadow-sm">
                        <i class="bi bi-box-arrow-in-right me-2"></i>เข้าสู่ระบบ
                    </button>
                </form>

                <div class="text-center small text-secondary pb-3 d-flex flex-column gap-1">
                    <div>
                        ยังไม่มีบัญชีผู้ใช้งาน?
                        <a href="<?= e(baseUrl('auth/register.php')) ?>" class="text-navy fw-semibold text-decoration-none ms-1">สมัครสมาชิกใหม่</a>
                    </div>
                    <div>
                        <a href="<?= e(baseUrl('services.php')) ?>" class="text-secondary text-decoration-none">
                            <i class="bi bi-calendar3 text-gold me-1"></i>ดูตารางให้บริการและคิวว่างวันนี้
                        </a>
                    </div>
                </div>

                <!-- บัญชีทดลองทั้ง 4 บทบาท -->
                <div class="sk-login-demo-inner pt-3 border-top">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <span class="small fw-bold text-navy"><i class="bi bi-key text-gold me-1"></i>บัญชีทดลองทั้ง 4 บทบาท</span>
                        <span class="badge bg-navy-soft text-navy font-mono rounded-pill px-2 py-1">รหัสผ่าน : 123456</span>
                    </div>
                    <div class="sk-demo-pills-grid">
                        <button type="button" class="sk-demo-pill demo-fill" data-user="user1">
                            <span class="sk-demo-pill-role"><i class="bi bi-person"></i><span>ผู้ใช้งาน</span></span>
                            <span class="sk-demo-pill-user">(<code>user1</code>)</span>
                        </button>
                        <button type="button" class="sk-demo-pill demo-fill" data-user="staff1">
                            <span class="sk-demo-pill-role"><i class="bi bi-clipboard2-pulse"></i><span>เจ้าหน้าที่</span></span>
                            <span class="sk-demo-pill-user">(<code>staff1</code>)</span>
                        </button>
                        <button type="button" class="sk-demo-pill demo-fill" data-user="admin">
                            <span class="sk-demo-pill-role"><i class="bi bi-gear"></i><span>ผู้ดูแล</span></span>
                            <span class="sk-demo-pill-user">(<code>admin</code>)</span>
                        </button>
                        <button type="button" class="sk-demo-pill demo-fill" data-user="executive">
                            <span class="sk-demo-pill-role"><i class="bi bi-graph-up-arrow"></i><span>ผู้บริหาร</span></span>
                            <span class="sk-demo-pill-user">(<code>executive</code>)</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ฝั่งขวา (55%): ภาพอาคารศูนย์ฟื้นฟูสุขภาพคมชัด + เฟดสีขาวขอบซ้าย 15-25% -->
    <div class="sk-login-split-right">
        <img src="<?= e($loginBgUrl) ?>"
             alt="อาคาร<?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?>"
             class="sk-login-split-img">
        <div class="sk-login-split-fade" aria-hidden="true"></div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const passInput = document.getElementById('loginPassword');
    const toggleBtn = document.getElementById('toggleLoginPassword');
    const toggleIcon = document.getElementById('toggleLoginPasswordIcon');

    if (passInput && toggleBtn && toggleIcon) {
        toggleBtn.addEventListener('click', () => {
            const isHidden = passInput.type === 'password';
            passInput.type = isHidden ? 'text' : 'password';
            toggleBtn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            toggleIcon.classList.toggle('bi-eye', !isHidden);
            toggleIcon.classList.toggle('bi-eye-slash', isHidden);
        });
    }

    document.querySelectorAll('.demo-fill').forEach(btn => {
        btn.addEventListener('click', () => {
            const uInput = document.getElementById('loginUsername');
            if (uInput) uInput.value = btn.dataset.user || '';
            if (passInput) passInput.value = '123456';
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
