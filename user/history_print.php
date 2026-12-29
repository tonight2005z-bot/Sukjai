<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$actor = requireLogin();
$pdo = getPDO();
ensureServiceImageColumn($pdo);
ensureScreeningColumns($pdo);

// รองรับทั้งผู้ใช้ดูประวัติของตนเอง และเจ้าหน้าที่/แอดมินเปิดพิมพ์รายงานให้ผู้รับบริการรายบุคคล
$targetUserId = (int)$actor['id'];
$requestedPatientId = (int)($_GET['patient_id'] ?? 0);
$backUrl = baseUrl('user/history.php');

if ($requestedPatientId > 0 && $requestedPatientId !== $targetUserId) {
    if (!in_array($actor['role'], ['staff', 'admin'], true)) {
        setFlash('danger', 'คุณไม่มีสิทธิ์ดูรายงานประวัติของผู้อื่น');
        redirect('user/history.php');
    }
    $targetUserId = $requestedPatientId;
    $backUrl = baseUrl('staff/patients.php?patient_id=' . $targetUserId);
}

$uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([$targetUserId]);
$patient = $uStmt->fetch() ?: $actor;

$siteSettings = getSiteSettings($pdo);
$customLogoUrl = siteLogoUrl($pdo, $siteSettings['logo_path'] ?? null);
$emblemUrl = $customLogoUrl ?? baseUrl('assets/img/icon-192.png');

$todayStr = date('Y-m-d');
$printedAtText = thaiDate(date('Y-m-d')) . ' เวลา ' . date('H:i') . ' น.';

$stmt = $pdo->prepare('
    SELECT sr.*, s.service_name, s.category, b.booking_code, b.time_slot,
           u_staff.full_name AS staff_name,
           hs.screening_result, hs.blood_pressure, hs.temperature
    FROM service_records sr
    JOIN services s ON s.id = sr.service_id
    JOIN bookings b ON b.id = sr.booking_id
    LEFT JOIN users u_staff ON u_staff.id = sr.staff_id
    LEFT JOIN health_screenings hs ON hs.booking_id = sr.booking_id
    WHERE sr.user_id = ?
    ORDER BY sr.service_date DESC, sr.id DESC
');
$stmt->execute([$targetUserId]);
$allRecords = $stmt->fetchAll();

// ตัวกรองเสริม (หากส่งมาจากหน้าประวัติ)
$filterCategory = trim((string)($_GET['category'] ?? ''));
$filterYear = trim((string)($_GET['year'] ?? ''));
$filterTab = trim((string)($_GET['tab'] ?? 'all'));
$filterQ = trim((string)($_GET['q'] ?? ''));

$records = array_values(array_filter($allRecords, static function (array $r) use ($filterCategory, $filterYear, $filterTab, $filterQ): bool {
    if ($filterCategory !== '' && (string)$r['category'] !== $filterCategory) {
        return false;
    }
    if ($filterYear !== '' && substr((string)$r['service_date'], 0, 4) !== $filterYear) {
        return false;
    }
    if ($filterTab === 'has_appt' && empty($r['next_appointment_date'])) {
        return false;
    }
    if ($filterTab === 'has_screen' && empty($r['screening_result']) && empty($r['blood_pressure']) && $r['temperature'] === null) {
        return false;
    }
    if ($filterQ !== '') {
        $needle = mb_strtolower($filterQ, 'UTF-8');
        $hay = mb_strtolower(implode(' ', [
            (string)$r['service_name'],
            (string)$r['category'],
            (string)$r['booking_code'],
            (string)$r['patient_type'],
            (string)$r['activities_performed'],
            (string)$r['treatment_result'],
            (string)($r['next_appointment_note'] ?? ''),
            (string)($r['staff_name'] ?? ''),
        ]), 'UTF-8');
        if (!str_contains($hay, $needle)) {
            return false;
        }
    }
    return true;
}));

// ดึงคิวล่วงหน้าเพื่อเช็กสถานะการจองของนัดหมายครั้งถัดไป
$activeBookStmt = $pdo->prepare('
    SELECT id, service_id, booking_date, booking_code, time_slot, status
    FROM bookings
    WHERE user_id = ? AND booking_date >= ? AND status <> \'cancelled\'
    ORDER BY id DESC
');
$activeBookStmt->execute([$targetUserId, $todayStr]);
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
    $allRecords,
    static fn(array $r): bool => !empty($r['next_appointment_date']) && $r['next_appointment_date'] >= $todayStr
));
usort($upcoming, static fn(array $a, array $b): int => strcmp((string)$a['next_appointment_date'], (string)$b['next_appointment_date']));

