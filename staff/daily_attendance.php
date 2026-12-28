<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['staff', 'admin', 'executive']);
$pdo = getPDO();
$siteSettings = getSiteSettings($pdo);

$dateVal = trim((string)($_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateVal)) {
    $dateVal = date('Y-m-d');
}
$sourceMode = in_array($_GET['source'] ?? '', ['records', 'all_bookings'], true) ? $_GET['source'] : 'all_bookings';

$ts = strtotime($dateVal) ?: time();
$yearCe = (int)date('Y', $ts);
$monthNum = (int)date('n', $ts);
$dayNum = (int)date('j', $ts);
$yearBe = $yearCe + 543;
$yearBeShort = substr((string)$yearBe, -2);
// ปีงบประมาณไทย: ต.ค. (10) - ธ.ค. (12) นับเป็นปีงบประมาณถัดไป
$defaultFiscalYear = ($monthNum >= 10) ? ($yearBe + 1) : $yearBe;
$fiscalYear = trim((string)($_GET['fiscal_year'] ?? (string)$defaultFiscalYear));
$blankRows = max(0, min(20, (int)($_GET['blank_rows'] ?? 0)));

$monthsFull = [
    1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
    5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
    9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
];
$monthsShort = [
    1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
    5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
    9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
];
$monthNameFull = $monthsFull[$monthNum] ?? '';
$monthNameShort = $monthsShort[$monthNum] ?? '';
$dayDateShort = $dayNum . ' ' . $monthNameShort . ' ' . $yearBeShort;

