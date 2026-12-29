<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['staff', 'admin']);
$pdo = getPDO();

// เคลียร์แถบแจ้งเตือน (คิวยกเลิกอัตโนมัติ / รายการจองคิวใหม่) เฉพาะของเจ้าหน้าที่/แอดมินคนปัจจุบัน
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['clear_auto_cancel_alert', 'clear_new_booking_alert'], true)) {
    verifyCsrf();
    $postAction = (string)($_POST['action'] ?? '');
    if ($postAction === 'clear_auto_cancel_alert') {
        clearStaffAutoCancelAlert($pdo, (int)$user['id']);
        setFlash('info', 'เคลียร์การแจ้งเตือนคิวที่ถูกยกเลิกอัตโนมัติเรียบร้อยแล้ว');
    } else {
        clearStaffNewBookingAlert($pdo, (int)$user['id']);
        setFlash('info', 'เคลียร์การแจ้งเตือนรายการจองคิวใหม่เรียบร้อยแล้ว');
    }
    $redirDate = trim((string)($_POST['filter_date'] ?? date('Y-m-d')));
    $redirScope = trim((string)($_POST['filter_scope'] ?? 'today'));
    if (!in_array($redirScope, ['today', 'upcoming', 'all'], true)) {
        $redirScope = 'today';
    }
    $redirFocusId = (int)($_POST['focus_booking_id'] ?? 0);
    $redirUrl = 'staff/dashboard.php?scope=' . urlencode($redirScope) . ($redirDate !== '' ? '&date=' . urlencode($redirDate) : '');
    if ($redirFocusId > 0) {
        $redirUrl .= '&focus_booking_id=' . $redirFocusId . '#booking-' . $redirFocusId;
    }
    redirect($redirUrl);
}

// อัปเดตสถานะการให้บริการ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    verifyCsrf();
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $newStatus = (string)($_POST['status'] ?? '');
    $allowed = ['confirmed', 'waiting', 'in_progress', 'completed', 'cancelled'];
    if ($bookingId > 0 && in_array($newStatus, $allowed, true)) {
        $bStmt = $pdo->prepare('SELECT b.*, s.service_name FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.id = ?');
        $bStmt->execute([$bookingId]);
        $bk = $bStmt->fetch();
        if ($bk) {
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
                    'actor_user_id' => (int)$user['id'],
                ]);
            }
            setFlash('success', 'อัปเดตสถานะคิว ' . $bk['booking_code'] . ' เป็น "' . $meta['label'] . '" แล้ว');
        }
    }
    $redirDate = trim((string)($_POST['filter_date'] ?? date('Y-m-d')));
    $redirScope = trim((string)($_POST['filter_scope'] ?? 'today'));
    if (!in_array($redirScope, ['today', 'upcoming', 'all'], true)) {
        $redirScope = 'today';
    }
    $redirFocusId = (int)($_POST['focus_booking_id'] ?? 0);
    $redirUrl = 'staff/dashboard.php?scope=' . urlencode($redirScope) . '&date=' . urlencode($redirDate);
    if ($redirFocusId > 0) {
        $redirUrl .= '&focus_booking_id=' . $redirFocusId . '#booking-' . $redirFocusId;
    }
    redirect($redirUrl);
}

$todayStr = date('Y-m-d');
$scopeParam = trim((string)($_GET['scope'] ?? ''));
if ($scopeParam === '') {
    $scope = (isset($_GET['date']) && trim((string)$_GET['date']) === '') ? 'all' : 'today';
} else {
    $scope = in_array($scopeParam, ['today', 'upcoming', 'all'], true) ? $scopeParam : 'today';
}

$filterDate = trim((string)($_GET['date'] ?? $todayStr));
if ($scope !== 'today') {
    $filterDate = '';
} elseif ($filterDate === '') {
    $filterDate = $todayStr;
}
$filterService = (int)($_GET['service_id'] ?? 0);
$filterStatus = trim((string)($_GET['status'] ?? ''));
$focusBookingId = (int)($_GET['focus_booking_id'] ?? 0);

$services = $pdo->query('SELECT id, service_name FROM services WHERE is_active = 1 ORDER BY id ASC')->fetchAll();

