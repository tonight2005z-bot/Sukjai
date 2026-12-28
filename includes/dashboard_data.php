<?php
// ส่วนคำนวณข้อมูลสถิติสำหรับแดชบอร์ดของระบบและหน้ารายงานสำหรับพิมพ์ (ใช้ข้อมูลจริงตามตัวกรองที่เลือก)
if (!isset($pdo)) {
    return;
}

$startDate = trim((string)($_GET['start_date'] ?? ''));
$endDate = trim((string)($_GET['end_date'] ?? ''));
if ($startDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
    $startDate = '';
}
if ($endDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $endDate = '';
}
if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$filterServiceId = max(0, (int)($_GET['service_id'] ?? 0));
$filterStatus = trim((string)($_GET['status'] ?? ''));
if (!in_array($filterStatus, ['', 'confirmed', 'waiting', 'in_progress', 'completed', 'cancelled'], true)) {
    $filterStatus = '';
}

$allServicesList = $pdo->query('SELECT id, service_name FROM services WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$selectedServiceName = '';
foreach ($allServicesList as $sv) {
    if ((int)$sv['id'] === $filterServiceId) {
        $selectedServiceName = (string)$sv['service_name'];
        break;
    }
}

// สร้างข้อความอธิบายช่วงวันที่และตัวกรองที่เลือก
if ($startDate !== '' && $endDate !== '') {
    $dateRangeLabel = 'ตั้งแต่วันที่ ' . thaiDate($startDate) . ' ถึงวันที่ ' . thaiDate($endDate);
} elseif ($startDate !== '') {
    $dateRangeLabel = 'ตั้งแต่วันที่ ' . thaiDate($startDate) . ' ถึงปัจจุบัน';
} elseif ($endDate !== '') {
    $dateRangeLabel = 'ข้อมูลสะสมถึงวันที่ ' . thaiDate($endDate);
} else {
    $dateRangeLabel = 'ข้อมูลทั้งหมด (ณ วันที่ ' . thaiDate(date('Y-m-d')) . ')';
}

$filterTags = [];
if ($selectedServiceName !== '') {
    $filterTags[] = 'บริการ: ' . $selectedServiceName;
}
if ($filterStatus !== '') {
    $filterTags[] = 'สถานะ: ' . bookingStatusMeta($filterStatus)['label'];
}
$filterSummaryLabel = $dateRangeLabel . (!empty($filterTags) ? ' | ' . implode(' | ', $filterTags) : '');

// สร้างเงื่อนไข WHERE ตามตัวกรอง
$bConds = ['1=1'];
$bParams = [];
if ($startDate !== '') {
    $bConds[] = 'b.booking_date >= ?';
    $bParams[] = $startDate;
}
if ($endDate !== '') {
    $bConds[] = 'b.booking_date <= ?';
    $bParams[] = $endDate;
}
if ($filterServiceId > 0) {
    $bConds[] = 'b.service_id = ?';
    $bParams[] = $filterServiceId;
}
if ($filterStatus !== '') {
    $bConds[] = 'b.status = ?';
    $bParams[] = $filterStatus;
}
$bWhereSql = implode(' AND ', $bConds);

// เงื่อนไขที่ไม่รวมยกเลิก (เว้นแต่เลือกกรองสถานะ cancelled โดยตรง)
$bActiveConds = $bConds;
if ($filterStatus === '') {
    $bActiveConds[] = 'b.status <> \'cancelled\'';
}
$bActiveWhereSql = implode(' AND ', $bActiveConds);

// KPI 1: ผู้รับบริการ / ประชาชน
$totalUsers = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role = \'user\'')->fetchColumn();
$elderlyCount = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role = \'user\' AND age >= 60')->fetchColumn();
$filteredUsersStmt = $pdo->prepare("SELECT COUNT(DISTINCT b.user_id) FROM bookings b WHERE {$bActiveWhereSql}");
$filteredUsersStmt->execute($bParams);
$filteredActiveUsers = (int)$filteredUsersStmt->fetchColumn();
$hasAnyBookingFilter = ($startDate !== '' || $endDate !== '' || $filterServiceId > 0 || $filterStatus !== '');

