<?php
// มุมมองแดชบอร์ดกลางของระบบ (ใช้ร่วมกันทั้ง 3 บทบาท: แอดมิน, เจ้าหน้าที่, ผู้บริหาร)
if (!isset($user) || !$user || !in_array($user['role'], ['staff', 'admin', 'executive'], true)) {
    redirect('index.php');
}

require __DIR__ . '/dashboard_data.php';

$dashSeenBookingId = in_array($user['role'], ['staff', 'admin'], true)
    ? getStaffSeenId($pdo, (int)$user['id'], 'bookings')
    : 0;
$canManageSystem = in_array($user['role'], ['staff', 'admin'], true);

$dashSelfScript = match ($user['role']) {
    'admin' => 'admin/dashboard.php',
    'executive' => 'executive/dashboard.php',
    default => 'staff/system_dashboard.php',
};
$printReportUrl = baseUrl('staff/dashboard_print.php' . ($dashFilterQuery !== '' ? '?' . $dashFilterQuery . '&autoprint=1' : '?autoprint=1'));

$pageTitle = 'แดชบอร์ดของระบบ';
require_once __DIR__ . '/header.php';
?>

<style>
@media print {
    @page {
        size: A4 portrait;
        margin: 10mm 11mm 13mm 11mm;
    }
    .dash-print-sec1 .stat-card {
        padding: 0.55rem 0.7rem !important;
    }
    .dash-print-sec1 .stat-card .fs-2 {
        font-size: 1.3rem !important;
    }
    .dash-print-sec1 .card-sk {
        padding: 0.65rem 0.85rem !important;
    }
    .dash-print-sec1 canvas {
        max-height: 155px !important;
        width: 100% !important;
    }
    .dash-print-sec1 .row.g-3,
    .dash-print-sec1 .row.g-4 {
        --bs-gutter-y: 0.65rem;
        --bs-gutter-x: 0.75rem;
        margin-bottom: 0.65rem !important;
    }
}
</style>

<div class="print-header text-center mb-3 pb-2 border-bottom border-dark">
    <h4 class="fw-bold mb-1">รายงานสรุปภาพรวมระบบและการให้บริการ (แดชบอร์ดของระบบ)</h4>
    <div><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?> เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย จังหวัดนครราชสีมา</div>
    <small>ช่วงข้อมูล: <?= e($filterSummaryLabel) ?> | ออกรายงานวันที่ <?= e(thaiDate(date('Y-m-d'))) ?> | โดย <?= e($user['full_name']) ?></small>
</div>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 no-print animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">แดชบอร์ดของระบบ</h1>
        <p class="text-secondary mb-0">ภาพรวมผู้รับบริการ เจ้าหน้าที่ บริการ ตารางนัดหมาย สถิติการใช้บริการ และรายงานสรุป (มุมมองเดียวกันทั้ง 3 บทบาท)</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if ($user['role'] === 'admin'): ?>
            <a href="<?= e(baseUrl('admin/users.php')) ?>" class="btn btn-outline-sk"><i class="bi bi-person-gear me-1"></i>จัดการผู้ใช้/จนท.</a>
        <?php endif; ?>
        <?php if ($canManageSystem): ?>
            <a href="<?= e(baseUrl('admin/services.php')) ?>" class="btn btn-outline-sk"><i class="bi bi-list-check me-1"></i>จัดการบริการ</a>
            <a href="<?= e(baseUrl('admin/schedules.php')) ?>" class="btn btn-outline-sk"><i class="bi bi-calendar-week me-1"></i>จัดการตารางเวลา</a>
        <?php endif; ?>
        <a href="<?= e(baseUrl('staff/daily_attendance.php')) ?>" class="btn btn-outline-sk"><i class="bi bi-calendar-day me-1"></i>ตารางรายวัน</a>
        <a href="<?= e(baseUrl('staff/monthly_attendance.php')) ?>" class="btn btn-outline-sk"><i class="bi bi-table me-1"></i>ตารางรายเดือน</a>
        <a href="<?= e(baseUrl('staff/reports.php')) ?>" class="btn btn-outline-sk"><i class="bi bi-file-earmark-text me-1"></i>บันทึกข้อความ</a>
        <a href="<?= e($printReportUrl) ?>" target="_blank" class="btn btn-sk">
            <i class="bi bi-printer-fill me-1"></i>พิมพ์รายงานภาพรวม (A4)
        </a>
    </div>
</div>