// นับจำนวนรวมแยกตาม 3 มุมมอง (วันนี้ / ล่วงหน้า / ทั้งหมด)
$scopeCountsRow = $pdo->query("
    SELECT
        SUM(CASE WHEN booking_date = CURDATE() THEN 1 ELSE 0 END) AS cnt_today,
        SUM(CASE WHEN booking_date > CURDATE() THEN 1 ELSE 0 END) AS cnt_upcoming,
        COUNT(*) AS cnt_all
    FROM bookings
")->fetch() ?: ['cnt_today' => 0, 'cnt_upcoming' => 0, 'cnt_all' => 0];
$cntToday = (int)($scopeCountsRow['cnt_today'] ?? 0);
$cntUpcoming = (int)($scopeCountsRow['cnt_upcoming'] ?? 0);
$cntAll = (int)($scopeCountsRow['cnt_all'] ?? 0);

$where = ['1=1'];
$params = [];
if ($focusBookingId > 0) {
    // เจาะจงเฉพาะรายการจองของบุคคลที่คลิกเลือก
    $where[] = 'b.id = ?';
    $params[] = $focusBookingId;
} else {
    if ($scope === 'today' && $filterDate !== '') {
        $where[] = 'b.booking_date = ?';
        $params[] = $filterDate;
    } elseif ($scope === 'upcoming') {
        $where[] = 'b.booking_date > CURDATE()';
    }
    if ($filterService > 0) {
        $where[] = 'b.service_id = ?';
        $params[] = $filterService;
    }
    if ($filterStatus !== '') {
        $where[] = 'b.status = ?';
        $params[] = $filterStatus;
    }
}

$sql = '
    SELECT b.*, s.service_name, s.category, s.requires_screening,
           u.full_name AS patient_name, u.phone AS patient_phone, u.age AS patient_age,
           hs.id AS screening_id, hs.screening_result, hs.blood_pressure, hs.temperature,
           sr.id AS record_id
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    JOIN users u ON u.id = b.user_id
    LEFT JOIN health_screenings hs ON hs.booking_id = b.id
    LEFT JOIN service_records sr ON sr.booking_id = b.id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY b.id DESC
';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$focusedBooking = ($focusBookingId > 0 && !empty($bookings)) ? $bookings[0] : null;
if ($focusedBooking && $scope === 'today') {
    $filterDate = (string)$focusedBooking['booking_date'];
}

// รายการล่าสุดที่ผู้ใช้จองเข้ามา — แยกตามมุมมองที่เลือก (ไม่นำวันอื่นมาผสมกับวันที่เลือก)
$latestWhere = '1=1';
$latestParams = [];
if ($scope === 'today' && $filterDate !== '') {
    $latestWhere = 'b.booking_date = ?';
    $latestParams[] = $filterDate;
} elseif ($scope === 'upcoming') {
    $latestWhere = 'b.booking_date > CURDATE()';
}
$latestStmt = $pdo->prepare("
    SELECT b.id, b.booking_code, b.booking_date, b.time_slot, b.queue_number, b.status, b.cancel_reason, b.created_at,
           s.service_name, u.full_name AS patient_name
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    JOIN users u ON u.id = b.user_id
    WHERE {$latestWhere}
    ORDER BY b.id DESC
    LIMIT 5
");
$latestStmt->execute($latestParams);
$latestIncomingBookings = $latestStmt->fetchAll();

// สรุปตัวเลขประจำวันที่เลือก
$summaryCounts = ['total' => 0, 'waiting' => 0, 'in_progress' => 0, 'completed' => 0];
foreach ($bookings as $b) {
    if ($b['status'] !== 'cancelled') $summaryCounts['total']++;
    if (in_array($b['status'], ['confirmed', 'waiting'], true)) $summaryCounts['waiting']++;
    if ($b['status'] === 'in_progress') $summaryCounts['in_progress']++;
    if ($b['status'] === 'completed') $summaryCounts['completed']++;
}

// ติดตามรายการจองใหม่ที่เข้ามาตั้งแต่ครั้งล่าสุดที่เจ้าหน้าที่เปิดหน้านี้
$prevSeenBookingId = markStaffSectionSeen($pdo, (int)$user['id'], 'bookings');
$nbItemsStmt = $pdo->prepare('
    SELECT b.id, b.booking_code, b.booking_date, b.time_slot, s.service_name, u.full_name AS patient_name
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    JOIN users u ON u.id = b.user_id
    WHERE b.id > ? AND b.status <> \'cancelled\' AND b.user_id <> ?
    ORDER BY b.id DESC
    LIMIT 10
');
$nbItemsStmt->execute([$prevSeenBookingId, (int)$user['id']]);
$newBookingAlertItems = $nbItemsStmt->fetchAll();
$newBookingsSinceSeen = count($newBookingAlertItems);
$clearedScreeningMaxId = getStaffMarkerId($pdo, (int)$user['id'], 'bookings_screening_ack');
$pendingScreeningStmt = $pdo->prepare('
    SELECT COUNT(*)
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    LEFT JOIN health_screenings hs ON hs.booking_id = b.id
    WHERE b.status IN (\'confirmed\', \'waiting\')
      AND b.booking_date >= ?
      AND b.id > ?
      AND s.requires_screening = 1
      AND hs.screened_by_staff_id IS NULL
');
$pendingScreeningStmt->execute([$todayStr, $clearedScreeningMaxId]);
$pendingScreeningAlert = (int)$pendingScreeningStmt->fetchColumn();

$overdueInProgressItems = getOverdueInProgressBookings($pdo);
$overdueIdMap = [];
foreach ($overdueInProgressItems as $oi) {
    $overdueIdMap[(int)$oi['id']] = $oi;
}
$clearedAutoCancelTs = getStaffClearedAutoCancelTs($pdo, (int)$user['id']);
$autoCancelledTodayItems = getAutoCancelledTodayBookings($pdo, $todayStr, 10, $clearedAutoCancelTs);

$pageTitle = 'จัดการคิวบริการ (เจ้าหน้าที่)';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($autoCancelledTodayItems)):
    $autoCancelSig = count($autoCancelledTodayItems) . '_' . (int)($autoCancelledTodayItems[0]['id'] ?? 0);
?>
    <div class="alert border-2 border-warning bg-warning-subtle text-dark rounded-3 shadow-sm mb-4 animate-in"
         data-sk-dismiss-box="staff_dash_auto_cancel"
         data-sk-dismiss-sig="<?= e($autoCancelSig) ?>">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <div class="fw-bold text-danger">
                <i class="bi bi-calendar-x-fill me-2"></i>แจ้งเตือน: มีคิวถูกเปลี่ยนสถานะเป็น "ยกเลิกอัตโนมัติ" วันนี้เนื่องจากไม่มาตามนัด (<?= count($autoCancelledTodayItems) ?> รายการ)
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <a href="<?= e(baseUrl('admin/auto_cancel_settings.php')) ?>" class="btn btn-sm btn-outline-sk">
                    <i class="bi bi-sliders me-1"></i>ตั้งค่ายกเลิกอัตโนมัติ
                </a>
                <button type="button" class="btn btn-sm btn-outline-secondary js-sk-hide-box" title="ซ่อนแถบแจ้งเตือนนี้ชั่วคราว">
                    <i class="bi bi-eye-slash me-1"></i>ซ่อนการแจ้งเตือน
                </button>
                <form method="post" class="d-inline m-0">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="clear_auto_cancel_alert">
                    <input type="hidden" name="filter_date" value="<?= e($filterDate) ?>">
                    <input type="hidden" name="filter_scope" value="<?= e($scope) ?>">
                    <input type="hidden" name="focus_booking_id" value="<?= (int)$focusBookingId ?>">
                    <button type="submit" class="btn btn-sm btn-danger" title="ซ่อนแถบแจ้งเตือนนี้เมื่อรับทราบแล้ว">
                        <i class="bi bi-check2-circle me-1"></i>เคลียร์การแจ้งเตือน
                    </button>
                </form>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($autoCancelledTodayItems as $aci): ?>
                <a href="<?= e($aci['url']) ?>" class="sk-alert-chip text-decoration-none bg-white border border-danger-subtle rounded-3 px-3 py-2 d-inline-flex align-items-center gap-2 shadow-sm text-dark small">
                    <span class="badge bg-danger">ยกเลิกอัตโนมัติ</span>
                    <span>
                        <strong class="font-mono text-navy"><?= e($aci['booking_code']) ?></strong>
                        <strong class="text-navy"><?= e($aci['patient_name']) ?></strong>
                        — <?= e($aci['service_name']) ?>
                        <span class="text-secondary">(<?= e($aci['time_slot']) ?><?= $aci['cancelled_time'] !== '' ? ' • ยกเลิกเมื่อ ' . e($aci['cancelled_time']) : '' ?>)</span>
                    </span>
                    <i class="bi bi-arrow-right-circle text-danger"></i>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="d-none mb-3 text-end" data-sk-restore-for="staff_dash_auto_cancel">
        <button type="button" class="btn btn-sm btn-outline-warning text-dark js-sk-show-box">
            <i class="bi bi-eye me-1"></i>แสดงแจ้งเตือนยกเลิกอัตโนมัติที่ซ่อนไว้ (<?= count($autoCancelledTodayItems) ?>)
        </button>
    </div>
<?php endif; ?>

<?php if (!empty($overdueInProgressItems)):
    $overdueSig = count($overdueInProgressItems) . '_' . (int)($overdueInProgressItems[0]['id'] ?? 0);
?>
    <div class="alert border-2 border-danger bg-danger-subtle text-dark rounded-3 shadow-sm mb-4 animate-in"
         data-sk-dismiss-box="staff_dash_overdue"
         data-sk-dismiss-sig="<?= e($overdueSig) ?>">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <div class="fw-bold text-danger">
                <i class="bi bi-alarm-fill me-2"></i>แจ้งเตือน: มีรายการบริการเลยเวลาสิ้นสุดรอบแล้วแต่ยังไม่กดปิดงาน (<?= count($overdueInProgressItems) ?> รายการ)
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <a href="<?= e(baseUrl('admin/auto_cancel_settings.php')) ?>" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-gear me-1"></i>ตั้งค่าเวลาแจ้งเตือน
                </a>
                <button type="button" class="btn btn-sm btn-outline-secondary js-sk-hide-box" title="ซ่อนแถบแจ้งเตือนนี้ชั่วคราว">
                    <i class="bi bi-eye-slash me-1"></i>ซ่อนการแจ้งเตือน
                </button>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($overdueInProgressItems as $oi): ?>
                <a href="<?= e($oi['url']) ?>" class="sk-alert-chip text-decoration-none bg-white border border-danger rounded-3 px-3 py-2 d-inline-flex align-items-center gap-2 shadow-sm text-dark small">
                    <span class="badge bg-danger">เลยเวลา <?= e($oi['overdue_text']) ?></span>
                    <span>
                        <strong class="text-navy"><?= e($oi['patient_name']) ?></strong>
                        — <?= e($oi['service_name']) ?>
                        <span class="text-secondary">(<?= e($oi['booking_date_th']) ?> <?= e($oi['time_slot']) ?> • รหัส <?= e($oi['booking_code']) ?>)</span>
                    </span>
                    <span class="btn btn-sm btn-sk py-0 px-2" style="font-size:0.75rem;">ปิดงาน/บันทึกผล</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="d-none mb-3 text-end" data-sk-restore-for="staff_dash_overdue">
        <button type="button" class="btn btn-sm btn-outline-danger js-sk-show-box">
            <i class="bi bi-eye me-1"></i>แสดงแจ้งเตือนคิวเลยเวลาที่ซ่อนไว้ (<?= count($overdueInProgressItems) ?>)
        </button>
    </div>
<?php endif; ?>

<?php if ($newBookingsSinceSeen > 0 || $pendingScreeningAlert > 0):
    $newBookingAlertSig = $newBookingsSinceSeen . '_' . (int)($newBookingAlertItems[0]['id'] ?? 0) . '_' . $pendingScreeningAlert;
?>
    <div class="sk-alert-banner mb-4 animate-in"
         data-sk-dismiss-box="staff_dash_new_bookings"
         data-sk-dismiss-sig="<?= e($newBookingAlertSig) ?>">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div class="d-flex align-items-start gap-2">
                <i class="bi bi-bell-fill text-danger fs-5 mt-1"></i>
                <div class="small">
                    <?php if ($newBookingsSinceSeen > 0): ?>
                        <div class="mb-1"><strong>มีรายการจองคิวบริการเข้ามาใหม่ <?= $newBookingsSinceSeen ?> รายการ</strong> (คลิกที่รายการเพื่อเปิดดูทันที)</div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <?php foreach ($newBookingAlertItems as $ni): ?>
                                <a href="<?= e(baseUrl('staff/dashboard.php?date=' . urlencode($ni['booking_date']) . '&focus_booking_id=' . (int)$ni['id'] . '#booking-' . (int)$ni['id'])) ?>"
                                   class="sk-alert-chip text-decoration-none bg-white border border-warning rounded-3 px-2 py-1 d-inline-flex align-items-center gap-2 shadow-sm text-dark">
                                    <span class="badge sk-badge-new">ใหม่</span>
                                    <span>
                                        <strong class="text-navy"><?= e($ni['patient_name']) ?></strong>
                                        — <?= e($ni['service_name']) ?>
                                        <span class="text-secondary">(<?= e(thaiDate($ni['booking_date'], true)) ?> <?= e($ni['time_slot']) ?>)</span>
                                    </span>
                                    <i class="bi bi-arrow-right-circle text-navy"></i>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($pendingScreeningAlert > 0): ?>
                        <div class="text-secondary mt-2">มีคิวบริการที่รอเจ้าหน้าที่ตรวจสอบคัดกรองสุขภาพ <strong><?= $pendingScreeningAlert ?> รายการ</strong></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <?php if ($newBookingsSinceSeen > 0 && $scope !== 'all'): ?>
                    <a href="<?= e(baseUrl('staff/dashboard.php?scope=all')) ?>" class="btn btn-sm btn-sk">ดูรายการจองล่าสุด (ทั้งหมด)</a>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-outline-secondary js-sk-hide-box" title="ซ่อนแถบแจ้งเตือนนี้ชั่วคราว">
                    <i class="bi bi-eye-slash me-1"></i>ซ่อนการแจ้งเตือน
                </button>
                <form method="post" class="d-inline m-0">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="clear_new_booking_alert">
                    <input type="hidden" name="filter_date" value="<?= e($filterDate) ?>">
                    <input type="hidden" name="filter_scope" value="<?= e($scope) ?>">
                    <input type="hidden" name="focus_booking_id" value="<?= (int)$focusBookingId ?>">
                    <button type="submit" class="btn btn-sm btn-danger" title="เคลียร์การแจ้งเตือนรายการจองคิวใหม่ทั้งหมด">
                        <i class="bi bi-check2-circle me-1"></i>เคลียร์การแจ้งเตือน
                    </button>
                </form>
            </div>
        </div>
    </div>
    <div class="d-none mb-3 text-end" data-sk-restore-for="staff_dash_new_bookings">
        <button type="button" class="btn btn-sm btn-outline-secondary js-sk-show-box">
            <i class="bi bi-eye me-1"></i>แสดงการแจ้งเตือนรายการจองใหม่ที่ซ่อนไว้
        </button>
    </div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">ระบบจัดการคิวและให้บริการ (เจ้าหน้าที่)</h1>
        <p class="text-secondary mb-0">ตรวจสอบรายการจอง อัปเดตสถานะ คัดกรองสุขภาพ บันทึกผลการรักษา และจัดการตารางบริการ</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(baseUrl('admin/schedules.php')) ?>" class="btn btn-outline-sk">
            <i class="bi bi-calendar-week me-1"></i>จัดการตารางบริการ
        </a>
        <a href="<?= e(baseUrl('staff/patients.php')) ?>" class="btn btn-outline-sk">
            <i class="bi bi-person-plus me-1"></i>ลงทะเบียนผู้รับบริการ
        </a>
        <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk">
            <i class="bi bi-plus-circle me-1"></i>จองคิวให้ผู้รับบริการ
        </a>
    </div>
</div>

<!-- KPI Summary Cards (3D Icons) -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3 animate-in stagger-1">
        <div class="stat-card p-3 p-md-4 h-100">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                <span class="small text-secondary fw-medium">คิวทั้งหมด (ไม่รวมยกเลิก)</span>
                <span class="kpi-icon-3d-wrap" title="คิวทั้งหมด">
                    <img src="<?= e(baseUrl('assets/img/icons/kpi_total.png')) ?>" alt="ไอคอนคิวทั้งหมด" class="kpi-icon-3d">
                </span>
            </div>
            <div class="fs-2 fw-bold font-mono text-navy"><?= $summaryCounts['total'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3 animate-in stagger-2">
        <div class="stat-card p-3 p-md-4 h-100">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                <span class="small text-secondary fw-medium">รอรับการจองคิว / ยืนยันแล้ว</span>
                <span class="kpi-icon-3d-wrap" title="รอรับการจองคิว / ยืนยันแล้ว">
                    <img src="<?= e(baseUrl('assets/img/icons/kpi_waiting.png')) ?>" alt="ไอคอนรอรับการจองคิว" class="kpi-icon-3d">
                </span>
            </div>
            <div class="fs-2 fw-bold font-mono text-gold-dark"><?= $summaryCounts['waiting'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3 animate-in stagger-3">
        <div class="stat-card p-3 p-md-4 h-100">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                <span class="small text-secondary fw-medium">กำลังรับบริการ</span>
                <span class="kpi-icon-3d-wrap" title="กำลังรับบริการ">
                    <img src="<?= e(baseUrl('assets/img/icons/kpi_in_progress.png')) ?>" alt="ไอคอนกำลังรับบริการ" class="kpi-icon-3d">
                </span>
            </div>
            <div class="fs-2 fw-bold font-mono text-indigo"><?= $summaryCounts['in_progress'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3 animate-in stagger-4">
        <div class="stat-card p-3 p-md-4 h-100">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                <span class="small text-secondary fw-medium">เสร็จสิ้นแล้ว</span>
                <span class="kpi-icon-3d-wrap" title="เสร็จสิ้นแล้ว">
                    <img src="<?= e(baseUrl('assets/img/icons/kpi_completed.png')) ?>" alt="ไอคอนเสร็จสิ้นแล้ว" class="kpi-icon-3d">
                </span>
            </div>
            <div class="fs-2 fw-bold font-mono text-green"><?= $summaryCounts['completed'] ?></div>
        </div>
    </div>
</div>

<!-- ปฏิทินตารางนัดหมายผู้รับบริการ (Booking Calendar) -->
<div class="mb-4">
    <?php require __DIR__ . '/../includes/booking_calendar.php'; ?>
</div>

<!-- รวมหัวข้อ ตัวเลือกแยกมุมมอง ตัวกรอง และตารางรายการจองคิวไว้ในการ์ดเดียว -->
<div class="card-sk p-4 animate-in stagger-1">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h2 class="h5 fw-bold text-navy mb-0" id="bookingsListHeading">
            <?php if ($focusedBooking): ?>
                รายการจองคิวเฉพาะ: <?= e($focusedBooking['patient_name']) ?> (<?= e($focusedBooking['booking_code']) ?>)
            <?php elseif ($scope === 'upcoming'): ?>
                รายการจองล่วงหน้า (ตั้งแต่วันพรุ่งนี้เป็นต้นไป)
            <?php elseif ($scope === 'all'): ?>
                รายการจองล่าสุด แสดงทั้งหมด
            <?php else: ?>
                รายการจองคิว ประจำวันที่ <?= e(thaiDate($filterDate)) ?>
            <?php endif; ?>
        </h2>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($focusBookingId > 0): ?>
                <a href="<?= e(baseUrl('staff/dashboard.php?scope=' . urlencode($scope) . ($filterDate !== '' ? '&date=' . urlencode($filterDate) : ''))) ?>" class="btn btn-sm btn-outline-sk">
                    <i class="bi bi-list-ul me-1"></i>แสดงทั้งหมดในหมวดนี้
                </a>
            <?php endif; ?>
            <span class="badge bg-navy-soft text-navy font-mono px-3 py-2"><?= count($bookings) ?> รายการ</span>
        </div>
    </div>

    <!-- แถบเลือกหมวดการแสดงผลแยกชัดเจน (วันนี้ / ล่วงหน้า / ล่าสุดทั้งหมด) -->
    <?php
        $isTodayPillActive = ($scope === 'today' && $filterDate === $todayStr && $focusBookingId === 0);
        $isUpcomingPillActive = ($scope === 'upcoming' && $focusBookingId === 0);
        $isAllPillActive = ($scope === 'all' && $focusBookingId === 0);
    ?>
    <div class="d-flex flex-wrap gap-2 mb-3 pb-3 border-bottom" role="navigation" aria-label="ตัวเลือกหมวดรายการจองคิว">
        <a href="<?= e(baseUrl('staff/dashboard.php?scope=today&date=' . urlencode($todayStr))) ?>"
           class="btn btn-sm <?= $isTodayPillActive ? 'btn-sk shadow-sm' : 'btn-outline-sk' ?> d-inline-flex align-items-center gap-2">
            <i class="bi bi-calendar-day"></i>
            <span>รายการจองวันนี้</span>
            <span class="badge <?= $isTodayPillActive ? 'bg-white text-navy' : 'bg-navy-soft text-navy' ?> font-mono"><?= $cntToday ?></span>
        </a>
        <a href="<?= e(baseUrl('staff/dashboard.php?scope=upcoming')) ?>"
           class="btn btn-sm <?= $isUpcomingPillActive ? 'btn-sk shadow-sm' : 'btn-outline-sk' ?> d-inline-flex align-items-center gap-2">
            <i class="bi bi-calendar-plus"></i>
            <span>รายการจองล่วงหน้า</span>
            <span class="badge <?= $isUpcomingPillActive ? 'bg-white text-navy' : 'bg-gold-soft text-gold-dark' ?> font-mono"><?= $cntUpcoming ?></span>
        </a>
        <a href="<?= e(baseUrl('staff/dashboard.php?scope=all')) ?>"
           class="btn btn-sm <?= $isAllPillActive ? 'btn-sk shadow-sm' : 'btn-outline-sk' ?> d-inline-flex align-items-center gap-2">
            <i class="bi bi-collection"></i>
            <span>แสดงทั้งหมด</span>
            <span class="badge <?= $isAllPillActive ? 'bg-white text-navy' : 'bg-navy-soft text-navy' ?> font-mono"><?= $cntAll ?></span>
        </a>
    </div>

    <?php if (!empty($latestIncomingBookings)): ?>
        <?php
            $latestScopeLabel = match ($scope) {
                'upcoming' => 'รายการจองล่วงหน้า',
                'all' => 'ทั้งหมดทุกวัน',
                default => 'ประจำวันที่ ' . thaiDate($filterDate),
            };
        ?>
        <div class="rounded-3 p-3 mb-3 bg-navy-soft border border-primary-subtle"
             data-sk-dismiss-box="staff_dash_latest_bookings"
             data-sk-dismiss-sig="<?= e($scope . '_' . count($latestIncomingBookings) . '_' . (int)($latestIncomingBookings[0]['id'] ?? 0)) ?>">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <div class="small fw-bold text-navy">
                    <i class="bi bi-clock-history text-gold me-1"></i>รายการล่าสุดที่ผู้ใช้จองเข้ามา — <?= e($latestScopeLabel) ?> (<?= count($latestIncomingBookings) ?> รายการ)
                </div>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <span class="small text-secondary">คลิกรายการเพื่อเจาะจงดูเฉพาะคิวของบุคคลนั้นทันที</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 js-sk-hide-box" title="ซ่อนรายการล่าสุดชั่วคราว">
                        <i class="bi bi-eye-slash me-1"></i>ซ่อนรายการล่าสุด
                    </button>
                </div>
            </div>
            <div class="d-flex flex-column gap-2">
                <?php foreach ($latestIncomingBookings as $lbIdx => $lb):
                    $lbSt = bookingStatusMeta($lb['status'], $lb['cancel_reason'] ?? null);
                    $lbBookedTs = strtotime((string)($lb['created_at'] ?? ''));
                    $lbBookedText = $lbBookedTs ? thaiDate(date('Y-m-d', $lbBookedTs), true) . ' ' . date('H:i', $lbBookedTs) . ' น.' : '';
                    $lbIsNew = ((int)$lb['id'] > $prevSeenBookingId) && ($lb['status'] !== 'cancelled');
                    $lbIsFocused = ($focusBookingId > 0 && (int)$lb['id'] === $focusBookingId);
                    $lbUrl = baseUrl('staff/dashboard.php?scope=' . urlencode($scope) . ($scope === 'today' ? '&date=' . urlencode($lb['booking_date']) : '') . '&focus_booking_id=' . (int)$lb['id'] . '#booking-' . (int)$lb['id']);
                ?>
                    <a href="<?= e($lbUrl) ?>"
                       class="sk-hover-item text-decoration-none rounded-3 px-3 py-2 border d-flex justify-content-between align-items-center flex-wrap gap-2 shadow-sm text-dark <?= $lbIsFocused ? 'bg-gold-soft border-warning border-2' : 'bg-white' ?>">
                        <div class="small d-flex align-items-center flex-wrap gap-2">
                            <?php if ($lbIsFocused): ?>
                                <span class="badge bg-gold text-white"><i class="bi bi-eye-fill me-1"></i>กำลังดูอยู่</span>
                            <?php elseif ($lbIdx === 0): ?>
                                <span class="badge bg-navy text-white">ล่าสุด</span>
                            <?php elseif ($lbIsNew): ?>
                                <span class="badge sk-badge-new">ใหม่</span>
                            <?php endif; ?>
                            <strong class="font-mono text-navy"><?= e($lb['booking_code']) ?></strong>
                            <strong class="text-dark"><?= e($lb['patient_name']) ?></strong>
                            <span class="text-secondary">— <?= e($lb['service_name']) ?></span>
                            <span class="text-navy fw-medium text-nowrap">
                                <i class="bi bi-calendar-event text-gold me-1"></i><?= e(thaiDate($lb['booking_date'], true)) ?> (<?= e($lb['time_slot']) ?>)
                            </span>
                            <?php if ($lbBookedText !== ''): ?>
                                <span class="text-muted text-nowrap">จองเมื่อ <?= e($lbBookedText) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge <?= e($lbSt['class']) ?>"><?= e($lbSt['label']) ?></span>
                            <i class="bi <?= $lbIsFocused ? 'bi-check-circle-fill text-gold-dark' : 'bi-arrow-right-circle text-navy' ?> sk-hover-arrow"></i>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="d-none mb-3 text-end" data-sk-restore-for="staff_dash_latest_bookings">
            <button type="button" class="btn btn-sm btn-outline-secondary js-sk-show-box">
                <i class="bi bi-eye me-1"></i>แสดงรายการล่าสุดที่ผู้ใช้จองเข้ามา (<?= count($latestIncomingBookings) ?>)
            </button>
        </div>
    <?php endif; ?>

    <!-- Filter -->
    <form method="get" class="filter-form pb-3 mb-3 border-bottom">
        <input type="hidden" name="scope" id="fScopeInput" value="<?= e($scope) ?>">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label for="fDate" class="form-label">เลือกวันที่รับบริการเฉพาะวัน</label>
                <input type="date" id="fDate" name="date" value="<?= e($filterDate) ?>" class="form-control">
            </div>
            <div class="col-md-4">
                <label for="fSvc" class="form-label">ประเภทบริการ</label>
                <select id="fSvc" name="service_id" class="form-select">
                    <option value="0">-- ทุกบริการ --</option>
                    <?php foreach ($services as $svc): ?>
                        <option value="<?= (int)$svc['id'] ?>" <?= $filterService === (int)$svc['id'] ? 'selected' : '' ?>>
                            <?= e($svc['service_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="fStatus" class="form-label">สถานะ</label>
                <select id="fStatus" name="status" class="form-select">
                    <option value="">-- ทุกสถานะ --</option>
                    <?php foreach (['confirmed', 'waiting', 'in_progress', 'completed', 'cancelled'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>>
                            <?= e(bookingStatusMeta($st)['label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sk flex-grow-1">กรอง</button>
                <a href="<?= e(baseUrl('staff/dashboard.php?scope=all')) ?>" class="btn btn-outline-sk" title="แสดงรายการจองล่าสุดทั้งหมด">ทั้งหมด</a>
            </div>
        </div>
    </form>

    <?php if ($focusedBooking): ?>
        <div class="alert bg-gold-soft border border-warning rounded-3 py-2 px-3 small mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <i class="bi bi-person-check-fill text-gold-dark me-1"></i>
                กำลังแสดงเฉพาะการจองของ <strong class="text-navy"><?= e($focusedBooking['patient_name']) ?></strong>
                รหัสคิว <strong class="font-mono text-navy"><?= e($focusedBooking['booking_code']) ?></strong>
                (<?= e($focusedBooking['service_name']) ?> — <?= e(thaiDate($focusedBooking['booking_date'], true)) ?> <?= e($focusedBooking['time_slot']) ?>)
            </div>
            <a href="<?= e(baseUrl('staff/dashboard.php?scope=' . urlencode($scope) . ($filterDate !== '' ? '&date=' . urlencode($filterDate) : ''))) ?>" class="btn btn-sm btn-outline-sk py-0 px-2">
                <i class="bi bi-x-lg me-1"></i>ดูรายการทั้งหมดในหมวดนี้
            </a>
        </div>
    <?php endif; ?>

    <?php if (empty($bookings)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="bi bi-calendar2-x"></i></div>
            <div class="fw-semibold mb-1">
                <?= $scope === 'upcoming' ? 'ยังไม่มีรายการจองล่วงหน้าในขณะนี้' : 'ไม่พบรายการจองคิวตามเงื่อนไขที่เลือก' ?>
            </div>
            <p class="small text-secondary mb-3">
                <?php if ($scope === 'today' && $cntUpcoming > 0): ?>
                    วันนี้ยังไม่มีคิว แต่มีรายการจองล่วงหน้าอยู่ <strong><?= $cntUpcoming ?> รายการ</strong>
                <?php else: ?>
                    ลองเปลี่ยนหมวดมุมมอง วันที่กรองข้อมูล หรือคลิก "รายการจองล่าสุด (แสดงทั้งหมด)"
                <?php endif; ?>
            </p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <?php if ($scope === 'today' && $cntUpcoming > 0): ?>
                    <a href="<?= e(baseUrl('staff/dashboard.php?scope=upcoming')) ?>" class="btn btn-sk">ดูรายการจองล่วงหน้า (<?= $cntUpcoming ?>)</a>
                <?php endif; ?>
                <a href="<?= e(baseUrl('staff/dashboard.php?scope=all')) ?>" class="btn btn-outline-sk">ดูรายการจองล่าสุด (แสดงทั้งหมด)</a>
            </div>
        </div>
    <?php else: ?>
        <?php $totalTableRows = count($bookings); ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 small text-secondary">
            <span><i class="bi bi-list-ol text-navy me-1"></i>แสดงรายการจองลำดับที่ <strong class="font-mono text-navy">1 - <?= $totalTableRows ?></strong> จากทั้งหมด <strong class="font-mono text-navy"><?= $totalTableRows ?></strong> รายการ</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 sk-queue-table">
                <thead class="table-light">
                    <tr>
                        <th class="text-center text-nowrap" style="width: 68px;">ลำดับ</th>
                        <th>รหัสคิว / เวลา</th>
                        <th>ผู้รับบริการ</th>
                        <th>บริการ</th>
                        <th>คัดกรองสุขภาพ</th>
                        <th>สถานะ</th>
                        <th class="text-end">การจัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $bkIdx => $bk):
                        $rowNo = $bkIdx + 1;
                        $stMeta = bookingStatusMeta($bk['status'], $bk['cancel_reason'] ?? null);
                        $isNewBooking = ((int)$bk['id'] > $prevSeenBookingId) && ($bk['status'] !== 'cancelled');
                        $overdueRow = $overdueIdMap[(int)$bk['id']] ?? null;
                        $bkCreatedTs = strtotime((string)($bk['created_at'] ?? ''));
                        $bkCreatedText = $bkCreatedTs ? thaiDate(date('Y-m-d', $bkCreatedTs), true) . ' ' . date('H:i', $bkCreatedTs) . ' น.' : '';
                        $isFocusedRow = ($focusBookingId > 0 && (int)$bk['id'] === $focusBookingId);
                        $rowClass = $overdueRow ? 'table-danger' : ($isFocusedRow ? 'sk-row-new' : ($isNewBooking ? 'sk-row-new' : ''));
                    ?>
                        <tr id="booking-<?= (int)$bk['id'] ?>" class="<?= $rowClass ?>">
                            <td class="text-center text-nowrap">
                                <span class="badge bg-navy-soft text-navy font-mono fs-6 px-2 py-1"><?= $rowNo ?></span>
                            </td>
                            <td class="text-nowrap">
                                <div class="fw-bold font-mono text-navy">
                                    <?= e($bk['booking_code']) ?> (คิว #<?= (int)$bk['queue_number'] ?>)
                                    <?php if ($overdueRow): ?>
                                        <span class="badge bg-danger ms-1">ยังไม่ปิดงาน (เลย <?= e($overdueRow['overdue_text']) ?>)</span>
                                    <?php elseif ($isFocusedRow): ?>
                                        <span class="badge bg-gold text-white ms-1">รายการที่เลือก</span>
                                    <?php elseif ($isNewBooking): ?>
                                        <span class="badge sk-badge-new ms-1">ใหม่</span>
                                    <?php elseif ($bkIdx === 0): ?>
                                        <span class="badge bg-navy text-white ms-1">ล่าสุด</span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-secondary text-nowrap"><?= e(thaiDate($bk['booking_date'], true)) ?> / <span class="font-mono text-nowrap"><?= e($bk['time_slot']) ?></span></div>
                                <?php if ($bkCreatedText !== ''): ?>
                                    <div class="small text-muted text-nowrap" style="font-size:0.75rem;">จองเมื่อ <?= e($bkCreatedText) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($bk['patient_name']) ?></div>
                                <small class="text-secondary">
                                    <?= $bk['patient_age'] ? 'อายุ ' . (int)$bk['patient_age'] . ' ปี - ' : '' ?>
                                    <span class="font-mono"><?= e($bk['patient_phone']) ?></span>
                                </small>
                            </td>
                            <td>
                                <div class="fw-medium text-navy"><?= e($bk['service_name']) ?></div>
                                <small class="text-secondary"><?= e($bk['category']) ?></small>
                            </td>
                            <td>
                                <?php if (!empty($bk['screening_id'])):
                                    $isWaitingQueue = ($bk['status'] === 'waiting');
                                    $scMeta = $isWaitingQueue
                                        ? ['label' => 'กำลังคัดกรอง', 'class' => 'bg-gold-soft text-gold-dark border border-warning-subtle']
                                        : screeningResultMeta($bk['screening_result']); ?>
                                    <span class="badge <?= e($scMeta['class']) ?>">
                                        <?php if ($isWaitingQueue): ?><i class="bi bi-hourglass-split me-1"></i><?php endif; ?><?= e($scMeta['label']) ?>
                                    </span>
                                    <?php if (!empty($bk['blood_pressure'])): ?>
                                        <div class="small text-secondary font-mono mt-1">BP: <?= e($bk['blood_pressure']) ?> | T: <?= e((string)$bk['temperature']) ?>°C</div>
                                    <?php endif; ?>
                                <?php elseif ((int)$bk['requires_screening'] === 1): ?>
                                    <span class="badge bg-gold-soft text-gold-dark">รอเจ้าหน้าที่คัดกรอง</span>
                                <?php else: ?>
                                    <span class="small text-muted">ไม่บังคับ</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($stMeta['class']) ?> mb-1"><?= e($stMeta['label']) ?></span>
                                <?php if ($bk['status'] === 'cancelled' && !empty($bk['cancel_reason'])): ?>
                                    <div class="small text-danger mt-1" style="max-width:220px;"><?= e($bk['cancel_reason']) ?></div>
                                <?php endif; ?>
                                <?php if ($bk['status'] !== 'cancelled' && $bk['status'] !== 'completed'): ?>
                                    <form method="post" class="d-flex gap-1 mt-1">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="booking_id" value="<?= (int)$bk['id'] ?>">
                                        <input type="hidden" name="filter_date" value="<?= e($filterDate) ?>">
                                        <input type="hidden" name="filter_scope" value="<?= e($scope) ?>">
                                        <input type="hidden" name="focus_booking_id" value="<?= (int)$focusBookingId ?>">
                                        <select name="status" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                            <option value="confirmed" <?= $bk['status'] === 'confirmed' ? 'selected' : '' ?>>ยืนยันคิว</option>
                                            <option value="waiting" <?= $bk['status'] === 'waiting' ? 'selected' : '' ?>>รอรับการจองคิว</option>
                                            <option value="in_progress" <?= $bk['status'] === 'in_progress' ? 'selected' : '' ?>>กำลังรับบริการ</option>
                                            <option value="completed" <?= $bk['status'] === 'completed' ? 'selected' : '' ?>>เสร็จสิ้น</option>
                                            <option value="cancelled" <?= $bk['status'] === 'cancelled' ? 'selected' : '' ?>>ยกเลิก</option>
                                        </select>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(baseUrl('staff/screening.php?booking_id=' . (int)$bk['id'])) ?>" class="btn btn-sm btn-outline-sk me-1">
                                    <i class="bi bi-heart-pulse me-1"></i>คัดกรอง
                                </a>
                                <a href="<?= e(baseUrl('staff/record_service.php?booking_id=' . (int)$bk['id'])) ?>" class="btn btn-sm <?= !empty($bk['record_id']) ? 'btn-outline-success' : 'btn-sk' ?>">
                                    <i class="bi bi-journal-medical me-1"></i><?= !empty($bk['record_id']) ? 'ดู/แก้ไขผล' : 'บันทึกผล/นัด' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <td colspan="7" class="small text-secondary py-2 px-3">
                            รวมรายการจองในตารางนี้ทั้งหมด <strong class="font-mono text-navy"><?= $totalTableRows ?></strong> รายการ
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const fDate = document.getElementById('fDate');
    const fScope = document.getElementById('fScopeInput');
    const heading = document.getElementById('bookingsListHeading');
    if (!fDate || !heading) return;

    const thMonths = [
        'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
        'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'
    ];

    function updateBookingsHeading() {
        const val = (fDate.value || '').trim();
        if (!val) {
            if (fScope) fScope.value = 'all';
            heading.textContent = 'รายการจองล่าสุด (แสดงทั้งหมด)';
            return;
        }
        if (fScope) fScope.value = 'today';
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(val);
        if (!m) return;
        const year = parseInt(m[1], 10) + 543;
        const month = thMonths[parseInt(m[2], 10) - 1] || '';
        const day = parseInt(m[3], 10);
        if (month) {
            heading.textContent = 'รายการจองคิว ประจำวันที่ ' + day + ' ' + month + ' ' + year;
        }
    }

    fDate.addEventListener('input', updateBookingsHeading);
    fDate.addEventListener('change', updateBookingsHeading);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
