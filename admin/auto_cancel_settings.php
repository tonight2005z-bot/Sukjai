<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$actor = requireRole(['admin', 'staff']);
$pdo = getPDO();
$settings = getSiteSettings($pdo, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'run_auto_cancel_now') {
        $cancelledNow = autoCancelNoShowBookings($pdo, true);
        $lastErr = getLastAutoCancelError();
        if ($lastErr !== null && $lastErr !== '') {
            setFlash('danger', 'เกิดข้อผิดพลาดระหว่างตรวจสอบยกเลิกคิวอัตโนมัติ: ' . $lastErr);
        } elseif ($cancelledNow > 0) {
            setFlash('success', "ตรวจสอบและยกเลิกคิวที่เลยเวลานัดอัตโนมัติเรียบร้อยแล้ว ({$cancelledNow} รายการ)");
        } else {
            setFlash('info', 'ตรวจสอบแล้ว: ยังไม่มีคิวที่เข้าเกณฑ์ยกเลิกอัตโนมัติในขณะนี้');
        }
        redirect('admin/auto_cancel_settings.php');
    }

    if ($action === 'reset_defaults') {
        $pdo->prepare('
            UPDATE site_settings
            SET auto_cancel_enabled = 1,
                auto_cancel_minutes = 30,
                auto_cancel_ignore_activity = 1,
                overdue_alert_enabled = 1,
                overdue_alert_minutes = 15,
                updated_by = ?
            WHERE id = 1
        ')->execute([(int)$actor['id']]);
        setFlash('info', 'รีเซ็ตค่าเวลาการยกเลิกอัตโนมัติ (30 นาที) และการแจ้งเตือนปิดงาน (15 นาที) เรียบร้อยแล้ว');
        redirect('admin/auto_cancel_settings.php');
    }

    $autoCancelEnabled = isset($_POST['auto_cancel_enabled']) ? 1 : 0;
    $cancelHours = max(0, min(72, (int)($_POST['cancel_hours'] ?? 0)));
    $cancelMins = max(0, min(59, (int)($_POST['cancel_minutes'] ?? 0)));
    $totalCancelMinutes = max(1, ($cancelHours * 60) + $cancelMins);
    $autoCancelIgnoreActivity = isset($_POST['auto_cancel_ignore_activity']) ? 1 : 0;

    $overdueEnabled = isset($_POST['overdue_alert_enabled']) ? 1 : 0;
    $overdueHours = max(0, min(24, (int)($_POST['overdue_hours'] ?? 0)));
    $overdueMins = max(0, min(59, (int)($_POST['overdue_minutes'] ?? 0)));
    $totalOverdueMinutes = max(1, ($overdueHours * 60) + $overdueMins);

    $pdo->prepare('
        UPDATE site_settings
        SET auto_cancel_enabled = ?,
            auto_cancel_minutes = ?,
            auto_cancel_ignore_activity = ?,
            overdue_alert_enabled = ?,
            overdue_alert_minutes = ?,
            updated_by = ?
        WHERE id = 1
    ')->execute([$autoCancelEnabled, $totalCancelMinutes, $autoCancelIgnoreActivity, $overdueEnabled, $totalOverdueMinutes, (int)$actor['id']]);

    setFlash('success', 'บันทึกการตั้งค่าระบบยกเลิกคิวอัตโนมัติและแจ้งเตือนกดปิดงานเรียบร้อยแล้ว');
    redirect('admin/auto_cancel_settings.php');
}

$settings = getSiteSettings($pdo, true);
$autoCancelEnabled = (int)($settings['auto_cancel_enabled'] ?? 1) === 1;
$autoCancelTotal = max(1, (int)($settings['auto_cancel_minutes'] ?? 30));
$autoCancelIgnoreActivity = (int)($settings['auto_cancel_ignore_activity'] ?? 1) === 1;
$cancelH = intdiv($autoCancelTotal, 60);
$cancelM = $autoCancelTotal % 60;

$overdueEnabled = (int)($settings['overdue_alert_enabled'] ?? 1) === 1;
$overdueTotal = max(1, (int)($settings['overdue_alert_minutes'] ?? 15));
$overdueH = intdiv($overdueTotal, 60);
$overdueM = $overdueTotal % 60;

$diag = inspectAutoCancelDiagnostics($pdo);

$pageTitle = 'ตั้งค่าการยกเลิกคิวอัตโนมัติ';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">ตั้งค่าการยกเลิกคิวอัตโนมัติและแจ้งเตือนปิดงาน</h1>
        <p class="text-secondary mb-0">        </p>
    </div>
    <a href="<?= e(baseUrl('staff/dashboard.php')) ?>" class="btn btn-outline-sk">
        <i class="bi bi-arrow-left me-1"></i>กลับหน้าจัดการคิว
    </a>
</div>

<form method="post" class="row g-4 sk-aligned-settings-grid animate-in stagger-1">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save">

    <!-- การ์ดที่ 1: ยกเลิกคิวอัตโนมัติเมื่อไม่มาตามนัด -->
    <div class="col-lg-6">
        <div class="card-sk p-4 h-100 sk-aligned-setting-card" style="border-top: 4px solid var(--sk-navy);">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-3 sk-setting-head">
                <div>
                    <h2 class="h5 fw-bold text-navy mb-1">
                        <i class="bi bi-calendar-x text-danger me-2"></i>ระบบยกเลิกการจองอัตโนมัติ (No-Show)
                    </h2>
                    <p class="small text-secondary mb-0">ยกเลิกคิวอัตโนมัติหากผู้รับบริการไม่มาติดต่อรับบริการเกินเวลาที่กำหนดหลังเริ่มรอบนัด</p>
                </div>
                <div class="form-check form-switch m-0 flex-shrink-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="autoCancelEnabled" name="auto_cancel_enabled" <?= $autoCancelEnabled ? 'checked' : '' ?>>
                </div>
            </div>

            <div class="p-3 rounded-3 bg-light border mb-3 small sk-setting-status d-flex align-items-center">
                <div>
                    <div>
                        <strong>ค่าปัจจุบัน:</strong>
                        <?= $autoCancelEnabled
                            ? 'เปิดใช้งาน — ยกเลิกอัตโนมัติเมื่อเกิน <span class="text-danger fw-bold">' . e(formatDurationThai($autoCancelTotal)) . '</span>'
                            : '<span class="text-secondary fw-semibold">ปิดใช้งานชั่วคราว</span>' ?>
                    </div>
                    <div class="mt-1 text-secondary">
                        <strong>โหมดยึดสถานะคิวเป็นหลัก:</strong>
                        <?= $autoCancelIgnoreActivity
                            ? '<span class="text-success fw-semibold">เปิดอยู่ (ไม่ติดผลคัดกรอง/บันทึกทดสอบ)</span>'
                            : '<span class="text-warning-emphasis fw-semibold">ปิดอยู่ (งดยกเลิกหากมีผลคัดกรอง/บันทึกผลแล้ว)</span>' ?>
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-3 sk-setting-inputs">
                <div class="col-6">
                    <label for="cancelHours" class="form-label">ชั่วโมง</label>
                    <input type="number" id="cancelHours" name="cancel_hours" min="0" max="72" value="<?= $cancelH ?>" class="form-control font-mono">
                </div>
                <div class="col-6">
                    <label for="cancelMinutes" class="form-label">นาที</label>
                    <input type="number" id="cancelMinutes" name="cancel_minutes" min="0" max="59" value="<?= $cancelM ?>" class="form-control font-mono">
                </div>
            </div>

            <div class="sk-setting-presets">
                <div class="small text-secondary mb-2">เลือกเวลาด่วน:</div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-sk preset-cancel" data-h="0" data-m="15">15 นาที</button>
                    <button type="button" class="btn btn-sm btn-outline-sk preset-cancel" data-h="0" data-m="30">30 นาที</button>
                    <button type="button" class="btn btn-sm btn-outline-sk preset-cancel" data-h="0" data-m="45">45 นาที</button>
                    <button type="button" class="btn btn-sm btn-outline-sk preset-cancel" data-h="1" data-m="0">1 ชั่วโมง</button>
                    <button type="button" class="btn btn-sm btn-outline-sk preset-cancel" data-h="2" data-m="0">2 ชั่วโมง</button>
                </div>

                <div class="mt-3 pt-3 border-top">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="autoCancelIgnoreActivity" name="auto_cancel_ignore_activity" <?= $autoCancelIgnoreActivity ? 'checked' : '' ?>>
                        <label class="form-check-label small fw-semibold text-navy" for="autoCancelIgnoreActivity">
                            ยึดจากสถานะคิวเป็นหลัก (ไม่ติดเงื่อนไขผลคัดกรอง/บันทึกทดสอบ)
                        </label>
                    </div>
                    <div class="text-secondary mt-1" style="font-size:0.78rem;">
                        เมื่อเปิดไว้ ระบบจะยกเลิกอัตโนมัติเมื่อเลยเวลาสำหรับคิวที่สถานะยังเป็น <strong>ยืนยันคิว</strong> หรือ <strong>รอรับการจองคิว</strong> แม้เจ้าหน้าที่เคยทดลองบันทึกคัดกรองหรือบันทึกผลไว้แล้ว (ระบบจะไม่ยกเลิกเมื่อเปลี่ยนสถานะเป็น <strong>กำลังรับบริการ</strong> หรือ <strong>รับบริการเสร็จสิ้น</strong>)
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- การ์ดที่ 2: แจ้งเตือนเจ้าหน้าที่ลืมกดปิดงาน (กำลังรับบริการเลยเวลา) -->
    <div class="col-lg-6">
        <div class="card-sk p-4 h-100 sk-aligned-setting-card" style="border-top: 4px solid var(--sk-gold);">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-3 sk-setting-head">
                <div>
                    <h2 class="h5 fw-bold text-navy mb-1">
                        <i class="bi bi-alarm text-warning me-2"></i>แจ้งเตือนเจ้าหน้าที่กดปิดงานบริการ
                    </h2>
                    <p class="small text-secondary mb-0">แจ้งเตือนเมื่อคิวอยู่ในสถานะ "กำลังรับบริการ" เกินเวลาสิ้นสุดรอบบริการตามระยะเวลาที่กำหนด</p>
                </div>
                <div class="form-check form-switch m-0 flex-shrink-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="overdueAlertEnabled" name="overdue_alert_enabled" <?= $overdueEnabled ? 'checked' : '' ?>>
                </div>
            </div>

            <div class="p-3 rounded-3 bg-gold-soft border border-warning-subtle mb-3 small sk-setting-status d-flex align-items-center">
                <div>
                    <strong>ค่าปัจจุบัน:</strong>
                    <?= $overdueEnabled
                        ? 'เปิดใช้งาน — แจ้งเตือนเมื่อเลยเวลาสิ้นสุดรอบ <span class="text-danger fw-bold">' . e(formatDurationThai($overdueTotal)) . '</span>'
                        : '<span class="text-secondary fw-semibold">ปิดใช้งานชั่วคราว</span>' ?>
                </div>
            </div>

            <div class="row g-3 mb-3 sk-setting-inputs">
                <div class="col-6">
                    <label for="overdueHours" class="form-label">ชั่วโมง</label>
                    <input type="number" id="overdueHours" name="overdue_hours" min="0" max="24" value="<?= $overdueH ?>" class="form-control font-mono">
                </div>
                <div class="col-6">
                    <label for="overdueMinutes" class="form-label">นาที</label>
                    <input type="number" id="overdueMinutes" name="overdue_minutes" min="0" max="59" value="<?= $overdueM ?>" class="form-control font-mono">
                </div>
            </div>

            <div class="sk-setting-presets">
                <div class="small text-secondary mb-2">เลือกเวลาด่วน:</div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-sk preset-overdue" data-h="0" data-m="10">10 นาที</button>
                    <button type="button" class="btn btn-sm btn-outline-sk preset-overdue" data-h="0" data-m="15">15 นาที</button>
                    <button type="button" class="btn btn-sm btn-outline-sk preset-overdue" data-h="0" data-m="30">30 นาที</button>
                    <button type="button" class="btn btn-sm btn-outline-sk preset-overdue" data-h="1" data-m="0">1 ชั่วโมง</button>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2 sk-setting-actions">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <button type="submit" class="btn btn-sk px-4">
                <i class="bi bi-save me-2"></i>บันทึกการตั้งค่าทั้งหมด
            </button>
            <span id="unsavedSettingsBadge" class="badge bg-gold-soft text-gold-dark border border-warning-subtle d-none px-3 py-2">
                <i class="bi bi-exclamation-triangle me-1"></i>มีการปรับค่าใหม่ — กรุณากดปุ่มบันทึกเพื่อเริ่มใช้งาน
            </span>
        </div>
        <button type="submit" name="action" value="reset_defaults" class="btn btn-outline-danger btn-sm"
                onclick="return confirm('ต้องการรีเซ็ตกลับเป็นค่าเริ่มต้น (ยกเลิกอัตโนมัติ 30 นาที / แจ้งเตือนปิดงาน 15 นาที) ใช่หรือไม่?');">
            <i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ตเป็นค่าเริ่มต้น (30 นาที / 15 นาที)
        </button>
    </div>
</form>

<!-- ตรวจสอบสถานะการทำงานจริงของระบบยกเลิกคิวอัตโนมัติ -->
<div class="card-sk p-4 mt-4 animate-in stagger-2" style="border-top: 4px solid var(--sk-border);">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h2 class="h5 fw-bold text-navy mb-1">
                <i class="bi bi-activity text-gold me-2"></i>ตรวจสอบคิวที่รอตัดรอบ / เลยเวลาปัจจุบัน
            </h2>
            <p class="small text-secondary mb-0">
                เวลาเซิร์ฟเวอร์ปัจจุบัน (Asia/Bangkok):
                <strong class="font-mono text-navy"><?= e($diag['server_time']) ?></strong>
                — ใช้ตรวจสอบเหตุผลว่าเหตุใดคิวสถานะ "จองสำเร็จ / รอรับการจองคิว" ที่ยังค้างอยู่จึงยังไม่ถูกยกเลิกอัตโนมัติ
            </p>
        </div>
        <form method="post" class="m-0">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="run_auto_cancel_now">
            <button type="submit" class="btn btn-sm btn-outline-sk">
                <i class="bi bi-arrow-repeat me-1"></i>รันตรวจสอบยกเลิกคิวเกินเวลาตอนนี้
            </button>
        </form>
    </div>

    <?php if (!empty($diag['last_error'])): ?>
        <div class="alert bg-red-soft text-red border-0 small mb-3">
            <strong>พบข้อผิดพลาดล่าสุดของระบบยกเลิกอัตโนมัติ:</strong> <?= e($diag['last_error']) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($diag['items'])): ?>
        <div class="p-3 rounded-3 bg-green-soft text-green small fw-medium">
            <i class="bi bi-check-circle-fill me-2"></i>ไม่พบคิวสถานะ "จองสำเร็จ / รอรับการจองคิว" ตั้งแต่วันนี้ย้อนหลังไปที่ค้างอยู่ในระบบ
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>รหัสคิว</th>
                        <th>ผู้รับบริการ / บริการ</th>
                        <th>วัน-เวลานัด</th>
                        <th>เวลาสร้างคิว (created_at)</th>
                        <th>เวลาตัดรอบ</th>
                        <th>ผลการตรวจสอบ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($diag['items'] as $it): ?>
                        <tr>
                            <td class="font-mono fw-semibold">
                                <a href="<?= e($it['url']) ?>" class="text-decoration-none text-navy"><?= e($it['booking_code']) ?></a>
                            </td>
                            <td>
                                <div class="fw-semibold text-navy"><?= e($it['patient_name']) ?></div>
                                <div class="text-secondary"><?= e($it['service_name']) ?></div>
                            </td>
                            <td>
                                <div><?= e($it['booking_date_th']) ?></div>
                                <div class="font-mono text-secondary"><?= e($it['time_slot']) ?></div>
                            </td>
                            <td class="font-mono text-secondary"><?= e($it['created_at']) ?></td>
                            <td class="font-mono text-navy"><?= e($it['cutoff_at']) ?></td>
                            <td>
                                <?php if ($it['status_flag'] === 'ready_to_cancel'): ?>
                                    <span class="badge bg-red-soft text-red mb-1">เข้าเกณฑ์ยกเลิกแล้ว</span>
                                <?php elseif ($it['status_flag'] === 'waiting_cutoff'): ?>
                                    <span class="badge bg-gold-soft text-gold-dark mb-1">รอครบกำหนดเวลา</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary mb-1">ไม่เข้าเงื่อนไข</span>
                                <?php endif; ?>
                                <div class="text-secondary"><?= e($it['diagnosis']) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const unsavedBadge = document.getElementById('unsavedSettingsBadge');
    const markDirty = () => unsavedBadge?.classList.remove('d-none');

    document.querySelectorAll('form input').forEach(el => {
        el.addEventListener('change', markDirty);
        el.addEventListener('input', markDirty);
    });

    document.querySelectorAll('.preset-cancel').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('cancelHours').value = btn.dataset.h;
            document.getElementById('cancelMinutes').value = btn.dataset.m;
            markDirty();
        });
    });
    document.querySelectorAll('.preset-overdue').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('overdueHours').value = btn.dataset.h;
            document.getElementById('overdueMinutes').value = btn.dataset.m;
            markDirty();
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