<!-- ตัวกรองข้อมูลบนหน้าแดชบอร์ด (ส่งต่อค่าตัวกรองไปยังหน้าพิมพ์รายงานอัตโนมัติ) -->
<form method="get" action="<?= e(baseUrl($dashSelfScript)) ?>" class="card-sk p-3 p-md-4 mb-4 filter-form no-print animate-in">
    <div class="row g-3 align-items-end">
        <div class="col-6 col-md-2">
            <label for="dashStartDate" class="form-label small mb-1">ตั้งแต่วันที่</label>
            <input type="date" id="dashStartDate" name="start_date" value="<?= e($startDate) ?>" class="form-control form-control-sm">
        </div>
        <div class="col-6 col-md-2">
            <label for="dashEndDate" class="form-label small mb-1">ถึงวันที่</label>
            <input type="date" id="dashEndDate" name="end_date" value="<?= e($endDate) ?>" class="form-control form-control-sm">
        </div>
        <div class="col-md-3">
            <label for="dashServiceFilter" class="form-label small mb-1">ประเภทบริการ</label>
            <select id="dashServiceFilter" name="service_id" class="form-select form-select-sm">
                <option value="0">-- ทุกบริการ --</option>
                <?php foreach ($allServicesList as $sv): ?>
                    <option value="<?= (int)$sv['id'] ?>" <?= $filterServiceId === (int)$sv['id'] ? 'selected' : '' ?>>
                        <?= e($sv['service_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="dashStatusFilter" class="form-label small mb-1">สถานะคิว</label>
            <select id="dashStatusFilter" name="status" class="form-select form-select-sm">
                <option value="">-- ทุกสถานะ --</option>
                <?php foreach (['confirmed', 'waiting', 'in_progress', 'completed', 'cancelled'] as $stKey): ?>
                    <option value="<?= e($stKey) ?>" <?= $filterStatus === $stKey ? 'selected' : '' ?>>
                        <?= e(bookingStatusMeta($stKey)['label']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-sk flex-grow-1">
                <i class="bi bi-funnel me-1"></i>กรองข้อมูล
            </button>
            <a href="<?= e(baseUrl($dashSelfScript)) ?>" class="btn btn-sm btn-outline-sk" title="แสดงข้อมูลทั้งหมด">ทั้งหมด</a>
            <a href="<?= e($printReportUrl) ?>" target="_blank" class="btn btn-sm btn-outline-sk" title="เปิดตัวอย่างพิมพ์รายงาน 2 หน้า A4">
                <i class="bi bi-file-earmark-pdf"></i>
            </a>
        </div>
    </div>
    <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center flex-wrap gap-2 small text-secondary">
        <span><i class="bi bi-calendar-range text-gold me-1"></i>กำลังแสดงข้อมูล: <strong class="text-navy"><?= e($filterSummaryLabel) ?></strong></span>
        <div class="d-flex gap-1 flex-wrap">
            <?php
                $todayIso = date('Y-m-d');
                $monthStartIso = date('Y-m-01');
                $weekAgoIso = date('Y-m-d', strtotime('-6 days'));
            ?>
            <a href="<?= e(baseUrl($dashSelfScript . '?start_date=' . $todayIso . '&end_date=' . $todayIso)) ?>" class="badge bg-navy-soft text-navy text-decoration-none px-2 py-1">วันนี้</a>
            <a href="<?= e(baseUrl($dashSelfScript . '?start_date=' . $weekAgoIso . '&end_date=' . $todayIso)) ?>" class="badge bg-navy-soft text-navy text-decoration-none px-2 py-1">7 วันล่าสุด</a>
            <a href="<?= e(baseUrl($dashSelfScript . '?start_date=' . $monthStartIso . '&end_date=' . $todayIso)) ?>" class="badge bg-navy-soft text-navy text-decoration-none px-2 py-1">เดือนนี้</a>
        </div>
    </div>
</form>

<!-- ส่วนที่ 1: สรุปตัวเลขภาพรวมและแผนภูมิสถิติ -->
<div class="print-keep-together dash-print-sec1 mb-4">
    <h2 class="h6 fw-bold text-navy mb-3 print-section-title">1. สรุปตัวเลขภาพรวมและแผนภูมิสถิติการให้บริการ</h2>

    <!-- KPIs รวมทั้งหมด -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3 animate-in stagger-1">
            <div class="stat-card p-3 p-md-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-secondary fw-medium">ผู้รับบริการ / ประชาชน</span>
                    <span class="badge bg-navy-soft text-navy"><i class="bi bi-people"></i></span>
                </div>
                <div class="fs-2 fw-bold font-mono text-navy"><?= $hasAnyBookingFilter ? $filteredActiveUsers : $totalUsers ?> <small class="fs-6 fw-normal text-secondary">คน</small></div>
                <small class="text-secondary">
                    <?= $hasAnyBookingFilter ? "ในระบบ {$totalUsers} คน (60+ ปี {$elderlyCount} คน)" : "ผู้สูงอายุ (60+ ปี): <strong class=\"font-mono\">{$elderlyCount}</strong> คน" ?>
                </small>
            </div>
        </div>
        <div class="col-6 col-lg-3 animate-in stagger-2">
            <div class="stat-card p-3 p-md-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-secondary fw-medium">เจ้าหน้าที่ &amp; บริการที่เปิด</span>
                    <span class="badge bg-indigo-soft text-indigo"><i class="bi bi-person-badge"></i></span>
                </div>
                <div class="fs-2 fw-bold font-mono text-indigo"><?= $totalStaff ?> <small class="fs-6 fw-normal text-secondary">จนท.</small></div>
                <small class="text-secondary">บริการเปิดใช้งาน <strong class="font-mono"><?= $totalServices ?></strong> รายการ</small>
            </div>
        </div>
        <div class="col-6 col-lg-3 animate-in stagger-3">
            <div class="stat-card p-3 p-md-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-secondary fw-medium">ยอดจองสะสม / วันนี้</span>
                    <span class="badge bg-gold-soft text-gold-dark"><i class="bi bi-calendar2-check"></i></span>
                </div>
                <div class="fs-2 fw-bold font-mono text-gold-dark"><?= $filterStatus === 'cancelled' ? $totalBookingsAll : $totalBookings ?> <small class="fs-6 fw-normal text-secondary">(วันนี้ <?= $todayBookings ?>)</small></div>
                <small class="text-secondary">ยกเลิก <span class="font-mono"><?= $cancelledBookings ?></span> ครั้ง</small>
            </div>
        </div>
        <div class="col-6 col-lg-3 animate-in stagger-4">
            <div class="stat-card p-3 p-md-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-secondary fw-medium">ให้บริการเสร็จสิ้นแล้ว</span>
                    <span class="badge bg-green-soft text-green"><i class="bi bi-check-circle"></i></span>
                </div>
                <div class="fs-2 fw-bold font-mono text-green"><?= $completedBookings ?> <small class="fs-6 fw-normal text-secondary">ครั้ง</small></div>
                <small class="text-secondary">อัตราสำเร็จ <strong class="font-mono"><?= $completionRate ?>%</strong></small>
            </div>
        </div>
    </div>

    <!-- กราฟสถิติชุดที่ 1 -->
    <div class="row g-4 mb-4">
        <div class="col-lg-7 animate-in stagger-1">
            <div class="card-sk p-4 h-100 print-keep-together">
                <h3 class="h6 fw-bold text-navy mb-3">สถิติการใช้บริการแยกตามประเภทบริการ</h3>
                <canvas id="sysServiceChart" height="220"></canvas>
            </div>
        </div>
        <div class="col-lg-5 animate-in stagger-2">
            <div class="card-sk p-4 h-100 print-keep-together">
                <h3 class="h6 fw-bold text-navy mb-3">สัดส่วนผู้รับบริการแต่ละประเภท (5 กลุ่ม)</h3>
                <canvas id="sysPatientTypeChart" height="220"></canvas>
            </div>
        </div>
    </div>

    <!-- กราฟสถิติชุดที่ 2 -->
    <div class="row g-4">
        <div class="col-lg-6 animate-in stagger-3">
            <div class="card-sk p-4 h-100 print-keep-together">
                <h3 class="h6 fw-bold text-navy mb-3">แนวโน้มการใช้บริการ (<?= $useDailyTrend ? 'รายวัน' : 'รายเดือน' ?>)</h3>
                <canvas id="sysMonthChart" height="200"></canvas>
            </div>
        </div>
        <div class="col-lg-6 animate-in stagger-4">
            <div class="card-sk p-4 h-100 print-keep-together">
                <h3 class="h6 fw-bold text-navy mb-3">5 อันดับบริการยอดนิยม</h3>
                <canvas id="sysTop5Chart" height="200"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- ส่วนที่ 2: รายการจองคิว -->
<div class="card-sk p-4 mb-4 animate-in print-page-break-before">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h2 class="h6 fw-bold text-navy mb-0 print-section-title">
            2. รายละเอียดการจองคิว (บริการยอดนิยมอันดับ 1: <span class="text-gold-dark"><?= e($byService[0]['service_name'] ?? '-') ?></span>)
        </h2>
        <div class="d-flex align-items-center gap-2 no-print">
            <span class="badge bg-navy-soft text-navy font-mono"><?= count($recentBookings) ?> รายการ</span>
            <?php if ($canManageSystem): ?>
                <a href="<?= e(baseUrl('staff/dashboard.php?scope=all')) ?>" class="small text-navy fw-semibold text-decoration-none">
                    ดูคิวทั้งหมด <i class="bi bi-arrow-right ms-1"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php if (empty($recentBookings)): ?>
        <div class="empty-state py-4">
            <div class="empty-state-icon"><i class="bi bi-calendar-x"></i></div>
            <div class="fw-semibold mb-1">ไม่พบรายการจองคิวตามตัวกรองที่เลือก</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0 sk-queue-table">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width:56px;">ลำดับ</th>
                        <th>รหัสคิว</th>
                        <th>วันที่ / ช่วงเวลา</th>
                        <th>ผู้รับบริการ</th>
                        <th>บริการ</th>
                        <th>สถานะ</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php foreach (array_slice($recentBookings, 0, 20) as $bIdx => $b):
                        $st = bookingStatusMeta($b['status'], $b['cancel_reason'] ?? null);
                        $isNewRow = $canManageSystem
                            && ((int)$b['id'] > $dashSeenBookingId)
                            && ($b['status'] !== 'cancelled');
                    ?>
                        <tr class="<?= $isNewRow ? 'sk-row-new' : '' ?>">
                            <td class="text-center font-mono fw-semibold"><?= $bIdx + 1 ?></td>
                            <td class="fw-semibold font-mono text-navy text-nowrap">
                                <?= e($b['booking_code']) ?>
                                <?php if ($isNewRow): ?>
                                    <span class="badge sk-badge-new ms-1">ใหม่</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap"><?= e(thaiDate($b['booking_date'], true)) ?> <span class="font-mono text-secondary">(<?= e($b['time_slot']) ?>)</span></td>
                            <td><?= e($b['full_name']) ?></td>
                            <td><?= e($b['service_name']) ?></td>
                            <td><span class="badge <?= e($st['class']) ?>"><?= e($st['label']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($recentBookings) > 20): ?>
            <div class="small text-secondary mt-2 text-end no-print">
                แสดง 20 รายการล่าสุดจากทั้งหมด <?= count($recentBookings) ?> รายการ (ในรายงานฉบับพิมพ์จะแสดงครบทั้งหมด)
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- ส่วนที่ 3: ปฏิทินตารางนัดหมายผู้รับบริการ (แสดงเหมือนกันทั้ง 3 บทบาท; ซ่อนขณะพิมพ์) -->
<div class="mb-2 no-print">
    <?php require __DIR__ . '/booking_calendar.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const navyPalette = ['#0B2D5C', '#1D4ED8', '#D4AF37', '#059669', '#0284C7', '#B45309', '#475569'];

new Chart(document.getElementById('sysServiceChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($byService, 'service_name'), JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            label: 'จำนวนครั้ง',
            data: <?= json_encode(array_map('intval', array_column($byService, 'total_cnt'))) ?>,
            backgroundColor: navyPalette,
            borderRadius: 6
        }]
    },
    options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
});

