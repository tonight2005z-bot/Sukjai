<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireLogin();
$pdo = getPDO();
ensureServiceImageColumn($pdo);
ensureScreeningColumns($pdo);

$todayStr = date('Y-m-d');

$stmt = $pdo->prepare('
    SELECT sr.*, s.service_name, s.category, s.icon_class, s.icon_image_path,
           b.booking_code, b.time_slot,
           u_staff.full_name AS staff_name,
           hs.screening_result, hs.blood_pressure, hs.temperature, hs.staff_note AS screening_staff_note
    FROM service_records sr
    JOIN services s ON s.id = sr.service_id
    JOIN bookings b ON b.id = sr.booking_id
    LEFT JOIN users u_staff ON u_staff.id = sr.staff_id
    LEFT JOIN health_screenings hs ON hs.booking_id = sr.booking_id
    WHERE sr.user_id = ?
    ORDER BY sr.service_date DESC, sr.id DESC
');
$stmt->execute([(int)$user['id']]);
$records = $stmt->fetchAll();

// ดึงคิวปัจจุบันที่ยังไม่ถูกยกเลิก เพื่อเช็กว่าผู้รับบริการได้จองคิวตามนัดหมายถัดไปแล้วหรือยัง
$activeBookStmt = $pdo->prepare('
    SELECT id, service_id, booking_date, booking_code, time_slot, status
    FROM bookings
    WHERE user_id = ? AND booking_date >= ? AND status <> \'cancelled\'
    ORDER BY id DESC
');
$activeBookStmt->execute([(int)$user['id'], $todayStr]);
$bookedApptByServiceDate = [];
$bookedApptByDate = [];
foreach ($activeBookStmt->fetchAll() as $ab) {
    $dKey = (string)$ab['booking_date'];
    $sdKey = (int)$ab['service_id'] . '|' . $dKey;
    if (!isset($bookedApptByServiceDate[$sdKey])) {
        $bookedApptByServiceDate[$sdKey] = $ab;
    }
    if (!isset($bookedApptByDate[$dKey])) {
        $bookedApptByDate[$dKey] = $ab;
    }
}

$upcoming = array_values(array_filter(
    $records,
    static fn(array $r): bool => !empty($r['next_appointment_date']) && $r['next_appointment_date'] >= $todayStr
));
usort($upcoming, static fn(array $a, array $b): int => strcmp((string)$a['next_appointment_date'], (string)$b['next_appointment_date']));

function historyDaysUntilLabel(string $targetDate, string $todayDate): array
{
    try {
        $d1 = new DateTimeImmutable($todayDate);
        $d2 = new DateTimeImmutable($targetDate);
        $diffDays = (int)$d1->diff($d2)->format('%r%a');
    } catch (Throwable $e) {
        return ['label' => '', 'class' => 'bg-secondary-subtle text-secondary'];
    }
    if ($diffDays === 0) {
        return ['label' => 'วันนี้', 'class' => 'bg-danger text-white'];
    }
    if ($diffDays === 1) {
        return ['label' => 'พรุ่งนี้', 'class' => 'bg-warning text-dark'];
    }
    if ($diffDays <= 7) {
        return ['label' => 'อีก ' . $diffDays . ' วัน', 'class' => 'bg-gold-soft text-gold-dark border border-warning-subtle'];
    }
    return ['label' => 'อีก ' . $diffDays . ' วัน', 'class' => 'bg-navy-soft text-navy border border-primary-subtle'];
}

// สรุปสถิติภาพรวมสำหรับ KPI Cards และตัวเลือกกรอง
$totalVisits = count($records);
$upcomingCount = count($upcoming);
$nearestAppt = $upcoming[0] ?? null;
$latestVisit = $records[0] ?? null;

$serviceFreq = [];
$serviceMetaByName = [];
$categoryOptions = [];
$yearOptions = [];
$withNextApptCount = 0;
$withScreeningCount = 0;

foreach ($records as $r) {
    $sname = (string)$r['service_name'];
    $serviceFreq[$sname] = ($serviceFreq[$sname] ?? 0) + 1;
    if (!isset($serviceMetaByName[$sname])) {
        $serviceMetaByName[$sname] = [
            'id' => (int)$r['service_id'],
            'icon_image_path' => $r['icon_image_path'] ?? null,
        ];
    }
    $cat = (string)$r['category'];
    if ($cat !== '') {
        $categoryOptions[$cat] = $cat;
    }
    $yrAd = (int)substr((string)$r['service_date'], 0, 4);
    if ($yrAd > 0) {
        $yearOptions[(string)$yrAd] = 'พ.ศ. ' . ($yrAd + 543);
    }
    if (!empty($r['next_appointment_date'])) {
        $withNextApptCount++;
    }
    if (!empty($r['screening_result']) || !empty($r['blood_pressure']) || $r['temperature'] !== null) {
        $withScreeningCount++;
    }
}
arsort($serviceFreq);
$topServiceName = !empty($serviceFreq) ? (string)array_key_first($serviceFreq) : '-';
$topServiceCount = !empty($serviceFreq) ? (int)reset($serviceFreq) : 0;
$topServiceMeta = $serviceMetaByName[$topServiceName] ?? null;
$topServiceIcon3dUrl = $topServiceMeta
    ? serviceIconUrl($topServiceMeta['id'], $topServiceMeta['icon_image_path'])
    : null;
krsort($yearOptions);

$siteSettings = getSiteSettings($pdo);
$pageTitle = 'ประวัติการรับบริการและนัดหมาย';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- ส่วนหัวสำหรับสั่งพิมพ์สรุปประวัติ (แสดงเฉพาะตอนพิมพ์/PDF) -->
<div class="print-header mb-3 pb-2 border-bottom border-dark">
    <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
            <div class="fw-bold fs-5 text-navy"><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?></div>
            <div class="small">สรุปประวัติการเข้ารับบริการฟื้นฟูสุขภาพและนัดหมายต่อเนื่อง</div>
        </div>
        <div class="text-end small">
            <div>พิมพ์เมื่อ: <?= e(thaiDate($todayStr, true)) ?> <?= e(date('H:i')) ?> น.</div>
        </div>
    </div>
    <div class="row g-2 small mt-2 pt-2 border-top">
        <div class="col-6"><strong>ชื่อผู้รับบริการ:</strong> <?= e($user['full_name']) ?></div>
        <div class="col-3"><strong>เพศ/อายุ:</strong> <?= e($user['gender'] ?: '-') ?> / <?= $user['age'] ? (int)$user['age'] . ' ปี' : '-' ?></div>
        <div class="col-3"><strong>เบอร์โทร:</strong> <?= e($user['phone']) ?></div>
        <?php if (!empty($user['underlying_disease'])): ?>
            <div class="col-12"><strong>โรคประจำตัว:</strong> <?= e($user['underlying_disease']) ?></div>
        <?php endif; ?>
    </div>
</div>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">ประวัติการเข้ารับบริการและนัดหมายครั้งถัดไป</h1>
        <p class="text-secondary mb-0">ติดตามผลการฟื้นฟูสุขภาพ สัญญาณชีพ วันนัดหมายต่อเนื่อง และพิมพ์สรุปประวัติย้อนหลัง</p>
    </div>
    <div class="d-flex flex-wrap gap-2 no-print">
        <?php if (!empty($records)): ?>
            <a href="<?= e(baseUrl('user/history_print.php?autoprint=1')) ?>" target="_blank" id="printHistoryReportBtn" class="btn btn-outline-sk">
                <i class="bi bi-file-earmark-pdf me-1"></i>พิมพ์สรุปประวัติ / PDF
            </a>
        <?php endif; ?>
        <a href="<?= e(baseUrl('user/bookings.php')) ?>" class="btn btn-outline-sk">
            <i class="bi bi-ticket-perforated me-1"></i>การจองของฉัน
        </a>
        <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk">
            <i class="bi bi-calendar-plus me-1"></i>จองคิวบริการ
        </a>
    </div>
</div>

<?php if (!empty($records)): ?>
    <!-- แถบ KPI สรุปภาพรวมสุขภาพส่วนตัว -->
    <div class="row g-3 mb-4 animate-in">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card sk-history-kpi-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="sk-history-stat-body">
                        <div class="small text-secondary mb-1">รับบริการเสร็จสิ้นแล้ว</div>
                        <div class="h4 fw-bold text-navy mb-0 font-mono"><?= $totalVisits ?> <span class="fs-6 fw-normal">ครั้ง</span></div>
                    </div>
                    <span class="kpi-icon-3d-wrap" title="รับบริการเสร็จสิ้นแล้ว">
                        <img src="<?= e(baseUrl('assets/img/icons/kpi_total.png')) ?>" alt="ไอคอนประวัติการรับบริการ" class="kpi-icon-3d">
                    </span>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card sk-history-kpi-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="sk-history-stat-body">
                        <div class="small text-secondary mb-1">นัดหมายครั้งถัดไป</div>
                        <?php if ($nearestAppt):
                            $nearDiff = historyDaysUntilLabel((string)$nearestAppt['next_appointment_date'], $todayStr);
                        ?>
                            <div class="fw-bold text-navy text-truncate"><?= e(thaiDate($nearestAppt['next_appointment_date'], true)) ?></div>
                            <span class="badge <?= e($nearDiff['class']) ?> mt-1" style="font-size:0.7rem;"><?= e($nearDiff['label']) ?></span>
                        <?php else: ?>
                            <div class="fw-bold text-secondary">ยังไม่มีนัดค้าง</div>
                            <small class="text-muted">จองล่วงหน้าได้ตลอด</small>
                        <?php endif; ?>
                    </div>
                    <span class="kpi-icon-3d-wrap" title="นัดหมายครั้งถัดไป">
                        <img src="<?= e(baseUrl('assets/img/icons/step_2.png')) ?>" alt="ไอคอนปฏิทินนัดหมาย" class="kpi-icon-3d">
                    </span>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card sk-history-kpi-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="sk-history-stat-body">
                        <div class="small text-secondary mb-1">บริการที่เข้ารับบ่อยสุด</div>
                        <div class="fw-bold text-navy small sk-history-service-clamp" title="<?= e($topServiceName) ?>"><?= e($topServiceName) ?></div>
                        <small class="text-secondary font-mono"><?= $topServiceCount ?> ครั้ง</small>
                    </div>
                    <span class="kpi-icon-3d-wrap" title="บริการที่เข้ารับบ่อยสุด">
                        <img src="<?= e($topServiceIcon3dUrl ?: baseUrl('assets/img/icons/kpi_in_progress.png')) ?>" alt="ไอคอนบริการยอดนิยม" class="kpi-icon-3d">
                    </span>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card sk-history-kpi-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="sk-history-stat-body">
                        <div class="small text-secondary mb-1">เข้ารับบริการครั้งล่าสุด</div>
                        <div class="fw-bold text-navy"><?= e(thaiDate($latestVisit['service_date'], true)) ?></div>
                        <small class="text-secondary sk-history-service-clamp" title="<?= e($latestVisit['service_name']) ?>"><?= e($latestVisit['service_name']) ?></small>
                    </div>
                    <span class="kpi-icon-3d-wrap" title="เข้ารับบริการครั้งล่าสุด">
                        <img src="<?= e(baseUrl('assets/img/icons/kpi_completed.png')) ?>" alt="ไอคอนรับบริการล่าสุด" class="kpi-icon-3d">
                    </span>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($upcoming)): ?>
    <!-- การ์ดนัดหมายครั้งถัดไป พร้อมเช็กสถานะว่าจองคิวแล้วหรือยัง -->
    <div class="card-sk p-4 mb-4 sk-history-hero-card animate-in">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h2 class="h5 fw-bold text-gold mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-calendar2-heart-fill"></i>
                <span>นัดหมายต่อเนื่องครั้งถัดไปของคุณ (<?= $upcomingCount ?> รายการ)</span>
            </h2>
            <small class="text-white opacity-75">ระบบตรวจสอบอัตโนมัติว่าท่านจองคิววันนัดแล้วหรือยัง</small>
        </div>
        <div class="row g-3">
            <?php foreach ($upcoming as $up):
                $apptDate = (string)$up['next_appointment_date'];
                $apptKey = (int)$up['service_id'] . '|' . $apptDate;
                $matchedBooking = $bookedApptByServiceDate[$apptKey] ?? ($bookedApptByDate[$apptDate] ?? null);
                $daysMeta = historyDaysUntilLabel($apptDate, $todayStr);
                $upIconUrl = serviceIconUrl((int)$up['service_id'], $up['icon_image_path'] ?? null);
            ?>
                <div class="col-md-6">
                    <div class="sk-history-appt-item shadow-sm">
                        <div class="d-flex align-items-start gap-3">
                            <div class="service-icon-box service-icon-box-3d" style="width:46px;height:46px;">
                                <?php if ($upIconUrl): ?>
                                    <img src="<?= e($upIconUrl) ?>" alt="" class="service-icon-img">
                                <?php else: ?>
                                    <i class="bi <?= e($up['icon_class'] ?: 'bi-heart-pulse') ?> text-navy"></i>
                                <?php endif; ?>
                            </div>
                            <div class="sk-history-stat-body">
                                <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                                    <span class="fw-bold text-navy"><?= e(thaiDate($apptDate)) ?></span>
                                    <?php if ($daysMeta['label'] !== ''): ?>
                                        <span class="badge <?= e($daysMeta['class']) ?>"><?= e($daysMeta['label']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="fw-semibold small text-dark mb-1"><?= e($up['service_name']) ?></div>
                                <div class="small text-secondary">
                                    <i class="bi bi-chat-left-text me-1 text-gold-dark"></i><?= e($up['next_appointment_note'] ?: 'ติดตามผลการฟื้นฟูต่อเนื่อง') ?>
                                </div>
                                <div class="text-muted mt-1" style="font-size:0.74rem;">
                                    อ้างอิงจากผลตรวจวันที่ <?= e(thaiDate($up['service_date'], true)) ?> (<?= e($up['booking_code']) ?>)
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2 border-top no-print">
                            <?php if ($matchedBooking): ?>
                                <span class="badge bg-green-soft text-green border border-success-subtle py-2 px-2">
                                    <i class="bi bi-check-circle-fill me-1"></i>จองคิวแล้ว (<?= e($matchedBooking['booking_code']) ?> • <?= e($matchedBooking['time_slot']) ?>)
                                </span>
                                <a href="<?= e(baseUrl('user/bookings.php')) ?>" class="btn btn-sm btn-outline-sk">
                                    <i class="bi bi-ticket-detailed me-1"></i>ดูใบนัด
                                </a>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle py-2 px-2">
                                    <i class="bi bi-exclamation-circle me-1"></i>ยังไม่ได้จองคิววันนัด
                                </span>
                                <a href="<?= e(baseUrl('user/book.php?service_id=' . (int)$up['service_id'] . '&date=' . urlencode($apptDate))) ?>" class="btn btn-sm btn-sk flex-shrink-0">
                                    <i class="bi bi-calendar-check me-1"></i>จองคิววันนัด
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="card-sk p-4 animate-in stagger-1">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h2 class="h5 fw-bold text-navy mb-0">บันทึกประวัติการเข้ารับบริการย้อนหลัง</h2>
            <small class="text-secondary">แสดงรายละเอียดกิจกรรม ผลการฟื้นฟู สัญญาณชีพ และวันนัดหมายในแต่ละครั้ง</small>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap no-print">
            <span class="badge bg-navy-soft text-navy font-mono px-3 py-2" id="historyResultBadge"><?= $totalVisits ?> รายการ</span>
            <?php if (!empty($records)): ?>
                <div class="btn-group btn-group-sm" role="group" aria-label="สลับมุมมองประวัติ">
                    <button type="button" class="btn btn-outline-sk active" id="viewTimelineBtn" title="แสดงแบบไทม์ไลน์ (อ่านง่าย)">
                        <i class="bi bi-list-ul me-1"></i>ไทม์ไลน์
                    </button>
                    <button type="button" class="btn btn-outline-sk" id="viewTableBtn" title="แสดงแบบตาราง">
                        <i class="bi bi-table me-1"></i>ตาราง
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($records)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="bi bi-journal-medical"></i></div>
            <div class="fw-semibold mb-1">ยังไม่มีประวัติการเข้ารับบริการที่เสร็จสิ้น</div>
            <p class="small text-secondary mb-3">เมื่อท่านเข้ารับบริการและเจ้าหน้าที่บันทึกผลการฟื้นฟูแล้ว ข้อมูลและวันนัดหมายต่อเนื่องจะแสดงที่นี่</p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk">
                    <i class="bi bi-calendar-plus me-1"></i>จองคิวรับบริการ
                </a>
                <a href="<?= e(baseUrl('user/bookings.php')) ?>" class="btn btn-outline-sk">
                    <i class="bi bi-ticket-perforated me-1"></i>ตรวจสอบการจองปัจจุบัน
                </a>
            </div>
        </div>
    <?php else: ?>
        <!-- แถบค้นหาและตัวกรองประวัติ -->
        <div class="bg-light rounded-3 p-3 border mb-4 no-print">
            <div class="d-flex flex-wrap gap-2 mb-3 sk-history-filter-tabs" role="group" aria-label="ตัวกรองด่วน">
                <button type="button" class="btn btn-sm btn-sk js-hist-tab" data-tab="all">
                    ทั้งหมด (<?= $totalVisits ?>)
                </button>
                <button type="button" class="btn btn-sm btn-outline-sk js-hist-tab" data-tab="has_appt">
                    <i class="bi bi-calendar-event me-1"></i>มีนัดหมายต่อเนื่อง (<?= $withNextApptCount ?>)
                </button>
                <button type="button" class="btn btn-sm btn-outline-sk js-hist-tab" data-tab="has_screen">
                    <i class="bi bi-heart-pulse me-1"></i>มีผลตรวจ/คัดกรองสุขภาพ (<?= $withScreeningCount ?>)
                </button>
            </div>
            <div class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label for="histSearchInput" class="form-label mb-1">ค้นหาจากกิจกรรม ผลการรักษา หรือรหัสคิว</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-secondary"></i></span>
                        <input type="text" id="histSearchInput" class="form-control" placeholder="พิมพ์คำค้น เช่น ปวดเข่า, อบสมุนไพร, SK-...">
                    </div>
                </div>
                <div class="col-md-4 col-sm-6">
                    <label for="histCategoryFilter" class="form-label mb-1">โซน / หมวดหมู่บริการ</label>
                    <select id="histCategoryFilter" class="form-select form-select-sm">
                        <option value="">-- ทุกโซนบริการ --</option>
                        <?php foreach ($categoryOptions as $catName): ?>
                            <option value="<?= e($catName) ?>"><?= e($catName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 col-sm-4">
                    <label for="histYearFilter" class="form-label mb-1">ปี พ.ศ.</label>
                    <select id="histYearFilter" class="form-select form-select-sm">
                        <option value="">ทุกปี</option>
                        <?php foreach ($yearOptions as $yrAd => $yrLabel): ?>
                            <option value="<?= e((string)$yrAd) ?>"><?= e($yrLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1 col-sm-2 d-grid">
                    <button type="button" id="histResetBtn" class="btn btn-sm btn-outline-secondary" title="ล้างตัวกรอง">ล้าง</button>
                </div>
            </div>
        </div>

        <div id="histNoMatchBox" class="empty-state d-none mb-3">
            <div class="empty-state-icon"><i class="bi bi-search"></i></div>
            <div class="fw-semibold mb-1">ไม่พบประวัติที่ตรงกับเงื่อนไขที่ค้นหา</div>
            <p class="small text-secondary mb-2">ลองเปลี่ยนคำค้นหา หรือกดปุ่มด้านล่างเพื่อแสดงประวัติทั้งหมด</p>
            <button type="button" class="btn btn-sm btn-outline-sk" id="histResetEmptyBtn">แสดงประวัติทั้งหมด</button>
        </div>

        <!-- มุมมองที่ 1: ไทม์ไลน์การฟื้นฟูสุขภาพ (ค่าเริ่มต้น) -->
        <div id="historyTimelineWrap" class="sk-timeline">
            <?php foreach ($records as $r):
                $svcIcon = serviceIconUrl((int)$r['service_id'], $r['icon_image_path'] ?? null);
                $hasScreen = !empty($r['screening_result']) || !empty($r['blood_pressure']) || $r['temperature'] !== null;
                $hasNextAppt = !empty($r['next_appointment_date']);
                $yrAd = substr((string)$r['service_date'], 0, 4);
                $searchHaystack = mb_strtolower(
                    implode(' ', [
                        (string)$r['service_name'],
                        (string)$r['category'],
                        (string)$r['booking_code'],
                        (string)$r['patient_type'],
                        (string)$r['activities_performed'],
                        (string)$r['treatment_result'],
                        (string)($r['next_appointment_note'] ?? ''),
                        (string)($r['staff_name'] ?? ''),
                    ]),
                    'UTF-8'
                );
                $apptIsUpcoming = $hasNextAppt && ($r['next_appointment_date'] >= $todayStr);
                $apptMatch = $apptIsUpcoming
                    ? ($bookedApptByServiceDate[(int)$r['service_id'] . '|' . $r['next_appointment_date']]
                        ?? ($bookedApptByDate[$r['next_appointment_date']] ?? null))
                    : null;
            ?>
                <article class="sk-timeline-item js-hist-item"
                         data-category="<?= e((string)$r['category']) ?>"
                         data-year="<?= e($yrAd) ?>"
                         data-has-appt="<?= $hasNextAppt ? '1' : '0' ?>"
                         data-has-screen="<?= $hasScreen ? '1' : '0' ?>"
                         data-search="<?= e($searchHaystack) ?>">
                    <span class="sk-timeline-dot" aria-hidden="true"></span>
                    <div class="sk-timeline-card">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 pb-2 mb-3 border-bottom">
                            <div class="d-flex align-items-center gap-3">
                                <div class="service-icon-box service-icon-box-3d" style="width:46px;height:46px;">
                                    <?php if ($svcIcon): ?>
                                        <img src="<?= e($svcIcon) ?>" alt="" class="service-icon-img">
                                    <?php else: ?>
                                        <i class="bi <?= e($r['icon_class'] ?: 'bi-heart-pulse') ?> text-navy"></i>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                                        <span class="fw-bold text-navy"><?= e($r['service_name']) ?></span>
                                        <span class="badge <?= e(categoryBadgeClass((string)$r['category'])) ?>"><?= e($r['category']) ?></span>
                                    </div>
                                    <div class="small text-secondary d-flex flex-wrap align-items-center gap-2">
                                        <span class="font-mono text-navy fw-medium"><?= e($r['booking_code']) ?></span>
                                        <span>•</span>
                                        <span><?= e($r['patient_type']) ?></span>
                                        <?php if (!empty($r['time_slot'])): ?>
                                            <span>•</span>
                                            <span class="font-mono"><?= e($r['time_slot']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="text-md-end">
                                <div class="badge bg-navy text-white px-3 py-2">
                                    <i class="bi bi-calendar3 text-gold me-1"></i><?= e(thaiDate($r['service_date'])) ?>
                                </div>
                            </div>
                        </div>

                        <?php if ($hasScreen):
                            $scrMeta = !empty($r['screening_result']) ? screeningResultMeta((string)$r['screening_result']) : null;
                        ?>
                            <div class="sk-history-screening-bar d-flex flex-wrap align-items-center gap-3 small mb-3">
                                <span class="fw-semibold text-navy">
                                    <i class="bi bi-heart-pulse-fill text-danger me-1"></i>ผลคัดกรองสุขภาพเบื้องต้น:
                                </span>
                                <?php if ($scrMeta): ?>
                                    <span class="badge <?= e($scrMeta['class']) ?>"><?= e($scrMeta['label']) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($r['blood_pressure'])): ?>
                                    <span>ความดันโลหิต: <strong class="font-mono text-navy"><?= e($r['blood_pressure']) ?></strong> mmHg</span>
                                <?php endif; ?>
                                <?php if ($r['temperature'] !== null && $r['temperature'] !== ''): ?>
                                    <span>อุณหภูมิ: <strong class="font-mono text-navy"><?= e((string)$r['temperature']) ?></strong> °C</span>
                                <?php endif; ?>
                                <?php if (!empty($r['screening_staff_note'])): ?>
                                    <span class="text-secondary">หมายเหตุคัดกรอง: <?= e($r['screening_staff_note']) ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="sk-history-detail-box">
                                    <div class="small fw-bold text-navy mb-1">
                                        <i class="bi bi-activity text-gold-dark me-1"></i>กิจกรรมที่ดำเนินการ
                                    </div>
                                    <div class="small text-dark"><?= nl2br(e($r['activities_performed'])) ?></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="sk-history-detail-box sk-history-detail-result">
                                    <div class="small fw-bold text-green mb-1">
                                        <i class="bi bi-check2-circle me-1"></i>ผลการฟื้นฟู / คำแนะนำ
                                    </div>
                                    <div class="small text-dark"><?= nl2br(e($r['treatment_result'])) ?></div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3 pt-2 border-top small">
                            <div class="text-secondary">
                                <i class="bi bi-person-badge me-1 text-navy"></i>ผู้บันทึก: <strong class="text-navy"><?= e($r['staff_name'] ?? 'เจ้าหน้าที่ศูนย์ฯ') ?></strong>
                            </div>
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <?php if ($hasNextAppt): ?>
                                    <span class="badge bg-navy-soft text-navy border border-primary-subtle py-1 px-2">
                                        <i class="bi bi-calendar-event me-1"></i>นัดครั้งถัดไป: <?= e(thaiDate($r['next_appointment_date'], true)) ?>
                                        <?= !empty($r['next_appointment_note']) ? ' (' . e($r['next_appointment_note']) . ')' : '' ?>
                                    </span>
                                    <?php if ($apptIsUpcoming): ?>
                                        <?php if ($apptMatch): ?>
                                            <a href="<?= e(baseUrl('user/bookings.php')) ?>" class="badge bg-green-soft text-green border border-success-subtle text-decoration-none py-1 px-2 no-print">
                                                <i class="bi bi-check-circle-fill me-1"></i>จองคิวแล้ว (<?= e($apptMatch['booking_code']) ?>)
                                            </a>
                                        <?php else: ?>
                                            <a href="<?= e(baseUrl('user/book.php?service_id=' . (int)$r['service_id'] . '&date=' . urlencode((string)$r['next_appointment_date']))) ?>" class="btn btn-sm btn-sk py-0 px-2 no-print" style="font-size:0.76rem;">
                                                <i class="bi bi-calendar-plus me-1"></i>จองคิววันนัด
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">ไม่มีนัดหมายต่อเนื่องเพิ่มเติม</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <!-- มุมมองที่ 2: แบบตาราง (สลับได้ทันที) -->
        <div id="historyTableWrap" class="table-responsive d-none">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>วันที่รับบริการ</th>
                        <th>บริการ / สัญญาณชีพ</th>
                        <th>กิจกรรมที่ดำเนินการ</th>
                        <th>ผลการฟื้นฟู / คำแนะนำ</th>
                        <th>นัดหมายครั้งถัดไป</th>
                        <th>เจ้าหน้าที่ผู้บันทึก</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r):
                        $hasScreen = !empty($r['screening_result']) || !empty($r['blood_pressure']) || $r['temperature'] !== null;
                        $hasNextAppt = !empty($r['next_appointment_date']);
                        $yrAd = substr((string)$r['service_date'], 0, 4);
                        $searchHaystack = mb_strtolower(
                            implode(' ', [
                                (string)$r['service_name'],
                                (string)$r['category'],
                                (string)$r['booking_code'],
                                (string)$r['patient_type'],
                                (string)$r['activities_performed'],
                                (string)$r['treatment_result'],
                                (string)($r['next_appointment_note'] ?? ''),
                                (string)($r['staff_name'] ?? ''),
                            ]),
                            'UTF-8'
                        );
                    ?>
                        <tr class="js-hist-item"
                            data-category="<?= e((string)$r['category']) ?>"
                            data-year="<?= e($yrAd) ?>"
                            data-has-appt="<?= $hasNextAppt ? '1' : '0' ?>"
                            data-has-screen="<?= $hasScreen ? '1' : '0' ?>"
                            data-search="<?= e($searchHaystack) ?>">
                            <td class="text-nowrap fw-medium"><?= e(thaiDate($r['service_date'], true)) ?></td>
                            <td>
                                <div class="fw-semibold text-navy"><?= e($r['service_name']) ?></div>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <span class="badge <?= e(categoryBadgeClass((string)$r['category'])) ?>"><?= e($r['category']) ?></span>
                                    <span class="badge bg-light text-secondary border font-mono"><?= e($r['booking_code']) ?></span>
                                </div>
                                <?php if ($hasScreen): ?>
                                    <div class="text-secondary mt-1" style="font-size:0.74rem;">
                                        <?php if (!empty($r['blood_pressure'])): ?>BP <?= e($r['blood_pressure']) ?><?php endif; ?>
                                        <?php if ($r['temperature'] !== null && $r['temperature'] !== ''): ?> • T <?= e((string)$r['temperature']) ?>°C<?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= e($r['activities_performed']) ?></td>
                            <td class="small"><?= e($r['treatment_result']) ?></td>
                            <td class="small">
                                <?php if ($hasNextAppt): ?>
                                    <span class="badge bg-navy-soft text-navy"><?= e(thaiDate($r['next_appointment_date'], true)) ?></span>
                                    <div class="text-secondary mt-1"><?= e($r['next_appointment_note']) ?></div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= e($r['staff_name'] ?? 'เจ้าหน้าที่ศูนย์ฯ') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($records)): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const timelineWrap = document.getElementById('historyTimelineWrap');
    const tableWrap = document.getElementById('historyTableWrap');
    const viewTimelineBtn = document.getElementById('viewTimelineBtn');
    const viewTableBtn = document.getElementById('viewTableBtn');
    const resultBadge = document.getElementById('historyResultBadge');
    const noMatchBox = document.getElementById('histNoMatchBox');

    const searchIn = document.getElementById('histSearchInput');
    const catSel = document.getElementById('histCategoryFilter');
    const yearSel = document.getElementById('histYearFilter');
    const resetBtn = document.getElementById('histResetBtn');
    const resetEmptyBtn = document.getElementById('histResetEmptyBtn');
    const tabBtns = document.querySelectorAll('.js-hist-tab');

    let activeTab = 'all';
    const VIEW_KEY = 'sk_history_view';

    function setViewMode(mode, persist = true) {
        const isTable = mode === 'table';
        if (timelineWrap) timelineWrap.classList.toggle('d-none', isTable);
        if (tableWrap) tableWrap.classList.toggle('d-none', !isTable);
        if (viewTimelineBtn) viewTimelineBtn.classList.toggle('active', !isTable);
        if (viewTableBtn) viewTableBtn.classList.toggle('active', isTable);
        if (persist) {
            try { localStorage.setItem(VIEW_KEY, isTable ? 'table' : 'timeline'); } catch (e) {}
        }
    }

    try {
        const savedView = localStorage.getItem(VIEW_KEY);
        if (savedView === 'table') setViewMode('table', false);
    } catch (e) {}

    viewTimelineBtn?.addEventListener('click', () => setViewMode('timeline'));
    viewTableBtn?.addEventListener('click', () => setViewMode('table'));

    function applyHistoryFilters() {
        const q = (searchIn?.value || '').trim().toLowerCase();
        const cat = catSel?.value || '';
        const yr = yearSel?.value || '';

        let visibleTimeline = 0;
        document.querySelectorAll('#historyTimelineWrap .js-hist-item, #historyTableWrap .js-hist-item').forEach(el => {
            const matchTab = activeTab === 'all'
                || (activeTab === 'has_appt' && el.dataset.hasAppt === '1')
                || (activeTab === 'has_screen' && el.dataset.hasScreen === '1');
            const matchCat = !cat || el.dataset.category === cat;
            const matchYr = !yr || el.dataset.year === yr;
            const matchSearch = !q || (el.dataset.search || '').includes(q);
            const show = matchTab && matchCat && matchYr && matchSearch;
            el.classList.toggle('d-none', !show);
            if (show && el.closest('#historyTimelineWrap')) {
                visibleTimeline++;
            }
        });

        if (resultBadge) {
            resultBadge.textContent = visibleTimeline + ' รายการ';
        }
        if (noMatchBox) {
            noMatchBox.classList.toggle('d-none', visibleTimeline > 0);
        }

        const printBtn = document.getElementById('printHistoryReportBtn');
        if (printBtn) {
            const p = new URLSearchParams();
            p.set('autoprint', '1');
            if (activeTab !== 'all') p.set('tab', activeTab);
            if (cat) p.set('category', cat);
            if (yr) p.set('year', yr);
            if (q) p.set('q', q);
            printBtn.href = <?= json_encode(baseUrl('user/history_print.php')) ?> + '?' + p.toString();
        }
    }

    function resetFilters() {
        activeTab = 'all';
        tabBtns.forEach(b => {
            const isAll = b.dataset.tab === 'all';
            b.classList.toggle('btn-sk', isAll);
            b.classList.toggle('btn-outline-sk', !isAll);
        });
        if (searchIn) searchIn.value = '';
        if (catSel) catSel.value = '';
        if (yearSel) yearSel.value = '';
        applyHistoryFilters();
    }

    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            activeTab = btn.dataset.tab || 'all';
            tabBtns.forEach(b => {
                const active = b === btn;
                b.classList.toggle('btn-sk', active);
                b.classList.toggle('btn-outline-sk', !active);
            });
            applyHistoryFilters();
        });
    });

    searchIn?.addEventListener('input', applyHistoryFilters);
    catSel?.addEventListener('change', applyHistoryFilters);
    yearSel?.addEventListener('change', applyHistoryFilters);
    resetBtn?.addEventListener('click', resetFilters);
    resetEmptyBtn?.addEventListener('click', resetFilters);
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