// สรุปภาพรวมการเข้ารับบริการ 4 รายการ
$totalVisits = count($records);
$nearestAppt = $upcoming[0] ?? null;
$latestVisit = $records[0] ?? ($allRecords[0] ?? null);

$serviceFreq = [];
foreach ($records as $r) {
    $sn = (string)$r['service_name'];
    $serviceFreq[$sn] = ($serviceFreq[$sn] ?? 0) + 1;
}
arsort($serviceFreq);
$topServiceName = !empty($serviceFreq) ? (string)array_key_first($serviceFreq) : '-';
$topServiceCount = !empty($serviceFreq) ? (int)reset($serviceFreq) : 0;

$hasFilterApplied = ($filterCategory !== '' || $filterYear !== '' || ($filterTab !== '' && $filterTab !== 'all') || $filterQ !== '');
$autoprint = isset($_GET['autoprint']) && $_GET['autoprint'] === '1';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายงานประวัติการเข้ารับบริการและการนัดหมาย | <?= e($patient['full_name']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Noto+Sans+Thai:wght@400;500;600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --rep-navy: #0B2D5C;
            --rep-navy-soft: #EEF3FA;
            --rep-gold: #D4AF37;
            --rep-gold-soft: #FDF8E7;
            --rep-gold-dark: #8A690E;
            --rep-border: #CBD5E1;
            --rep-text: #0F172A;
            --rep-muted: #475569;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            background: #E2E8F0;
            color: var(--rep-text);
            font-family: 'Sarabun', 'Noto Sans Thai', system-ui, sans-serif;
            font-size: 14px;
            line-height: 1.48;
        }
        .font-mono {
            font-family: 'JetBrains Mono', monospace;
        }

        /* แถบเครื่องมือด้านบน (ไม่พิมพ์) */
        .rep-toolbar {
            background: var(--rep-navy);
            color: #FFFFFF;
            border-bottom: 3px solid var(--rep-gold);
            padding: 0.75rem 1.25rem;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        /* แผ่นกระดาษ A4 สำหรับพรีวิวบนจอ */
        .rep-paper-wrap {
            max-width: 210mm;
            margin: 18px auto 32px;
            background: #FFFFFF;
            border: 1px solid var(--rep-border);
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.08);
            padding: 13mm 14mm 14mm;
        }

        /* 2. ส่วนหัวรายงาน (Report Header) */
        .rep-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding-bottom: 12px;
            margin-bottom: 14px;
            border-bottom: 2.5px solid var(--rep-navy);
            position: relative;
        }
        .rep-header::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: -5px;
            height: 1.5px;
            background: var(--rep-gold);
        }
        .rep-logo {
            width: 56px;
            height: 56px;
            object-fit: contain;
            border-radius: 8px;
            border: 1px solid #E2E8F0;
            background: #FFFFFF;
            padding: 3px;
            flex-shrink: 0;
        }
        .rep-org-sub {
            font-size: 12px;
            color: var(--rep-muted);
            font-weight: 500;
        }
        .rep-center-title {
            font-size: 16.5px;
            font-weight: 700;
            color: var(--rep-navy);
            line-height: 1.25;
        }
        .rep-doc-title {
            font-size: 14.5px;
            font-weight: 700;
            color: var(--rep-text);
            margin-top: 2px;
        }
        .rep-meta-box {
            text-align: right;
            font-size: 12px;
            color: var(--rep-muted);
            flex-shrink: 0;
        }
        .rep-doc-badge {
            display: inline-block;
            background: var(--rep-navy-soft);
            color: var(--rep-navy);
            border: 1px solid #C7D7EE;
            font-weight: 700;
            font-size: 11px;
            padding: 2px 9px;
            border-radius: 999px;
            margin-bottom: 4px;
        }

        /* หัวข้อแต่ละส่วน */
        .rep-sec-title {
            font-size: 13.5px;
            font-weight: 700;
            color: var(--rep-navy);
            display: flex;
            align-items: center;
            gap: 6px;
            margin: 0 0 8px;
            padding-left: 8px;
            border-left: 3.5px solid var(--rep-gold);
        }

        /* 3. กล่องข้อมูลผู้รับบริการ */
        .rep-patient-box {
            border: 1px solid var(--rep-border);
            border-radius: 8px;
            background: #F8FAFC;
            padding: 10px 13px;
            margin-bottom: 13px;
        }
        .rep-patient-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 6px 14px;
            font-size: 12.8px;
        }
        .rep-patient-item .lbl {
            color: var(--rep-muted);
            font-size: 11.5px;
            display: block;
        }
        .rep-patient-item .val {
            font-weight: 600;
            color: var(--rep-text);
        }
        .rep-patient-wide {
            grid-column: span 2;
        }

        /* 4. กล่องสรุปภาพรวม 4 รายการ */
        .rep-summary-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 14px;
        }
        .rep-sum-card {
            border: 1px solid var(--rep-border);
            border-top: 2.5px solid var(--rep-navy);
            border-radius: 8px;
            padding: 8px 10px;
            background: #FFFFFF;
        }
        .rep-sum-card.is-gold {
            border-top-color: var(--rep-gold);
        }
        .rep-sum-head {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 11.2px;
            font-weight: 600;
            color: var(--rep-muted);
            margin-bottom: 3px;
        }
        .rep-sum-head i {
            color: var(--rep-navy);
            font-size: 12.5px;
        }
        .rep-sum-card.is-gold .rep-sum-head i {
            color: var(--rep-gold-dark);
        }
        .rep-sum-val {
            font-size: 14px;
            font-weight: 700;
            color: var(--rep-navy);
            line-height: 1.3;
            word-break: break-word;
        }
        .rep-sum-sub {
            font-size: 11px;
            color: var(--rep-muted);
            margin-top: 2px;
        }

        /* 6. กล่องนัดหมายครั้งถัดไป (Highlight สีกรมท่าและสีทอง) */
        .rep-next-appt-box {
            border: 1.5px solid var(--rep-navy);
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 14px;
            background: #FFFFFF;
        }
        .rep-next-appt-head {
            background: var(--rep-navy);
            color: #FFFFFF;
            padding: 6px 12px;
            font-size: 12.5px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 2.5px solid var(--rep-gold);
        }
        .rep-next-appt-head .gold-text {
            color: var(--rep-gold);
        }
        .rep-next-appt-body {
            padding: 9px 12px;
            background: var(--rep-gold-soft);
        }
        .rep-next-appt-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 6px 0;
            border-bottom: 1px dashed #E2C76B;
            font-size: 12.6px;
        }
        .rep-next-appt-row:last-child {
            border-bottom: 0;
            padding-bottom: 0;
        }
        .rep-next-appt-row:first-child {
            padding-top: 0;
        }
        .rep-appt-empty {
            padding: 10px 12px;
            background: #F8FAFC;
            color: var(--rep-muted);
            font-size: 12.6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .rep-status-pill {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .rep-status-booked {
            background: #DCFCE7;
            color: #166534;
            border: 1px solid #86EFAC;
        }
        .rep-status-pending {
            background: #FFFFFF;
            color: #9A3412;
            border: 1px solid #FDBA74;
        }

        /* 5. ประวัติการเข้ารับบริการย้อนหลัง (Service Record Cards) */
        .rep-records-list {
            display: flex;
            flex-direction: column;
            gap: 9px;
        }
        .rep-rec-card {
            border: 1px solid var(--rep-border);
            border-left: 3.5px solid var(--rep-navy);
            border-radius: 8px;
            padding: 9px 12px;
            background: #FFFFFF;
        }
        .rep-rec-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            padding-bottom: 6px;
            margin-bottom: 6px;
            border-bottom: 1px solid #E2E8F0;
        }
        .rep-rec-service {
            font-size: 13.5px;
            font-weight: 700;
            color: var(--rep-navy);
            line-height: 1.3;
        }
        .rep-rec-meta {
            font-size: 11.5px;
            color: var(--rep-muted);
            margin-top: 2px;
        }
        .rep-rec-date-badge {
            background: var(--rep-navy-soft);
            color: var(--rep-navy);
            border: 1px solid #C7D7EE;
            font-size: 11.5px;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 6px;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .rep-rec-body {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            font-size: 12.4px;
            margin-bottom: 6px;
        }
        .rep-rec-col .sub-lbl {
            font-size: 11.2px;
            font-weight: 700;
            color: var(--rep-navy);
            margin-bottom: 2px;
        }
        .rep-rec-col.is-result .sub-lbl {
            color: #166534;
        }
        .rep-rec-screening {
            font-size: 11.5px;
            color: #7C5E08;
            background: #FFFDF5;
            border: 1px solid #FDE68A;
            border-radius: 6px;
            padding: 3px 8px;
            margin-bottom: 6px;
        }
        .rep-rec-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 6px;
            padding-top: 5px;
            border-top: 1px dashed #E2E8F0;
            font-size: 11.5px;
            color: var(--rep-muted);
        }

        /* ท้ายเอกสารสำหรับพรีวิวบนจอ */
        .rep-screen-footer {
            margin-top: 14px;
            padding-top: 8px;
            border-top: 1px solid var(--rep-border);
            display: flex;
            justify-content: space-between;
            font-size: 11.5px;
            color: var(--rep-muted);
        }

        /* 7. การจัดหน้ากระดาษ A4 สำหรับพิมพ์และบันทึกเป็น PDF */
        @page {
            size: A4 portrait;
            margin: 12mm 13mm 15mm 13mm;
            @bottom-left {
                content: "เอกสารรายงานจากศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน";
                font-family: 'Sarabun', 'Noto Sans Thai', sans-serif;
                font-size: 8.5pt;
                color: #475569;
            }
            @bottom-right {
                content: "หน้า " counter(page) " / " counter(pages);
                font-family: 'Sarabun', 'Noto Sans Thai', sans-serif;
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
                font-size: 12.5px;
                line-height: 1.42;
            }
            .no-print {
                display: none !important;
            }
            .rep-paper-wrap {
                max-width: none !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }
            .rep-header,
            .rep-patient-box,
            .rep-summary-grid,
            .rep-next-appt-box,
            .rep-rec-card {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            .rep-sec-title {
                break-after: avoid !important;
                page-break-after: avoid !important;
            }
            .rep-screen-footer {
                display: none !important;
            }
        }

        @media (max-width: 767.98px) {
            .rep-paper-wrap {
                margin: 10px;
                padding: 14px;
            }
            .rep-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .rep-meta-box {
                text-align: left;
            }
            .rep-patient-grid,
            .rep-summary-grid,
            .rep-rec-body {
                grid-template-columns: 1fr;
            }
            .rep-patient-wide {
                grid-column: span 1;
            }
        }
    </style>
</head>
<body>

<div class="rep-toolbar no-print d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-file-earmark-medical-fill text-warning fs-5"></i>
        <div>
            <div class="fw-bold">ตัวอย่างรายงาน PDF — ประวัติการเข้ารับบริการและการนัดหมาย</div>
            <div class="small opacity-75">จัดรูปแบบหน้ากระดาษ A4 พร้อมเลขหน้าและข้อมูลครบถ้วนสำหรับพิมพ์หรือบันทึก PDF</div>
        </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e($backUrl) ?>" class="btn btn-sm btn-outline-light">
            <i class="bi bi-arrow-left me-1"></i>กลับหน้าประวัติ
        </a>
        <button type="button" class="btn btn-sm btn-warning fw-bold text-dark px-3" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>พิมพ์ / บันทึกเป็น PDF (A4)
        </button>
    </div>
</div>

<div class="rep-paper-wrap">
    <!-- 2. ส่วนหัวรายงาน (Report Header) -->
    <header class="rep-header">
        <div class="d-flex align-items-center gap-3">
            <img src="<?= e($emblemUrl) ?>" alt="โลโก้ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน" class="rep-logo">
            <div>
                <div class="rep-org-sub">เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย จังหวัดนครราชสีมา</div>
                <div class="rep-center-title"><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?></div>
                <div class="rep-doc-title">รายงานประวัติการเข้ารับบริการและการนัดหมาย</div>
            </div>
        </div>
        <div class="rep-meta-box">
            <span class="rep-doc-badge">เอกสารสรุปประวัติสุขภาพ</span>
            <div><strong>วันที่ออกรายงาน:</strong> <?= e($printedAtText) ?></div>
            <?php if ($hasFilterApplied): ?>
                <div style="font-size:11px;">(แสดงตามเงื่อนไขที่เลือก <?= count($records) ?> รายการ)</div>
            <?php endif; ?>
        </div>
    </header>

    <!-- 3. ข้อมูลผู้รับบริการ (Patient Information) -->
    <section class="rep-patient-box">
        <h2 class="rep-sec-title">ข้อมูลผู้รับบริการ (Patient Information)</h2>
        <div class="rep-patient-grid">
            <div class="rep-patient-item">
                <span class="lbl">ชื่อ-นามสกุล</span>
                <span class="val"><?= e($patient['full_name']) ?></span>
            </div>
            <div class="rep-patient-item">
                <span class="lbl">เพศ / อายุ</span>
                <span class="val"><?= e($patient['gender'] ?: '-') ?> / <?= !empty($patient['age']) ? (int)$patient['age'] . ' ปี' : '-' ?></span>
            </div>
            <div class="rep-patient-item">
                <span class="lbl">เบอร์โทรศัพท์</span>
                <span class="val font-mono"><?= e($patient['phone'] ?: '-') ?></span>
            </div>
            <div class="rep-patient-item rep-patient-wide">
                <span class="lbl">โรคประจำตัว / อาการเบื้องต้น</span>
                <span class="val"><?= e($patient['underlying_disease'] ?: 'ไม่มีโรคประจำตัว / ไม่ระบุ') ?></span>
            </div>
            <div class="rep-patient-item">
                <span class="lbl">รหัสผู้ใช้งาน</span>
                <span class="val font-mono"><?= e($patient['username']) ?></span>
            </div>
        </div>
    </section>

    <!-- 4. สรุปภาพรวมการเข้ารับบริการ (Service Summary) -->
    <section>
        <h2 class="rep-sec-title">สรุปภาพรวมการเข้ารับบริการ (Service Summary)</h2>
        <div class="rep-summary-grid">
            <div class="rep-sum-card">
                <div class="rep-sum-head"><i class="bi bi-clipboard2-check-fill"></i><span>เข้ารับบริการทั้งหมด</span></div>
                <div class="rep-sum-val font-mono"><?= $totalVisits ?> <span style="font-size:12px;font-weight:500;">ครั้ง</span></div>
                <div class="rep-sum-sub">รายการที่บันทึกผลแล้ว</div>
            </div>
            <div class="rep-sum-card is-gold">
                <div class="rep-sum-head"><i class="bi bi-calendar-heart-fill"></i><span>วันนัดหมายครั้งถัดไป</span></div>
                <div class="rep-sum-val"><?= $nearestAppt ? e(thaiDate($nearestAppt['next_appointment_date'], true)) : 'ไม่มีนัดหมาย' ?></div>
                <div class="rep-sum-sub"><?= $nearestAppt ? e($nearestAppt['service_name']) : 'ยังไม่พบวันนัดต่อเนื่อง' ?></div>
            </div>
            <div class="rep-sum-card">
                <div class="rep-sum-head"><i class="bi bi-award-fill"></i><span>บริการที่เข้ารับบ่อยสุด</span></div>
                <div class="rep-sum-val" style="font-size:12.6px;"><?= e($topServiceName) ?></div>
                <div class="rep-sum-sub"><?= $topServiceCount > 0 ? "จำนวน {$topServiceCount} ครั้ง" : '-' ?></div>
            </div>
            <div class="rep-sum-card">
                <div class="rep-sum-head"><i class="bi bi-clock-history"></i><span>เข้ารับบริการล่าสุด</span></div>
                <div class="rep-sum-val"><?= $latestVisit ? e(thaiDate($latestVisit['service_date'], true)) : '-' ?></div>
                <div class="rep-sum-sub"><?= $latestVisit ? e($latestVisit['service_name']) : '-' ?></div>
            </div>
        </div>
    </section>

    <!-- 6. ข้อมูลนัดหมายครั้งถัดไป (Highlight สีกรมท่าและสีทอง) -->
    <section class="rep-next-appt-box">
        <div class="rep-next-appt-head">
            <span><i class="bi bi-calendar2-event-fill gold-text me-1"></i>ข้อมูลนัดหมายครั้งถัดไป</span>
            <span class="gold-text" style="font-size:11.5px;"><?= !empty($upcoming) ? count($upcoming) . ' รายการ' : 'สถานะปกติ' ?></span>
        </div>
        <?php if (empty($upcoming)): ?>
            <div class="rep-appt-empty">
                <i class="bi bi-info-circle text-secondary"></i>
                <span>ไม่มีนัดหมายครั้งถัดไป</span>
            </div>
        <?php else: ?>
            <div class="rep-next-appt-body">
                <?php foreach ($upcoming as $up):
                    $apptDate = (string)$up['next_appointment_date'];
                    $apptKey = (int)$up['service_id'] . '|' . $apptDate;
                    $matchedBook = $bookedApptByServiceDate[$apptKey] ?? ($bookedApptByDate[$apptDate] ?? null);
                ?>
                    <div class="rep-next-appt-row">
                        <div>
                            <div style="font-weight:700;color:#0B2D5C;">
                                <i class="bi bi-calendar-check me-1"></i><?= e(thaiDate($apptDate)) ?>
                                <span style="font-weight:600;color:#0F172A;"> — <?= e($up['service_name']) ?></span>
                            </div>
                            <div style="color:#475569;margin-top:2px;">
                                <strong>รายละเอียดการติดตามอาการ:</strong> <?= e($up['next_appointment_note'] ?: 'ติดตามผลการฟื้นฟูต่อเนื่อง') ?>
                            </div>
                        </div>
                        <div class="text-end flex-shrink-0">
                            <?php if ($matchedBook): ?>
                                <span class="rep-status-pill rep-status-booked">
                                    จองคิวแล้ว (<?= e($matchedBook['booking_code']) ?>)
                                </span>
                            <?php else: ?>
                                <span class="rep-status-pill rep-status-pending">
                                    รอการจองคิววันนัด
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- 5. ประวัติการเข้ารับบริการย้อนหลัง (Service Record Cards) -->
    <section>
        <h2 class="rep-sec-title">ประวัติการเข้ารับบริการย้อนหลัง (จำนวน <?= count($records) ?> รายการ)</h2>
        <?php if (empty($records)): ?>
            <div class="rep-patient-box text-center" style="color:#64748B;">
                ไม่พบประวัติการเข้ารับบริการที่เสร็จสิ้นในระบบ
            </div>
        <?php else: ?>
            <div class="rep-records-list">
                <?php foreach ($records as $idx => $r):
                    $hasScreen = !empty($r['screening_result']) || !empty($r['blood_pressure']) || $r['temperature'] !== null;
                    $scrLabel = '';
                    if (!empty($r['screening_result'])) {
                        $scrLabel = screeningResultMeta((string)$r['screening_result'])['label'];
                    }
                    $apptText = 'ไม่มีนัดหมายต่อเนื่อง';
                    if (!empty($r['next_appointment_date'])) {
                        $apptText = 'นัดครั้งถัดไป: ' . thaiDate($r['next_appointment_date'], true)
                            . (!empty($r['next_appointment_note']) ? ' (' . $r['next_appointment_note'] . ')' : '');
                    }
                ?>
                    <article class="rep-rec-card">
                        <div class="rep-rec-top">
                            <div>
                                <div class="rep-rec-service"><?= ($idx + 1) ?>. <?= e($r['service_name']) ?></div>
                                <div class="rep-rec-meta">
                                    รหัส: <strong class="font-mono"><?= e($r['booking_code']) ?></strong>
                                    &nbsp;|&nbsp; ประเภทกลุ่ม: <strong><?= e($r['patient_type']) ?></strong>
                                    <?php if (!empty($r['time_slot'])): ?>
                                        &nbsp;|&nbsp; เวลา: <span class="font-mono"><?= e($r['time_slot']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <span class="rep-rec-date-badge">
                                <i class="bi bi-calendar3 me-1"></i><?= e(thaiDate($r['service_date'], true)) ?>
                            </span>
                        </div>

                        <?php if ($hasScreen): ?>
                            <div class="rep-rec-screening">
                                <strong>ผลคัดกรองสุขภาพเบื้องต้น:</strong>
                                <?= $scrLabel !== '' ? e($scrLabel) : 'ตรวจแล้ว' ?>
                                <?php if (!empty($r['blood_pressure'])): ?>
                                    &nbsp;|&nbsp; ความดัน: <span class="font-mono"><?= e($r['blood_pressure']) ?></span> mmHg
                                <?php endif; ?>
                                <?php if ($r['temperature'] !== null && $r['temperature'] !== ''): ?>
                                    &nbsp;|&nbsp; อุณหภูมิ: <span class="font-mono"><?= e((string)$r['temperature']) ?></span> °C
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="rep-rec-body">
                            <div class="rep-rec-col">
                                <div class="sub-lbl"><i class="bi bi-activity me-1"></i>กิจกรรมที่ดำเนินการ</div>
                                <div><?= nl2br(e($r['activities_performed'])) ?></div>
                            </div>
                            <div class="rep-rec-col is-result">
                                <div class="sub-lbl"><i class="bi bi-check2-circle me-1"></i>ผลการฟื้นฟู / คำแนะนำ</div>
                                <div><?= nl2br(e($r['treatment_result'])) ?></div>
                            </div>
                        </div>

                        <div class="rep-rec-foot">
                            <span><strong>เจ้าหน้าที่ผู้บันทึก:</strong> <?= e($r['staff_name'] ?? 'เจ้าหน้าที่ศูนย์ฯ') ?></span>
                            <span><strong>สถานะนัดหมาย:</strong> <?= e($apptText) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="rep-screen-footer no-print">
        <span>เอกสารรายงานจากศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน</span>
        <span>ออกรายงานเมื่อ <?= e($printedAtText) ?></span>
    </div>
</div>

<?php if ($autoprint): ?>
<script>
window.addEventListener('load', () => {
    setTimeout(() => window.print(), 300);
});
</script>
<?php endif; ?>
</body>
</html>
