<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['user', 'staff', 'admin']);
$pdo = getPDO();
ensureServiceImageColumn($pdo);
ensureScreeningColumns($pdo);

$services = $pdo->query('SELECT * FROM services WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$serviceMap = [];
foreach ($services as $s) {
    $serviceMap[(int)$s['id']] = $s;
}

// ดึงวันเปิดให้บริการจริงของแต่ละบริการจาก service_schedules เพื่อแสดงบนการ์ดเลือกบริการ
$serviceOpenDaysMap = [];
$odRows = $pdo->query('
    SELECT DISTINCT service_id, day_of_week
    FROM service_schedules
    WHERE is_active = 1
    ORDER BY service_id ASC, day_of_week ASC
')->fetchAll();
foreach ($odRows as $od) {
    $serviceOpenDaysMap[(int)$od['service_id']][] = (int)$od['day_of_week'];
}

// จัดเรียงลำดับบริการ: เรียงตามวันเปิดให้บริการ จันทร์ -> ศุกร์ และย้ายบริการที่เปิดทุกวัน จ.-ศ. (เช่น ฟิตเนส) ไปไว้ท้ายสุด
usort($services, static function (array $a, array $b) use ($serviceOpenDaysMap): int {
    $daysA = $serviceOpenDaysMap[(int)$a['id']] ?? [];
    $daysB = $serviceOpenDaysMap[(int)$b['id']] ?? [];
    $isEveryA = (count($daysA) >= 5) ? 1 : 0;
    $isEveryB = (count($daysB) >= 5) ? 1 : 0;
    if ($isEveryA !== $isEveryB) {
        return $isEveryA <=> $isEveryB;
    }
    $firstA = !empty($daysA) ? min($daysA) : 99;
    $firstB = !empty($daysB) ? min($daysB) : 99;
    if ($firstA !== $firstB) {
        return $firstA <=> $firstB;
    }
    return (int)$a['id'] <=> (int)$b['id'];
});

function formatServiceOpenDaysSummary(array $days): string
{
    if (empty($days)) {
        return 'ยังไม่เปิดรอบจอง';
    }
    sort($days);
    if ($days === [1, 2, 3, 4, 5]) {
        return 'ทุกวัน จันทร์–ศุกร์';
    }
    if (count($days) === 1) {
        return 'เฉพาะวัน' . thaiDayName($days[0]);
    }
    if (count($days) === 2 && ($days[1] - $days[0] === 1)) {
        return 'วัน' . thaiDayName($days[0]) . '–' . thaiDayName($days[1]);
    }
    return implode(', ', array_map(static fn($d) => 'วัน' . thaiDayName($d), $days));
}

$preServiceId = (int)($_GET['service_id'] ?? ($_POST['service_id'] ?? ($services[0]['id'] ?? 0)));
$preScheduleId = (int)($_GET['schedule_id'] ?? ($_POST['schedule_id'] ?? 0));
$defaultDate = date('N') >= 6 ? date('Y-m-d', strtotime('next monday')) : date('Y-m-d');
$preDate = trim((string)($_GET['date'] ?? ($_POST['booking_date'] ?? $defaultDate)));
$errors = [];

$isAjaxBooking = (
    ($_SERVER['REQUEST_METHOD'] === 'POST') && (
        (isset($_POST['ajax']) && $_POST['ajax'] === '1')
        || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
    )
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $bookingDate = trim((string)($_POST['booking_date'] ?? ''));
    $scheduleId = (int)($_POST['schedule_id'] ?? 0);
    $notes = trim((string)($_POST['notes'] ?? ''));

    // กรณีเจ้าหน้าที่จองแทนผู้รับบริการ
    $targetUserId = (int)$user['id'];
    if (in_array($user['role'], ['staff', 'admin'], true) && !empty($_POST['target_user_id'])) {
        $targetUserId = (int)$_POST['target_user_id'];
    }

    if (!isset($serviceMap[$serviceId])) {
        $errors[] = 'กรุณาเลือกประเภทบริการให้ถูกต้อง';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate) || $bookingDate < date('Y-m-d')) {
        $errors[] = 'กรุณาเลือกวันที่ปัจจุบันหรือวันล่วงหน้า';
    }
    if ($scheduleId <= 0) {
        $errors[] = 'กรุณาเลือกรอบเวลาที่ต้องการจอง';
    }

    $svc = $serviceMap[$serviceId] ?? null;
    $requiresScreening = $svc && (int)$svc['requires_screening'] === 1;

    // ตรวจสอบแบบสอบถามคัดกรองสุขภาพฝั่งเซิร์ฟเวอร์ (กรณีบริการบังคับคัดกรอง)
    $noSymptoms = isset($_POST['no_symptoms']) ? 1 : 0;
    $hasFever = isset($_POST['has_fever']) ? 1 : 0;
    $hasHighBp = isset($_POST['has_high_bp']) ? 1 : 0;
    $hasHeart = isset($_POST['has_heart_disease']) ? 1 : 0;
    $hasResp = isset($_POST['has_respiratory_issue']) ? 1 : 0;
    $hasDizz = isset($_POST['has_dizziness']) ? 1 : 0;
    $hasWound = isset($_POST['has_open_wound']) ? 1 : 0;
    $isPreg = isset($_POST['is_pregnant']) ? 1 : 0;
    $hasOther = isset($_POST['has_other_symptom']) ? 1 : 0;
    $otherDetail = trim((string)($_POST['other_symptom_detail'] ?? ''));

    if ($requiresScreening) {
        if ($noSymptoms === 1) {
            // หากเลือก "ไม่มีอาการป่วย" ให้ล้างตัวเลือกอาการป่วยและอื่นๆ
            $hasFever = $hasHighBp = $hasHeart = $hasResp = $hasDizz = $hasWound = $isPreg = $hasOther = 0;
            $otherDetail = '';
        }
        $anyChecked = ($noSymptoms || $hasFever || $hasHighBp || $hasHeart || $hasResp || $hasDizz || $hasWound || $isPreg || $hasOther);
        if (!$anyChecked) {
            $errors[] = 'กรุณาตอบแบบสอบถามคัดกรองสุขภาพเบื้องต้นอย่างน้อย 1 ตัวเลือก (หรือเลือก "ไม่มีอาการป่วย")';
        }
        if ($hasOther === 1 && $otherDetail === '') {
            $errors[] = 'กรุณาระบุรายละเอียดอาการในช่อง "อื่นๆ" ก่อนยืนยันการจอง';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $dayOfWeek = (int)date('N', strtotime($bookingDate));
            $schedStmt = $pdo->prepare('SELECT * FROM service_schedules WHERE id = ? AND service_id = ? AND day_of_week = ? AND is_active = 1 FOR UPDATE');
            $schedStmt->execute([$scheduleId, $serviceId, $dayOfWeek]);
            $schedule = $schedStmt->fetch();

            if (!$schedule) {
                throw new RuntimeException('รอบเวลาที่เลือกไม่ตรงกับวันเปิดให้บริการตามตารางของศูนย์ฯ');
            }

            // ป้องกันผู้ใช้ทั่วไปจองรอบเวลาของวันนี้ที่เลยเวลาเริ่มให้บริการไปแล้ว (เจ้าหน้าที่/แอดมินยังลงคิวย้อนหลังได้)
            $isStaffOrAdminActor = in_array((string)($user['role'] ?? ''), ['staff', 'admin'], true);
            if (!$isStaffOrAdminActor && $bookingDate === date('Y-m-d')) {
                $slotStartTs = strtotime($bookingDate . ' ' . $schedule['start_time']);
                if ($slotStartTs !== false && time() >= $slotStartTs) {
                    throw new RuntimeException('รอบเวลานี้เลยเวลาเริ่มให้บริการของวันนี้แล้ว ไม่สามารถจองย้อนหลังได้ กรุณาเลือกวันเปิดจองถัดไป');
                }
            }

            // ตรวจสอบจำนวนผู้จองในรอบนี้
            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE schedule_id = ? AND booking_date = ? AND status <> \'cancelled\'');
            $cntStmt->execute([$scheduleId, $bookingDate]);
            $bookedCount = (int)$cntStmt->fetchColumn();
            if ($bookedCount >= (int)$schedule['max_capacity']) {
                throw new RuntimeException('รอบเวลานี้มีผู้จองเต็มจำนวนแล้ว กรุณาเลือกรอบอื่น');
            }

            // ตรวจสอบโควตาจำกัดต่อวัน (daily_limit / daily_group) ตามตารางบริการ
            if ($svc['daily_limit'] !== null) {
                $dailyLimit = (int)$svc['daily_limit'];
                if (!empty($svc['daily_group'])) {
                    $dStmt = $pdo->prepare('
                        SELECT COUNT(*)
                        FROM bookings b
                        JOIN services s ON s.id = b.service_id
                        WHERE b.booking_date = ? AND s.daily_group = ? AND b.status <> \'cancelled\'
                    ');
                    $dStmt->execute([$bookingDate, $svc['daily_group']]);
                } else {
                    $dStmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE booking_date = ? AND service_id = ? AND status <> \'cancelled\'');
                    $dStmt->execute([$bookingDate, $serviceId]);
                }
                if ((int)$dStmt->fetchColumn() >= $dailyLimit) {
                    throw new RuntimeException("จำนวนผู้รับบริการในวันนี้ครบโควตาสูงสุด ({$dailyLimit} ท่าน/วัน) แล้ว");
                }
            }

            // ป้องกันการจองซ้ำรอบเดียวกันของผู้ใช้คนเดียวกัน
            $dupStmt = $pdo->prepare('SELECT id FROM bookings WHERE user_id = ? AND schedule_id = ? AND booking_date = ? AND status <> \'cancelled\'');
            $dupStmt->execute([$targetUserId, $scheduleId, $bookingDate]);
            if ($dupStmt->fetch()) {
                throw new RuntimeException('ท่านได้จองคิวรอบเวลานี้ไว้แล้ว');
            }

            $timeSlotLabel = substr($schedule['start_time'], 0, 5) . ' - ' . substr($schedule['end_time'], 0, 5) . ' น.';
            $queueNumber = $bookedCount + 1;
            $bookingCode = generateBookingCode($pdo);
            // บริการที่ต้องคัดกรองสุขภาพ จะเริ่มต้นเป็นสถานะ "waiting" (รอรับการจองคิว) เพื่อให้เจ้าหน้าที่ตรวจสอบและอัปเดตสถานะ
            $initialStatus = $requiresScreening ? 'waiting' : 'confirmed';

            $insBooking = $pdo->prepare('
                INSERT INTO bookings (booking_code, user_id, service_id, schedule_id, booking_date, time_slot, queue_number, status, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $insBooking->execute([$bookingCode, $targetUserId, $serviceId, $scheduleId, $bookingDate, $timeSlotLabel, $queueNumber, $initialStatus, $notes ?: null]);
            $bookingId = (int)$pdo->lastInsertId();

            // บันทึกคัดกรองสุขภาพเบื้องต้น (ถ้าบริการกำหนด)
            if ($requiresScreening) {
                $chronic = trim((string)($_POST['chronic_diseases'] ?? ''));
                $precautions = trim((string)($_POST['allergies_or_precautions'] ?? ''));

                $result = 'pass';
                if ($hasFever || $hasHeart || $hasResp || $isPreg) {
                    $result = 'fail';
                } elseif ($hasHighBp || $hasDizz || $hasWound || $hasOther) {
                    $result = 'caution';
                }

                $insScreen = $pdo->prepare('
                    INSERT INTO health_screenings
                    (booking_id, user_id, has_fever, has_high_bp, has_heart_disease, has_respiratory_issue, has_dizziness, has_open_wound, is_pregnant, no_symptoms, has_other_symptom, other_symptom_detail, chronic_diseases, allergies_or_precautions, screening_result)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $insScreen->execute([
                    $bookingId, $targetUserId, $hasFever, $hasHighBp, $hasHeart, $hasResp, $hasDizz, $hasWound, $isPreg,
                    $noSymptoms, $hasOther, ($hasOther && $otherDetail !== '') ? $otherDetail : null,
                    $chronic ?: 'ไม่มี', $precautions ?: 'ไม่มี', $result
                ]);
            }

            if ($requiresScreening) {
                createNotification(
                    $pdo,
                    $targetUserId,
                    $bookingId,
                    'รับคำขอจองคิว ' . $bookingCode . ' (รอรับการจองคิว)',
                    sprintf(
                        'ส่งคำขอจองบริการ "%s" วันที่ %s เวลา %s (ลำดับคิวที่ %d) เรียบร้อยแล้ว สถานะปัจจุบัน: รอรับการจองคิว (รอเจ้าหน้าที่ตรวจสอบแบบคัดกรองและอัปเดตสถานะ)',
                        $svc['service_name'],
                        thaiDate($bookingDate, true),
                        $timeSlotLabel,
                        $queueNumber
                    )
                );
            } else {
                createNotification(
                    $pdo,
                    $targetUserId,
                    $bookingId,
                    'ยืนยันการจองคิว ' . $bookingCode,
                    sprintf(
                        'จองบริการ "%s" วันที่ %s เวลา %s (ลำดับคิวที่ %d) เรียบร้อยแล้ว',
                        $svc['service_name'],
                        thaiDate($bookingDate, true),
                        $timeSlotLabel,
                        $queueNumber
                    )
                );
            }

            $pdo->commit();
            if (($user['role'] ?? '') === 'user') {
                notifyActiveStaffAndAdmins(
                    $pdo,
                    $bookingId,
                    'รายการจองคิวใหม่ ' . $bookingCode,
                    sprintf(
                        '%s จองบริการ "%s" วันที่ %s เวลา %s (คิวที่ %d)',
                        $user['full_name'],
                        $svc['service_name'],
                        thaiDate($bookingDate, true),
                        $timeSlotLabel,
                        $queueNumber
                    )
                );
            }
            lineNotifyBookingEvent($pdo, $bookingId, 'booking_created', [
                'actor_user_id' => (int)$user['id'],
            ]);
            $stMeta = bookingStatusMeta($initialStatus);
            $redirectTarget = ($user['role'] === 'user')
                ? baseUrl('user/bookings.php')
                : baseUrl('staff/dashboard.php?date=' . urlencode($bookingDate) . '&focus_booking_id=' . $bookingId . '#booking-' . $bookingId);

            if ($isAjaxBooking) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok' => true,
                    'booking_id' => $bookingId,
                    'booking_code' => $bookingCode,
                    'queue_number' => $queueNumber,
                    'service_name' => (string)$svc['service_name'],
                    'category' => (string)$svc['category'],
                    'booking_date' => $bookingDate,
                    'booking_date_th' => thaiDate($bookingDate),
                    'time_slot' => $timeSlotLabel,
                    'status' => $initialStatus,
                    'status_label' => (string)$stMeta['label'],
                    'requires_screening' => $requiresScreening,
                    'title' => $requiresScreening ? 'ส่งคำขอจองคิวสำเร็จ' : 'จองคิวสำเร็จ',
                    'message' => $requiresScreening
                        ? 'บันทึกคำขอจองคิวเรียบร้อยแล้ว สถานะปัจจุบัน: รอรับการจองคิว (รอเจ้าหน้าที่ตรวจสอบและอัปเดตสถานะ)'
                        : 'บันทึกข้อมูลการจองคิวเรียบร้อยแล้ว สามารถตรวจสอบหลักฐานนัดหมายได้ในเมนูการจองของฉัน',
                    'redirect_url' => $redirectTarget,
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($requiresScreening) {
                setFlash('success', "ส่งคำขอจองคิวเรียบร้อย! รหัสการจอง {$bookingCode} (คิวที่ {$queueNumber}) สถานะ: รอรับการจองคิว — กรุณารอเจ้าหน้าที่ตรวจสอบและอัปเดตสถานะ");
            } else {
                setFlash('success', "จองคิวสำเร็จ! รหัสการจองของคุณคือ {$bookingCode} (คิวที่ {$queueNumber})");
            }
            if ($user['role'] === 'user') {
                redirect('user/bookings.php');
            }
            redirect('staff/dashboard.php?date=' . urlencode($bookingDate) . '&focus_booking_id=' . $bookingId . '#booking-' . $bookingId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }

    if ($isAjaxBooking && !empty($errors)) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'message' => implode("\n", $errors),
            'errors' => $errors,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$patientsList = [];
if (in_array($user['role'], ['staff', 'admin'], true)) {
    $patientsList = $pdo->query('SELECT id, full_name, phone FROM users WHERE role = \'user\' AND is_active = 1 ORDER BY full_name ASC')->fetchAll();
}

$pageTitle = 'จองคิวรับบริการ';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">จองคิวเข้ารับบริการ</h1>
        <p class="text-secondary mb-0">เลือกประเภทบริการ วัน เวลา และตรวจสอบรายละเอียดก่อนยืนยันการจอง</p>
    </div>
    <a href="<?= e(baseUrl('services.php')) ?>" class="btn btn-outline-sk">
        <i class="bi bi-info-circle me-1"></i>ดูรายละเอียดและตารางบริการทั้งหมด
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

<form method="post" id="bookingForm">
    <?= csrfField() ?>
    <div class="row g-4">
        <div class="col-lg-8">
            <?php if (!empty($patientsList)): ?>
                <div class="card-sk p-4 mb-4 border-warning animate-in">
                    <label for="targetUserSelect" class="form-label text-navy">
                        <i class="bi bi-person-badge me-1 text-gold"></i>จองคิวให้ผู้รับบริการ (สำหรับเจ้าหน้าที่)
                    </label>
                    <select name="target_user_id" id="targetUserSelect" class="form-select">
                        <?php foreach ($patientsList as $p): ?>
                            <option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?> (<?= e($p['phone']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <!-- ขั้นตอนที่ 1: เลือกบริการและวันที่ -->
            <div class="card-sk p-4 mb-4 animate-in">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <h2 class="h5 fw-bold text-navy mb-0 d-flex align-items-center gap-2">
                        <span class="badge bg-navy font-mono">1</span>
                        <span>เลือกประเภทบริการและวันที่เข้ารับบริการ</span>
                    </h2>
                    <small class="text-secondary">คลิกเลือกบริการที่ต้องการ (แต่ละบริการแสดงวันเปิดให้เห็นชัดเจน)</small>
                </div>

                <!-- Visual Service Picker: การ์ดเลือกบริการพร้อมวันเปิดให้บริการจริง -->
                <div class="mb-3">
                    <label class="form-label mb-2">ประเภทบริการ <span class="text-danger">*</span></label>
                    <select name="service_id" id="serviceSelect" class="d-none" required>
                        <option value="">-- ยังไม่ได้เลือกบริการ --</option>
                        <?php foreach ($services as $svc):
                            $svcPhotoUrl = serviceImageUrl((int)$svc['id'], $svc['image_path'] ?? null);
                            $svcIcon3dUrl = serviceIconUrl((int)$svc['id'], $svc['icon_image_path'] ?? null);
                        ?>
                            <option
                                value="<?= (int)$svc['id'] ?>"
                                data-name="<?= e($svc['service_name']) ?>"
                                data-cat="<?= e($svc['category']) ?>"
                                data-duration="<?= (int)$svc['duration_minutes'] ?>"
                                data-note="<?= e($svc['schedule_note'] ?? '') ?>"
                                data-screening="<?= (int)$svc['requires_screening'] ?>"
                                data-photo="<?= e($svcPhotoUrl ?? '') ?>"
                                data-icon-img="<?= e($svcIcon3dUrl ?? '') ?>"
                                <?= (int)$svc['id'] === $preServiceId ? 'selected' : '' ?>>
                                [<?= e($svc['category']) ?>] <?= e($svc['service_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <div class="sk-svc-picker-grid" id="servicePickerGrid" role="radiogroup" aria-label="เลือกประเภทบริการ">
                        <?php
                        $shortDayNames = [1 => 'จ.', 2 => 'อ.', 3 => 'พ.', 4 => 'พฤ.', 5 => 'ศ.'];
                        $totalSvcCount = count($services);
                        foreach ($services as $sIdx => $svc):
                            $sid = (int)$svc['id'];
                            $isSel = ($sid === $preServiceId);
                            $svcIcon3dUrl = serviceIconUrl($sid, $svc['icon_image_path'] ?? null);
                            $openDaysArr = $serviceOpenDaysMap[$sid] ?? [];
                            $openSummary = formatServiceOpenDaysSummary($openDaysArr);
                            $isFullSpan = ($totalSvcCount % 2 === 1 && $sIdx === $totalSvcCount - 1 && count($openDaysArr) >= 5);
                        ?>
                            <button type="button"
                                    class="sk-svc-picker-card js-svc-picker-card <?= $isSel ? 'is-selected' : '' ?> <?= $isFullSpan ? 'is-full-span' : '' ?>"
                                    data-service-id="<?= $sid ?>"
                                    role="radio"
                                    aria-checked="<?= $isSel ? 'true' : 'false' ?>"
                                    title="คลิกเพื่อเลือกบริการ หรือคลิกซ้ำเพื่อยกเลิก">
                                <i class="bi bi-check-circle-fill sk-svc-picker-check" aria-hidden="true"></i>
                                <div class="service-icon-box service-icon-box-3d" style="width:46px;height:46px;">
                                    <?php if ($svcIcon3dUrl): ?>
                                        <img src="<?= e($svcIcon3dUrl) ?>" alt="" class="service-icon-img">
                                    <?php else: ?>
                                        <i class="bi <?= e($svc['icon_class'] ?: 'bi-heart-pulse') ?> text-navy"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="sk-svc-picker-body">
                                    <div class="sk-svc-picker-title mb-1"><?= e($svc['service_name']) ?></div>
                                    <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
                                        <span class="badge <?= e(categoryBadgeClass((string)$svc['category'])) ?>" style="font-size:0.68rem;">
                                            <?= e($svc['category']) ?>
                                        </span>
                                        <span class="badge bg-light text-secondary border font-mono" style="font-size:0.68rem;">
                                            <?= (int)$svc['duration_minutes'] ?> นาที
                                        </span>
                                        <?php if ((int)$svc['requires_screening'] === 1): ?>
                                            <span class="badge bg-gold-soft text-gold-dark" style="font-size:0.68rem;">ต้องคัดกรอง</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-1">
                                        <span class="sk-svc-day-pill">
                                            <i class="bi bi-calendar-week"></i><?= e($openSummary) ?>
                                        </span>
                                        <span class="sk-svc-day-dots" title="วันเปิดให้บริการ (สีเขียว = เปิด)">
                                            <?php foreach ($shortDayNames as $dNum => $dLabel): ?>
                                                <span class="sk-svc-day-dot <?= in_array($dNum, $openDaysArr, true) ? 'is-open' : '' ?>"><?= e($dLabel) ?></span>
                                            <?php endforeach; ?>
                                        </span>
                                    </div>
                                </div>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="small text-navy mt-2 fw-medium" id="serviceScheduleNote"></div>
                </div>

                <div class="pt-3 mt-1 border-top">
                    <div class="row g-3 align-items-end mb-3">
                        <div class="col-md-6">
                            <label for="dateInput" class="form-label">วันที่ต้องการรับบริการ <span class="text-danger">*</span></label>
                            <div class="input-group input-group-lg">
                                <input type="date" name="booking_date" id="dateInput" min="<?= e(date('Y-m-d')) ?>" value="<?= e($preDate) ?>" class="form-control" required>
                                <button type="button" class="btn btn-outline-secondary" id="clearDateBtn" title="ล้างวันที่ที่เลือก">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="small text-secondary pb-2">
                                <i class="bi bi-hand-index-thumb text-gold me-1"></i>
                                เลือกวันที่จากช่องปฏิทินด้านซ้าย หรือคลิกปุ่มวันที่เปิดจองด้านล่าง (คลิกซ้ำที่วันที่หรือบริการเดิมเพื่อยกเลิกได้)
                            </div>
                        </div>
                    </div>

                    <div id="openDaysGuideBox" class="sk-open-days-box d-none">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <div class="small fw-semibold text-navy">
                                <i class="bi bi-calendar2-check-fill text-gold me-1"></i>
                                วันเปิดจองที่แนะนำ: <span id="openDaysSummaryText" class="text-primary">-</span>
                            </div>
                            <small class="text-secondary">คลิกปุ่มวันที่เพื่อเลือก (คลิกซ้ำเพื่อยกเลิก)</small>
                        </div>
                        <div id="quickDateChips" class="sk-quick-date-grid"></div>
                    </div>
                </div>
            </div>

            <!-- ขั้นตอนที่ 2: เลือกรอบเวลาว่าง -->
            <div class="card-sk p-4 mb-4 animate-in stagger-1">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <h2 class="h5 fw-bold text-navy mb-0 d-flex align-items-center gap-2">
                        <span class="badge bg-navy font-mono">2</span>
                        <span>เลือกรอบเวลาว่าง</span>
                    </h2>
                    <div class="d-flex gap-2 align-items-center">
                        <span id="dailyQuotaBadge" class="badge bg-gold-soft text-gold-dark border border-warning-subtle px-3 py-2 d-none"></span>
                        <span id="dayInfoBadge" class="badge bg-navy-soft text-navy px-3 py-2"></span>
                    </div>
                </div>
                <input type="hidden" name="schedule_id" id="scheduleIdInput" required>
                <div id="slotsContainer" class="row g-3">
                    <div class="col-sm-6"><div class="skeleton-box"></div></div>
                    <div class="col-sm-6"><div class="skeleton-box"></div></div>
                </div>
            </div>

            <!-- ขั้นตอนที่ 3: แบบสอบถามคัดกรองสุขภาพเบื้องต้น -->
            <div class="card-sk p-4 mb-4 border-warning d-none animate-in" id="screeningCard">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                    <h2 class="h5 fw-bold text-gold-dark mb-0 d-flex align-items-center gap-2">
                        <span class="badge bg-gold font-mono">3</span>
                        <span>แบบสอบถามคัดกรองสุขภาพเบื้องต้น (จำเป็น)</span>
                    </h2>
                    <span id="screeningStatusBadge" class="badge bg-red-soft text-red border border-danger-subtle">
                        <i class="bi bi-exclamation-circle me-1"></i>กรุณาเลือกอย่างน้อย 1 ข้อ
                    </span>
                </div>
                <p class="small text-secondary mb-3">
                    เพื่อความปลอดภัยของผู้รับบริการ กรุณาตอบแบบสอบถามอย่างน้อย 1 ตัวเลือก (หรือเลือก <strong>ไม่มีอาการป่วย</strong>) ก่อนกดยืนยันการจองคิว
                </p>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <div class="form-check sk-check-option p-3 border border-success-subtle rounded-3 ps-5 bg-green-soft h-100">
                            <input class="form-check-input js-screening-chk" type="checkbox" name="no_symptoms" id="chkNoSymptoms" value="1">
                            <label class="form-check-label small fw-semibold text-green" for="chkNoSymptoms">ไม่มีอาการป่วย (สุขภาพปกติดี)</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check sk-check-option p-3 border rounded-3 ps-5 bg-light h-100">
                            <input class="form-check-input js-screening-chk js-symptom-chk" type="checkbox" name="has_fever" id="chkFever" value="1">
                            <label class="form-check-label small" for="chkFever">มีไข้ ตัวร้อน หรือเพิ่งหายป่วย (38°C ขึ้นไป)</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check sk-check-option p-3 border rounded-3 ps-5 bg-light h-100">
                            <input class="form-check-input js-screening-chk js-symptom-chk" type="checkbox" name="has_high_bp" id="chkHighBp" value="1">
                            <label class="form-check-label small" for="chkHighBp">มีความดันโลหิตสูง (&gt; 140/90 mmHg)</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check sk-check-option p-3 border rounded-3 ps-5 bg-light h-100">
                            <input class="form-check-input js-screening-chk js-symptom-chk" type="checkbox" name="has_heart_disease" id="chkHeart" value="1">
                            <label class="form-check-label small" for="chkHeart">มีประวัติโรคหัวใจ หรือเจ็บแน่นหน้าอก</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check sk-check-option p-3 border rounded-3 ps-5 bg-light h-100">
                            <input class="form-check-input js-screening-chk js-symptom-chk" type="checkbox" name="has_respiratory_issue" id="chkResp" value="1">
                            <label class="form-check-label small" for="chkResp">หอบหืด เหนื่อยหอบ หายใจลำบาก</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check sk-check-option p-3 border rounded-3 ps-5 bg-light h-100">
                            <input class="form-check-input js-screening-chk js-symptom-chk" type="checkbox" name="has_dizziness" id="chkDizz" value="1">
                            <label class="form-check-label small" for="chkDizz">มีอาการหน้ามืด วิงเวียนศีรษะ อ่อนเพลีย</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check sk-check-option p-3 border rounded-3 ps-5 bg-light h-100">
                            <input class="form-check-input js-screening-chk js-symptom-chk" type="checkbox" name="has_open_wound" id="chkWound" value="1">
                            <label class="form-check-label small" for="chkWound">มีบาดแผลเปิด หรือผิวหนังอักเสบติดเชื้อ</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check sk-check-option p-3 border rounded-3 ps-5 bg-light h-100">
                            <input class="form-check-input js-screening-chk js-symptom-chk" type="checkbox" name="is_pregnant" id="chkPreg" value="1">
                            <label class="form-check-label small" for="chkPreg">อยู่ระหว่างตั้งครรภ์ หรือมีประจำเดือน</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check sk-check-option p-3 border rounded-3 ps-5 bg-light">
                            <input class="form-check-input js-screening-chk js-symptom-chk" type="checkbox" name="has_other_symptom" id="chkOtherSymptom" value="1">
                            <label class="form-check-label small fw-medium" for="chkOtherSymptom">อื่นๆ (โปรดระบุอาการหรือข้อควรระวัง)</label>
                            <div id="otherSymptomDetailWrap" class="mt-2 d-none">
                                <input type="text"
                                       name="other_symptom_detail"
                                       id="otherSymptomDetailInput"
                                       class="form-control form-control-sm"
                                       placeholder="กรุณาระบุอาการป่วยหรือข้อควรระวังอื่นๆ...">
                                <div id="otherSymptomHint" class="small text-danger mt-1 d-none">กรุณาระบุรายละเอียดในช่อง "อื่นๆ" เพื่อดำเนินการจองคิว</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="chronicInput" class="form-label">โรคประจำตัว</label>
                        <input type="text" id="chronicInput" name="chronic_diseases" class="form-control" value="<?= e($user['underlying_disease'] ?? '') ?>" placeholder="ระบุโรคประจำตัว (ถ้าไม่มีใส่ ไม่มี)">
                    </div>
                    <div class="col-md-6">
                        <label for="allergyInput" class="form-label">ประวัติแพ้สมุนไพร / ข้อควรระวังเพิ่มเติม</label>
                        <input type="text" id="allergyInput" name="allergies_or_precautions" class="form-control" placeholder="ระบุอาการแพ้หรือข้อควรระวัง (ถ้ามี)">
                    </div>
                </div>
            </div>

            <!-- หมายเหตุเพิ่มเติม -->
            <div class="card-sk p-4 animate-in stagger-2">
                <label for="notesInput" class="form-label">อาการเบื้องต้น / หมายเหตุถึงเจ้าหน้าที่ (ถ้ามี)</label>
                <textarea id="notesInput" name="notes" rows="2" class="form-control" placeholder="เช่น ปวดเมื่อยบริเวณบ่าไหล่, ต้องการผู้ดูแลช่วยพยุง"></textarea>
            </div>
        </div>

        <!-- สรุปและยืนยันการจอง -->
        <div class="col-lg-4 animate-in stagger-2">
            <div class="card-sk p-4 sticky-top" style="top: 88px; border-top: 4px solid var(--sk-navy);">
                <h2 class="h5 fw-bold text-navy mb-3 d-flex align-items-center gap-2">
                    <i class="bi bi-receipt-cutoff text-gold"></i>
                    <span>ตรวจสอบรายละเอียดก่อนยืนยัน</span>
                </h2>
                <!-- รูปภาพประกอบบริการที่เลือก -->
                <div id="summaryServicePhotoWrap" class="service-photo-wrap mb-3 d-none" style="height:165px;min-height:165px;max-height:165px;">
                    <img id="summaryServicePhotoImg" src="" alt="ภาพประกอบบริการ" class="service-photo-img">
                </div>
                <div class="bg-light rounded-3 p-3 mb-3 small border">
                    <div class="mb-2 pb-2 border-bottom">
                        <span class="text-secondary d-block">ผู้รับบริการ:</span>
                        <strong class="fs-6 text-navy"><?= e($user['full_name']) ?></strong>
                    </div>
                    <div class="mb-2 pb-2 border-bottom">
                        <span class="text-secondary d-block">บริการที่เลือก:</span>
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <img id="summaryServiceIconImg" src="" alt="" class="d-none rounded-2 border bg-white p-1" style="width:32px;height:32px;object-fit:contain;flex-shrink:0;">
                            <div class="min-w-0">
                                <strong id="summaryService" class="text-navy d-block">-</strong>
                                <div class="text-secondary" id="summaryCategory"></div>
                            </div>
                        </div>
                    </div>
                    <div class="mb-2 pb-2 border-bottom">
                        <span class="text-secondary d-block">วันที่รับบริการ:</span>
                        <strong id="summaryDate">-</strong>
                    </div>
                    <div class="mb-1">
                        <span class="text-secondary d-block">รอบเวลา:</span>
                        <strong id="summarySlot" class="text-navy font-mono">ยังไม่ได้เลือกรอบเวลา</strong>
                    </div>
                    <div id="summaryScreenRow" class="d-none mt-2 pt-2 border-top">
                        <span class="badge bg-gold-soft text-gold-dark border border-warning-subtle d-inline-flex align-items-center gap-1 mb-1">
                            <i class="bi bi-clipboard2-check"></i>ต้องกรอกแบบคัดกรองสุขภาพเบื้องต้น
                        </span>
                        <div class="text-secondary" style="font-size:0.78rem;">
                            หลังส่งคำขอ ระบบจะขึ้นสถานะ <strong>"รอรับการจองคิว"</strong> เพื่อให้เจ้าหน้าที่ตรวจสอบและอัปเดตสถานะ
                        </div>
                    </div>
                </div>

                <div id="submitGuardHint" class="small text-danger text-center mb-2 d-none"></div>
                <button type="submit" id="submitBookingBtn" class="btn btn-sk btn-lg w-100" disabled>
                    <i class="bi bi-check2-circle me-2"></i>ยืนยันการจองคิว
                </button>
                <div class="small text-secondary text-center mt-2">
                    สามารถยกเลิกหรือตรวจสอบหลักฐานการจองได้ในเมนู "การจองของฉัน"
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Modal แสดง Animation สถานะการบันทึกการจองคิว (Loading -> Checkmark / Error Cross) -->
<div id="bookingStatusOverlay" class="sk-booking-status-backdrop no-print" role="dialog" aria-modal="true" aria-labelledby="bsmTitle">
    <div class="sk-booking-status-dialog">
        <div class="sk-status-visual" id="bsmVisual">
            <div class="sk-spinner-ring"></div>
        </div>
        <h3 class="h5 fw-bold text-navy mb-2" id="bsmTitle">กำลังบันทึกข้อมูลการจอง...</h3>
        <p class="small text-secondary mb-3" id="bsmSubtitle">กรุณารอสักครู่ ระบบกำลังตรวจสอบคิวว่างและบันทึกข้อมูลลงฐานข้อมูล</p>
        <div id="bsmDetailsBox" class="sk-booking-summary-box small mb-3 d-none"></div>
        <div id="bsmActions" class="d-none">
            <button type="button" id="bsmOkBtn" class="btn btn-sk px-5 fw-semibold d-none">
                <i class="bi bi-check2 me-1"></i>ตกลง
            </button>
            <button type="button" id="bsmRetryBtn" class="btn btn-outline-danger px-4 fw-semibold d-none">
                <i class="bi bi-arrow-repeat me-1"></i>ลองใหม่
            </button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const serviceSelect = document.getElementById('serviceSelect');
    const dateInput = document.getElementById('dateInput');
    const slotsContainer = document.getElementById('slotsContainer');
    const scheduleIdInput = document.getElementById('scheduleIdInput');
    const screeningCard = document.getElementById('screeningCard');
    const submitBtn = document.getElementById('submitBookingBtn');
    const dayInfoBadge = document.getElementById('dayInfoBadge');
    const dailyQuotaBadge = document.getElementById('dailyQuotaBadge');
    const serviceScheduleNote = document.getElementById('serviceScheduleNote');
    const openDaysGuideBox = document.getElementById('openDaysGuideBox');
    const openDaysSummaryText = document.getElementById('openDaysSummaryText');
    const quickDateChips = document.getElementById('quickDateChips');

    const summaryService = document.getElementById('summaryService');
    const summaryCategory = document.getElementById('summaryCategory');
    const summaryServicePhotoWrap = document.getElementById('summaryServicePhotoWrap');
    const summaryServicePhotoImg = document.getElementById('summaryServicePhotoImg');
    const summaryServiceIconImg = document.getElementById('summaryServiceIconImg');
    const summaryDate = document.getElementById('summaryDate');
    const summarySlot = document.getElementById('summarySlot');
    const summaryScreenRow = document.getElementById('summaryScreenRow');
    const submitGuardHint = document.getElementById('submitGuardHint');
    const screeningStatusBadge = document.getElementById('screeningStatusBadge');
    const chkNoSymptoms = document.getElementById('chkNoSymptoms');
    const chkOtherSymptom = document.getElementById('chkOtherSymptom');
    const otherSymptomDetailWrap = document.getElementById('otherSymptomDetailWrap');
    const otherSymptomDetailInput = document.getElementById('otherSymptomDetailInput');
    const otherSymptomHint = document.getElementById('otherSymptomHint');
    const screeningChecks = Array.from(document.querySelectorAll('.js-screening-chk'));
    const symptomChecks = Array.from(document.querySelectorAll('.js-symptom-chk'));

    const apiSlotsUrl = <?= json_encode(baseUrl('api/slots.php')) ?>;
    let initialScheduleId = <?= (int)$preScheduleId ?>;

    function isScreeningRequired() {
        const opt = serviceSelect.options[serviceSelect.selectedIndex];
        return Boolean(serviceSelect.value && opt && opt.dataset.screening === '1');
    }

    function validateScreening() {
        if (!isScreeningRequired()) {
            return { valid: true, message: '' };
        }
        const anyChecked = screeningChecks.some(chk => chk.checked);
        const otherChecked = chkOtherSymptom && chkOtherSymptom.checked;
        const otherText = (otherSymptomDetailInput?.value || '').trim();

        if (otherSymptomDetailWrap) {
            otherSymptomDetailWrap.classList.toggle('d-none', !otherChecked);
        }
        if (otherSymptomDetailInput) {
            otherSymptomDetailInput.required = otherChecked;
        }
        if (otherSymptomHint) {
            otherSymptomHint.classList.toggle('d-none', !(otherChecked && otherText === ''));
        }

        if (!anyChecked) {
            if (screeningStatusBadge) {
                screeningStatusBadge.className = 'badge bg-red-soft text-red border border-danger-subtle';
                screeningStatusBadge.innerHTML = '<i class="bi bi-exclamation-circle me-1"></i>กรุณาเลือกอย่างน้อย 1 ข้อ';
            }
            return { valid: false, message: 'กรุณากรอกแบบสอบถามคัดกรองสุขภาพเบื้องต้นอย่างน้อย 1 ตัวเลือก (หรือเลือก "ไม่มีอาการป่วย")' };
        }
        if (otherChecked && otherText === '') {
            if (screeningStatusBadge) {
                screeningStatusBadge.className = 'badge bg-red-soft text-red border border-danger-subtle';
                screeningStatusBadge.innerHTML = '<i class="bi bi-pencil-square me-1"></i>กรุณาระบุอาการในช่อง "อื่นๆ"';
            }
            return { valid: false, message: 'กรุณาระบุรายละเอียดอาการในช่อง "อื่นๆ" ก่อนกดจองคิว' };
        }
        if (screeningStatusBadge) {
            screeningStatusBadge.className = 'badge bg-green-soft text-green border border-success-subtle';
            screeningStatusBadge.innerHTML = '<i class="bi bi-check-circle me-1"></i>กรอกแบบคัดกรองเรียบร้อยแล้ว';
        }
        return { valid: true, message: '' };
    }

    function updateSubmitState() {
        const hasService = Boolean(serviceSelect.value && Number(serviceSelect.value) > 0);
        const hasSlot = Boolean(scheduleIdInput.value && Number(scheduleIdInput.value) > 0);
        const screenState = validateScreening();
        const canSubmit = hasService && hasSlot && screenState.valid;
        submitBtn.disabled = !canSubmit;

        if (submitGuardHint) {
            if (hasService && hasSlot && !screenState.valid) {
                submitGuardHint.textContent = screenState.message;
                submitGuardHint.classList.remove('d-none');
            } else {
                submitGuardHint.textContent = '';
                submitGuardHint.classList.add('d-none');
            }
        }
    }

    chkNoSymptoms?.addEventListener('change', () => {
        if (chkNoSymptoms.checked) {
            symptomChecks.forEach(chk => { chk.checked = false; });
            if (otherSymptomDetailInput) otherSymptomDetailInput.value = '';
        }
        updateSubmitState();
    });

    symptomChecks.forEach(chk => {
        chk.addEventListener('change', () => {
            if (chk.checked && chkNoSymptoms) {
                chkNoSymptoms.checked = false;
            }
            updateSubmitState();
        });
    });

    otherSymptomDetailInput?.addEventListener('input', updateSubmitState);

    function formatOpenDaysText(names) {
        if (!names || names.length === 0) return 'ยังไม่กำหนดวันเปิดให้บริการ';
        if (names.length === 5 && names[0] === 'จันทร์' && names[4] === 'ศุกร์') {
            return 'ทุกวันจันทร์ - วันศุกร์';
        }
        return names.map(n => 'วัน' + n).join(', ');
    }

    function jumpToDate(targetDate) {
        if (!targetDate) return;
        if (dateInput.value === targetDate) {
            dateInput.value = '';
        } else {
            dateInput.value = targetDate;
        }
        loadSlots();
    }

    function buildDateChipButton(d, currentDate) {
        const btn = document.createElement('button');
        btn.type = 'button';
        const isExpired = Boolean(d.is_expired);
        const isSelected = !isExpired && currentDate !== '' && d.date === currentDate;
        const todayTag = d.is_today ? ' (วันนี้)' : '';

        if (isExpired) {
            btn.className = 'btn btn-sm btn-outline-secondary opacity-75 d-inline-flex align-items-center gap-1';
            btn.disabled = true;
            btn.style.cursor = 'not-allowed';
            btn.title = 'รอบบริการของวันนี้เลยเวลาที่เปิดจองแล้ว';
            btn.innerHTML = `<i class="bi bi-clock-history"></i><span>วัน${d.day_name} ${d.thai_date_short}${todayTag}</span><span class="badge bg-secondary-subtle text-secondary ms-1">หมดเวลาจอง</span>`;
            return btn;
        }

        if (isSelected) {
            btn.className = 'btn btn-sm btn-sk d-inline-flex align-items-center gap-1';
            btn.title = 'คลิกซ้ำเพื่อยกเลิกการเลือกวันที่นี้';
        } else if (d.is_full) {
            btn.className = 'btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1';
        } else {
            btn.className = 'btn btn-sm btn-outline-sk d-inline-flex align-items-center gap-1';
        }
        const remBadge = d.is_full
            ? '<span class="badge bg-red-soft text-red ms-1">เต็ม</span>'
            : `<span class="badge ${isSelected ? 'bg-navy text-white' : 'bg-green-soft text-green'} ms-1">ว่าง ${d.remaining}</span>`;
        btn.innerHTML = `<i class="bi bi-calendar-event"></i><span>วัน${d.day_name} ${d.thai_date_short}${todayTag}</span>${remBadge}`;
        btn.addEventListener('click', () => jumpToDate(d.date));
        return btn;
    }

    function renderOpenDaysGuide(data, currentDate) {
        const names = data.open_day_names || [];
        const upcoming = data.upcoming_dates || [];
        if (names.length === 0 && upcoming.length === 0) {
            openDaysGuideBox.classList.add('d-none');
            quickDateChips.innerHTML = '';
            return;
        }
        openDaysGuideBox.classList.remove('d-none');
        openDaysSummaryText.textContent = formatOpenDaysText(names);
        quickDateChips.innerHTML = '';
        upcoming.forEach(d => {
            quickDateChips.appendChild(buildDateChipButton(d, currentDate));
        });
    }

    function updateSummaryService() {
        const hasService = Boolean(serviceSelect.value && Number(serviceSelect.value) > 0);
        const opt = hasService ? serviceSelect.options[serviceSelect.selectedIndex] : null;
        if (!hasService || !opt) {
            summaryService.textContent = 'ยังไม่ได้เลือกบริการ';
            summaryCategory.textContent = 'กรุณาเลือกประเภทบริการด้านซ้าย';
            if (summaryServicePhotoWrap && summaryServicePhotoImg) {
                summaryServicePhotoImg.src = '';
                summaryServicePhotoWrap.classList.add('d-none');
            }
            if (summaryServiceIconImg) {
                summaryServiceIconImg.src = '';
                summaryServiceIconImg.classList.add('d-none');
            }
            serviceScheduleNote.innerHTML = '';
            screeningCard.classList.add('d-none');
            summaryScreenRow.classList.add('d-none');
            updateSubmitState();
            return;
        }
        summaryService.textContent = opt.dataset.name || '-';
        summaryCategory.textContent = (opt.dataset.cat || '') + ' (' + (opt.dataset.duration || '') + ' นาที)';
        const photoUrl = (opt.dataset.photo || '').trim();
        if (summaryServicePhotoWrap && summaryServicePhotoImg) {
            if (photoUrl !== '') {
                summaryServicePhotoImg.src = photoUrl;
                summaryServicePhotoImg.alt = opt.dataset.name || 'ภาพประกอบบริการ';
                summaryServicePhotoWrap.classList.remove('d-none');
            } else {
                summaryServicePhotoImg.src = '';
                summaryServicePhotoWrap.classList.add('d-none');
            }
        }
        const iconUrl = (opt.dataset.iconImg || '').trim();
        if (summaryServiceIconImg) {
            if (iconUrl !== '') {
                summaryServiceIconImg.src = iconUrl;
                summaryServiceIconImg.alt = opt.dataset.name || '';
                summaryServiceIconImg.classList.remove('d-none');
            } else {
                summaryServiceIconImg.src = '';
                summaryServiceIconImg.classList.add('d-none');
            }
        }
        serviceScheduleNote.innerHTML = opt.dataset.note
            ? `<i class="bi bi-info-circle me-1 text-gold"></i>เกณฑ์ตาราง: ${opt.dataset.note}`
            : '';
        const needScreen = opt.dataset.screening === '1';
        screeningCard.classList.toggle('d-none', !needScreen);
        summaryScreenRow.classList.toggle('d-none', !needScreen);
        updateSubmitState();
    }

    async function loadSlots() {
        updateSummaryService();
        scheduleIdInput.value = '';
        updateSubmitState();
        summarySlot.textContent = 'ยังไม่ได้เลือกรอบเวลา';
        dailyQuotaBadge.classList.add('d-none');
        slotsContainer.innerHTML = '<div class="col-sm-6"><div class="skeleton-box"></div></div><div class="col-sm-6"><div class="skeleton-box"></div></div>';

        const serviceId = serviceSelect.value;
        const dateVal = dateInput.value;
        if (!serviceId) {
            openDaysGuideBox.classList.add('d-none');
            quickDateChips.innerHTML = '';
            dayInfoBadge.textContent = 'รอเลือกบริการ';
            if (!dateVal) {
                summaryDate.textContent = 'ยังไม่ได้เลือกวันที่';
            }
            slotsContainer.innerHTML = `
                <div class="col-12">
                    <div class="empty-state py-4 px-3">
                        <div class="empty-state-icon"><i class="bi bi-grid-1x2"></i></div>
                        <div class="fw-bold text-navy mb-1">กรุณาเลือกประเภทบริการด้านบนก่อน</div>
                        <p class="small text-secondary mb-0">คลิกเลือกบริการที่ต้องการจากกล่องบริการด้านบน เพื่อแสดงวันเปิดจองและรอบเวลาว่าง</p>
                    </div>
                </div>`;
            return;
        }

        if (!dateVal) {
            summaryDate.textContent = 'ยังไม่ได้เลือกวันที่';
            dayInfoBadge.textContent = 'ยังไม่ได้เลือกวันที่';
            try {
                const guideDate = <?= json_encode(date('Y-m-d')) ?>;
                const resGuide = await fetch(`${apiSlotsUrl}?service_id=${encodeURIComponent(serviceId)}&date=${encodeURIComponent(guideDate)}`);
                const guideData = await resGuide.json();
                if (guideData && guideData.ok) {
                    renderOpenDaysGuide(guideData, '');
                }
            } catch (e) {}
            slotsContainer.innerHTML = `
                <div class="col-12">
                    <div class="empty-state py-4 px-3">
                        <div class="empty-state-icon"><i class="bi bi-calendar2-week"></i></div>
                        <div class="fw-bold text-navy mb-1">กรุณาเลือกวันที่ที่ต้องการรับบริการ</div>
                        <p class="small text-secondary mb-0">เลือกวันที่จากช่องปฏิทินหรือปุ่มวันที่เปิดจองด้านบน เพื่อแสดงรอบเวลาที่เปิดรับ</p>
                    </div>
                </div>`;
            return;
        }

        try {
            const res = await fetch(`${apiSlotsUrl}?service_id=${encodeURIComponent(serviceId)}&date=${encodeURIComponent(dateVal)}`);
            const data = await res.json();

            if (!data.ok) {
                slotsContainer.innerHTML = `<div class="col-12"><div class="alert bg-red-soft text-red border-0 mb-0 small">${data.message}</div></div>`;
                return;
            }
            if (data.is_past) {
                dayInfoBadge.textContent = 'วันที่ผ่านมาแล้ว';
                slotsContainer.innerHTML = `<div class="col-12"><div class="alert bg-gold-soft text-gold-dark border-0 mb-0 small">${data.message}</div></div>`;
                return;
            }

            summaryDate.textContent = `${data.thai_date} (วัน${data.day_name})`;
            dayInfoBadge.textContent = `วัน${data.day_name} - ${data.thai_date}`;
            renderOpenDaysGuide(data, dateVal);

            if (data.service && data.service.daily_limit !== null) {
                dailyQuotaBadge.classList.remove('d-none');
                dailyQuotaBadge.textContent = `โควตาวันนี้: เหลือ ${data.service.daily_remaining}/${data.service.daily_limit} ท่าน`;
            }

            if (!data.slots || data.slots.length === 0) {
                const openText = formatOpenDaysText(data.open_day_names || []);
                const upcoming = data.upcoming_dates || [];
                const nextAvail = upcoming.find(d => !d.is_full && !d.is_expired) || upcoming.find(d => !d.is_expired) || null;

                slotsContainer.innerHTML = `
                    <div class="col-12">
                        <div class="empty-state py-4 px-3">
                            <div class="empty-state-icon"><i class="bi bi-calendar-x"></i></div>
                            <div class="fw-bold text-navy mb-1">บริการนี้ไม่เปิดให้บริการในวัน${data.day_name}</div>
                            <p class="small text-secondary mb-3">
                                บริการ <strong class="text-navy">${data.service?.name || ''}</strong> เปิดให้บริการเฉพาะ
                                <strong class="text-primary">${openText}</strong>
                            </p>
                            <div id="emptyStateJumpWrap" class="d-flex flex-column align-items-center gap-2"></div>
                        </div>
                    </div>`;

                const jumpWrap = document.getElementById('emptyStateJumpWrap');
                if (jumpWrap && nextAvail) {
                    const primaryJump = document.createElement('button');
                    primaryJump.type = 'button';
                    primaryJump.className = 'btn btn-sk px-4';
                    primaryJump.innerHTML = `<i class="bi bi-arrow-right-circle-fill me-2"></i>ไปวันที่เปิดใกล้สุด: วัน${nextAvail.day_name}ที่ ${nextAvail.thai_date_full}`;
                    primaryJump.addEventListener('click', () => jumpToDate(nextAvail.date));
                    jumpWrap.appendChild(primaryJump);

                    if (upcoming.length > 1) {
                        const subLabel = document.createElement('div');
                        subLabel.className = 'small text-secondary mt-2';
                        subLabel.textContent = 'หรือเลือกวันเปิดให้บริการรอบถัดไป:';
                        jumpWrap.appendChild(subLabel);

                        const row = document.createElement('div');
                        row.className = 'd-flex flex-wrap justify-content-center gap-2';
                        upcoming.forEach(d => row.appendChild(buildDateChipButton(d, dateVal)));
                        jumpWrap.appendChild(row);
                    }
                }
                return;
            }

            slotsContainer.innerHTML = '';
            if (data.all_past_slots) {
                const upcoming = data.upcoming_dates || [];
                const nextAvail = upcoming.find(d => !d.is_full && !d.is_expired) || upcoming.find(d => !d.is_expired) || null;
                const noticeCol = document.createElement('div');
                noticeCol.className = 'col-12';
                noticeCol.innerHTML = `
                    <div class="alert bg-gold-soft text-gold-dark border border-warning-subtle rounded-3 mb-1 small d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <i class="bi bi-clock-history me-1"></i>
                            <strong>รอบบริการของวันนี้หมดเวลาจองแล้ว</strong> — กรุณาเลือกวันเปิดจองถัดไปแทน
                        </div>
                        <span id="pastDayJumpSlot"></span>
                    </div>
                `;
                slotsContainer.appendChild(noticeCol);
                const jumpSlot = noticeCol.querySelector('#pastDayJumpSlot');
                if (jumpSlot && nextAvail) {
                    const jumpBtn = document.createElement('button');
                    jumpBtn.type = 'button';
                    jumpBtn.className = 'btn btn-sm btn-sk';
                    jumpBtn.innerHTML = `<i class="bi bi-arrow-right-circle me-1"></i>ไปวัน${nextAvail.day_name}ที่ ${nextAvail.thai_date_short}`;
                    jumpBtn.addEventListener('click', () => jumpToDate(nextAvail.date));
                    jumpSlot.appendChild(jumpBtn);
                }
            }

            data.slots.forEach(slot => {
                const col = document.createElement('div');
                col.className = 'col-sm-6';

                const isPastSlot = Boolean(slot.is_past_slot);
                const isUnavailable = Boolean(slot.is_full || isPastSlot);
                const badgeClass = isPastSlot
                    ? 'bg-secondary-subtle text-secondary'
                    : (slot.is_full ? 'bg-red-soft text-red' : 'bg-green-soft text-green');
                const badgeText = isPastSlot
                    ? 'หมดเวลาจองแล้ว'
                    : (slot.is_full ? 'เต็มแล้ว' : `ว่าง ${slot.remaining} ที่`);
                const subText = isPastSlot
                    ? 'เลยเวลาเริ่มให้บริการของวันนี้แล้ว ไม่สามารถจองย้อนหลังได้'
                    : `จองในรอบนี้แล้ว ${slot.booked_count} ท่าน (รับสูงสุด ${slot.max_capacity} ท่าน/รอบ)`;

                const card = document.createElement('div');
                card.className = 'slot-option ' + (isUnavailable ? 'slot-full' : '');
                card.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold font-mono text-navy"><i class="bi bi-clock me-1 text-gold"></i>${slot.label}</span>
                        <span class="badge ${badgeClass} font-mono">${badgeText}</span>
                    </div>
                    <small class="text-secondary">${subText}</small>
                `;

                if (!isUnavailable) {
                    card.title = 'คลิกเพื่อเลือกรอบเวลานี้ หรือคลิกซ้ำเพื่อยกเลิก';
                    const selectThisSlot = () => {
                        if (card.classList.contains('selected')) {
                            card.classList.remove('selected');
                            scheduleIdInput.value = '';
                            summarySlot.textContent = 'ยังไม่ได้เลือกรอบเวลา';
                            updateSubmitState();
                            return;
                        }
                        document.querySelectorAll('.slot-option').forEach(el => el.classList.remove('selected'));
                        card.classList.add('selected');
                        scheduleIdInput.value = slot.schedule_id;
                        summarySlot.textContent = slot.label;
                        updateSubmitState();
                    };
                    card.addEventListener('click', selectThisSlot);
                    if (initialScheduleId > 0 && Number(slot.schedule_id) === initialScheduleId) {
                        selectThisSlot();
                        initialScheduleId = 0;
                    }
                }

                col.appendChild(card);
                slotsContainer.appendChild(col);
            });
        } catch (err) {
            slotsContainer.innerHTML = '<div class="col-12"><div class="alert bg-red-soft text-red border-0 mb-0 small">เกิดข้อผิดพลาดในการโหลดรอบเวลา</div></div>';
        }
    }

    const servicePickerCards = Array.from(document.querySelectorAll('.js-svc-picker-card'));
    servicePickerCards.forEach(card => {
        card.addEventListener('click', () => {
            const sid = card.dataset.serviceId || '';
            if (!sid) return;
            const willDeselect = (serviceSelect.value === sid && card.classList.contains('is-selected'));
            serviceSelect.value = willDeselect ? '' : sid;
            servicePickerCards.forEach(c => {
                const match = !willDeselect && (c === card);
                c.classList.toggle('is-selected', match);
                c.setAttribute('aria-checked', match ? 'true' : 'false');
            });
            loadSlots();
        });
    });

    document.getElementById('clearDateBtn')?.addEventListener('click', () => {
        dateInput.value = '';
        loadSlots();
    });

    serviceSelect.addEventListener('change', loadSlots);
    dateInput.addEventListener('change', loadSlots);
    loadSlots();

    // จัดการส่งฟอร์มจองคิวด้วย Fetch + Animated Confirmation Modal (ไม่หน่วงเวลาหลอก ตรวจผลจากเซิร์ฟเวอร์จริง)
    const bookingForm = document.getElementById('bookingForm');
    const bsmOverlay = document.getElementById('bookingStatusOverlay');
    const bsmVisual = document.getElementById('bsmVisual');
    const bsmTitle = document.getElementById('bsmTitle');
    const bsmSubtitle = document.getElementById('bsmSubtitle');
    const bsmDetailsBox = document.getElementById('bsmDetailsBox');
    const bsmActions = document.getElementById('bsmActions');
    const bsmOkBtn = document.getElementById('bsmOkBtn');
    const bsmRetryBtn = document.getElementById('bsmRetryBtn');

    let isSubmittingBooking = false;
    let pendingRedirectUrl = '';

    function escText(str) {
        const div = document.createElement('div');
        div.textContent = String(str ?? '');
        return div.innerHTML;
    }

    function openStatusLoading() {
        bsmVisual.innerHTML = '<div class="sk-spinner-ring" aria-label="กำลังโหลด"></div>';
        bsmTitle.className = 'h5 fw-bold text-navy mb-2';
        bsmTitle.textContent = 'กำลังบันทึกข้อมูลการจอง...';
        bsmSubtitle.className = 'small text-secondary mb-3';
        bsmSubtitle.textContent = 'กรุณารอสักครู่ ระบบกำลังตรวจสอบคิวว่างและบันทึกข้อมูลลงฐานข้อมูล';
        bsmDetailsBox.classList.add('d-none');
        bsmDetailsBox.innerHTML = '';
        bsmActions.classList.add('d-none');
        bsmOkBtn.classList.add('d-none');
        bsmRetryBtn.classList.add('d-none');
        bsmOverlay.classList.add('is-open');
    }

    function showStatusSuccess(data) {
        pendingRedirectUrl = data.redirect_url || '';
        bsmVisual.innerHTML = `
            <svg class="sk-checkmark-svg" viewBox="0 0 56 56" role="img" aria-label="จองคิวสำเร็จ">
                <circle class="sk-checkmark-circle" cx="28" cy="28" r="25"></circle>
                <path class="sk-checkmark-tick" d="M16 29.5 L24.5 37.5 L40.5 19.5"></path>
            </svg>
        `;
        bsmTitle.className = 'h4 fw-bold text-success mb-2';
        bsmTitle.textContent = data.title || 'จองคิวสำเร็จ';
        bsmSubtitle.className = 'small text-secondary mb-3';
        bsmSubtitle.textContent = data.message || 'บันทึกข้อมูลการจองคิวเรียบร้อยแล้ว';

        const statusBadgeCls = data.status === 'waiting'
            ? 'bg-gold-soft text-gold-dark border border-warning-subtle'
            : 'bg-green-soft text-green border border-success-subtle';

        bsmDetailsBox.innerHTML = `
            <div class="d-flex justify-content-between gap-2 mb-2 pb-2 border-bottom">
                <span class="text-secondary">รหัสการจอง</span>
                <strong class="font-mono text-navy">${escText(data.booking_code)}</strong>
            </div>
            <div class="d-flex justify-content-between gap-2 mb-2 pb-2 border-bottom">
                <span class="text-secondary">หมายเลขคิว</span>
                <strong class="badge bg-navy text-white font-mono">คิวที่ ${escText(data.queue_number)}</strong>
            </div>
            <div class="d-flex justify-content-between gap-2 mb-2 pb-2 border-bottom">
                <span class="text-secondary">บริการ</span>
                <strong class="text-navy text-end">${escText(data.service_name)}</strong>
            </div>
            <div class="d-flex justify-content-between gap-2 mb-2 pb-2 border-bottom">
                <span class="text-secondary">วันที่</span>
                <strong class="text-navy">${escText(data.booking_date_th)}</strong>
            </div>
            <div class="d-flex justify-content-between gap-2 mb-2 pb-2 border-bottom">
                <span class="text-secondary">เวลา</span>
                <strong class="font-mono text-navy">${escText(data.time_slot)}</strong>
            </div>
            <div class="d-flex justify-content-between align-items-center gap-2">
                <span class="text-secondary">สถานะ</span>
                <span class="badge ${statusBadgeCls}">${escText(data.status_label)}</span>
            </div>
        `;
        bsmDetailsBox.classList.remove('d-none');
        bsmActions.classList.remove('d-none');
        bsmOkBtn.classList.remove('d-none');
        bsmRetryBtn.classList.add('d-none');
    }

    function showStatusError(errMsg) {
        bsmVisual.innerHTML = `
            <svg class="sk-error-svg" viewBox="0 0 56 56" role="img" aria-label="จองคิวไม่สำเร็จ">
                <circle class="sk-error-circle" cx="28" cy="28" r="25"></circle>
                <path class="sk-error-line" d="M19 19 L37 37"></path>
                <path class="sk-error-line" d="M37 19 L19 37"></path>
            </svg>
        `;
        bsmTitle.className = 'h4 fw-bold text-danger mb-2';
        bsmTitle.textContent = 'ไม่สามารถจองคิวได้';
        bsmSubtitle.className = 'small text-secondary mb-3';
        bsmSubtitle.textContent = 'กรุณาตรวจสอบรายละเอียดด้านล่างแล้วลองใหม่อีกครั้ง';

        bsmDetailsBox.innerHTML = `<div class="text-danger fw-medium text-center" style="white-space:pre-line;">${escText(errMsg || 'เกิดข้อผิดพลาดในการบันทึกข้อมูลการจอง')}</div>`;
        bsmDetailsBox.classList.remove('d-none');
        bsmActions.classList.remove('d-none');
        bsmOkBtn.classList.add('d-none');
        bsmRetryBtn.classList.remove('d-none');
    }

    bsmOkBtn?.addEventListener('click', () => {
        bsmOverlay.classList.remove('is-open');
        if (pendingRedirectUrl) {
            window.location.href = pendingRedirectUrl;
        }
    });

    bsmRetryBtn?.addEventListener('click', () => {
        bsmOverlay.classList.remove('is-open');
        isSubmittingBooking = false;
        updateSubmitState();
        loadSlots();
    });

    bookingForm?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (isSubmittingBooking) {
            return;
        }

        const hasService = Boolean(serviceSelect.value && Number(serviceSelect.value) > 0);
        if (!hasService) {
            showStatusError('กรุณาเลือกประเภทบริการที่ต้องการจองก่อนกดยืนยัน');
            bsmOverlay.classList.add('is-open');
            return;
        }
        const hasSlot = Boolean(scheduleIdInput.value && Number(scheduleIdInput.value) > 0);
        if (!hasSlot) {
            showStatusError('กรุณาเลือกรอบเวลาที่ต้องการจองก่อนกดยืนยัน');
            bsmOverlay.classList.add('is-open');
            return;
        }
        const screenState = validateScreening();
        if (!screenState.valid) {
            showStatusError(screenState.message);
            bsmOverlay.classList.add('is-open');
            return;
        }

        isSubmittingBooking = true;
        submitBtn.disabled = true;
        openStatusLoading();

        try {
            const fd = new FormData(bookingForm);
            fd.append('ajax', '1');

            const res = await fetch(bookingForm.getAttribute('action') || window.location.href, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            let payload = null;
            try {
                payload = await res.json();
            } catch (parseErr) {
                throw new Error('เซิร์ฟเวอร์ตอบกลับไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง');
            }

            if (res.ok && payload && payload.ok === true) {
                showStatusSuccess(payload);
            } else {
                const msg = (payload && payload.message) ? payload.message : 'ไม่สามารถบันทึกข้อมูลการจองได้ กรุณาลองใหม่อีกครั้ง';
                showStatusError(msg);
            }
        } catch (err) {
            showStatusError(err?.message || 'ไม่สามารถเชื่อมต่อกับเซิร์ฟเวอร์ได้ กรุณาตรวจสอบอินเทอร์เน็ตแล้วลองใหม่');
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
