<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['staff', 'admin']);
$pdo = getPDO();

$bookingId = (int)($_GET['booking_id'] ?? ($_POST['booking_id'] ?? 0));
if ($bookingId <= 0) {
    setFlash('warning', 'กรุณาเลือกรายการคิว');
    redirect('staff/dashboard.php');
}

$stmt = $pdo->prepare('
    SELECT b.*, s.service_name, s.category, u.full_name AS patient_name, u.age, u.phone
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

$recStmt = $pdo->prepare('SELECT * FROM service_records WHERE booking_id = ? LIMIT 1');
$recStmt->execute([$bookingId]);
$record = $recStmt->fetch();

$patientGroups = officialPatientTypes();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (($_POST['action'] ?? '') === 'delete_test_record') {
        if ($record) {
            $pdo->prepare('DELETE FROM service_records WHERE booking_id = ?')->execute([$bookingId]);
            if ($booking['status'] === 'completed') {
                $pdo->prepare('UPDATE bookings SET status = \'confirmed\' WHERE id = ?')->execute([$bookingId]);
            }
        }
        setFlash('info', 'ลบข้อมูลบันทึกผลการทดสอบสำหรับคิว ' . $booking['booking_code'] . ' เรียบร้อยแล้ว');
        redirect('staff/dashboard.php?date=' . urlencode($booking['booking_date']) . '&focus_booking_id=' . $bookingId . '#booking-' . $bookingId);
    }

    $patientType = trim((string)($_POST['patient_type'] ?? 'กลุ่มผู้สูงอายุ'));
    $activities = trim((string)($_POST['activities_performed'] ?? ''));
    $result = trim((string)($_POST['treatment_result'] ?? ''));
    $nextDate = trim((string)($_POST['next_appointment_date'] ?? ''));
    $nextNote = trim((string)($_POST['next_appointment_note'] ?? ''));

    if ($activities === '' || $result === '') {
        setFlash('danger', 'กรุณากรอกกิจกรรมที่ให้บริการและผลการฟื้นฟู');
    } else {
        if (!in_array($patientType, $patientGroups, true)) {
            $patientType = 'กลุ่มอื่นๆ';
        }

        if ($record) {
            $upd = $pdo->prepare('
                UPDATE service_records
                SET staff_id=?, patient_type=?, activities_performed=?, treatment_result=?, next_appointment_date=?, next_appointment_note=?
                WHERE booking_id=?
            ');
            $upd->execute([
                (int)$user['id'], $patientType, $activities, $result, $nextDate ?: null, $nextNote ?: null, $bookingId
            ]);
        } else {
            $ins = $pdo->prepare('
                INSERT INTO service_records (booking_id, user_id, staff_id, service_id, service_date, patient_type, activities_performed, treatment_result, next_appointment_date, next_appointment_note)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $ins->execute([
                $bookingId, (int)$booking['user_id'], (int)$user['id'], (int)$booking['service_id'],
                $booking['booking_date'], $patientType, $activities, $result, $nextDate ?: null, $nextNote ?: null
            ]);
        }

        // หากรายการนี้ถูกยกเลิกไปแล้ว ให้คงสถานะเป็น "ยกเลิกการจอง" (ห้ามเปลี่ยนกลับเป็นรับบริการเสร็จสิ้น)
        $wasCancelled = ($booking['status'] === 'cancelled');
        if (!$wasCancelled) {
            $pdo->prepare('UPDATE bookings SET status = \'completed\' WHERE id = ?')->execute([$bookingId]);
        }

        if ($wasCancelled) {
            $msg = 'บันทึกข้อมูลเพิ่มเติมของบริการ "' . $booking['service_name'] . '" เรียบร้อยแล้ว (สถานะคิวยังคงเป็น: ยกเลิกการจอง)';
        } else {
            $msg = 'บันทึกผลการให้บริการ "' . $booking['service_name'] . '" เรียบร้อยแล้ว';
        }
        if ($nextDate !== '') {
            $msg .= ' - นัดหมายครั้งถัดไปวันที่ ' . thaiDate($nextDate, true);
        }
        createNotification($pdo, (int)$booking['user_id'], $bookingId, 'บันทึกผลการฟื้นฟูและนัดหมาย', $msg);
        if (!$wasCancelled && $booking['status'] !== 'completed') {
            lineNotifyBookingEvent($pdo, $bookingId, 'status_updated', [
                'old_status' => (string)$booking['status'],
                'new_status' => 'completed',
                'actor_user_id' => (int)$user['id'],
            ]);
        }

        if ($wasCancelled) {
            setFlash('info', 'บันทึกข้อมูลเรียบร้อยแล้ว โดยคงสถานะเป็น "ยกเลิกการจอง" ตามเดิม');
        } else {
            setFlash('success', 'บันทึกข้อมูลการให้บริการและปรับสถานะเป็น "รับบริการเสร็จสิ้น" แล้ว');
        }
        redirect('staff/dashboard.php?date=' . urlencode($booking['booking_date']) . '&focus_booking_id=' . $bookingId . '#booking-' . $bookingId);
    }
}

$pageTitle = 'บันทึกการให้บริการและนัดหมาย';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">บันทึกข้อมูลการให้บริการและนัดหมายครั้งถัดไป</h1>
        <p class="text-secondary mb-0">
            คิว <strong class="font-mono text-navy"><?= e($booking['booking_code']) ?></strong>
            <span class="mx-1">|</span><?= e($booking['service_name']) ?>
        </p>
    </div>
    <a href="<?= e(baseUrl('staff/dashboard.php?date=' . urlencode($booking['booking_date']))) ?>" class="btn btn-outline-sk">
        <i class="bi bi-arrow-left me-1"></i>กลับหน้าจัดการคิว
    </a>
</div>

<div class="card-sk p-4 mb-4 bg-navy-soft border-0 animate-in">
    <div class="row g-2 small">
        <div class="col-md-4"><strong>ผู้รับบริการ:</strong> <?= e($booking['patient_name']) ?></div>
        <div class="col-md-4"><strong>วันที่/เวลา:</strong> <?= e(thaiDate($booking['booking_date'])) ?> (<span class="font-mono"><?= e($booking['time_slot']) ?></span>)</div>
        <div class="col-md-4"><strong>เบอร์โทร:</strong> <span class="font-mono"><?= e($booking['phone']) ?></span></div>
    </div>
</div>

<?php $isCancelledBooking = ($booking['status'] === 'cancelled'); ?>
<?php if ($isCancelledBooking): ?>
    <div class="alert bg-red-soft border border-danger-subtle text-danger rounded-3 mb-4 small animate-in">
        <i class="bi bi-x-octagon-fill me-2"></i>
        <strong>คิวนี้มีสถานะ "ยกเลิกการจอง"</strong> — หากบันทึกข้อมูลในหน้านี้ ระบบจะยังคงสถานะเป็น <strong>"ยกเลิกการจอง"</strong> (จะไม่เปลี่ยนเป็นรับบริการเสร็จสิ้น)
        <?php if (!empty($booking['cancel_reason'])): ?>
            <div class="mt-1"><strong>เหตุผล/คำแนะนำที่บันทึกไว้:</strong> <?= e($booking['cancel_reason']) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<form method="post" class="card-sk p-4 p-md-5 animate-in stagger-1">
    <?= csrfField() ?>
    <input type="hidden" name="booking_id" value="<?= $bookingId ?>">

    <div class="row g-3">
        <div class="col-md-4">
            <label for="recType" class="form-label">ประเภทผู้รับบริการ (ตามแบบรายงาน 5 กลุ่ม) <span class="text-danger">*</span></label>
            <select id="recType" name="patient_type" class="form-select" required>
                <?php
                $defaultType = $record['patient_type'] ?? (($booking['age'] ?? 0) >= 60 ? 'กลุ่มผู้สูงอายุ' : 'กลุ่มอื่นๆ');
                foreach ($patientGroups as $pt):
                ?>
                    <option value="<?= e($pt) ?>" <?= $defaultType === $pt ? 'selected' : '' ?>><?= e($pt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label for="recNextDate" class="form-label">วันนัดหมายครั้งถัดไป (ถ้ามี)</label>
            <input type="date" id="recNextDate" name="next_appointment_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e($record['next_appointment_date'] ?? '') ?>" class="form-control">
        </div>
        <div class="col-md-4">
            <label for="recNextNote" class="form-label">รายละเอียดการนัดหมายครั้งถัดไป</label>
            <input type="text" id="recNextNote" name="next_appointment_note" value="<?= e($record['next_appointment_note'] ?? '') ?>" class="form-control" placeholder="เช่น ติดตามอาการปวดเข่า">
        </div>

        <div class="col-12">
            <label for="recActivities" class="form-label">กิจกรรมที่เข้ารับบริการ / รายละเอียดการดูแล <span class="text-danger">*</span></label>
            <textarea id="recActivities" name="activities_performed" rows="3" class="form-control" required placeholder="ระบุกิจกรรมที่ให้บริการ เช่น นวดคลายเส้นบริเวณคอ บ่า ไหล่"><?= e($record['activities_performed'] ?? '') ?></textarea>
        </div>

        <div class="col-12">
            <label for="recResult" class="form-label">ผลการให้บริการ / การประเมินหลังรับบริการ <span class="text-danger">*</span></label>
            <textarea id="recResult" name="treatment_result" rows="3" class="form-control" required placeholder="ระบุอาการตอบสนองและคำแนะนำในการดูแลตนเองที่บ้าน"><?= e($record['treatment_result'] ?? '') ?></textarea>
        </div>
    </div>

    <div class="mt-4 pt-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <?php if ($record): ?>
                <button type="submit" name="action" value="delete_test_record" formnovalidate
                        class="btn btn-outline-danger btn-sm"
                        onclick="return confirm('ต้องการลบข้อมูลบันทึกผลการทดสอบของคิวนี้หรือไม่?');">
                    <i class="bi bi-trash me-1"></i>ลบผลบันทึกทดสอบ
                </button>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="<?= e(baseUrl('staff/patients.php?patient_id=' . (int)$booking['user_id'] . '&open_opd=1&booking_id=' . $bookingId)) ?>" class="btn btn-outline-sk btn-lg px-4">
                <i class="bi bi-file-earmark-medical me-2"></i>กรอกข้อมูลใบ OPD
            </a>
            <button type="submit" class="btn <?= $isCancelledBooking ? 'btn-danger' : 'btn-sk' ?> btn-lg px-4">
                <i class="bi <?= $isCancelledBooking ? 'bi-save' : 'bi-check2-all' ?> me-2"></i><?= $isCancelledBooking ? 'บันทึกข้อมูล (คงสถานะยกเลิกการจอง)' : 'บันทึกผลและปิดงานบริการ' ?>
            </button>
        </div>
    </div>
</form>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
