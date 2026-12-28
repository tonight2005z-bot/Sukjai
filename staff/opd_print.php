<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$actor = requireRole(['staff', 'admin']);
$pdo = getPDO();
ensureOpdTable($pdo);
$siteSettings = getSiteSettings($pdo);

$patientId = (int)($_GET['patient_id'] ?? 0);
$opdId = (int)($_GET['opd_id'] ?? 0);
$returnBookingId = (int)($_GET['booking_id'] ?? 0);
$autoprint = isset($_GET['autoprint']) && $_GET['autoprint'] === '1';
$modeParam = (string)($_GET['mode'] ?? 'both');
$opdPrintMode = in_array($modeParam, ['both', 'page1', 'page2'], true) ? $modeParam : 'both';

$pStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND role = \'user\' LIMIT 1');
$pStmt->execute([$patientId]);
$selectedPatient = $pStmt->fetch();
if (!$selectedPatient) {
    setFlash('danger', 'ไม่พบข้อมูลผู้รับบริการที่ระบุ');
    redirect('staff/patients.php');
}

$activeOpd = null;
if ($opdId > 0) {
    $oStmt = $pdo->prepare('SELECT * FROM patient_opd_records WHERE id = ? AND user_id = ? LIMIT 1');
    $oStmt->execute([$opdId, $patientId]);
    $activeOpd = $oStmt->fetch() ?: null;
} else {
    $oStmt = $pdo->prepare('SELECT * FROM patient_opd_records WHERE user_id = ? ORDER BY visit_date DESC, id DESC LIMIT 1');
    $oStmt->execute([$patientId]);
    $activeOpd = $oStmt->fetch() ?: null;
}

