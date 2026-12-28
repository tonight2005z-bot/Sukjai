<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

if (isLoggedIn()) {
    redirect('index.php');
}

$errors = [];
$form = [
    'username' => '',
    'full_name' => '',
    'citizen_id' => '',
    'age' => '',
    'gender' => 'หญิง',
    'phone' => '',
    'address' => '',
    'underlying_disease' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    foreach ($form as $k => $_) {
        $form[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $password = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
    $pdpa = isset($_POST['pdpa_consent']);

    if ($form['username'] === '' || !preg_match('/^[a-zA-Z0-9_.-]{4,30}$/', $form['username'])) {
        $errors[] = 'ชื่อผู้ใช้งานต้องเป็นภาษาอังกฤษหรือตัวเลข 4-30 ตัวอักษร';
    }
    if (strlen($password) < 6) {
        $errors[] = 'รหัสผ่านต้องมีความยาวอย่างน้อย 6 ตัวอักษร';
    }
    if ($password !== $passwordConfirm) {
        $errors[] = 'รหัสผ่านและยืนยันรหัสผ่านไม่ตรงกัน';
    }
    if ($form['full_name'] === '') {
        $errors[] = 'กรุณากรอกชื่อ-นามสกุล';
    }
    if ($form['phone'] === '') {
        $errors[] = 'กรุณากรอกเบอร์โทรศัพท์';
    }
    if (!$pdpa) {
        $errors[] = 'กรุณายอมรับเงื่อนไขการคุ้มครองข้อมูลส่วนบุคคล (PDPA) ก่อนสมัครสมาชิก';
    }

    if (empty($errors)) {
        $pdo = getPDO();
        $chk = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $chk->execute([$form['username']]);
        if ($chk->fetch()) {
            $errors[] = 'ชื่อผู้ใช้งานนี้ถูกใช้งานแล้ว กรุณาใช้ชื่ออื่น';
        } else {
            $ageVal = $form['age'] !== '' ? max(1, min(120, (int)$form['age'])) : null;
            $ins = $pdo->prepare('
                INSERT INTO users (username, password_hash, role, full_name, citizen_id, age, gender, phone, address, underlying_disease, line_user_id, pdpa_consent, pdpa_consented_at)
                VALUES (?, ?, \'user\', ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
            ');
            $ins->execute([
                $form['username'],
                password_hash($password, PASSWORD_BCRYPT),
                $form['full_name'],
                $form['citizen_id'] ?: null,
                $ageVal,
                in_array($form['gender'], ['ชาย', 'หญิง', 'อื่นๆ'], true) ? $form['gender'] : 'หญิง',
                $form['phone'],
                $form['address'] ?: null,
                $form['underlying_disease'] ?: null,
                null,
            ]);
            $newId = (int)$pdo->lastInsertId();
            createNotification(
                $pdo,
                $newId,
                null,
                'ยินดีต้อนรับสู่ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน',
                'สมัครสมาชิกเรียบร้อยแล้ว ท่านสามารถเลือกบริการและจองคิวล่วงหน้าได้ทันที'
            );
            session_regenerate_id(true);
            $_SESSION['user_id'] = $newId;
            setFlash('success', 'สมัครสมาชิกเรียบร้อยแล้ว ยินดีต้อนรับคุณ ' . $form['full_name']);
            redirect('index.php');
        }
    }
}

$pageTitle = 'สมัครสมาชิก';
$isFullBleedPage = true;
$bodyClass = 'sk-login-page';
require_once __DIR__ . '/../includes/header.php';

$regBgRel = is_file(__DIR__ . '/../assets/img/login_center_bg.jpg')
    ? 'assets/img/login_center_bg.jpg'
    : 'assets/img/hero_center.jpg';
$regBgUrl = baseUrl($regBgRel) . '?v=' . (int)@filemtime(__DIR__ . '/../' . $regBgRel);

$diseaseQuickChoices = [
    'ไม่มีโรคประจำตัว',
    'ความดันโลหิตสูง',
    'เบาหวาน',
    'ปวดเข่า / ปวดข้อ',
    'ปวดหลัง / คอ บ่า ไหล่',
    'โรคหัวใจ / เคยผ่าตัด',
];
?>

<!-- Split-screen Registration Layout: ฝั่งซ้าย 60% (ฟอร์ม 3 หมวดในหน้าเดียว) | ฝั่งขวา 40% (ภาพศูนย์ฯ + White Fade) -->
<section class="sk-reg-split-wrap">
    <!-- ฝั่งซ้าย (60%): พื้นที่หลักสำหรับกรอกข้อมูล 3 หมวด -->
    <div class="sk-reg-split-left">
        <div class="sk-reg-form-shell animate-in">
            <div class="sk-reg-card p-4 p-md-5">
                <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom">
                    <?php if ($hasCustomLogo): ?>
                        <img src="<?= e(baseUrl($siteSettings['logo_path'])) ?>" alt="โลโก้ <?= e($siteSettings['app_name']) ?>" class="flex-shrink-0" style="width:52px;height:52px;object-fit:contain;border-radius:12px;">
                    <?php else: ?>
                        <div class="service-icon-box bg-navy-soft text-navy flex-shrink-0">
                            <i class="bi bi-person-plus-fill"></i>
                        </div>
                    <?php endif; ?>
                    <div>
                        <h1 class="h4 fw-bold text-navy mb-1">ลงทะเบียนสมาชิกผู้รับบริการ</h1>
                        <p class="small text-secondary mb-0">กรอกข้อมูล 3 ส่วนให้ครบถ้วน เพื่อใช้จองคิวและบันทึกประวัติการฟื้นฟูสุขภาพ</p>
                    </div>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert bg-red-soft text-red border border-danger-subtle rounded-3 mb-4">
                        <div class="fw-semibold small mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>กรุณาตรวจสอบข้อมูลต่อไปนี้:</div>
                        <ul class="mb-0 ps-3 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" id="registerForm">
                    <?= csrfField() ?>

                    <!-- หมวดที่ 1: ข้อมูลส่วนตัวและการติดต่อ -->
                    <div class="sk-reg-section mb-4">
                        <div class="sk-reg-sec-head">
                            <span class="sk-reg-sec-num">1</span>
                            <div>
                                <h2 class="h6 fw-bold text-navy mb-0">ข้อมูลส่วนตัวและการติดต่อ</h2>
                                <small class="text-secondary">ใช้สำหรับยืนยันตัวตน ติดต่อแจ้งคิว และเชื่อมโยงประวัติการรับบริการ</small>
                            </div>
                        </div>

                        <div class="row g-3 mt-1">
                            <div class="col-md-6">
                                <label for="regFullName" class="form-label">ชื่อ-นามสกุล <span class="text-danger">*</span></label>
                                <input type="text" id="regFullName" name="full_name" value="<?= e($form['full_name']) ?>" class="form-control" required placeholder="เช่น นางสมใจ ใจดี">
                            </div>
                            <div class="col-md-6">
                                <label for="regPhone" class="form-label">เบอร์โทรศัพท์ <span class="text-danger">*</span></label>
                                <input type="tel" id="regPhone" name="phone" value="<?= e($form['phone']) ?>" class="form-control font-mono" inputmode="tel" required placeholder="เช่น 081-234-5678">
                                <div class="form-text small">สามารถใช้เบอร์โทรศัพท์นี้คู่กับรหัสผ่านเพื่อเข้าสู่ระบบได้</div>
                            </div>

                            <div class="col-md-6">
                                <label for="regAge" class="form-label">อายุ (ปี)</label>
                                <input type="number" id="regAge" name="age" min="1" max="120" inputmode="numeric" value="<?= e($form['age']) ?>" class="form-control font-mono" placeholder="เช่น 65">
                            </div>
                            <div class="col-md-6">
                                <label for="regGender" class="form-label">เพศ</label>
                                <select id="regGender" name="gender" class="form-select">
                                    <?php foreach (['หญิง', 'ชาย', 'อื่นๆ'] as $g): ?>
                                        <option value="<?= e($g) ?>" <?= $form['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label for="regCitizenId" class="form-label">เลขบัตรประชาชน (ถ้ามี)</label>
                                <input type="text" id="regCitizenId" name="citizen_id" value="<?= e($form['citizen_id']) ?>" class="form-control font-mono" inputmode="numeric" maxlength="20" placeholder="13 หลัก (ใช้เป็นเลข HN ในใบ OPD)">
                            </div>
                            <div class="col-md-6">
                                <label for="regAddress" class="form-label">ที่อยู่ปัจจุบัน</label>
                                <input type="text" id="regAddress" name="address" value="<?= e($form['address']) ?>" class="form-control" placeholder="บ้านเลขที่ หมู่ ต.รังกาใหญ่ อ.พิมาย จ.นครราชสีมา">
                            </div>
                        </div>
                    </div>

                    <!-- หมวดที่ 2: ข้อมูลสุขภาพเบื้องต้น -->
                    <div class="sk-reg-section mb-4">
                        <div class="sk-reg-sec-head">
                            <span class="sk-reg-sec-num">2</span>
                            <div>
                                <h2 class="h6 fw-bold text-navy mb-0">ข้อมูลสุขภาพเบื้องต้น</h2>
                                <small class="text-secondary">เลือกจากตัวเลือกด่วนด้านล่าง หรือพิมพ์ระบุอาการ/โรคประจำตัวด้วยตนเองได้</small>
                            </div>
                        </div>

                        <div class="mt-3">
                            <div class="small fw-semibold text-navy mb-2">ตัวเลือกด่วน (กดเพื่อเติมหรือยกเลิก):</div>
                            <div class="sk-disease-chips mb-3" role="group" aria-label="ตัวเลือกด่วนโรคประจำตัว">
                                <?php foreach ($diseaseQuickChoices as $choice): ?>
                                    <button type="button"
                                            class="sk-disease-chip"
                                            data-disease="<?= e($choice) ?>"
                                            aria-pressed="false">
                                        <i class="bi bi-plus-circle me-1 chip-icon"></i><?= e($choice) ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <label for="underlyingDiseaseInput" class="form-label">โรคประจำตัว / อาการเบื้องต้น</label>
                            <input type="text"
                                   id="underlyingDiseaseInput"
                                   name="underlying_disease"
                                   value="<?= e($form['underlying_disease']) ?>"
                                   class="form-control"
                                   placeholder="เช่น ไม่มีโรคประจำตัว, ความดันโลหิตสูง, ปวดเข่า (สามารถพิมพ์แก้ไขเพิ่มเติมเองได้)">
                        </div>
                    </div>

                    <!-- หมวดที่ 3: ตั้งค่าบัญชีผู้ใช้และความปลอดภัย -->
                    <div class="sk-reg-section mb-4">
                        <div class="sk-reg-sec-head">
                            <span class="sk-reg-sec-num">3</span>
                            <div>
                                <h2 class="h6 fw-bold text-navy mb-0">ตั้งค่าบัญชีผู้ใช้และความปลอดภัย</h2>
                                <small class="text-secondary">กำหนดชื่อผู้ใช้งาน รหัสผ่าน และยืนยันความยินยอมตามกฎหมาย PDPA</small>
                            </div>
                        </div>

                        <div class="row g-3 mt-1">
                            <div class="col-12">
                                <label for="regUsername" class="form-label">ชื่อผู้ใช้งาน (Username) <span class="text-danger">*</span></label>
                                <input type="text"
                                       id="regUsername"
                                       name="username"
                                       value="<?= e($form['username']) ?>"
                                       class="form-control font-mono"
                                       required
                                       autocomplete="username"
                                       aria-describedby="usernameHelpMsg"
                                       placeholder="ภาษาอังกฤษหรือตัวเลข 4-30 ตัวอักษร เช่น somjai65">
                                <div id="usernameHelpMsg" class="form-text small">ใช้ตัวอักษรภาษาอังกฤษ (a-z), ตัวเลข (0-9) หรือ _ . - จำนวน 4–30 ตัวอักษร</div>
                            </div>

                            <div class="col-md-6">
                                <label for="passwordInput" class="form-label">รหัสผ่าน <span class="text-danger">*</span></label>
                                <div class="input-group sk-login-pass-group">
                                    <input type="password"
                                           id="passwordInput"
                                           name="password"
                                           class="form-control"
                                           required
                                           minlength="6"
                                           autocomplete="new-password"
                                           aria-describedby="passwordLengthMsg"
                                           placeholder="อย่างน้อย 6 ตัวอักษร">
                                    <button type="button"
                                            class="btn sk-login-pass-toggle js-toggle-pw"
                                            data-target="passwordInput"
                                            aria-label="แสดงหรือซ่อนรหัสผ่าน"
                                            aria-pressed="false"
                                            title="แสดง/ซ่อนรหัสผ่าน">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                                <div id="passwordLengthMsg" class="form-text small">ตั้งรหัสผ่านอย่างน้อย 6 ตัวอักษร</div>
                            </div>

                            <div class="col-md-6">
                                <label for="passwordConfirmInput" class="form-label">ยืนยันรหัสผ่าน <span class="text-danger">*</span></label>
                                <div class="input-group sk-login-pass-group has-validation">
                                    <input type="password"
                                           id="passwordConfirmInput"
                                           name="password_confirm"
                                           class="form-control"
                                           required
                                           minlength="6"
                                           autocomplete="new-password"
                                           aria-describedby="passwordMatchMessage"
                                           placeholder="กรอกรหัสผ่านเดิมอีกครั้ง">
                                    <button type="button"
                                            class="btn sk-login-pass-toggle js-toggle-pw"
                                            data-target="passwordConfirmInput"
                                            aria-label="แสดงหรือซ่อนยืนยันรหัสผ่าน"
                                            aria-pressed="false"
                                            title="แสดง/ซ่อนรหัสผ่าน">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <div id="passwordMatchMessage" class="invalid-feedback">รหัสของท่านไม่ตรง</div>
                                    <div id="passwordMatchSuccess" class="valid-feedback">รหัสผ่านตรงกันแล้ว</div>
                                </div>
                            </div>

                            <!-- คำแนะนำการเชื่อมต่อ LINE OA หลังสมัครสมาชิก -->
                            <div class="col-12">
                                <div class="sk-reg-line-hint d-flex align-items-start gap-2 rounded-3 p-3 small">
                                    <i class="bi bi-chat-dots-fill text-success fs-5 flex-shrink-0"></i>
                                    <div class="text-navy">
                                        <strong class="d-block mb-0">การรับแจ้งเตือนคิวผ่าน LINE</strong>
                                        <span>หลังสมัครสมาชิก สามารถเชื่อมต่อ LINE Official Account เพื่อรับการแจ้งเตือนคิวอัตโนมัติได้ที่เมนูข้อมูลส่วนตัว</span>
                                    </div>
                                </div>
                            </div>

                            <!-- ยอมรับข้อตกลง PDPA -->
                            <div class="col-12">
                                <div class="bg-light border rounded-3 p-3">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" name="pdpa_consent" id="pdpaConsent" required <?= isset($_POST['pdpa_consent']) ? 'checked' : '' ?>>
                                        <label class="form-check-label small text-secondary" for="pdpaConsent">
                                            ข้าพเจ้ายินยอมให้ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน เทศบาลตำบลรังกาใหญ่ จัดเก็บและใช้ข้อมูลส่วนบุคคลและข้อมูลสุขภาพเท่าที่จำเป็น เพื่อการจองคิว การคัดกรอง และให้บริการฟื้นฟูสุขภาพ ตาม พ.ร.บ. คุ้มครองข้อมูลส่วนบุคคล พ.ศ. 2562 (PDPA)
                                            <a href="#" data-bs-toggle="modal" data-bs-target="#pdpaModal" class="text-navy fw-semibold ms-1">อ่านรายละเอียด</a>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 border-top">
                        <a href="<?= e(baseUrl('auth/login.php')) ?>" class="btn btn-outline-sk">
                            <i class="bi bi-arrow-left me-1"></i>มีบัญชีแล้ว เข้าสู่ระบบ
                        </a>
                        <button type="submit" class="btn btn-sk btn-lg px-4 rounded-pill shadow-sm">
                            <i class="bi bi-check-circle me-2"></i>สมัครสมาชิก
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ฝั่งขวา (40%): ภาพอาคารศูนย์ฟื้นฟูสุขภาพคมชัด + White Gradient Fade เชื่อมฝั่งฟอร์ม -->
    <div class="sk-reg-split-right">
        <img src="<?= e($regBgUrl) ?>"
             alt="อาคาร<?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?>"
             class="sk-reg-split-img">
        <div class="sk-reg-split-fade" aria-hidden="true"></div>
    </div>
</section>

<!-- PDPA Modal -->
<div class="modal fade" id="pdpaModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom bg-navy text-white rounded-top-4">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-shield-check text-gold me-2"></i>นโยบายคุ้มครองข้อมูลส่วนบุคคล (PDPA)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body small text-secondary">
                <p>ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน เทศบาลตำบลรังกาใหญ่ ให้ความสำคัญกับการคุ้มครองข้อมูลส่วนบุคคลและข้อมูลด้านสุขภาพของผู้รับบริการตามพระราชบัญญัติคุ้มครองข้อมูลส่วนบุคคล พ.ศ. 2562 (PDPA)</p>
                <ul class="mb-0">
                    <li class="mb-2"><strong>วัตถุประสงค์การจัดเก็บ:</strong> ใช้สำหรับการยืนยันตัวตน การจัดคิวบริการ การคัดกรองความปลอดภัยก่อนรับบริการ (เช่น การอบสมุนไพร) และบันทึกประวัติการฟื้นฟูสุขภาพ</li>
                    <li class="mb-2"><strong>การรักษาความลับ:</strong> ข้อมูลสุขภาพของท่านเข้าถึงได้เฉพาะตัวท่านและเจ้าหน้าที่ผู้ให้บริการที่ได้รับมอบหมายเท่านั้น</li>
                    <li><strong>สิทธิของเจ้าของข้อมูล:</strong> ท่านสามารถตรวจสอบ แก้ไข หรือขอปรับปรุงข้อมูลส่วนบุคคลของตนเองผ่านระบบได้ตลอดเวลา</li>
                </ul>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-sk" data-bs-dismiss="modal">เข้าใจแล้ว</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const usernameInput = document.getElementById('regUsername');
    const usernameHelp = document.getElementById('usernameHelpMsg');
    const passwordInput = document.getElementById('passwordInput');
    const passwordLengthMsg = document.getElementById('passwordLengthMsg');
    const confirmInput = document.getElementById('passwordConfirmInput');
    const matchMessage = document.getElementById('passwordMatchMessage');
    const registerForm = document.getElementById('registerForm');
    const diseaseInput = document.getElementById('underlyingDiseaseInput');
    const diseaseChips = document.querySelectorAll('.sk-disease-chip');

    // แสดง/ซ่อนรหัสผ่านทั้งสองช่อง
    document.querySelectorAll('.js-toggle-pw').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-target');
            const target = targetId ? document.getElementById(targetId) : null;
            const icon = btn.querySelector('i');
            if (!target || !icon) return;
            const isHidden = target.type === 'password';
            target.type = isHidden ? 'text' : 'password';
            btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            icon.classList.toggle('bi-eye', !isHidden);
            icon.classList.toggle('bi-eye-slash', isHidden);
        });
    });

    // ปุ่มตัวเลือกด่วนสำหรับโรคประจำตัว / อาการเบื้องต้น
    function syncDiseaseChipsUi() {
        if (!diseaseInput) return;
        const parts = diseaseInput.value.split(',').map(s => s.trim()).filter(Boolean);
        diseaseChips.forEach(function (chip) {
            const val = chip.getAttribute('data-disease') || '';
            const active = parts.includes(val);
            chip.classList.toggle('is-selected', active);
            chip.setAttribute('aria-pressed', active ? 'true' : 'false');
            const ic = chip.querySelector('.chip-icon');
            if (ic) {
                ic.classList.toggle('bi-check-circle-fill', active);
                ic.classList.toggle('bi-plus-circle', !active);
            }
        });
    }

    if (diseaseInput && diseaseChips.length > 0) {
        syncDiseaseChipsUi();
        diseaseInput.addEventListener('input', syncDiseaseChipsUi);
        diseaseChips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                const val = chip.getAttribute('data-disease') || '';
                if (!val) return;
                let parts = diseaseInput.value.split(',').map(s => s.trim()).filter(Boolean);
                if (val === 'ไม่มีโรคประจำตัว') {
                    parts = parts.includes(val) ? [] : [val];
                } else {
                    parts = parts.filter(p => p !== 'ไม่มีโรคประจำตัว');
                    if (parts.includes(val)) {
                        parts = parts.filter(p => p !== val);
                    } else {
                        parts.push(val);
                    }
                }
                diseaseInput.value = parts.join(', ');
                syncDiseaseChipsUi();
            });
        });
    }

    // ตรวจสอบ Username แบบเรียลไทม์
    function validateUsernameRealtime() {
        if (!usernameInput || !usernameHelp) return true;
        const val = usernameInput.value.trim();
        if (val === '') {
            usernameInput.classList.remove('is-invalid', 'is-valid');
            usernameInput.setCustomValidity('');
            usernameHelp.className = 'form-text small';
            usernameHelp.textContent = 'ใช้ตัวอักษรภาษาอังกฤษ (a-z), ตัวเลข (0-9) หรือ _ . - จำนวน 4–30 ตัวอักษร';
            return true;
        }
        if (!/^[a-zA-Z0-9_.-]{4,30}$/.test(val)) {
            usernameInput.classList.add('is-invalid');
            usernameInput.classList.remove('is-valid');
            usernameInput.setCustomValidity('ชื่อผู้ใช้งานต้องเป็นภาษาอังกฤษหรือตัวเลข 4-30 ตัวอักษร');
            usernameHelp.className = 'form-text small text-danger';
            usernameHelp.textContent = 'กรุณาใช้ภาษาอังกฤษ/ตัวเลข 4–30 ตัวอักษร (ห้ามเว้นวรรคหรือภาษาไทย)';
            return false;
        }
        usernameInput.classList.remove('is-invalid');
        usernameInput.classList.add('is-valid');
        usernameInput.setCustomValidity('');
        usernameHelp.className = 'form-text small text-success';
        usernameHelp.textContent = 'รูปแบบชื่อผู้ใช้งานถูกต้อง';
        return true;
    }

    // ตรวจสอบความยาวรหัสผ่านและยืนยันรหัสผ่านตรงกันแบบเรียลไทม์
    function validatePasswordLength() {
        if (!passwordInput || !passwordLengthMsg) return true;
        const val = passwordInput.value;
        if (val === '') {
            passwordInput.classList.remove('is-invalid', 'is-valid');
            passwordInput.setCustomValidity('');
            passwordLengthMsg.className = 'form-text small';
            passwordLengthMsg.textContent = 'ตั้งรหัสผ่านอย่างน้อย 6 ตัวอักษร';
            return true;
        }
        if (val.length < 6) {
            passwordInput.classList.add('is-invalid');
            passwordInput.classList.remove('is-valid');
            passwordInput.setCustomValidity('รหัสผ่านต้องมีความยาวอย่างน้อย 6 ตัวอักษร');
            passwordLengthMsg.className = 'form-text small text-danger';
            passwordLengthMsg.textContent = 'รหัสผ่านสั้นเกินไป (ต้องการอย่างน้อย 6 ตัวอักษร)';
            return false;
        }
        passwordInput.classList.remove('is-invalid');
        passwordInput.classList.add('is-valid');
        passwordInput.setCustomValidity('');
        passwordLengthMsg.className = 'form-text small text-success';
        passwordLengthMsg.textContent = 'ความยาวรหัสผ่านเหมาะสมแล้ว';
        return true;
    }

    function validatePasswordMatch() {
        if (!passwordInput || !confirmInput || !matchMessage) return true;
        const password = passwordInput.value;
        const confirmation = confirmInput.value;

        // ยังไม่แสดงคำเตือนจนกว่าผู้ใช้จะเริ่มกรอกช่องยืนยันรหัสผ่าน
        if (confirmation === '') {
            confirmInput.classList.remove('is-invalid', 'is-valid');
            confirmInput.setCustomValidity('');
            matchMessage.textContent = 'รหัสของท่านไม่ตรง';
            return true;
        }

        if (password !== confirmation) {
            confirmInput.classList.add('is-invalid');
            confirmInput.classList.remove('is-valid');
            confirmInput.setCustomValidity('รหัสผ่านและยืนยันรหัสผ่านไม่ตรงกัน');
            matchMessage.textContent = 'รหัสของท่านไม่ตรง';
            return false;
        }

        confirmInput.classList.remove('is-invalid');
        confirmInput.classList.add('is-valid');
        confirmInput.setCustomValidity('');
        return true;
    }

    if (usernameInput) {
        usernameInput.addEventListener('input', validateUsernameRealtime);
    }
    if (passwordInput) {
        passwordInput.addEventListener('input', function () {
            validatePasswordLength();
            validatePasswordMatch();
        });
    }
    if (confirmInput) {
        confirmInput.addEventListener('input', validatePasswordMatch);
    }

    if (registerForm) {
        registerForm.addEventListener('submit', function (event) {
            const uOk = validateUsernameRealtime();
            const lOk = validatePasswordLength();
            const mOk = validatePasswordMatch();
            if (!uOk) {
                event.preventDefault();
                usernameInput.reportValidity();
                usernameInput.focus();
                return;
            }
            if (!lOk) {
                event.preventDefault();
                passwordInput.reportValidity();
                passwordInput.focus();
                return;
            }
            if (!mOk) {
                event.preventDefault();
                confirmInput.reportValidity();
                confirmInput.focus();
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
