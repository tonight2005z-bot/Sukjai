<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';

header('Content-Type: application/json; charset=utf-8');

$serviceId = (int)($_GET['service_id'] ?? 0);
$date = trim((string)($_GET['date'] ?? ''));

if ($serviceId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['ok' => false, 'message' => 'ข้อมูลไม่ถูกต้อง', 'slots' => []]);
    exit;
}

$ts = strtotime($date);
if ($ts === false) {
    echo json_encode(['ok' => false, 'message' => 'วันที่ไม่ถูกต้อง', 'slots' => []]);
    exit;
}

if ($date < date('Y-m-d')) {
    echo json_encode(['ok' => true, 'is_past' => true, 'message' => 'ไม่สามารถจองย้อนหลังได้', 'slots' => []]);
    exit;
}

$pdo = getPDO();
autoCancelNoShowBookings($pdo);
$currentUser = currentUser();
$isStaffOrAdmin = $currentUser && in_array((string)($currentUser['role'] ?? ''), ['staff', 'admin'], true);
$svcStmt = $pdo->prepare('SELECT id, service_name, requires_screening, duration_minutes, daily_limit, daily_group, schedule_note FROM services WHERE id = ? AND is_active = 1');
$svcStmt->execute([$serviceId]);
$service = $svcStmt->fetch();
if (!$service) {
    echo json_encode(['ok' => false, 'message' => 'ไม่พบบริการที่เลือก', 'slots' => []]);
    exit;
}

