<?php
declare(strict_types=1);

$pageTitle = 'หน้าแรก';
$isFullBleedPage = true;
require_once __DIR__ . '/includes/header.php';
ensureServiceImageColumn($pdo);

$services = $pdo->query("
    SELECT * FROM services
    WHERE is_active = 1
    ORDER BY FIELD(category,
        'ห้องเครื่องออกกำลังกาย',
        'ห้องกายภาพบำบัด',
        'ตู้อบสมุนไพร'
    ), id ASC
")->fetchAll();

// สรุปคิววันนี้ (คำนวณตามโควตาจริงของแต่ละบริการและกลุ่ม daily_group)
$today = date('Y-m-d');
$todayDay = (int)date('N');

$todayCap = 0;
$todayBooked = 0;
$todayRemaining = 0;
$todayBreakdown = [];

if ($todayDay <= 5) {
    $schedCapStmt = $pdo->prepare("
        SELECT s.id AS service_id, s.service_name, s.daily_limit, s.daily_group,
               COALESCE(SUM(ss.max_capacity), 0) AS slot_sum_cap
        FROM service_schedules ss
        JOIN services s ON s.id = ss.service_id
        WHERE ss.day_of_week = ?
          AND ss.is_active = 1
          AND s.is_active = 1
        GROUP BY s.id, s.service_name, s.daily_limit, s.daily_group
        ORDER BY s.id ASC
    ");
    $schedCapStmt->execute([$todayDay]);
    $openTodayServices = $schedCapStmt->fetchAll();

    $bookedBySvcStmt = $pdo->prepare("
        SELECT service_id, COUNT(*) AS cnt
        FROM bookings
        WHERE booking_date = ? AND status <> 'cancelled'
        GROUP BY service_id
    ");
    $bookedBySvcStmt->execute([$today]);
    $bookedBySvcMap = [];
    foreach ($bookedBySvcStmt->fetchAll() as $bRow) {
        $bookedBySvcMap[(int)$bRow['service_id']] = (int)$bRow['cnt'];
    }

    $groupedRows = [];
    foreach ($openTodayServices as $oSvc) {
        $sid = (int)$oSvc['service_id'];
        $dLimit = $oSvc['daily_limit'] !== null ? (int)$oSvc['daily_limit'] : null;
        $dGroup = trim((string)($oSvc['daily_group'] ?? ''));
        $slotSum = (int)$oSvc['slot_sum_cap'];
        $svcBooked = $bookedBySvcMap[$sid] ?? 0;

        if ($dLimit !== null && $dGroup !== '') {
            $key = 'group:' . $dGroup;
            if (!isset($groupedRows[$key])) {
                $groupedRows[$key] = [
                    'title' => 'กลุ่มบริการร่วมโควตา',
                    'services' => [],
                    'cap' => $dLimit,
                    'slot_sum' => 0,
                    'booked' => 0,
                    'is_shared' => true,
                ];
            }
            $groupedRows[$key]['services'][] = (string)$oSvc['service_name'];
            $groupedRows[$key]['slot_sum'] += $slotSum;
            $groupedRows[$key]['booked'] += $svcBooked;
            $groupedRows[$key]['cap'] = min($dLimit, $groupedRows[$key]['slot_sum']);
        } else {
            $cap = $dLimit !== null ? min($dLimit, $slotSum) : $slotSum;
            $groupedRows['svc:' . $sid] = [
                'title' => (string)$oSvc['service_name'],
                'services' => [(string)$oSvc['service_name']],
                'cap' => $cap,
                'slot_sum' => $slotSum,
                'booked' => $svcBooked,
                'is_shared' => false,
            ];
        }
    }

    foreach ($groupedRows as $gRow) {
        $capVal = max(0, (int)$gRow['cap']);
        $bookedVal = max(0, (int)$gRow['booked']);
        $remVal = max(0, $capVal - $bookedVal);
        $todayCap += $capVal;
        $todayBooked += $bookedVal;
        $todayBreakdown[] = [
            'title' => $gRow['is_shared'] ? implode(' / ', $gRow['services']) : $gRow['title'],
            'is_shared' => $gRow['is_shared'],
            'cap' => $capVal,
            'booked' => $bookedVal,
            'remaining' => $remVal,
        ];
    }
    $todayRemaining = max(0, $todayCap - $todayBooked);
}

$grouped = [];
foreach ($services as $svc) {
    $grouped[$svc['category']][] = $svc;
}
?>

<!-- Hero Banner แบบที่ 1 (Full-Bleed ภาพศูนย์ฯ + ท้องฟ้าและต้นไม้ + แถบสถานะคิวเรียลไทม์ลอยขอบล่าง) -->
<section class="hero-lms-wrap animate-in">
    <div class="hero-lms-banner">
        <div class="hero-lms-bg">
            <img src="<?= e(baseUrl('assets/img/hero_center.jpg')) ?>?v=<?= (int)@filemtime(__DIR__ . '/assets/img/hero_center.jpg') ?>" alt="อาคารศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน" class="hero-lms-bg-img">
        </div>
        <div class="hero-lms-overlay"></div>
        <div class="hero-lms-inner">
            <div class="hero-lms-content">
                <div class="hero-lms-badge mb-3">
                    <i class="bi bi-hospital text-gold"></i>
                    <span>เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย จังหวัดนครราชสีมา</span>
                </div>
                <h1 class="hero-lms-title mb-3"><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?></h1>
                <p class="hero-lms-subtitle mb-4">
                    ระบบจองคิวออนไลน์และบริหารจัดการบริการส่งเสริมและฟื้นฟูสุขภาพสำหรับประชาชนในชุมชน
                    ตรวจสอบตารางวัน-เวลาจำนวนคิวว่าง ได้สะดวก รวดเร็ว
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($user): ?>
                        <?php if ($user['role'] === 'user'): ?>
                            <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk btn-lg px-4 shadow-sm">
                                <i class="bi bi-calendar-check me-2"></i>จองคิวทันที
                            </a>
                        <?php else: ?>
                            <a href="<?= e(baseUrl(roleHomePath($user['role']))) ?>" class="btn btn-sk btn-lg px-4 shadow-sm">
                                <i class="bi bi-speedometer2 me-2"></i>ไปที่ระบบงานของฉัน
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk btn-lg px-4 shadow-sm">
                            <i class="bi bi-calendar-plus me-2"></i>จองคิวทันที
                        </a>
                        <a href="<?= e(baseUrl('auth/login.php')) ?>" class="btn btn-navy btn-lg px-4 shadow-sm">
                            <i class="bi bi-box-arrow-in-right me-2"></i>เข้าสู่ระบบ
                        </a>
                    <?php endif; ?>
                    <a href="<?= e(baseUrl('services.php')) ?>" class="btn btn-hero-lms-outline btn-lg px-4">
                        <i class="bi bi-clock me-2"></i>ดูตารางบริการ
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- แถบสถานะคิววันนี้แบบเรียลไทม์ (Floating Overlap Status Bar) -->
    <div class="hero-lms-statusbar-container">
        <div class="hero-lms-statusbar">
            <div class="hero-lms-status-head">
                <span class="badge bg-navy px-3 py-2 rounded-pill">
                    <i class="bi bi-calendar-event me-1 text-gold"></i>สถานะคิววันนี้
                </span>
                <small class="text-secondary font-mono fw-medium"><?= e(thaiDate($today, true)) ?></small>
            </div>

            <?php if ($todayDay >= 6): ?>
                <div class="hero-lms-closed">
                    <i class="bi bi-calendar-week text-navy fs-5"></i>
                    <div>
                        <div class="fw-semibold text-navy small">วันเสาร์ - อาทิตย์ ศูนย์ฯ ปิดทำการ</div>
                        <small class="text-muted">สามารถจองคิวล่วงหน้าสำหรับวันจันทร์ - ศุกร์ได้ทันที</small>
                    </div>
                </div>
            <?php else: ?>
                <div class="hero-lms-metrics">
                    <button type="button" class="hero-lms-metric" data-bs-toggle="modal" data-bs-target="#todayQuotaDetailModal" title="คลิกเพื่อดูรายละเอียดจำนวนที่รองรับแยกตามบริการ">
                        <span class="hero-lms-metric-val text-navy"><?= $todayCap ?></span>
                        <span class="hero-lms-metric-lbl">รองรับ/วัน <i class="bi bi-info-circle ms-1 opacity-75" style="font-size:0.72rem;"></i></span>
                    </button>
                    <button type="button" class="hero-lms-metric hero-lms-metric-booked" data-bs-toggle="modal" data-bs-target="#todayQuotaDetailModal" title="คลิกเพื่อดูรายละเอียดคิวที่จองแล้ววันนี้">
                        <span class="hero-lms-metric-val text-primary"><?= $todayBooked ?></span>
                        <span class="hero-lms-metric-lbl">จองแล้ว <i class="bi bi-info-circle ms-1 opacity-75" style="font-size:0.72rem;"></i></span>
                    </button>
                    <button type="button" class="hero-lms-metric hero-lms-metric-accent" data-bs-toggle="modal" data-bs-target="#todayQuotaDetailModal" title="คลิกเพื่อดูรายละเอียดคิวว่างวันนี้">
                        <span class="hero-lms-metric-val text-gold-dark"><?= $todayRemaining ?></span>
                        <span class="hero-lms-metric-lbl text-gold-dark fw-semibold">คิวว่าง <i class="bi bi-info-circle ms-1 opacity-75" style="font-size:0.72rem;"></i></span>
                    </button>
                </div>
            <?php endif; ?>

            <div class="hero-lms-contact">
                <div><i class="bi bi-clock text-navy me-1"></i>เปิดบริการ: จันทร์ - ศุกร์ (09:00 - 16:00 น.)</div>
                <div><i class="bi bi-telephone text-navy me-1"></i>โทร. <span class="font-mono fw-semibold text-navy">098-6238254</span> (กุ้ง)</div>
            </div>
        </div>
    </div>
</section>

<!-- 4 ขั้นตอนการใช้งานแบบโปร่งสบาย (กดเข้าไปยังเมนูที่เหมาะสมของแต่ละขั้นตอนได้) -->
<?php
$step1Url = $user ? baseUrl('user/profile.php') : baseUrl('auth/register.php');
$step2Url = baseUrl('services.php');
$step3Url = ($user && in_array($user['role'], ['staff', 'admin'], true))
    ? baseUrl('staff/dashboard.php')
    : baseUrl('user/book.php?service_id=6');
$step4Url = $user
    ? ($user['role'] === 'user' ? baseUrl('user/history.php') : baseUrl(roleHomePath($user['role'])))
    : baseUrl('user/bookings.php');
?>
<section class="mb-5 animate-in stagger-1">
    <div class="row g-3">
        <div class="col-6 col-md-3">
            <a href="<?= e($step1Url) ?>" class="card-sk card-sk-interactive step-card-link p-3 p-md-4 h-100 text-center">
                <div class="service-icon-box service-icon-box-3d mx-auto mb-2">
                    <img src="<?= e(baseUrl('assets/img/icons/step_1.png')) ?>" alt="สมัคร/เข้าสู่ระบบ" class="service-icon-img">
                </div>
                <h2 class="h6 fw-bold text-navy mb-1">1. สมัคร/เข้าสู่ระบบ</h2>
                <p class="small text-secondary mb-0">ลงทะเบียนพร้อม PDPA หรือจัดการข้อมูลส่วนตัว</p>
                <span class="step-arrow mt-auto pt-2"><?= $user ? 'ดูข้อมูลส่วนตัว' : 'ไปหน้าสมัครสมาชิก' ?> <i class="bi bi-arrow-right-short"></i></span>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="<?= e($step2Url) ?>" class="card-sk card-sk-interactive step-card-link p-3 p-md-4 h-100 text-center">
                <div class="service-icon-box service-icon-box-3d mx-auto mb-2">
                    <img src="<?= e(baseUrl('assets/img/icons/step_2.png')) ?>" alt="เลือกวันและบริการ" class="service-icon-img">
                </div>
                <h2 class="h6 fw-bold text-navy mb-1">2. เลือกวันและบริการ</h2>
                <p class="small text-secondary mb-0">ตรวจสอบวันเปิดบริการและคิวว่างแบบเรียลไทม์</p>
                <span class="step-arrow mt-auto pt-2">ดูบริการและตาราง <i class="bi bi-arrow-right-short"></i></span>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="<?= e($step3Url) ?>" class="card-sk card-sk-interactive step-card-link p-3 p-md-4 h-100 text-center">
                <div class="service-icon-box service-icon-box-3d mx-auto mb-2">
                    <img src="<?= e(baseUrl('assets/img/icons/step_3.png')) ?>" alt="คัดกรองสุขภาพ" class="service-icon-img">
                </div>
                <h2 class="h6 fw-bold text-navy mb-1">3. คัดกรองสุขภาพ</h2>
                <p class="small text-secondary mb-0">ตอบแบบคัดกรองก่อนเข้ารับบริการอบสมุนไพร</p>
                <span class="step-arrow mt-auto pt-2"><?= ($user && in_array($user['role'], ['staff', 'admin'], true)) ? 'ตรวจคัดกรองผู้รับบริการ' : 'กรอกคัดกรอง/จองคิว' ?> <i class="bi bi-arrow-right-short"></i></span>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="<?= e($step4Url) ?>" class="card-sk card-sk-interactive step-card-link p-3 p-md-4 h-100 text-center">
                <div class="service-icon-box service-icon-box-3d mx-auto mb-2">
                    <img src="<?= e(baseUrl('assets/img/icons/step_4.png')) ?>" alt="รับบริการ/นัดหมาย" class="service-icon-img">
                </div>
                <h2 class="h6 fw-bold text-navy mb-1">4. รับบริการ/นัดหมาย</h2>
                <p class="small text-secondary mb-0">รับแจ้งเตือนคิวและติดตามวันนัดครั้งถัดไป</p>
                <span class="step-arrow mt-auto pt-2">ตรวจสอบนัดหมาย <i class="bi bi-arrow-right-short"></i></span>
            </a>
        </div>
    </div>
</section>

<!-- แสดงปฏิทินตารางนัดหมายผู้รับบริการสำหรับเจ้าหน้าที่/ผู้ดูแลระบบ และแสดงตารางบริการสำหรับประชาชนทั่วไป -->
<section class="mb-5">
    <?php if ($user && in_array($user['role'], ['staff', 'admin'], true)): ?>
        <?php require __DIR__ . '/includes/booking_calendar.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/includes/schedule_table.php'; ?>
    <?php endif; ?>
</section>

<!-- บริการสุขภาพทั้งหมด 3 โซน (แบบแท็บเลือกประเภท ดูง่าย) -->
<?php
$zoneKeys = array_keys($grouped);
$defaultZone = in_array('ห้องกายภาพบำบัด', $zoneKeys, true) ? 'ห้องกายภาพบำบัด' : ($zoneKeys[0] ?? '');
$catIconCustomMap = getCategoryIconCustomMap($pdo);
?>
<section class="mb-5" id="servicesByZone">
    <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3 animate-in">
        <div>
            <h2 class="h4 fw-bold text-navy mb-1">บริการสุขภาพทั้งหมด <?= count($grouped) ?> โซน (<?= count($services) ?> บริการ)</h2>
            <p class="text-secondary mb-0">เลือกประเภทโซนบริการด้านล่างเพื่อดูรายการบริการในโซนนั้น ๆ</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($user && in_array($user['role'], ['admin', 'staff'], true)): ?>
                <a href="<?= e(baseUrl('admin/services.php')) ?>" class="btn btn-sk btn-sm px-3 py-2">
                    <i class="bi bi-images me-1"></i>จัดการรูปภาพและบริการ
                </a>
            <?php endif; ?>
            <a href="<?= e(baseUrl('services.php')) ?>" class="btn btn-outline-sk btn-sm px-3 py-2">
                ดูตารางบริการทั้งหมด <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>

    <!-- ปุ่มแท็บเลือกโซนบริการ 3 ประเภท (ขนาดกะทัดรัด + ไอคอน 3D ปรับแก้ได้) -->
    <div class="sk-zone-tabs mb-4" role="tablist" aria-label="เลือกโซนบริการสุขภาพ">
        <?php $zIdx = 0; foreach ($grouped as $catName => $items):
            $zIdx++;
            $isActive = ($catName === $defaultZone);
            $tabId = 'zone-tab-' . $zIdx;
            $paneId = 'zone-pane-' . $zIdx;
            $zIconUrl = categoryIconUrl($pdo, $catName, $catIconCustomMap[$catName] ?? null);
        ?>
            <button type="button"
                    class="sk-zone-tab <?= $isActive ? 'active' : '' ?>"
                    id="<?= e($tabId) ?>"
                    data-bs-toggle="pill"
                    data-bs-target="#<?= e($paneId) ?>"
                    role="tab"
                    aria-controls="<?= e($paneId) ?>"
                    aria-selected="<?= $isActive ? 'true' : 'false' ?>">
                <span class="sk-zone-tab-icon-wrap">
                    <?php if ($zIconUrl): ?>
                        <img src="<?= e($zIconUrl) ?>" alt="ไอคอน <?= e($catName) ?>" class="sk-zone-tab-icon-img">
                    <?php else: ?>
                        <i class="bi bi-grid"></i>
                    <?php endif; ?>
                </span>
                <span class="sk-zone-tab-meta">
                    <span class="sk-zone-tab-title"><?= e($catName) ?></span>
                    <span class="sk-zone-tab-count"><?= count($items) ?> บริการ</span>
                </span>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- รายการบริการของโซนที่เลือก (ปรับขนาดการ์ดตามจำนวนบริการอัตโนมัติ) -->
    <div class="tab-content" id="zoneTabContent">
        <?php $zIdx = 0; foreach ($grouped as $catName => $items):
            $zIdx++;
            $isActive = ($catName === $defaultZone);
            $tabId = 'zone-tab-' . $zIdx;
            $paneId = 'zone-pane-' . $zIdx;
            $itemCount = count($items);
            if ($itemCount === 1) {
                $colClass = 'col-md-8 col-lg-6 col-xl-5';
                $photoWrapMod = 'service-photo-wrap-zone-lg';
            } elseif ($itemCount === 2) {
                $colClass = 'col-md-6 col-lg-5';
                $photoWrapMod = 'service-photo-wrap-zone-md';
            } else {
                $colClass = 'col-sm-6 col-lg-6 col-xl-3';
                $photoWrapMod = 'service-photo-wrap-zone';
            }
        ?>
            <div class="tab-pane fade <?= $isActive ? 'show active' : '' ?>"
                 id="<?= e($paneId) ?>"
                 role="tabpanel"
                 aria-labelledby="<?= e($tabId) ?>">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <h3 class="h6 fw-bold text-navy mb-0 d-flex align-items-center gap-2">
                        <span><?= e($catName) ?></span>
                        <span class="text-secondary fw-normal">• <?= $itemCount ?> บริการ</span>
                    </h3>
                </div>

                <div class="row g-3">
                    <?php foreach ($items as $svc):
                        $svcPhoto = serviceImageUrl((int)$svc['id'], $svc['image_path'] ?? null);
                        $svcIcon3d = serviceIconUrl((int)$svc['id'], $svc['icon_image_path'] ?? null);
                    ?>
                        <div class="<?= e($colClass) ?>">
                            <div class="card-sk card-sk-interactive p-3 h-100 d-flex flex-column sk-zone-service-card">
                                <div class="service-photo-wrap <?= e($photoWrapMod) ?> mb-2 mx-auto">
                                    <?php if ($svcPhoto): ?>
                                        <img src="<?= e($svcPhoto) ?>"
                                             alt="<?= e($svc['service_name']) ?>"
                                             class="service-photo-img">
                                    <?php else: ?>
                                        <div class="service-photo-placeholder">
                                            <i class="bi <?= e($svc['icon_class']) ?> fs-2 opacity-75"></i>
                                            <span class="small opacity-75">ยังไม่มีรูปภาพ</span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($user && in_array($user['role'], ['admin', 'staff'], true)): ?>
                                        <a href="<?= e(baseUrl('admin/services.php?edit_id=' . (int)$svc['id'])) ?>"
                                           class="service-photo-edit-badge"
                                           title="แก้ไขรูปภาพ ไอคอน และข้อมูลบริการนี้">
                                            <i class="bi bi-camera-fill"></i>แก้ไขรูป/ไอคอน
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <?php if ($svcIcon3d): ?>
                                        <div class="service-icon-box service-icon-box-3d sk-zone-card-icon">
                                            <img src="<?= e($svcIcon3d) ?>" alt="ไอคอน <?= e($svc['service_name']) ?>" class="service-icon-img">
                                        </div>
                                    <?php else: ?>
                                        <div class="service-icon-box <?= e(categoryBadgeClass($catName)) ?> sk-zone-card-icon">
                                            <i class="bi <?= e($svc['icon_class']) ?>"></i>
                                        </div>
                                    <?php endif; ?>
                                    <h4 class="fw-bold text-navy mb-0 sk-zone-card-title min-w-0"><?= e($svc['service_name']) ?></h4>
                                </div>

                                <div class="d-flex flex-wrap gap-1 mb-2 sk-zone-badges">
                                    <?php if (!empty($svc['schedule_note'])): ?>
                                        <span class="badge bg-navy-soft text-navy sk-zone-badge"><?= e($svc['schedule_note']) ?></span>
                                    <?php endif; ?>
                                    <?php if ((int)$svc['requires_screening'] === 1): ?>
                                        <span class="badge bg-gold-soft text-gold-dark border border-warning-subtle sk-zone-badge">
                                            ต้องคัดกรอง
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <p class="small text-secondary flex-grow-1 mb-3 <?= $itemCount <= 2 ? 'sk-zone-card-desc-full' : 'sk-zone-card-desc' ?>"><?= e($svc['description']) ?></p>

                                <div class="d-flex align-items-center justify-content-between gap-2 pt-2 border-top flex-wrap">
                                    <a href="<?= e(baseUrl('services.php?service_id=' . (int)$svc['id'])) ?>" class="small text-navy fw-semibold text-decoration-none text-nowrap">
                                        รายละเอียด <i class="bi bi-chevron-right"></i>
                                    </a>
                                    <a href="<?= e(baseUrl('user/book.php?service_id=' . (int)$svc['id'])) ?>" class="btn btn-sm btn-sk px-3 text-nowrap">
                                        จองคิว
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- ที่ตั้งและการเดินทาง (Google Maps พิกัดจริงของศูนย์ฯ) -->
<?php
    // พิกัดจริง: 15°12'47.0"N 102°33'17.4"E (15.213056, 102.554833)
    $centerLat = '15.213056';
    $centerLng = '102.554833';
    $centerDms = '15°12\'47.0"N 102°33\'17.4"E';
    $centerEmbedMapUrl = "https://maps.google.com/maps?q={$centerLat},{$centerLng}&z=16&hl=th&output=embed";
    $centerDirectionsUrl = "https://www.google.com/maps/dir/?api=1&destination={$centerLat},{$centerLng}";
?>
<section id="locationSection" class="mb-4 animate-in stagger-2">
    <div class="card-sk sk-location-card p-3 p-lg-4 overflow-hidden">
        <div class="row g-3 align-items-center">
            <!-- ด้านซ้าย: ชื่อศูนย์ ที่อยู่ เวลาเปิดบริการ และปุ่มนำทางสีเหลืองทอง -->
            <div class="col-lg-5 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                        <span class="badge bg-navy-soft text-navy px-2 py-1">
                            <i class="bi bi-geo-alt-fill text-gold me-1"></i>ที่ตั้งและการเดินทาง
                        </span>
                    </div>
                    <h2 class="h5 fw-bold text-navy mb-1">
                        <?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?>
                    </h2>
                    <p class="small text-secondary mb-2">
                        ตรวจสอบตำแหน่งที่ตั้งจริงของศูนย์ฯ และกดเปิดเส้นทางเพื่อเดินทางมายังศูนย์ได้อย่างสะดวก
                    </p>

                    <div class="d-flex flex-column gap-2">
                        <div class="sk-location-info-item sk-hover-item py-2 px-3 rounded-3 border bg-light">
                            <div class="d-flex align-items-start gap-2">
                                <span class="sk-location-icon-badge bg-navy text-white">
                                    <i class="bi bi-hospital-fill text-gold"></i>
                                </span>
                                <div class="small lh-sm">
                                    <div class="fw-bold text-navy"><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?></div>
                                    <div class="text-dark mt-1">เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย จังหวัดนครราชสีมา</div>
                                </div>
                            </div>
                        </div>

                        <div class="sk-location-info-item sk-hover-item py-2 px-3 rounded-3 border bg-light">
                            <div class="d-flex align-items-start gap-2">
                                <span class="sk-location-icon-badge bg-gold text-white">
                                    <i class="bi bi-clock-fill"></i>
                                </span>
                                <div class="small lh-sm">
                                    <div class="fw-bold text-navy">วันจันทร์ - วันศุกร์ เวลา 09:00 - 16:00 น.</div>
                                    <div class="text-secondary mt-1">พัก 12:00 - 13:00 น. (ปิดเสาร์-อาทิตย์ และวันหยุดราชการ)</div>
                                </div>
                            </div>
                        </div>

                        <div class="sk-location-info-item sk-hover-item py-2 px-3 rounded-3 border bg-light">
                            <div class="d-flex align-items-start gap-2">
                                <span class="sk-location-icon-badge bg-navy-soft text-navy">
                                    <i class="bi bi-telephone-fill"></i>
                                </span>
                                <div class="small lh-sm">
                                    <div class="fw-semibold text-navy">
                                        โทร. <span class="font-mono">098-6238254</span> (กุ้ง)
                                    </div>
                                    <div class="text-secondary font-mono mt-1" style="font-size:0.78rem;">
                                        พิกัด: <?= e($centerDms) ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-3 pt-2 border-top d-flex flex-wrap gap-2">
                    <a href="<?= e($centerDirectionsUrl) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="btn btn-sk px-4 py-2 fw-semibold flex-grow-1 shadow-sm">
                        <i class="bi bi-sign-turn-right-fill me-2"></i>นำทางด้วย Google Maps
                    </a>
                </div>
            </div>

            <!-- ด้านขวา: แผนที่ Google Maps -->
            <div class="col-lg-7 d-flex flex-column">
                <div class="sk-map-frame-wrap">
                    <iframe
                        src="<?= e($centerEmbedMapUrl) ?>"
                        class="sk-map-iframe"
                        title="แผนที่ <?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?>"
                        loading="lazy"
                        allowfullscreen
                        referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2 small text-secondary">
                    <span>
                        <i class="bi bi-pin-map-fill text-gold me-1"></i>พิกัดศูนย์ฯ: <span class="font-mono text-navy"><?= e($centerDms) ?></span>
                    </span>
                    <a href="<?= e($centerDirectionsUrl) ?>" target="_blank" rel="noopener noreferrer" class="text-navy fw-semibold text-decoration-none">
                        เปิดแผนที่ขนาดใหญ่ <i class="bi bi-box-arrow-up-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php if ($todayDay <= 5): ?>
<!-- Modal แสดงรายละเอียดจำนวนคิววันนี้แยกตามบริการ/กลุ่มโควตา -->
<div class="modal fade" id="todayQuotaDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-navy text-white rounded-top-4">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-calendar2-check text-gold me-2"></i>รายละเอียดสถานะคิววันนี้ (<?= e(thaiDate($today)) ?>)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-2 mb-3 text-center">
                    <div class="col-4">
                        <div class="p-2 rounded-3 bg-light border">
                            <div class="small text-secondary">รองรับทั้งหมด</div>
                            <div class="h5 fw-bold text-navy mb-0 font-mono"><?= $todayCap ?></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 rounded-3 bg-light border">
                            <div class="small text-secondary">จองแล้ว</div>
                            <div class="h5 fw-bold text-primary mb-0 font-mono"><?= $todayBooked ?></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 rounded-3 bg-gold-soft border border-warning-subtle">
                            <div class="small text-gold-dark fw-semibold">คิวว่างคงเหลือ</div>
                            <div class="h5 fw-bold text-gold-dark mb-0 font-mono"><?= $todayRemaining ?></div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>บริการ / กลุ่มโควตาที่เปิดวันนี้</th>
                                <th class="text-center">รองรับ/วัน</th>
                                <th class="text-center">จองแล้ว</th>
                                <th class="text-center">คิวว่าง</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($todayBreakdown as $tb): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-navy"><?= e($tb['title']) ?></div>
                                        <?php if ($tb['is_shared']): ?>
                                            <span class="badge bg-gold-soft text-gold-dark border border-warning-subtle" style="font-size:0.7rem;">
                                                นับโควตารวมกันต่อวัน
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center font-mono fw-semibold text-navy"><?= (int)$tb['cap'] ?></td>
                                    <td class="text-center font-mono text-primary fw-semibold"><?= (int)$tb['booked'] ?></td>
                                    <td class="text-center">
                                        <span class="badge font-mono <?= $tb['remaining'] > 0 ? 'bg-green-soft text-green' : 'bg-red-soft text-red' ?>">
                                            <?= $tb['remaining'] > 0 ? 'ว่าง ' . (int)$tb['remaining'] : 'เต็ม' ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top">
                <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk btn-sm">
                    <i class="bi bi-calendar-plus me-1"></i>ไปหน้าจองคิวบริการ
                </a>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