// ดึงข้อมูลผู้เข้ารับบริการประจำวัน
if ($sourceMode === 'records') {
    $stmt = $pdo->prepare('
        SELECT u.id AS user_id, u.full_name, u.address, u.phone,
               sr.service_date AS visit_date,
               COALESCE(b.time_slot, \'\') AS time_slot,
               COALESCE(NULLIF(sr.activities_performed, \'\'), s.service_name) AS activity_label,
               s.service_name,
               COALESCE(sr.next_appointment_note, \'\') AS note_text
        FROM service_records sr
        JOIN users u ON u.id = sr.user_id
        JOIN services s ON s.id = sr.service_id
        LEFT JOIN bookings b ON b.id = sr.booking_id
        WHERE sr.service_date = ?
        ORDER BY b.time_slot ASC, sr.id ASC
    ');
} else {
    $stmt = $pdo->prepare('
        SELECT u.id AS user_id, u.full_name, u.address, u.phone,
               b.booking_date AS visit_date,
               b.time_slot,
               COALESCE(NULLIF(sr.activities_performed, \'\'), s.service_name) AS activity_label,
               s.service_name,
               COALESCE(NULLIF(sr.next_appointment_note, \'\'), NULLIF(b.notes, \'\'), \'\') AS note_text
        FROM bookings b
        JOIN users u ON u.id = b.user_id
        JOIN services s ON s.id = b.service_id
        LEFT JOIN service_records sr ON sr.booking_id = b.id
        WHERE b.booking_date = ?
          AND b.status <> \'cancelled\'
        ORDER BY b.time_slot ASC, b.queue_number ASC, b.id ASC
    ');
}
$stmt->execute([$dateVal]);
$attendanceRows = $stmt->fetchAll();

$pageTitle = 'แบบตารางผู้เข้ารับบริการรายวัน';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
.monthly-att-paper {
    font-family: 'Sarabun', 'Prompt', sans-serif;
    background: #FFFFFF;
    color: #000000;
    border: 1px solid #CBD5E1;
    border-radius: 8px;
    padding: 1.25rem 1.4rem;
    box-shadow: 0 4px 18px rgba(15, 23, 42, 0.06);
}
.monthly-att-title {
    text-align: center;
    line-height: 1.45;
    margin-bottom: 0.8rem;
    color: #000000;
}
.ma-title-main {
    font-size: 1.08rem;
    font-weight: 700;
}
.ma-title-sub {
    font-size: 0.94rem;
}
.ma-title-period {
    font-size: 0.92rem;
}
.ma-th-note {
    font-weight: 400;
    font-size: 10px;
    display: block;
    line-height: 1.2;
    margin-top: 2px;
}
.monthly-att-table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    font-size: 12px;
    color: #000000;
    border: 1.5px solid #000000;
}
.monthly-att-table th,
.monthly-att-table td {
    border: 1px solid #000000;
    padding: 5px 6px;
    vertical-align: top;
    word-break: break-word;
    overflow-wrap: break-word;
}
.monthly-att-table thead th {
    text-align: center;
    vertical-align: middle;
    font-weight: 700;
    background-color: #F8FAFC;
    line-height: 1.25;
    font-size: 11.5px;
}
.monthly-att-dotted {
    display: inline-block;
    border-bottom: 1px dotted #000000;
    min-width: 110px;
    padding: 0 8px;
    font-weight: 600;
}
@page {
    size: A4 portrait;
    margin: 8mm 8mm;
}
@media print {
    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        box-sizing: border-box !important;
    }
    html,
    body {
        background: #FFFFFF !important;
        color: #000000 !important;
        font-size: 9pt !important;
        line-height: 1.25 !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .no-print,
    .navbar,
    .footer-sk,
    .sk-chat-widget,
    .sk-toast-alert,
    form.filter-form {
        display: none !important;
    }
    main.sk-container {
        max-width: 100% !important;
        width: 100% !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    .monthly-att-paper {
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        margin: 0 !important;
        border-radius: 0 !important;
        width: 100% !important;
        animation: none !important;
    }
    .monthly-att-paper .table-responsive {
        overflow: visible !important;
        display: block !important;
        width: 100% !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    .monthly-att-title {
        margin-bottom: 6pt !important;
        line-height: 1.3 !important;
        break-after: avoid !important;
        page-break-after: avoid !important;
    }
    .ma-title-main {
        font-size: 12pt !important;
    }
    .ma-title-sub {
        font-size: 10pt !important;
    }
    .ma-title-period {
        font-size: 9.5pt !important;
    }
    .monthly-att-dotted {
        border-bottom: 0.75pt dotted #000000 !important;
        min-width: 90pt !important;
    }
    .monthly-att-table {
        width: 100% !important;
        table-layout: fixed !important;
        border-collapse: collapse !important;
        border: 1pt solid #000000 !important;
        font-size: 8.5pt !important;
    }
    .monthly-att-table thead {
        display: table-header-group !important;
    }
    .monthly-att-table th,
    .monthly-att-table td {
        border: 0.75pt solid #000000 !important;
        padding: 3pt 4pt !important;
        font-size: 8.5pt !important;
        line-height: 1.25 !important;
        color: #000000 !important;
        background-color: #FFFFFF !important;
        box-shadow: none !important;
    }
    .monthly-att-table thead th {
        font-size: 8.5pt !important;
        font-weight: 700 !important;
        background-color: #FFFFFF !important;
    }
    .ma-th-note {
        font-size: 6.8pt !important;
        line-height: 1.15 !important;
    }
    .monthly-att-table td .font-mono,
    .monthly-att-table td.small {
        font-family: 'Sarabun', 'Prompt', sans-serif !important;
        font-size: 8pt !important;
    }
    .monthly-att-table tr {
        break-inside: avoid;
        page-break-inside: avoid;
    }
}
</style>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 no-print animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">แบบตารางผู้เข้ารับบริการรายวัน</h1>
        <p class="text-secondary mb-0">สรุปรายชื่อและช่วงเวลาผู้เข้ารับบริการประจำวันตามแบบฟอร์มศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน พร้อมสั่งพิมพ์หรือบันทึกเป็น PDF</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(baseUrl('staff/monthly_attendance.php')) ?>" class="btn btn-outline-sk">
            <i class="bi bi-calendar-month me-1"></i>ตารางรายเดือน
        </a>
        <a href="<?= e(baseUrl('staff/reports.php')) ?>" class="btn btn-outline-sk">
            <i class="bi bi-file-earmark-text me-1"></i>รายงานบันทึกข้อความ
        </a>
        <button type="button" class="btn btn-sk" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>พิมพ์ / บันทึก PDF
        </button>
    </div>
</div>

<form method="get" class="card-sk p-4 mb-4 filter-form no-print animate-in stagger-1">
    <div class="row g-3 align-items-end">
        <div class="col-md-3">
            <label for="maDate" class="form-label">เลือกวันที่</label>
            <input type="date" id="maDate" name="date" value="<?= e($dateVal) ?>" class="form-control">
        </div>
        <div class="col-md-2">
            <label for="maFiscal" class="form-label">ประจำปีงบประมาณ</label>
            <input type="text" id="maFiscal" name="fiscal_year" value="<?= e($fiscalYear) ?>" class="form-control font-mono">
        </div>
        <div class="col-md-3">
            <label for="maSource" class="form-label">แหล่งข้อมูล</label>
            <select id="maSource" name="source" class="form-select">
                <option value="all_bookings" <?= $sourceMode === 'all_bookings' ? 'selected' : '' ?>>คิวจองทั้งหมด (ไม่รวมยกเลิก)</option>
                <option value="records" <?= $sourceMode === 'records' ? 'selected' : '' ?>>เฉพาะที่บันทึกผลเสร็จสิ้นแล้ว</option>
            </select>
        </div>
        <div class="col-md-2">
            <label for="maBlank" class="form-label">เพิ่มแถวว่าง (จดเพิ่ม)</label>
            <input type="number" id="maBlank" name="blank_rows" value="<?= $blankRows ?>" min="0" max="20" class="form-control font-mono">
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-sk w-100">
                <i class="bi bi-funnel me-1"></i>แสดงตาราง
            </button>
        </div>
    </div>
</form>

<div class="monthly-att-paper animate-in stagger-2">
    <div class="monthly-att-title">
        <div class="ma-title-main">แบบตารางผู้เข้ารับบริการรายวัน</div>
        <div class="ma-title-sub">
            <?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?> เทศบาลตำบลรังกาใหญ่ ประจำปีงบประมาณ <?= e($fiscalYear) ?>
        </div>
        <div class="ma-title-period">
            ประจำวันที่ <span class="monthly-att-dotted" style="min-width:44px;"><?= e((string)$dayNum) ?></span>
            เดือน <span class="monthly-att-dotted"><?= e($monthNameFull) ?></span>
            พ.ศ. <span class="monthly-att-dotted" style="min-width:68px;"><?= e((string)$yearBe) ?></span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="monthly-att-table">
            <thead>
                <tr>
                    <th style="width:5%;">ที่</th>
                    <th style="width:14%;">วัน เดือน ปี</th>
                    <th style="width:18%;">ชื่อ-สกุล<br>ผู้รับบริการ</th>
                    <th style="width:22%;">ที่อยู่<br>หมายเลขโทรศัพท์</th>
                    <th style="width:15%;">สถานที่รับ<br>บริการ<span class="ma-th-note">(ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้านฯ หรือลงเยี่ยมบ้าน)</span></th>
                    <th style="width:17%;">รับบริการด้านใด<span class="ma-th-note">(กายภาพบำบัด หรือระบุกิจกรรมที่รับบริการ)</span></th>
                    <th style="width:9%;">หมาย<br>เหตุ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($attendanceRows) && $blankRows === 0): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-secondary">
                            ไม่มีข้อมูลผู้เข้ารับบริการในวันที่ <?= e($dayNum . ' ' . $monthNameFull . ' ' . $yearBe) ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php $idx = 1; foreach ($attendanceRows as $row): ?>
                        <tr>
                            <td class="text-center"><?= $idx++ ?></td>
                            <td>
                                <div><?= e($dayDateShort) ?></div>
                                <?php if (!empty($row['time_slot'])): ?>
                                    <div class="font-mono"><?= e($row['time_slot']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($row['full_name']) ?></td>
                            <td>
                                <div><?= e($row['address'] ?: '-') ?></div>
                                <div class="font-mono"><?= e($row['phone'] ?: '-') ?></div>
                            </td>
                            <td class="text-center">ศูนย์ฟื้นฟูฯ</td>
                            <td><?= e($row['service_name'] ?: '-') ?></td>
                            <td class="small"><?= e($row['note_text'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php for ($b = 0; $b < $blankRows; $b++): ?>
                        <tr style="height: 28px;">
                            <td class="text-center"><?= $idx++ ?></td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                        </tr>
                    <?php endfor; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="mt-2 small text-secondary text-end no-print">
        รวมรายการผู้เข้ารับบริการประจำวันทั้งหมด <strong class="text-navy font-mono"><?= count($attendanceRows) ?></strong> รายการ
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