// โหลดวันเปิดให้บริการจริงของบริการนี้ และคำนวณวันที่เปิดจองถัดไป (สูงสุด 6 วัน)
$openDaysStmt = $pdo->prepare('
    SELECT DISTINCT day_of_week
    FROM service_schedules
    WHERE service_id = ? AND is_active = 1
    ORDER BY day_of_week ASC
');
$openDaysStmt->execute([$serviceId]);
$openDays = array_map('intval', $openDaysStmt->fetchAll(PDO::FETCH_COLUMN));
$openDayNames = array_map('thaiDayName', $openDays);

// รวมความจุสูงสุดต่อวันของแต่ละ day_of_week
$dayCapStmt = $pdo->prepare('
    SELECT day_of_week, COALESCE(SUM(max_capacity), 0) AS sum_cap
    FROM service_schedules
    WHERE service_id = ? AND is_active = 1
    GROUP BY day_of_week
');
$dayCapStmt->execute([$serviceId]);
$dayCapMap = [];
foreach ($dayCapStmt->fetchAll() as $dc) {
    $dayCapMap[(int)$dc['day_of_week']] = (int)$dc['sum_cap'];
}

$dailyLimit = $service['daily_limit'] !== null ? (int)$service['daily_limit'] : null;

$upcomingDates = [];
if (!empty($openDays)) {
    $todayStr = date('Y-m-d');
    $endScan = date('Y-m-d', strtotime('+42 days'));
    if ($dailyLimit !== null && !empty($service['daily_group'])) {
        $ubStmt = $pdo->prepare('
            SELECT b.booking_date, COUNT(*) AS cnt
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            WHERE b.booking_date BETWEEN ? AND ?
              AND s.daily_group = ?
              AND b.status <> \'cancelled\'
            GROUP BY b.booking_date
        ');
        $ubStmt->execute([$todayStr, $endScan, $service['daily_group']]);
    } else {
        $ubStmt = $pdo->prepare('
            SELECT booking_date, COUNT(*) AS cnt
            FROM bookings
            WHERE booking_date BETWEEN ? AND ?
              AND service_id = ?
              AND status <> \'cancelled\'
            GROUP BY booking_date
        ');
        $ubStmt->execute([$todayStr, $endScan, $serviceId]);
    }
    $upcomingBookedMap = [];
    foreach ($ubStmt->fetchAll() as $ub) {
        $upcomingBookedMap[$ub['booking_date']] = (int)$ub['cnt'];
    }

    $todayStr = date('Y-m-d');
    $nowTs = time();
    $todayDow = (int)date('N', $nowTs);
    $todayHasFutureSlot = true;
    if (!$isStaffOrAdmin && in_array($todayDow, $openDays, true)) {
        $todayHasFutureSlot = false;
        $tStmt = $pdo->prepare('SELECT start_time FROM service_schedules WHERE service_id = ? AND day_of_week = ? AND is_active = 1');
        $tStmt->execute([$serviceId, $todayDow]);
        foreach ($tStmt->fetchAll(PDO::FETCH_COLUMN) as $stTime) {
            $stTs = strtotime($todayStr . ' ' . $stTime);
            if ($stTs !== false && $nowTs < $stTs) {
                $todayHasFutureSlot = true;
                break;
            }
        }
    }

    for ($offset = 0; $offset <= 42 && count($upcomingDates) < 6; $offset++) {
        $candTs = strtotime("+{$offset} days");
        $candDow = (int)date('N', $candTs);
        if (!in_array($candDow, $openDays, true)) {
            continue;
        }
        $candDate = date('Y-m-d', $candTs);
        $used = $upcomingBookedMap[$candDate] ?? 0;
        $capTotal = $dayCapMap[$candDow] ?? 0;
        if ($dailyLimit !== null) {
            $rem = max(0, $dailyLimit - $used);
        } else {
            $rem = max(0, $capTotal - $used);
        }
        $isTodayCand = ($candDate === $todayStr);
        $isExpiredToday = (!$isStaffOrAdmin && $isTodayCand && !$todayHasFutureSlot);
        $upcomingDates[] = [
            'date' => $candDate,
            'day_of_week' => $candDow,
            'day_name' => thaiDayName($candDow),
            'thai_date_short' => thaiDate($candDate, true),
            'thai_date_full' => thaiDate($candDate, false),
            'is_today' => $isTodayCand,
            'is_expired' => $isExpiredToday,
            'remaining' => $rem,
            'is_full' => $rem <= 0,
        ];
    }
}

// ตรวจสอบโควตาจำกัดต่อวัน (daily_limit / daily_group) ตามตารางบริการของศูนย์ฯ
$dailyRemaining = null;
$dailyBooked = 0;

if ($dailyLimit !== null) {
    if (!empty($service['daily_group'])) {
        $dStmt = $pdo->prepare('
            SELECT COUNT(*)
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            WHERE b.booking_date = ? AND s.daily_group = ? AND b.status <> \'cancelled\'
        ');
        $dStmt->execute([$date, $service['daily_group']]);
    } else {
        $dStmt = $pdo->prepare('
            SELECT COUNT(*)
            FROM bookings
            WHERE booking_date = ? AND service_id = ? AND status <> \'cancelled\'
        ');
        $dStmt->execute([$date, $serviceId]);
    }
    $dailyBooked = (int)$dStmt->fetchColumn();
    $dailyRemaining = max(0, $dailyLimit - $dailyBooked);
}

$dayOfWeek = (int)date('N', $ts); // 1=Mon .. 7=Sun

$schedStmt = $pdo->prepare('
    SELECT ss.id, ss.start_time, ss.end_time, ss.max_capacity,
           (SELECT COUNT(*) FROM bookings b
            WHERE b.schedule_id = ss.id
              AND b.booking_date = ?
              AND b.status <> \'cancelled\') AS booked_count
    FROM service_schedules ss
    WHERE ss.service_id = ?
      AND ss.day_of_week = ?
      AND ss.is_active = 1
    ORDER BY ss.start_time ASC
');
$schedStmt->execute([$date, $serviceId, $dayOfWeek]);
$rows = $schedStmt->fetchAll();

$slots = [];
$isTodaySelected = ($date === date('Y-m-d'));
$nowTsSlots = time();
$allPastSlots = !empty($rows);
foreach ($rows as $row) {
    $start = substr($row['start_time'], 0, 5);
    $end = substr($row['end_time'], 0, 5);
    $label = "{$start} - {$end} น.";
    $maxCap = (int)$row['max_capacity'];
    $booked = (int)$row['booked_count'];
    $slotRem = max(0, $maxCap - $booked);
    $effectiveRem = $dailyRemaining !== null ? min($slotRem, $dailyRemaining) : $slotRem;

    $slotStartTs = strtotime($date . ' ' . $row['start_time']);
    $isPastSlot = (!$isStaffOrAdmin && $isTodaySelected && $slotStartTs !== false && $nowTsSlots >= $slotStartTs);
    if (!$isPastSlot) {
        $allPastSlots = false;
    }

    $slots[] = [
        'schedule_id' => (int)$row['id'],
        'label' => $label,
        'max_capacity' => $maxCap,
        'booked_count' => $booked,
        'remaining' => $effectiveRem,
        'is_full' => $effectiveRem <= 0,
        'is_past_slot' => $isPastSlot,
        'can_select' => (!$isPastSlot && $effectiveRem > 0),
    ];
}

echo json_encode([
    'ok' => true,
    'is_past' => false,
    'is_staff_override' => $isStaffOrAdmin,
    'all_past_slots' => $allPastSlots,
    'day_name' => thaiDayName($dayOfWeek),
    'thai_date' => thaiDate($date),
    'open_days' => $openDays,
    'open_day_names' => $openDayNames,
    'upcoming_dates' => $upcomingDates,
    'service' => [
        'id' => (int)$service['id'],
        'name' => $service['service_name'],
        'requires_screening' => (bool)$service['requires_screening'],
        'duration_minutes' => (int)$service['duration_minutes'],
        'daily_limit' => $dailyLimit,
        'daily_booked' => $dailyBooked,
        'daily_remaining' => $dailyRemaining,
        'schedule_note' => $service['schedule_note'],
    ],
    'slots' => $slots,
], JSON_UNESCAPED_UNICODE);
