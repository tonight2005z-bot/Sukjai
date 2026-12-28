<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['staff', 'admin', 'executive']);
$pdo = getPDO();
$siteSettings = getSiteSettings($pdo);

require __DIR__ . '/../includes/dashboard_data.php';

$autoprint = isset($_GET['autoprint']) && $_GET['autoprint'] === '1';
$hasCustomLogo = !empty($siteSettings['logo_path']) && is_file(__DIR__ . '/../' . ltrim($siteSettings['logo_path'], '/'));
$emblemUrl = $hasCustomLogo ? baseUrl($siteSettings['logo_path']) : baseUrl('assets/img/icon-192.png');
$printedAtText = thaiDate(date('Y-m-d')) . ' เวลา ' . date('H:i') . ' น.';
$backDashboardUrl = baseUrl(roleHomePath($user['role']) . ($dashFilterQuery !== '' ? '?' . $dashFilterQuery : ''));
if ($user['role'] === 'staff') {
    $backDashboardUrl = baseUrl('staff/system_dashboard.php' . ($dashFilterQuery !== '' ? '?' . $dashFilterQuery : ''));
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายงานแดชบอร์ดของระบบ - <?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Sarabun:wght@400;500;600;700&family=Prompt:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --sk-navy: #0B2D5C;
            --sk-gold: #D4AF37;
            --sk-border: #CBD5E1;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            background: #E2E8F0;
            color: #0F172A;
            font-family: 'Sarabun', 'Prompt', sans-serif;
            font-size: 14px;
            line-height: 1.42;
        }
        .font-mono {
            font-family: 'JetBrains Mono', monospace;
        }
        .text-navy {
            color: #0B2D5C !important;
        }
        .print-toolbar {
            background: #0B2D5C;
            color: #FFFFFF;
            border-bottom: 3px solid #D4AF37;
            padding: 0.75rem 1.25rem;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .report-sheet-container {
            max-width: 210mm;
            margin: 16px auto 28px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .report-page {
            background: #FFFFFF;
            border: 1px solid #CBD5E1;
            border-radius: 10px;
            box-shadow: 0 8px 26px rgba(11, 45, 92, 0.1);
            padding: 14mm 13mm 12mm;
        }
        .report-header-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding-bottom: 10px;
            margin-bottom: 12px;
            border-bottom: 2.5px solid #0B2D5C;
        }
        .report-emblem {
            width: 56px;
            height: 56px;
            object-fit: contain;
            border-radius: 10px;
            flex-shrink: 0;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            padding: 3px;
        }
        .report-sec-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #0B2D5C;
            color: #FFFFFF;
            font-weight: 700;
            font-size: 12px;
            padding: 4px 12px;
            border-radius: 999px;
            border-left: 4px solid #D4AF37;
        }
        .report-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 12px;
        }
        .report-kpi-card {
            border: 1px solid #CBD5E1;
            border-top: 3px solid #0B2D5C;
            border-radius: 8px;
            padding: 8px 10px;
            background: #F8FAFC;
        }
        .report-kpi-card.is-gold {
            border-top-color: #D4AF37;
        }
        .report-kpi-label {
            font-size: 11.5px;
            color: #475569;
            font-weight: 600;
            margin-bottom: 2px;
        }
        .report-kpi-value {
            font-size: 20px;
            font-weight: 700;
            color: #0B2D5C;
            line-height: 1.15;
        }
        .report-kpi-sub {
            font-size: 11px;
            color: #64748B;
            margin-top: 2px;
        }
        .report-chart-card {
            border: 1px solid #CBD5E1;
            border-radius: 10px;
            padding: 10px 12px;
            background: #FFFFFF;
            margin-bottom: 10px;
        }
        .report-chart-title {
            font-size: 13px;
            font-weight: 700;
            color: #0B2D5C;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            border-bottom: 1px dashed #CBD5E1;
            padding-bottom: 4px;
        }
        .report-chart-wrap-p1-bar {
            position: relative;
            height: 190px;
            width: 100%;
        }
        .report-chart-wrap-p1-pie {
            position: relative;
            height: 185px;
            width: 100%;
        }
        .report-chart-wrap-p2 {
            position: relative;
            height: 175px;
            width: 100%;
        }
        .report-charts-2col {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 10px;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11.5px;
            border: 1px solid #334155;
        }
        .report-table thead th {
            background: #0B2D5C;
            color: #FFFFFF;
            font-weight: 700;
            padding: 5px 6px;
            border: 1px solid #1E3A6E;
            text-align: left;
            white-space: nowrap;
        }
        .report-table tbody td,
        .report-table tfoot td {
            padding: 4px 6px;
            border: 1px solid #CBD5E1;
            vertical-align: top;
            word-break: break-word;
        }
        .report-table tbody tr:nth-child(even) td {
            background: #F8FAFC;
        }
        .report-table tfoot td {
            background: #EBF1F8;
            font-weight: 700;
            color: #0B2D5C;
        }
        .report-status-pill {
            display: inline-block;
            padding: 1px 6px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 600;
            border: 1px solid #CBD5E1;
            white-space: nowrap;
        }
        .report-page-footer {
            margin-top: 10px;
            padding-top: 6px;
            border-top: 1px solid #CBD5E1;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 11px;
            color: #475569;
        }

        @page {
            size: A4 portrait;
            margin: 10mm 11mm 13mm 11mm;
            @bottom-left {
                content: "พิมพ์รายงานวันที่ <?= str_replace('"', '', $printedAtText) ?>";
                font-family: 'Sarabun', 'Prompt', sans-serif;
                font-size: 8.5pt;
                color: #475569;
            }
            @bottom-right {
                content: "หน้า " counter(page) " / " counter(pages);
                font-family: 'Sarabun', 'Prompt', sans-serif;
                font-size: 8.5pt;
                font-weight: 700;
                color: #0B2D5C;
            }
        }

        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            html, body {
                background: #FFFFFF !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .report-sheet-container {
                max-width: none !important;
                width: 100% !important;
                margin: 0 !important;
                gap: 0 !important;
                display: block !important;
            }
            .report-page {
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
            }
            .report-page-1 {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
                break-after: page !important;
                page-break-after: always !important;
            }
            .report-page-2 {
                break-before: page !important;
                page-break-before: always !important;
            }
            .report-chart-card,
            .report-charts-2col,
            .report-kpi-grid,
            .report-header-box,
            .no-break-block {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            h1, h2, h3, h4, .report-chart-title {
                break-after: avoid !important;
                page-break-after: avoid !important;
            }
            .report-table thead {
                display: table-header-group !important;
            }
            .report-table tfoot {
                display: table-footer-group !important;
            }
            .report-table tr {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            .report-chart-wrap-p1-bar { height: 175px !important; }
            .report-chart-wrap-p1-pie { height: 170px !important; }
            .report-chart-wrap-p2 { height: 165px !important; }
        }
    </style>
</head>
<body>

<div class="print-toolbar no-print d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-file-earmark-bar-graph-fill text-warning fs-5"></i>
        <div>
            <div class="fw-bold">รายงานสรุปภาพรวมและสถิติระบบ (รูปแบบพิมพ์ A4 แนวตั้ง)</div>
            <div class="small opacity-75">ช่วงข้อมูล: <?= e($filterSummaryLabel) ?></div>
        </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e($backDashboardUrl) ?>" class="btn btn-sm btn-outline-light">
            <i class="bi bi-arrow-left me-1"></i>กลับหน้าแดชบอร์ด
        </a>
        <button type="button" class="btn btn-sm btn-warning fw-bold text-white px-3" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>พิมพ์ / บันทึกเป็น PDF (A4 แนวตั้ง)
        </button>
    </div>
</div>

<div class="report-sheet-container">
    <!-- =====================================================================
         หน้า 1 — สรุปภาพรวมระบบ
         ===================================================================== -->
    <section class="report-page report-page-1">
        <!-- ตราสัญลักษณ์เทศบาลและชื่อศูนย์ + ชื่อรายงานและช่วงวันที่ -->
        <div class="report-header-box">
            <div class="d-flex align-items-center gap-3">
                <img src="<?= e($emblemUrl) ?>" alt="ตราสัญลักษณ์" class="report-emblem">
                <div>
                    <div class="small fw-semibold text-secondary">เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย จังหวัดนครราชสีมา</div>
                    <h1 class="h5 fw-bold text-navy mb-0"><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?></h1>
                    <div class="small fw-bold text-dark mt-1">รายงานสรุปภาพรวมระบบและการให้บริการ (แดชบอร์ดของระบบ)</div>
                </div>
            </div>
            <div class="text-end small">
                <div class="report-sec-badge mb-1">หน้า 1 — สรุปภาพรวมระบบ</div>
                <div class="text-dark"><strong>ช่วงข้อมูล:</strong> <?= e($dateRangeLabel) ?></div>
                <?php if (!empty($filterTags)): ?>
                    <div class="text-secondary"><?= e(implode(' | ', $filterTags)) ?></div>
                <?php endif; ?>
                <div class="text-secondary"><strong>วันที่ออกรายงาน:</strong> <?= e($printedAtText) ?></div>
            </div>
        </div>

        <!-- กล่องสรุปตัวเลขทั้ง 4 กล่อง -->
        <div class="report-kpi-grid">
            <div class="report-kpi-card">
                <div class="report-kpi-label">1. ผู้รับบริการ / ประชาชน</div>
                <div class="report-kpi-value font-mono"><?= $hasAnyBookingFilter ? $filteredActiveUsers : $totalUsers ?> <span style="font-size:12px;font-weight:500;">คน</span></div>
                <div class="report-kpi-sub">
                    <?= $hasAnyBookingFilter ? "ในระบบทั้งหมด {$totalUsers} คน (60+ ปี {$elderlyCount} คน)" : "ผู้สูงอายุ (60+ ปี): {$elderlyCount} คน" ?>
                </div>
            </div>
            <div class="report-kpi-card is-gold">
                <div class="report-kpi-label">2. เจ้าหน้าที่ &amp; บริการที่เปิด</div>
                <div class="report-kpi-value font-mono"><?= $totalStaff ?> <span style="font-size:12px;font-weight:500;">จนท.</span></div>
                <div class="report-kpi-sub">เปิดให้บริการ <?= $totalServices ?> ประเภท</div>
            </div>
            <div class="report-kpi-card">
                <div class="report-kpi-label">3. ยอดจองตามเงื่อนไข</div>
                <div class="report-kpi-value font-mono"><?= $filterStatus === 'cancelled' ? $totalBookingsAll : $totalBookings ?> <span style="font-size:12px;font-weight:500;">ครั้ง</span></div>
                <div class="report-kpi-sub">วันนี้ <?= $todayBookings ?> | ยกเลิก <?= $cancelledBookings ?> ครั้ง</div>
            </div>
            <div class="report-kpi-card is-gold">
                <div class="report-kpi-label">4. ให้บริการเสร็จสิ้นแล้ว</div>
                <div class="report-kpi-value font-mono" style="color:#15803D;"><?= $completedBookings ?> <span style="font-size:12px;font-weight:500;">ครั้ง</span></div>
                <div class="report-kpi-sub">อัตราสำเร็จ <?= $completionRate ?>%</div>
            </div>
        </div>

        <!-- กราฟสรุปสถิติการใช้บริการ -->
        <div class="report-chart-card">
            <div class="report-chart-title">
                <span>1.1 กราฟสรุปสถิติการใช้บริการแยกตามประเภทบริการ</span>
                <span class="small fw-normal text-secondary">หน่วย: ครั้ง (ตามตัวกรอง)</span>
            </div>
            <div class="report-chart-wrap-p1-bar">
                <canvas id="prtServiceChart"></canvas>
            </div>
        </div>

        <!-- กราฟสัดส่วนผู้รับบริการแต่ละประเภท -->
        <div class="report-chart-card mb-0">
            <div class="report-chart-title">
                <span>1.2 กราฟสัดส่วนผู้รับบริการแต่ละประเภท (5 กลุ่มตามบันทึกข้อความ)</span>
                <span class="small fw-normal text-secondary">หน่วย: จำนวนการให้บริการ</span>
            </div>
            <div class="row g-2 align-items-center">
                <div class="col-7">
                    <div class="report-chart-wrap-p1-pie">
                        <canvas id="prtPatientTypeChart"></canvas>
                    </div>
                </div>
                <div class="col-5">
                    <table class="table table-sm table-bordered mb-0" style="font-size:11px;">
                        <thead class="table-light">
                            <tr>
                                <th>ประเภทผู้รับบริการ</th>
                                <th class="text-end" style="width:55px;">ครั้ง</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $ptSum = 0; foreach ($byPatientType as $pt): $ptSum += (int)$pt['cnt']; ?>
                                <tr>
                                    <td><?= e($pt['patient_type']) ?></td>
                                    <td class="text-end font-mono fw-semibold"><?= (int)$pt['cnt'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="table-light fw-bold">
                                <td>รวมทั้งหมด</td>
                                <td class="text-end font-mono"><?= $ptSum ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="report-page-footer">
            <span><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?> | ผู้ออกรายงาน: <?= e($user['full_name']) ?></span>
            <span>หน้า 1 (สรุปภาพรวมระบบ) | พิมพ์เมื่อ <?= e($printedAtText) ?></span>
        </div>
    </section>

    <!-- =====================================================================
         หน้า 2+ — สถิติและรายละเอียด
         ===================================================================== -->
    <section class="report-page report-page-2">
        <div class="report-header-box no-break-block" style="margin-bottom:10px; padding-bottom:8px;">
            <div>
                <div class="small fw-semibold text-secondary"><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?> — เทศบาลตำบลรังกาใหญ่</div>
                <h2 class="h5 fw-bold text-navy mb-0">สถิติเชิงลึกและรายละเอียดการจองคิว</h2>
            </div>
            <div class="text-end small">
                <div class="report-sec-badge mb-1">หน้า 2 — สถิติและรายละเอียด</div>
                <div class="text-secondary"><?= e($filterSummaryLabel) ?></div>
            </div>
        </div>

        <!-- กราฟแนวโน้มการใช้บริการ + กราฟ 5 อันดับบริการยอดนิยม (ห้ามตัดกราฟกลางหน้า) -->
        <div class="report-charts-2col no-break-block">
            <div class="report-chart-card mb-0">
                <div class="report-chart-title">
                    <span>2.1 กราฟแนวโน้มการใช้บริการ (<?= $useDailyTrend ? 'รายวัน' : 'รายเดือน' ?>)</span>
                </div>
                <div class="report-chart-wrap-p2">
                    <canvas id="prtTrendChart"></canvas>
                </div>
            </div>

            <div class="report-chart-card mb-0">
                <div class="report-chart-title">
                    <span>2.2 กราฟ 5 อันดับบริการยอดนิยม</span>
                </div>
                <div class="report-chart-wrap-p2">
                    <canvas id="prtTop5Chart"></canvas>
                </div>
            </div>
        </div>

        <!-- ตารางรายละเอียดการจองคิว (แสดงหัวตารางซ้ำทุกหน้า และห้ามตัดแถวกลางหน้า) -->
        <div class="mt-2">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <h3 class="h6 fw-bold text-navy mb-0" style="font-size:13px;">
                    2.3 ตารางรายละเอียดการจองคิว (<?= count($recentBookings) ?> รายการ)
                </h3>
                <span class="small text-secondary"><?= e($dateRangeLabel) ?></span>
            </div>

            <table class="report-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:6%;">ที่</th>
                        <th style="width:14%;">รหัสคิว</th>
                        <th style="width:21%;">วันที่ / ช่วงเวลา</th>
                        <th style="width:21%;">ผู้รับบริการ</th>
                        <th style="width:23%;">บริการที่จอง</th>
                        <th style="width:15%;">สถานะ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentBookings)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-3 text-secondary">
                                ไม่พบรายการจองคิวตามเงื่อนไขที่เลือก
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentBookings as $rIdx => $rb):
                            $st = bookingStatusMeta($rb['status'], $rb['cancel_reason'] ?? null);
                        ?>
                            <tr>
                                <td class="text-center font-mono"><?= $rIdx + 1 ?></td>
                                <td class="font-mono fw-bold text-navy text-nowrap"><?= e($rb['booking_code']) ?></td>
                                <td class="text-nowrap">
                                    <?= e(thaiDate($rb['booking_date'], true)) ?>
                                    <div class="font-mono text-secondary" style="font-size:10.5px;"><?= e($rb['time_slot']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($rb['full_name']) ?></div>
                                    <?php if (!empty($rb['phone'])): ?>
                                        <div class="font-mono text-secondary" style="font-size:10.5px;"><?= e($rb['phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?= e($rb['service_name']) ?></div>
                                    <div class="text-secondary" style="font-size:10px;"><?= e($rb['category']) ?></div>
                                </td>
                                <td>
                                    <span class="report-status-pill"><?= e($st['label']) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6" class="text-end">
                            รวมรายการจองคิวตามตัวกรองทั้งหมด <?= count($recentBookings) ?> รายการ
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="report-page-footer">
            <span><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?> | ผู้ออกรายงาน: <?= e($user['full_name']) ?></span>
            <span>วันที่พิมพ์รายงาน: <?= e($printedAtText) ?></span>
        </div>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const prtPalette = ['#0B2D5C', '#1D4ED8', '#D4AF37', '#15803D', '#0284C7', '#B45309', '#475569'];

new Chart(document.getElementById('prtServiceChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($byService, 'service_name'), JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            label: 'จำนวนครั้ง',
            data: <?= json_encode(array_map('intval', array_column($byService, 'total_cnt'))) ?>,
            backgroundColor: prtPalette,
            borderRadius: 5
        }]
    },
    options: {
        animation: false,
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { font: { size: 10 } } },
            y: { beginAtZero: true, ticks: { stepSize: 1, precision: 0, font: { size: 10 } } }
        }
    }
});