// KPI 2: เจ้าหน้าที่ & บริการ
$totalStaff = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role = \'staff\'')->fetchColumn();
$totalServices = (int)$pdo->query('SELECT COUNT(*) FROM services WHERE is_active = 1')->fetchColumn();

// KPI 3 & 4: ยอดจอง & เสร็จสิ้นตามตัวกรอง
$kpiStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS all_cnt,
        SUM(CASE WHEN b.status <> 'cancelled' THEN 1 ELSE 0 END) AS active_cnt,
        SUM(CASE WHEN b.booking_date = CURDATE() AND b.status <> 'cancelled' THEN 1 ELSE 0 END) AS today_cnt,
        SUM(CASE WHEN b.status = 'completed' THEN 1 ELSE 0 END) AS completed_cnt,
        SUM(CASE WHEN b.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_cnt
    FROM bookings b
    WHERE {$bWhereSql}
");
$kpiStmt->execute($bParams);
$kpiRow = $kpiStmt->fetch() ?: [];

$totalBookingsAll = (int)($kpiRow['all_cnt'] ?? 0);
$totalBookings = (int)($kpiRow['active_cnt'] ?? 0);
$todayBookings = (int)($kpiRow['today_cnt'] ?? 0);
$completedBookings = (int)($kpiRow['completed_cnt'] ?? 0);
$cancelledBookings = (int)($kpiRow['cancelled_cnt'] ?? 0);
$completionRate = round(($completedBookings / max(1, ($filterStatus === 'cancelled' ? $totalBookingsAll : $totalBookings))) * 100, 1);

// กราฟ 1: สถิติการใช้บริการแยกตามประเภทบริการ
$joinConds = ['b.service_id = s.id'];
$joinParams = [];
if ($startDate !== '') {
    $joinConds[] = 'b.booking_date >= ?';
    $joinParams[] = $startDate;
}
if ($endDate !== '') {
    $joinConds[] = 'b.booking_date <= ?';
    $joinParams[] = $endDate;
}
if ($filterStatus !== '') {
    $joinConds[] = 'b.status = ?';
    $joinParams[] = $filterStatus;
} else {
    $joinConds[] = 'b.status <> \'cancelled\'';
}
$svcWhere = ($filterServiceId > 0) ? 'WHERE s.id = ?' : 'WHERE s.is_active = 1';
$svcExecParams = $joinParams;
if ($filterServiceId > 0) {
    $svcExecParams[] = $filterServiceId;
}
$svcStmt = $pdo->prepare("
    SELECT s.id, s.service_name, s.category, COUNT(b.id) AS total_cnt
    FROM services s
    LEFT JOIN bookings b ON " . implode(' AND ', $joinConds) . "
    {$svcWhere}
    GROUP BY s.id, s.service_name, s.category
    ORDER BY total_cnt DESC, s.id ASC
");
$svcStmt->execute($svcExecParams);
$byService = $svcStmt->fetchAll();

// Top 5 บริการยอดนิยม (เรียงจากมากไปน้อย 5 อันดับแรก)
$top5Services = array_slice($byService, 0, 5);

// สัดส่วน 3 โซนบริการ
$byCategoryMap = [];
foreach ($byService as $sRow) {
    $cat = (string)$sRow['category'];
    $byCategoryMap[$cat] = ($byCategoryMap[$cat] ?? 0) + (int)$sRow['total_cnt'];
}
$byCategory = [];
foreach ($byCategoryMap as $catName => $cntVal) {
    $byCategory[] = ['category' => $catName, 'total_cnt' => $cntVal];
}

// กราฟ 2: สัดส่วนผู้รับบริการแต่ละประเภท (5 กลุ่มตามบันทึกข้อความ)
$ptConds = ['1=1'];
$ptParams = [];
if ($startDate !== '') {
    $ptConds[] = 'sr.service_date >= ?';
    $ptParams[] = $startDate;
}
if ($endDate !== '') {
    $ptConds[] = 'sr.service_date <= ?';
    $ptParams[] = $endDate;
}
if ($filterServiceId > 0) {
    $ptConds[] = 'sr.service_id = ?';
    $ptParams[] = $filterServiceId;
}
$ptStmt = $pdo->prepare('
    SELECT sr.patient_type, COUNT(*) AS cnt
    FROM service_records sr
    WHERE ' . implode(' AND ', $ptConds) . '
    GROUP BY sr.patient_type
    ORDER BY cnt DESC
');
$ptStmt->execute($ptParams);
$byPatientTypeRaw = $ptStmt->fetchAll();

$patientTypeCounts = [];
foreach (officialPatientTypes() as $ptName) {
    $patientTypeCounts[$ptName] = 0;
}
foreach ($byPatientTypeRaw as $ptr) {
    $name = (string)$ptr['patient_type'];
    if (!isset($patientTypeCounts[$name])) {
        $patientTypeCounts['กลุ่มอื่นๆ'] = ($patientTypeCounts['กลุ่มอื่นๆ'] ?? 0) + (int)$ptr['cnt'];
    } else {
        $patientTypeCounts[$name] += (int)$ptr['cnt'];
    }
}
$byPatientType = [];
foreach ($patientTypeCounts as $ptName => $ptCnt) {
    $byPatientType[] = ['patient_type' => $ptName, 'cnt' => $ptCnt];
}

// กราฟ 3: แนวโน้มการใช้บริการ (รายวันเมื่อช่วงไม่เกิน 45 วัน, รายเดือนเมื่อกว้างกว่านั้น)
$useDailyTrend = false;
if ($startDate !== '' && $endDate !== '') {
    $diffDays = (int)round((strtotime($endDate) - strtotime($startDate)) / 86400);
    $useDailyTrend = ($diffDays <= 45);
}
$trendGroupExpr = $useDailyTrend ? 'DATE_FORMAT(b.booking_date, \'%Y-%m-%d\')' : 'DATE_FORMAT(b.booking_date, \'%Y-%m\')';
$trendStmt = $pdo->prepare("
    SELECT {$trendGroupExpr} AS period_key, COUNT(*) AS cnt
    FROM bookings b
    WHERE {$bActiveWhereSql}
    GROUP BY period_key
    ORDER BY period_key ASC
    LIMIT 31
");
$trendStmt->execute($bParams);
$trendRows = $trendStmt->fetchAll();

$thaiMonthsShort = [1=>'ม.ค.',2=>'ก.พ.',3=>'มี.ค.',4=>'เม.ย.',5=>'พ.ค.',6=>'มิ.ย.',7=>'ก.ค.',8=>'ส.ค.',9=>'ก.ย.',10=>'ต.ค.',11=>'พ.ย.',12=>'ธ.ค.'];
$trendLabels = [];
$trendValues = [];
foreach ($trendRows as $tr) {
    $pk = (string)$tr['period_key'];
    if ($useDailyTrend && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $pk, $m)) {
        $trendLabels[] = (int)$m[3] . ' ' . ($thaiMonthsShort[(int)$m[2]] ?? $m[2]) . ' ' . substr((string)((int)$m[1] + 543), -2);
    } elseif (preg_match('/^(\d{4})-(\d{2})$/', $pk, $m)) {
        $trendLabels[] = ($thaiMonthsShort[(int)$m[2]] ?? $m[2]) . ' ' . ((int)$m[1] + 543);
    } else {
        $trendLabels[] = $pk;
    }
    $trendValues[] = (int)$tr['cnt'];
}

// ตารางรายละเอียดการจองคิวตามตัวกรอง
$recentStmt = $pdo->prepare("
    SELECT b.*, s.service_name, s.category, u.full_name, u.phone
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    JOIN users u ON u.id = b.user_id
    WHERE {$bWhereSql}
    ORDER BY b.booking_date DESC, b.id DESC
    LIMIT 150
");
$recentStmt->execute($bParams);
$recentBookings = $recentStmt->fetchAll();

// Query string สำหรับส่งต่อให้หน้าพิมพ์
$dashFilterQuery = http_build_query(array_filter([
    'start_date' => $startDate,
    'end_date' => $endDate,
    'service_id' => $filterServiceId > 0 ? $filterServiceId : null,
    'status' => $filterStatus,
], static fn($v) => $v !== null && $v !== ''));
