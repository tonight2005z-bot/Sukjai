<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if (!$user || !in_array($user['role'], ['staff', 'admin', 'executive'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'คุณไม่มีสิทธิ์เข้าถึงปฏิทินนัดหมายผู้รับบริการ'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = getPDO();
autoCancelNoShowBookings($pdo);

/**
 * ตรวจสอบว่าบริการนี้เป็นกิจกรรมฟิตเนส (ออกกำลังกาย/กายภาพด้วยตนเอง) หรือไม่
 */
function isFitnessService(array $service): bool
{
    if ((int)$service['service_id'] === 1) {
        return true;
    }
    return $service['category'] === 'ห้องเครื่องออกกำลังกาย'
        && (str_contains($service['service_name'], 'ฟิตเนส') || str_contains($service['service_name'], 'ออกกำลังกาย'));
}

/**
 * ตรวจสอบเงื่อนไขการย้ายนัดหมาย (Drag & Drop) อย่างเข้มงวดตามวันให้บริการจริงของศูนย์ฯ
 */
function evaluateBookingMove(PDO $pdo, int $bookingId, string $targetDate, string $targetHourRaw): array
{
    $stmt = $pdo->prepare('
        SELECT b.*, s.service_name, s.category, s.daily_limit, s.daily_group, s.schedule_note,
               u.full_name AS patient_name
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        JOIN users u ON u.id = b.user_id
        WHERE b.id = ?
        LIMIT 1
    ');
    $stmt->execute([$bookingId]);
    $bk = $stmt->fetch();

    if (!$bk) {
        return ['valid' => false, 'reason' => 'ไม่พบรายการนัดหมายที่ต้องการย้าย'];
    }
    if (in_array($bk['status'], ['completed', 'cancelled'], true)) {
        return ['valid' => false, 'reason' => 'ไม่สามารถย้ายรายการที่รับบริการเสร็จสิ้นหรือยกเลิกแล้วได้'];
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate) || strtotime($targetDate) === false) {
        return ['valid' => false, 'reason' => 'วันที่ปลายทางไม่ถูกต้อง'];
    }

    if ($targetHourRaw === 'lunch' || $targetHourRaw === '12') {
        return ['valid' => false, 'reason' => 'ไม่สามารถวางรายการในช่วงเวลา 12:00 - 13:00 น. ได้ เนื่องจากเป็นช่วงพักกลางวันของศูนย์ฯ'];
    }

    if ($targetDate !== $bk['booking_date'] && $targetDate < date('Y-m-d')) {
        return ['valid' => false, 'reason' => 'ไม่สามารถย้ายนัดหมายไปยังวันที่ผ่านมาแล้วได้'];
    }

    $targetTs = strtotime($targetDate);
    $targetDow = (int)date('N', $targetTs); // 1=จันทร์ .. 7=อาทิตย์
    $sourceDow = (int)date('N', strtotime($bk['booking_date']));

    if ($targetDow >= 6) {
        return ['valid' => false, 'reason' => 'ศูนย์ฟื้นฟูสุขภาพปิดให้บริการในวันเสาร์และวันอาทิตย์ ไม่อนุญาตให้ย้ายนัดหมายไปวันหยุด'];
    }

    $isFitness = isFitnessService($bk);

    // ตรวจสอบเงื่อนไขวันให้บริการตามประเภทบริการ
    if (!$isFitness) {
        if ($targetDow !== $sourceDow) {
            $serviceRuleHint = $bk['schedule_note'] ? " ({$bk['schedule_note']})" : '';
            return [
                'valid' => false,
                'reason' => sprintf(
                    'ห้ามลาก "%s" ข้ามจากวัน%s ไปยังวัน%s%s — สามารถเปลี่ยนช่วงเวลาในวัน%sเดิม หรือย้ายไปวัน%sในสัปดาห์อื่นได้เท่านั้น',
                    $bk['service_name'],
                    thaiDayName($sourceDow),
                    thaiDayName($targetDow),
                    $serviceRuleHint,
                    thaiDayName($sourceDow),
                    thaiDayName($sourceDow)
                ),
            ];
        }
    }

    // แปลงชั่วโมงเป้าหมาย
    $sourceStartHour = 9;
    if (preg_match('/^(\d{1,2}):\d{2}/', trim($bk['time_slot']), $m)) {
        $sourceStartHour = (int)$m[1];
    }

    if ($targetHourRaw === 'same_time') {
        $hourInt = $sourceStartHour;
    } else {
        $hourInt = (int)$targetHourRaw;
    }

    if ($hourInt === 12) {
        return ['valid' => false, 'reason' => 'ไม่สามารถวางรายการในช่วงพักกลางวัน 12:00 - 13:00 น. ได้'];
    }
    if (!in_array($hourInt, [9, 10, 11, 13, 14, 15], true)) {
        return ['valid' => false, 'reason' => 'ช่วงเวลาที่เลือกอยู่นอกเวลาเปิดให้บริการของศูนย์ฯ (09:00 - 16:00 น.)'];
    }

    // ค้นหารอบเวลาเปิดให้บริการจริงจาก service_schedules
    $schedStmt = $pdo->prepare('
        SELECT *
        FROM service_schedules
        WHERE service_id = ? AND day_of_week = ? AND is_active = 1
        ORDER BY start_time ASC
    ');
    $schedStmt->execute([(int)$bk['service_id'], $targetDow]);
    $daySchedules = $schedStmt->fetchAll();

    if (empty($daySchedules)) {
        return [
            'valid' => false,
            'reason' => sprintf('"%s" ไม่เปิดให้บริการในวัน%s ตามตารางของศูนย์ฯ', $bk['service_name'], thaiDayName($targetDow)),
        ];
    }

    $matchedSchedule = null;
    foreach ($daySchedules as $sc) {
        $sHour = (int)substr($sc['start_time'], 0, 2);
        $eHour = (int)substr($sc['end_time'], 0, 2);
        $eMin = (int)substr($sc['end_time'], 3, 2);
        $effectiveEndHour = $eMin > 0 ? $eHour + 1 : $eHour;
        if ($hourInt >= $sHour && $hourInt < $effectiveEndHour) {
            $matchedSchedule = $sc;
            break;
        }
    }

    if (!$matchedSchedule) {
        return [
            'valid' => false,
            'reason' => sprintf(
                '"%s" ไม่เปิดให้บริการในช่วงเวลา %02d:00 - %02d:00 น. ของวัน%s (เช่น ช่วงบ่ายปิดให้บริการ)',
                $bk['service_name'],
                $hourInt,
                $hourInt + 1,
                thaiDayName($targetDow)
            ),
        ];
    }

    // กำหนดข้อความช่วงเวลาใหม่:
    // - ถ้าย้ายข้ามสัปดาห์ด้วยแถบด่วน (same_time) และรอบรองรับ ให้คงช่วงเวลาเดิมหรือใช้ช่วงเวลาของตาราง
    // - ถ้าย้ายไปยังช่องเวลา 09:00/10:00/11:00/13:00/14:00/15:00 ให้บันทึกช่วง 1 ชั่วโมงตามช่องที่วางเพื่อให้แสดงผลในช่องเวลาใหม่ได้จริง
    $schedStartH = (int)substr($matchedSchedule['start_time'], 0, 2);
    $schedEndH = (int)substr($matchedSchedule['end_time'], 0, 2);
    $isMultiHourBlock = ($schedEndH - $schedStartH) > 1;

    if ($targetHourRaw === 'same_time') {
        $newTimeLabel = $bk['time_slot'];
    } elseif ($isMultiHourBlock) {
        $newTimeLabel = sprintf('%02d:00 - %02d:00 น.', $hourInt, $hourInt + 1);
    } else {
        $newTimeLabel = substr($matchedSchedule['start_time'], 0, 5) . ' - ' . substr($matchedSchedule['end_time'], 0, 5) . ' น.';
    }

    // หากเป็นวันเดิมและช่วงเวลาเดิม (ไม่มีการเปลี่ยนแปลง)
    if ($targetDate === $bk['booking_date'] && $newTimeLabel === $bk['time_slot']) {
        return ['valid' => false, 'reason' => 'รายการนัดหมายนี้อยู่ในวันและช่วงเวลาดังกล่าวอยู่แล้ว'];
    }

    // ตรวจสอบจำนวนผู้จองในรอบเวลาปลายทาง
    $slotCap = $isFitness ? min(3, (int)$matchedSchedule['max_capacity']) : (int)$matchedSchedule['max_capacity'];
    $cntStmt = $pdo->prepare('
        SELECT COUNT(*)
        FROM bookings
        WHERE schedule_id = ? AND booking_date = ? AND status <> \'cancelled\' AND id <> ?
    ');
    $cntStmt->execute([(int)$matchedSchedule['id'], $targetDate, $bookingId]);
    $slotBooked = (int)$cntStmt->fetchColumn();

    if ($slotBooked >= $slotCap) {
        return [
            'valid' => false,
            'reason' => sprintf(
                'ไม่สามารถย้ายได้: รอบเวลา %s วันที่ %s มีผู้รับบริการเต็มจำนวนแล้ว (%d/%d ท่าน)',
                $newTimeLabel,
                thaiDate($targetDate, true),
                $slotBooked,
                $slotCap
            ),
        ];
    }

    // ตรวจสอบโควตาจำกัดต่อวัน (กรณีย้ายไปวันอื่น)
    if ($targetDate !== $bk['booking_date'] && $bk['daily_limit'] !== null) {
        $dailyLimit = (int)$bk['daily_limit'];
        if (!empty($bk['daily_group'])) {
            $dStmt = $pdo->prepare('
                SELECT COUNT(*)
                FROM bookings b
                JOIN services s ON s.id = b.service_id
                WHERE b.booking_date = ? AND s.daily_group = ? AND b.status <> \'cancelled\' AND b.id <> ?
            ');
            $dStmt->execute([$targetDate, $bk['daily_group'], $bookingId]);
        } else {
            $dStmt = $pdo->prepare('
                SELECT COUNT(*)
                FROM bookings
                WHERE booking_date = ? AND service_id = ? AND status <> \'cancelled\' AND id <> ?
            ');
            $dStmt->execute([$targetDate, (int)$bk['service_id'], $bookingId]);
        }
        $dailyBooked = (int)$dStmt->fetchColumn();
        if ($dailyBooked >= $dailyLimit) {
            return [
                'valid' => false,
                'reason' => sprintf(
                    'ไม่สามารถย้ายได้: วันที่ %s มีผู้รับบริการครบโควตาสูงสุดประจำวัน (%d/%d ท่าน) แล้ว',
                    thaiDate($targetDate, true),
                    $dailyBooked,
                    $dailyLimit
                ),
            ];
        }
    }

    // ป้องกันการซ้ำซ้อนของผู้รับบริการคนเดียวกันในวันและช่วงเวลาเดียวกัน
    $dupStmt = $pdo->prepare('
        SELECT id FROM bookings
        WHERE user_id = ? AND booking_date = ? AND time_slot = ? AND status <> \'cancelled\' AND id <> ?
        LIMIT 1
    ');
    $dupStmt->execute([(int)$bk['user_id'], $targetDate, $newTimeLabel, $bookingId]);
    if ($dupStmt->fetch()) {
        return [
            'valid' => false,
            'reason' => sprintf(
                'ผู้รับบริการ "%s" มีนัดหมายในรอบเวลา %s วันที่ %s อยู่แล้ว',
                $bk['patient_name'],
                $newTimeLabel,
                thaiDate($targetDate, true)
            ),
        ];
    }

    return [
        'valid' => true,
        'booking' => $bk,
        'schedule' => $matchedSchedule,
        'target_date' => $targetDate,
        'new_time_slot' => $newTimeLabel,
        'slot_booked' => $slotBooked,
        'slot_capacity' => $slotCap,
        'new_queue_number' => $slotBooked + 1,
        'preview' => [
            'booking_id' => (int)$bk['id'],
            'booking_code' => $bk['booking_code'],
            'patient_name' => $bk['patient_name'],
            'service_name' => $bk['service_name'],
            'is_fitness' => $isFitness,
            'old_date' => $bk['booking_date'],
            'old_date_text' => 'วัน' . thaiDayName($sourceDow) . 'ที่ ' . thaiDate($bk['booking_date'], true),
            'old_time_slot' => $bk['time_slot'],
            'new_date' => $targetDate,
            'new_date_text' => 'วัน' . thaiDayName($targetDow) . 'ที่ ' . thaiDate($targetDate, true),
            'new_time_slot' => $newTimeLabel,
            'slot_remaining' => $slotCap - $slotBooked,
            'slot_capacity' => $slotCap,
        ],
    ];
}

// POST: อัปเดตสถานะ หรือ ตรวจสอบ/บันทึกการลากวางนัดหมาย (Drag & Drop)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!in_array($user['role'], ['staff', 'admin'], true)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'เฉพาะเจ้าหน้าที่และผู้ดูแลระบบเท่านั้นที่สามารถแก้ไขนัดหมายได้'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'รหัสความปลอดภัยไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'update_status') {
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $newStatus = (string)($_POST['status'] ?? '');
        $allowed = ['confirmed', 'waiting', 'in_progress', 'completed', 'cancelled'];
        if ($bookingId <= 0 || !in_array($newStatus, $allowed, true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'ข้อมูลสถานะไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $bStmt = $pdo->prepare('SELECT b.*, s.service_name FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.id = ?');
        $bStmt->execute([$bookingId]);
        $bk = $bStmt->fetch();
        if (!$bk) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'ไม่พบรายการจอง'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $oldStatus = (string)$bk['status'];
        $upd = $pdo->prepare('UPDATE bookings SET status = ? WHERE id = ?');
        $upd->execute([$newStatus, $bookingId]);
        $meta = bookingStatusMeta($newStatus);
        createNotification(
            $pdo,
            (int)$bk['user_id'],
            $bookingId,
            'อัปเดตสถานะคิว ' . $bk['booking_code'],
            'บริการ "' . $bk['service_name'] . '" เปลี่ยนสถานะเป็น: ' . $meta['label']
        );
        if ($newStatus !== $oldStatus) {
            $lineEvent = ($newStatus === 'cancelled') ? 'booking_cancelled' : 'status_updated';
            lineNotifyBookingEvent($pdo, $bookingId, $lineEvent, [
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'actor_user_id' => (int)$actor['id'],
            ]);
        }

        echo json_encode(['ok' => true, 'status' => $newStatus, 'status_label' => $meta['label']], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'validate_move' || $action === 'move_booking') {
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $targetDate = trim((string)($_POST['target_date'] ?? ''));
        $targetHour = trim((string)($_POST['target_hour'] ?? ''));

        if ($action === 'validate_move') {
            $eval = evaluateBookingMove($pdo, $bookingId, $targetDate, $targetHour);
            if (!$eval['valid']) {
                echo json_encode(['ok' => false, 'valid' => false, 'message' => $eval['reason']], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode(['ok' => true, 'valid' => true, 'preview' => $eval['preview']], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // action === 'move_booking': บันทึกลงฐานข้อมูลจริงภายใต้ Transaction
        try {
            $pdo->beginTransaction();
            $eval = evaluateBookingMove($pdo, $bookingId, $targetDate, $targetHour);
            if (!$eval['valid']) {
                $pdo->rollBack();
                echo json_encode(['ok' => false, 'message' => $eval['reason']], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $bk = $eval['booking'];
            $sched = $eval['schedule'];

            // ล็อกแถวตารางบริการปลายทางก่อนอัปเดตจริง
            $lockStmt = $pdo->prepare('SELECT id FROM service_schedules WHERE id = ? FOR UPDATE');
            $lockStmt->execute([(int)$sched['id']]);

            $upd = $pdo->prepare('
                UPDATE bookings
                SET booking_date = ?, schedule_id = ?, time_slot = ?, queue_number = ?
                WHERE id = ?
            ');
            $upd->execute([
                $eval['target_date'],
                (int)$sched['id'],
                $eval['new_time_slot'],
                $eval['new_queue_number'],
                $bookingId,
            ]);

            createNotification(
                $pdo,
                (int)$bk['user_id'],
                $bookingId,
                'แจ้งเปลี่ยนแปลงเวลานัดหมาย ' . $bk['booking_code'],
                sprintf(
                    'เจ้าหน้าที่เลื่อนนัดบริการ "%s" เป็น %s เวลา %s (คิวที่ %d)',
                    $bk['service_name'],
                    thaiDate($eval['target_date'], true),
                    $eval['new_time_slot'],
                    $eval['new_queue_number']
                )
            );

            $pdo->commit();
            lineNotifyBookingEvent($pdo, $bookingId, 'status_updated', [
                'old_status' => 'rescheduled',
                'new_status' => (string)$bk['status'],
                'actor_user_id' => (int)$actor['id'],
            ]);
            echo json_encode([
                'ok' => true,
                'message' => 'ย้ายรายการนัดหมาย ' . $bk['booking_code'] . ' เรียบร้อยแล้ว',
                'preview' => $eval['preview'],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    echo json_encode(['ok' => false, 'message' => 'คำสั่งไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
    exit;
}

// GET: ดึงข้อมูลปฏิทินนัดหมายจากฐานข้อมูลจริง (รองรับ day / week / 2weeks)
$rawView = (string)($_GET['view'] ?? 'week');
$view = in_array($rawView, ['day', 'week', '2weeks'], true) ? $rawView : 'week';
$date = trim((string)($_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
    $date = date('Y-m-d');
}
$serviceId = (int)($_GET['service_id'] ?? 0);
$query = trim((string)($_GET['q'] ?? ''));

$ts = strtotime($date);
$today = date('Y-m-d');
$weeks = [];

if ($view === 'day') {
    $startDate = $date;
    $endDate = $date;
    $dow = (int)date('N', $ts);
    $weeks[] = [
        'label' => 'วันที่ ' . thaiDate($date),
        'columns' => [[
            'date' => $date,
            'day_of_week' => $dow,
            'day_name' => 'วัน' . thaiDayName($dow),
            'short_date' => thaiDate($date, true),
            'is_today' => $date === $today,
            'is_weekend' => $dow >= 6,
        ]],
    ];
} else {
    $dow = (int)date('N', $ts); // 1=Mon .. 7=Sun
    $mondayTs = strtotime('-' . ($dow - 1) . ' days', $ts);
    $weekCount = $view === '2weeks' ? 2 : 1;
    $startDate = date('Y-m-d', $mondayTs);
    $endDate = date('Y-m-d', strtotime('+' . ($weekCount * 7 - 1) . ' days', $mondayTs));

    for ($w = 0; $w < $weekCount; $w++) {
        $cols = [];
        $wStartTs = strtotime('+' . ($w * 7) . ' days', $mondayTs);
        $wEndTs = strtotime('+6 days', $wStartTs);
        for ($i = 0; $i < 7; $i++) {
            $colTs = strtotime("+{$i} days", $wStartTs);
            $colDate = date('Y-m-d', $colTs);
            $colDow = (int)date('N', $colTs);
            $cols[] = [
                'date' => $colDate,
                'day_of_week' => $colDow,
                'day_name' => thaiDayName($colDow),
                'short_date' => thaiDate($colDate, true),
                'is_today' => $colDate === $today,
                'is_weekend' => $colDow >= 6,
            ];
        }
        $weeks[] = [
            'label' => ($w === 0 ? 'สัปดาห์นี้: ' : 'สัปดาห์ถัดไป: ')
                . thaiDate(date('Y-m-d', $wStartTs), true) . ' - ' . thaiDate(date('Y-m-d', $wEndTs), true),
            'columns' => $cols,
        ];
    }
}

$where = ['b.booking_date BETWEEN ? AND ?'];
$params = [$startDate, $endDate];

if ($serviceId > 0) {
    $where[] = 'b.service_id = ?';
    $params[] = $serviceId;
}
if ($query !== '') {
    $where[] = '(u.full_name LIKE ? OR b.booking_code LIKE ?)';
    $like = "%{$query}%";
    $params[] = $like;
    $params[] = $like;
}

$sql = '
    SELECT b.id, b.booking_code, b.user_id, b.service_id, b.schedule_id, b.booking_date, b.time_slot, b.queue_number, b.status, b.notes, b.cancel_reason,
           s.service_name, s.category, s.requires_screening, s.daily_limit, s.schedule_note,
           u.full_name AS patient_name, u.age AS patient_age, u.phone AS patient_phone, u.underlying_disease AS patient_disease,
           hs.id AS screening_id, hs.screening_result, hs.blood_pressure, hs.temperature,
           sr.id AS record_id
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    JOIN users u ON u.id = b.user_id
    LEFT JOIN health_screenings hs ON hs.booking_id = b.id
    LEFT JOIN service_records sr ON sr.booking_id = b.id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY b.booking_date ASC, b.time_slot ASC, b.queue_number ASC, b.id ASC
';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$statusLabelsShort = [
    'confirmed' => 'ยืนยันแล้ว',
    'waiting' => 'รอรับการจองคิว',
    'in_progress' => 'กำลังรับบริการ',
    'completed' => 'เสร็จสิ้น',
    'cancelled' => 'ยกเลิก',
];

$summary = ['total' => 0, 'confirmed' => 0, 'waiting' => 0, 'in_progress' => 0, 'completed' => 0, 'cancelled' => 0];
$bookings = [];
$hasOtherHour = false;

foreach ($rows as $row) {
    $st = $row['status'];
    $summary['total']++;
    if (isset($summary[$st])) {
        $summary[$st]++;
    }

    $startHour = 9;
    if (preg_match('/^(\d{1,2}):\d{2}/', trim($row['time_slot']), $m)) {
        $startHour = (int)$m[1];
    }
    if (!in_array($startHour, [9, 10, 11, 13, 14, 15], true)) {
        $hasOtherHour = true;
    }

    $scLabel = null;
    if (!empty($row['screening_result'])) {
        $scLabel = ($st === 'waiting')
            ? 'กำลังคัดกรอง'
            : screeningResultMeta($row['screening_result'])['label'];
    }

    $dowOfBooking = (int)date('N', strtotime($row['booking_date']));
    $isAutoCancelled = ($st === 'cancelled' && str_starts_with(trim((string)($row['cancel_reason'] ?? '')), 'ยกเลิกอัตโนมัติ'));
    $bookings[] = [
        'id' => (int)$row['id'],
        'booking_code' => $row['booking_code'],
        'booking_date' => $row['booking_date'],
        'day_of_week' => $dowOfBooking,
        'thai_date' => thaiDate($row['booking_date']),
        'time_slot' => $row['time_slot'],
        'start_hour' => $startHour,
        'queue_number' => (int)$row['queue_number'],
        'status' => $st,
        'status_label' => $isAutoCancelled ? 'ยกเลิกอัตโนมัติ' : ($statusLabelsShort[$st] ?? $st),
        'notes' => $row['notes'] ?? '',
        'cancel_reason' => $row['cancel_reason'] ?? '',
        'service_id' => (int)$row['service_id'],
        'schedule_id' => $row['schedule_id'] !== null ? (int)$row['schedule_id'] : null,
        'service_name' => $row['service_name'],
        'category' => $row['category'],
        'is_fitness' => isFitnessService($row),
        'requires_screening' => (int)$row['requires_screening'] === 1,
        'patient_id' => (int)$row['user_id'],
        'patient_name' => $row['patient_name'],
        'patient_age' => $row['patient_age'] !== null ? (int)$row['patient_age'] : null,
        'patient_phone' => $row['patient_phone'],
        'patient_disease' => $row['patient_disease'] ?? '',
        'screening_result' => $row['screening_result'] ?? '',
        'screening_label' => $scLabel,
        'blood_pressure' => $row['blood_pressure'] ?? '',
        'temperature' => $row['temperature'] !== null ? (string)$row['temperature'] : '',
        'has_record' => !empty($row['record_id']),
    ];
}

$timeRows = [
    ['key' => '9', 'label' => '09:00 - 10:00 น.', 'sub' => 'ช่วงเช้า (รวมรอบ 09:00-12:00)'],
    ['key' => '10', 'label' => '10:00 - 11:00 น.', 'sub' => ''],
    ['key' => '11', 'label' => '11:00 - 12:00 น.', 'sub' => ''],
    ['key' => 'lunch', 'label' => '12:00 - 13:00 น.', 'is_lunch' => true],
    ['key' => '13', 'label' => '13:00 - 14:00 น.', 'sub' => 'ช่วงบ่าย (รวมรอบ 13:00-16:00)'],
    ['key' => '14', 'label' => '14:00 - 15:00 น.', 'sub' => ''],
    ['key' => '15', 'label' => '15:00 - 16:00 น.', 'sub' => ''],
];
if ($hasOtherHour) {
    $timeRows[] = ['key' => 'other', 'label' => 'ช่วงเวลาอื่นๆ', 'sub' => ''];
}

$rangeLabel = $view === 'day'
    ? thaiDate($startDate) . ' (' . thaiDayName((int)date('N', $ts)) . ')'
    : thaiDate($startDate, true) . ' - ' . thaiDate($endDate, true);

echo json_encode([
    'ok' => true,
    'view' => $view,
    'date' => $date,
    'range_label' => $rangeLabel,
    'weeks' => $weeks,
    'time_rows' => $timeRows,
    'bookings' => $bookings,
    'summary' => $summary,
], JSON_UNESCAPED_UNICODE);