new Chart(document.getElementById('sysPatientTypeChart'), {
    type: 'doughnut',
    data: {
        labels: <?= json_encode(array_column($byPatientType, 'patient_type'), JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            data: <?= json_encode(array_map('intval', array_column($byPatientType, 'cnt'))) ?>,
            backgroundColor: ['#0B2D5C', '#D4AF37', '#15803D', '#2563EB', '#64748B'],
            borderWidth: 2,
            borderColor: '#FFFFFF'
        }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
});

new Chart(document.getElementById('sysMonthChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode($trendLabels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            label: 'จำนวนการใช้บริการ',
            data: <?= json_encode($trendValues) ?>,
            borderColor: '#0B2D5C',
            backgroundColor: 'rgba(212, 175, 55, 0.2)',
            tension: 0.35,
            fill: true
        }]
    },
    options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
});

new Chart(document.getElementById('sysTop5Chart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($top5Services, 'service_name'), JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            label: 'จำนวนครั้ง',
            data: <?= json_encode(array_map('intval', array_column($top5Services, 'total_cnt'))) ?>,
            backgroundColor: ['#D4AF37', '#0B2D5C', '#1D4ED8', '#15803D', '#64748B'],
            borderRadius: 6
        }]
    },
    options: { indexAxis: 'y', responsive: true, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { stepSize: 1 } } } }
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