// ดึงประวัติล่าสุดสำหรับเติมค่าอัตโนมัติกรณีไม่มีใบ OPD เฉพาะ
$hStmt = $pdo->prepare('
    SELECT sr.*, s.service_name, b.notes, u_st.full_name AS staff_name
    FROM service_records sr
    JOIN services s ON s.id = sr.service_id
    JOIN bookings b ON b.id = sr.booking_id
    LEFT JOIN users u_st ON u_st.id = sr.staff_id
    WHERE sr.user_id = ?
    ORDER BY sr.service_date DESC, sr.id DESC
    LIMIT 1
');
$hStmt->execute([$patientId]);
$opdFallbackHistory = $hStmt->fetch() ?: [];
$hasOpdPage2 = opdHasPage2($activeOpd);
if (!$hasOpdPage2 && $opdPrintMode === 'page2') {
    $opdPrintMode = 'both';
}
$modeBaseUrl = 'staff/opd_print.php?patient_id=' . $patientId . ($opdId > 0 ? '&opd_id=' . $opdId : '') . ($returnBookingId > 0 ? '&booking_id=' . $returnBookingId : '');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ใบตรวจรักษาผู้ป่วยนอก (OPD) - <?= e($selectedPatient['full_name']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Sarabun:wght@400;500;600;700&family=Prompt:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(baseUrl('assets/css/style.css')) ?>?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">
    <style>
        html, body {
            background: #E2E8F0;
            font-family: 'Sarabun', 'Prompt', sans-serif;
            margin: 0;
            font-size: 16px !important;
        }
        .opd-toolbar {
            background: #0B2D5C;
            color: #FFFFFF;
            border-bottom: 3px solid #D4AF37;
            padding: 0.75rem 1.25rem;
        }
        .opd-print-wrap {
            max-width: 1120px;
            margin: 1.25rem auto 2rem;
            padding: 0 0.75rem;
        }
        .opd-sheet + .opd-page-label {
            margin-top: 1.25rem !important;
        }
        @page {
            size: A4 landscape;
            margin: 6mm 7mm;
        }
        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                box-sizing: border-box !important;
            }
            html, body {
                background: #FFFFFF !important;
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                height: auto !important;
                font-size: 14px !important;
            }
            .no-print {
                display: none !important;
            }
            .opd-print-wrap {
                max-width: none !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .opd-sheet {
                width: 100% !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                margin: 0 !important;
                overflow: visible !important;
                border: 1.5px solid #000000 !important;
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            .opd-sheet.opd-has-next-page {
                break-after: page !important;
                page-break-after: always !important;
            }
            .opd-sheet-page2,
            .opd-sheet:last-of-type {
                break-after: auto !important;
                page-break-after: auto !important;
            }
        }
        /* ใช้จำลองขนาดพิมพ์จริงขณะวัดความสูงเพื่อย่อสัดส่วนอัตโนมัติได้แม่นยำ */
        body.opd-print-measuring .opd-print-wrap {
            max-width: none !important;
            width: 283mm !important;
            padding: 0 !important;
        }
        body.opd-print-measuring .opd-sheet {
            font-size: 10.5px !important;
            line-height: 1.28 !important;
            overflow: visible !important;
        }
        body.opd-print-measuring .opd-hn { font-size: 14px !important; white-space: nowrap !important; }
        body.opd-print-measuring .opd-title { font-size: 13.5px !important; line-height: 1.25 !important; }
        body.opd-print-measuring .opd-header-grid { grid-template-columns: 1.15fr 1.45fr 0.92fr !important; gap: 6px 8px !important; padding: 5px 8px !important; }
        body.opd-print-measuring .opd-section-head { font-size: 10.5px !important; padding: 2px 8px !important; }
        body.opd-print-measuring .opd-vital-grid { grid-template-columns: 1.1fr 1.4fr 0.92fr !important; gap: 1px 8px !important; padding: 4px 8px !important; font-size: 10.2px !important; }
        body.opd-print-measuring .opd-body-grid { grid-template-columns: 1.38fr 1fr !important; min-height: 0 !important; }
        body.opd-print-measuring .opd-block { padding: 3px 8px !important; font-size: 10.2px !important; line-height: 1.28 !important; }
        body.opd-print-measuring .opd-exam-box { padding: 5px 8px 8px !important; min-height: 52px !important; font-size: 10.2px !important; }
        body.opd-print-measuring .opd-right-box { padding: 3px 8px !important; font-size: 10.2px !important; min-height: 28px !important; }
        body.opd-print-measuring .opd-right-box-pt { min-height: 58px !important; }
        body.opd-print-measuring .opd-right-box-med { min-height: 70px !important; }
        body.opd-print-measuring .opd-signature { padding: 10px 14px 8px !important; font-size: 10.5px !important; }
        body.opd-print-measuring .opd-p2-header { grid-template-columns: auto minmax(0, 1fr) auto !important; gap: 6px 10px !important; padding: 6px 10px !important; font-size: 10.8px !important; }
        body.opd-print-measuring .opd-p2-body { grid-template-columns: 1.45fr 1fr !important; min-height: 162mm !important; }
        body.opd-print-measuring .opd-p2-content { padding: 8px 10px !important; font-size: 10.8px !important; line-height: 1.38 !important; }
        body.opd-print-measuring .opd-p2-ass-plan { padding: 6px 10px 8px !important; font-size: 10.8px !important; line-height: 1.36 !important; }
        body.opd-print-measuring .opd-p2-stamp-space { min-height: 180px !important; }
    </style>
</head>
<body>

<div class="opd-toolbar no-print d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-file-earmark-medical-fill text-warning fs-5"></i>
        <div>
            <div class="fw-semibold">ใบตรวจรักษาผู้ป่วยนอก (OPD) — <?= e($selectedPatient['full_name']) ?></div>
            <div class="small opacity-75">จัดหน้ากระดาษ A4 แนวนอนพร้อมสั่งพิมพ์หรือบันทึกเป็นไฟล์ PDF</div>
        </div>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?php if ($hasOpdPage2): ?>
            <div class="btn-group btn-group-sm" role="group" aria-label="เลือกหน้าที่ต้องการพิมพ์">
                <a href="<?= e(baseUrl($modeBaseUrl . '&mode=both')) ?>" class="btn <?= $opdPrintMode === 'both' ? 'btn-light text-dark fw-semibold' : 'btn-outline-light' ?>">ทั้ง 2 หน้า</a>
                <a href="<?= e(baseUrl($modeBaseUrl . '&mode=page1')) ?>" class="btn <?= $opdPrintMode === 'page1' ? 'btn-light text-dark fw-semibold' : 'btn-outline-light' ?>">เฉพาะหน้า 1</a>
                <a href="<?= e(baseUrl($modeBaseUrl . '&mode=page2')) ?>" class="btn <?= $opdPrintMode === 'page2' ? 'btn-light text-dark fw-semibold' : 'btn-outline-light' ?>">เฉพาะหน้า 2</a>
            </div>
        <?php endif; ?>
        <?php if ($returnBookingId > 0): ?>
            <a href="<?= e(baseUrl('staff/record_service.php?booking_id=' . $returnBookingId)) ?>" class="btn btn-sm btn-outline-light">
                <i class="bi bi-journal-medical me-1"></i>กลับหน้าบันทึกผล/นัด
            </a>
        <?php endif; ?>
        <a href="<?= e(baseUrl('staff/patients.php?patient_id=' . $patientId . ($returnBookingId > 0 ? '&booking_id=' . $returnBookingId : ''))) ?>" class="btn btn-sm btn-outline-light">
            <i class="bi bi-arrow-left me-1"></i>กลับหน้าประวัติผู้รับบริการ
        </a>
        <button type="button" class="btn btn-sm btn-warning fw-semibold text-white px-3" onclick="printOpdSheets()">
            <i class="bi bi-printer-fill me-1"></i>พิมพ์ / บันทึกเป็น PDF
        </button>
    </div>
</div>

<div class="opd-print-wrap">
    <?php require __DIR__ . '/../includes/opd_sheet.php'; ?>
</div>

<script>
// ปรับย่อสัดส่วนอัตโนมัติเฉพาะใบที่สูงเกิน 1 หน้า A4 แนวนอน เพื่อไม่ให้ข้อมูลตกหล่นหรือแยกหน้า
function fitOpdSheetsForPrint() {
    const maxPrintHeightPx = 720; // พื้นที่ใช้งาน A4 แนวนอน (210mm - 12mm margin = 198mm ≈ 748px เผื่อระยะปลอดภัย)
    document.body.classList.add('opd-print-measuring');
    document.querySelectorAll('.opd-sheet').forEach((sheet) => {
        sheet.style.zoom = '';
        sheet.style.fontSize = '';
        const h = sheet.scrollHeight;
        if (h > maxPrintHeightPx) {
            const scale = Math.max(0.62, maxPrintHeightPx / h);
            sheet.style.zoom = scale.toFixed(3);
        }
    });
    document.body.classList.remove('opd-print-measuring');
}
function resetOpdSheetsAfterPrint() {
    document.body.classList.remove('opd-print-measuring');
    document.querySelectorAll('.opd-sheet').forEach((sheet) => {
        sheet.style.zoom = '';
        sheet.style.fontSize = '';
    });
}
function printOpdSheets() {
    fitOpdSheetsForPrint();
    setTimeout(() => window.print(), 60);
}
window.addEventListener('beforeprint', fitOpdSheetsForPrint);
window.addEventListener('afterprint', resetOpdSheetsAfterPrint);
<?php if ($autoprint): ?>
window.addEventListener('load', () => {
    setTimeout(() => printOpdSheets(), 320);
});
<?php endif; ?>
</script>
</body>
</html>