new Chart(document.getElementById('prtPatientTypeChart'), {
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
    options: {
        animation: false,
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } }
        }
    }
});

new Chart(document.getElementById('prtTrendChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode($trendLabels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            label: 'จำนวนการจอง (ครั้ง)',
            data: <?= json_encode($trendValues) ?>,
            borderColor: '#0B2D5C',
            backgroundColor: 'rgba(212, 175, 55, 0.2)',
            tension: 0.3,
            fill: true,
            pointRadius: 3
        }]
    },
    options: {
        animation: false,
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { font: { size: 9.5 } } },
            y: { beginAtZero: true, ticks: { stepSize: 1, precision: 0, font: { size: 10 } } }
        }
    }
});

new Chart(document.getElementById('prtTop5Chart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($top5Services, 'service_name'), JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            label: 'จำนวนครั้ง',
            data: <?= json_encode(array_map('intval', array_column($top5Services, 'total_cnt'))) ?>,
            backgroundColor: ['#D4AF37', '#0B2D5C', '#1D4ED8', '#15803D', '#64748B'],
            borderRadius: 5
        }]
    },
    options: {
        indexAxis: 'y',
        animation: false,
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { beginAtZero: true, ticks: { stepSize: 1, precision: 0, font: { size: 10 } } },
            y: { ticks: { font: { size: 9.5 } } }
        }
    }
});

<?php if ($autoprint): ?>
window.addEventListener('load', () => {
    setTimeout(() => window.print(), 350);
});
<?php endif; ?>
</script>
</body>
</html>
