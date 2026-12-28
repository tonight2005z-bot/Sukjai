<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['staff', 'admin']);
$pdo = getPDO();
ensureScreeningColumns($pdo);

$bookingId = (int)($_GET['booking_id'] ?? ($_POST['booking_id'] ?? 0));
if ($bookingId <= 0) {
    setFlash('warning', 'กรุณาเลือกรายการคิวที่ต้องการคัดกรอง');
    redirect('staff/dashboard.php');
}

$stmt = $pdo->prepare('
    SELECT b.*, s.service_name, s.requires_screening, u.full_name AS patient_name, u.age, u.phone, u.underlying_disease
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    JOIN users u ON u.id = b.user_id
    WHERE b.id = ?
');
$stmt->execute([$bookingId]);
$booking = $stmt->fetch();
if (!$booking) {
    setFlash('danger', 'ไม่พบข้อมูลการจอง');
    redirect('staff/dashboard.php');
}

$scStmt = $pdo->prepare('SELECT * FROM health_screenings WHERE booking_id = ? LIMIT 1');
$scStmt->execute([$bookingId]);
$screening = $scStmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (($_POST['action'] ?? '') === 'reset_screening_test') {
        if ($screening) {
            if ((int)($booking['requires_screening'] ?? 0) === 1) {
                $pdo->prepare('
                    UPDATE health_screenings
                    SET blood_pressure = NULL,
                        temperature = NULL,
                        screened_by_staff_id = NULL,
                        staff_note = NULL
                    WHERE booking_id = ?
                ')->execute([$bookingId]);
            } else {
                $pdo->prepare('DELETE FROM health_screenings WHERE booking_id = ?')->execute([$bookingId]);
            }
        }
        setFlash('info', 'ล้างผลการคัดกรองที่เจ้าหน้าที่บันทึกทดสอบสำหรับคิว ' . $booking['booking_code'] . ' เรียบร้อยแล้ว');
        redirect('staff/screening.php?booking_id=' . $bookingId);
    }

    $hasFever = isset($_POST['has_fever']) ? 1 : 0;
    $hasHighBp = isset($_POST['has_high_bp']) ? 1 : 0;
    $hasHeart = isset($_POST['has_heart_disease']) ? 1 : 0;
    $hasResp = isset($_POST['has_respiratory_issue']) ? 1 : 0;
    $hasDizz = isset($_POST['has_dizziness']) ? 1 : 0;
    $hasWound = isset($_POST['has_open_wound']) ? 1 : 0;
    $isPreg = isset($_POST['is_pregnant']) ? 1 : 0;
    $noSymptoms = isset($_POST['no_symptoms']) ? 1 : 0;
    $hasOther = isset($_POST['has_other_symptom']) ? 1 : 0;
    $otherDetail = trim((string)($_POST['other_symptom_detail'] ?? ''));
    if ($noSymptoms === 1) {
        $hasFever = $hasHighBp = $hasHeart = $hasResp = $hasDizz = $hasWound = $isPreg = $hasOther = 0;
        $otherDetail = '';
    }
    $bp = trim((string)($_POST['blood_pressure'] ?? ''));
    $temp = $_POST['temperature'] !== '' ? (float)$_POST['temperature'] : null;
    $chronic = trim((string)($_POST['chronic_diseases'] ?? ''));
    $precautions = trim((string)($_POST['allergies_or_precautions'] ?? ''));
    $result = in_array($_POST['screening_result'] ?? '', ['pass', 'caution', 'fail'], true) ? $_POST['screening_result'] : 'pass';
    $staffNote = trim((string)($_POST['staff_note'] ?? ''));

    if ($screening) {
        $upd = $pdo->prepare('
            UPDATE health_screenings
            SET has_fever=?, has_high_bp=?, has_heart_disease=?, has_respiratory_issue=?, has_dizziness=?, has_open_wound=?, is_pregnant=?,
                no_symptoms=?, has_other_symptom=?, other_symptom_detail=?,
                blood_pressure=?, temperature=?, chronic_diseases=?, allergies_or_precautions=?, screening_result=?, screened_by_staff_id=?, staff_note=?
            WHERE booking_id=?
        ');
        $upd->execute([
            $hasFever, $hasHighBp, $hasHeart, $hasResp, $hasDizz, $hasWound, $isPreg,
            $noSymptoms, $hasOther, ($hasOther && $otherDetail !== '') ? $otherDetail : null,
            $bp ?: null, $temp, $chronic ?: null, $precautions ?: null, $result, (int)$user['id'], $staffNote ?: null, $bookingId
        ]);
    } else {
        $ins = $pdo->prepare('
            INSERT INTO health_screenings
            (booking_id, user_id, has_fever, has_high_bp, has_heart_disease, has_respiratory_issue, has_dizziness, has_open_wound, is_pregnant,
             no_symptoms, has_other_symptom, other_symptom_detail,
             blood_pressure, temperature, chronic_diseases, allergies_or_precautions, screening_result, screened_by_staff_id, staff_note)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $ins->execute([
            $bookingId, (int)$booking['user_id'], $hasFever, $hasHighBp, $hasHeart, $hasResp, $hasDizz, $hasWound, $isPreg,
            $noSymptoms, $hasOther, ($hasOther && $otherDetail !== '') ? $otherDetail : null,
            $bp ?: null, $temp, $chronic ?: null, $precautions ?: null, $result, (int)$user['id'], $staffNote ?: null
        ]);
    }

    // แจ้งเตือนผลคัดกรองแก่ผู้รับบริการ
    $resLabel = screeningResultMeta($result)['label'];
    createNotification(
        $pdo,
        (int)$booking['user_id'],
        $bookingId,
        'ผลการคัดกรองสุขภาพ (' . $booking['booking_code'] . ')',
        'เจ้าหน้าที่ตรวจคัดกรองสุขภาพบริการ "' . $booking['service_name'] . '" ผลประเมิน: ' . $resLabel . ($staffNote ? ' (' . $staffNote . ')' : '')
    );

    // อัปเดตสถานะการจองคิว (หากเจ้าหน้าที่เลือกเปลี่ยนสถานะจากหน้าคัดกรอง)
    $newBookingStatus = trim((string)($_POST['booking_status'] ?? ''));
    $allowedBookingStatuses = ['confirmed', 'waiting', 'in_progress', 'completed', 'cancelled'];
    $cancelReasonText = '';
    if ($newBookingStatus === 'cancelled') {
        if ($staffNote !== '') {
            $cancelReasonText = $staffNote;
        } elseif ($result === 'fail') {
            $cancelReasonText = 'ไม่ผ่านเกณฑ์การคัดกรองสุขภาพ';
        } else {
            $cancelReasonText = 'ยกเลิกการจองโดยเจ้าหน้าที่';
        }
    }

    if ($newBookingStatus !== '' && in_array($newBookingStatus, $allowedBookingStatuses, true)) {
        if ($newBookingStatus !== $booking['status']) {
            if ($newBookingStatus === 'cancelled') {
                $pdo->prepare('UPDATE bookings SET status = \'cancelled\', cancel_reason = ?, cancelled_at = NOW() WHERE id = ?')
                    ->execute([$cancelReasonText, $bookingId]);
            } else {
                $pdo->prepare('UPDATE bookings SET status = ? WHERE id = ?')->execute([$newBookingStatus, $bookingId]);
            }
            $stMeta = bookingStatusMeta($newBookingStatus);
            $statusMsg = 'บริการ "' . $booking['service_name'] . '" เปลี่ยนสถานะเป็น: ' . $stMeta['label'];
            if ($newBookingStatus === 'cancelled' && $cancelReasonText !== '') {
                $statusMsg .= ' — คำแนะนำ/เหตุผล: ' . $cancelReasonText;
            }
            createNotification(
                $pdo,
                (int)$booking['user_id'],
                $bookingId,
                'อัปเดตสถานะคิว ' . $booking['booking_code'],
                $statusMsg
            );
            $lineEvent = ($newBookingStatus === 'cancelled') ? 'booking_cancelled' : 'status_updated';
            lineNotifyBookingEvent($pdo, $bookingId, $lineEvent, [
                'old_status' => (string)$booking['status'],
                'new_status' => $newBookingStatus,
                'actor_user_id' => (int)$user['id'],
            ]);
        } elseif ($newBookingStatus === 'cancelled' && $cancelReasonText !== '') {
            // หากสถานะเป็นยกเลิกอยู่แล้วและเจ้าหน้าที่เพิ่ม/แก้ไขคำแนะนำ ให้บันทึกอัปเดตเหตุผลด้วย
            $pdo->prepare('UPDATE bookings SET cancel_reason = ? WHERE id = ?')
                ->execute([$cancelReasonText, $bookingId]);
        }
    }

    setFlash('success', 'บันทึกผลการคัดกรองสุขภาพเรียบร้อยแล้ว');
    redirect('staff/dashboard.php?date=' . urlencode($booking['booking_date']));
}

$pageTitle = 'บันทึกคัดกรองสุขภาพ';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">บันทึกข้อมูลการคัดกรองสุขภาพ</h1>
        <p class="text-secondary mb-0">
            คิว <strong class="font-mono text-navy"><?= e($booking['booking_code']) ?></strong>
            <span class="mx-1">|</span><?= e($booking['service_name']) ?>
            <span class="mx-1">|</span>วันที่ <?= e(thaiDate($booking['booking_date'])) ?>
        </p>
    </div>
    <a href="<?= e(baseUrl('staff/dashboard.php?date=' . urlencode($booking['booking_date']))) ?>" class="btn btn-outline-sk">
        <i class="bi bi-arrow-left me-1"></i>กลับหน้าจัดการคิว
    </a>
</div>

<div class="card-sk p-4 mb-4 bg-navy-soft border-0 animate-in">
    <div class="row g-2 small">
        <div class="col-md-4"><strong>ผู้รับบริการ:</strong> <?= e($booking['patient_name']) ?></div>
        <div class="col-md-3"><strong>อายุ:</strong> <?= $booking['age'] ? (int)$booking['age'] . ' ปี' : '-' ?></div>
        <div class="col-md-5"><strong>โรคประจำตัว (ตามทะเบียน):</strong> <?= e($booking['underlying_disease'] ?: 'ไม่ระบุ') ?></div>
    </div>
</div>

<form method="post" class="card-sk p-4 p-md-5 animate-in stagger-1">
    <?= csrfField() ?>
    <input type="hidden" name="booking_id" value="<?= $bookingId ?>">

    <h2 class="h6 fw-bold text-navy mb-3">1. สัญญาณชีพเบื้องต้น (วัดหน้างานก่อนเข้าอบสมุนไพร / รับบริการ)</h2>
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <label for="scBp" class="form-label">ความดันโลหิต (mmHg)</label>
            <input type="text" id="scBp" name="blood_pressure" value="<?= e($screening['blood_pressure'] ?? '') ?>" class="form-control font-mono" placeholder="เช่น 120/80">
        </div>
        <div class="col-md-4">
            <label for="scTemp" class="form-label">อุณหภูมิร่างกาย (°C)</label>
            <input type="number" id="scTemp" step="0.1" name="temperature" value="<?= e((string)($screening['temperature'] ?? '')) ?>" class="form-control font-mono" placeholder="เช่น 36.6">
        </div>
        <div class="col-md-4">
            <label for="scChronic" class="form-label">โรคประจำตัว</label>
            <input type="text" id="scChronic" name="chronic_diseases" value="<?= e($screening['chronic_diseases'] ?? ($booking['underlying_disease'] ?? '')) ?>" class="form-control">
        </div>
    </div>

    <h2 class="h6 fw-bold text-navy mb-3">2. รายการประเมินอาการและข้อควรระวัง</h2>
    <div class="row g-2 mb-4">
        <div class="col-md-6">
            <div class="form-check border border-success-subtle rounded-3 p-3 ps-5 bg-green-soft h-100">
                <input class="form-check-input" type="checkbox" name="no_symptoms" id="no_symptoms" value="1" <?= !empty($screening['no_symptoms']) ? 'checked' : '' ?>>
                <label class="form-check-label small fw-semibold text-green" for="no_symptoms">ไม่มีอาการป่วย (สุขภาพปกติดี)</label>
            </div>
        </div>
        <?php
        $checks = [
            'has_fever' => 'มีไข้ ตัวร้อน (> 37.5°C)',
            'has_high_bp' => 'ความดันโลหิตสูงเกินเกณฑ์ (> 140/90 mmHg)',
            'has_heart_disease' => 'มีภาวะโรคหัวใจ / เจ็บแน่นหน้าอก',
            'has_respiratory_issue' => 'หอบหืด / หายใจลำบาก',
            'has_dizziness' => 'หน้ามืด วิงเวียนศีรษะ',
            'has_open_wound' => 'มีบาดแผลเปิดหรือติดเชื้อที่ผิวหนัง',
            'is_pregnant' => 'ตั้งครรภ์หรือมีประจำเดือน',
        ];
        foreach ($checks as $field => $label):
            $checked = !empty($screening[$field]);
        ?>
            <div class="col-md-6">
                <div class="form-check border rounded-3 p-3 ps-5 bg-light h-100">
                    <input class="form-check-input" type="checkbox" name="<?= e($field) ?>" id="<?= e($field) ?>" <?= $checked ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="<?= e($field) ?>"><?= e($label) ?></label>
                </div>
            </div>
        <?php endforeach; ?>
        <div class="col-12">
            <div class="form-check border rounded-3 p-3 ps-5 bg-light">
                <input class="form-check-input" type="checkbox" name="has_other_symptom" id="has_other_symptom" value="1" <?= !empty($screening['has_other_symptom']) ? 'checked' : '' ?>>
                <label class="form-check-label small fw-medium" for="has_other_symptom">อื่นๆ (ระบุอาการ)</label>
                <input type="text" name="other_symptom_detail" id="other_symptom_detail" value="<?= e($screening['other_symptom_detail'] ?? '') ?>" class="form-control form-control-sm mt-2" placeholder="ระบุอาการป่วยหรือข้อควรระวังอื่นๆ">
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <label for="scAllergy" class="form-label">อาการแพ้สมุนไพร / ข้อควรระวัง</label>
            <input type="text" id="scAllergy" name="allergies_or_precautions" value="<?= e($screening['allergies_or_precautions'] ?? '') ?>" class="form-control">
        </div>
        <div class="col-md-6">
            <label for="scResult" class="form-label">ผลการประเมินคัดกรอง <span class="text-danger">*</span></label>
            <select id="scResult" name="screening_result" class="form-select" required>
                <?php $curRes = $screening['screening_result'] ?? 'pass'; ?>
                <option value="pass" <?= $curRes === 'pass' ? 'selected' : '' ?>>ผ่านเกณฑ์ปกติ (เข้ารับบริการได้)</option>
                <option value="caution" <?= $curRes === 'caution' ? 'selected' : '' ?>>เฝ้าระวังเป็นพิเศษ (ลดเวลา/ดูแลใกล้ชิด)</option>
                <option value="fail" <?= $curRes === 'fail' ? 'selected' : '' ?>>ไม่ผ่านเกณฑ์ (งดเข้าอบสมุนไพรชั่วคราว)</option>
            </select>
        </div>
        <div class="col-md-6">
            <label for="scBookingStatus" class="form-label">อัปเดตสถานะการจองคิว</label>
            <select id="scBookingStatus" name="booking_status" class="form-select">
                <?php foreach (['waiting', 'confirmed', 'in_progress', 'completed', 'cancelled'] as $stKey): ?>
                    <option value="<?= e($stKey) ?>" <?= $booking['status'] === $stKey ? 'selected' : '' ?>>
                        <?= e(bookingStatusMeta($stKey)['label']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="form-text small">เมื่อเปลี่ยนสถานะ ระบบจะส่งแจ้งเตือนและขึ้นเลขไฮไลท์ในเมนู "การจองของฉัน" ของผู้รับบริการทันที</div>
        </div>
        <div class="col-md-6">
            <label for="scNote" class="form-label">หมายเหตุ / คำแนะนำของเจ้าหน้าที่</label>
            <textarea id="scNote" name="staff_note" rows="2" class="form-control" placeholder="เช่น อนุญาตให้อบสมุนไพร 15 นาที และให้ดื่มน้ำอุ่น"><?= e($screening['staff_note'] ?? '') ?></textarea>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 border-top">
        <div>
            <?php if ($screening): ?>
                <button type="submit" name="action" value="reset_screening_test" formnovalidate
                        class="btn btn-outline-danger btn-sm"
                        onclick="return confirm('ต้องการล้างผลการคัดกรองทดสอบของเจ้าหน้าที่สำหรับคิวนี้หรือไม่?');">
                    <i class="bi bi-eraser me-1"></i>ล้างผลการคัดกรองทดสอบ
                </button>
            <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-sk btn-lg px-4">
            <i class="bi bi-check-circle me-2"></i>บันทึกผลการคัดกรอง
        </button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const noSym = document.getElementById('no_symptoms');
    const symIds = ['has_fever','has_high_bp','has_heart_disease','has_respiratory_issue','has_dizziness','has_open_wound','is_pregnant','has_other_symptom'];
    const symEls = symIds.map(id => document.getElementById(id)).filter(Boolean);
    const otherChk = document.getElementById('has_other_symptom');
    const otherDetail = document.getElementById('other_symptom_detail');

    function syncOtherInput() {
        if (!otherChk || !otherDetail) return;
        otherDetail.disabled = !otherChk.checked;
        if (!otherChk.checked) {
            otherDetail.value = '';
        }
    }

    noSym?.addEventListener('change', () => {
        if (noSym.checked) {
            symEls.forEach(el => { el.checked = false; });
            syncOtherInput();
        }
    });

    symEls.forEach(el => {
        el.addEventListener('change', () => {
            if (el.checked && noSym) {
                noSym.checked = false;
            }
            if (el === otherChk) syncOtherInput();
        });
    });

    syncOtherInput();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
