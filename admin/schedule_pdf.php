<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$actor = requireRole(['admin', 'staff']);
$pdo = getPDO();
$siteSettings = getSiteSettings($pdo);

// โหลดบริการที่เปิดใช้งานทั้งหมด
$services = $pdo->query('
    SELECT * FROM services
    WHERE is_active = 1
    ORDER BY FIELD(category, \'ห้องเครื่องออกกำลังกาย\', \'ห้องกายภาพบำบัด\', \'ตู้อบสมุนไพร\'), id ASC
')->fetchAll();

// โหลดตารางวัน-เวลาที่เปิดใช้งานทั้งหมด
$schedStmt = $pdo->query('
    SELECT ss.*, s.service_name, s.category, s.daily_limit, s.schedule_note, s.requires_screening
    FROM service_schedules ss
    JOIN services s ON s.id = ss.service_id
    WHERE ss.is_active = 1 AND s.is_active = 1
    ORDER BY ss.day_of_week ASC, ss.start_time ASC, s.id ASC
');
$schedulesRaw = $schedStmt->fetchAll();

// จัดกลุ่มสร้างตารางรายสัปดาห์ (จันทร์ - ศุกร์) และรวมรายละเอียดต่อบริการ
$dayMatrix = [];
for ($d = 1; $d <= 7; $d++) {
    $dayMatrix[$d] = ['morning' => [], 'afternoon' => [], 'notes' => []];
}
$hasWeekend = false;
$slotsByService = [];
foreach ($schedulesRaw as $r) {
    $d = (int)$r['day_of_week'];
    $sid = (int)$r['service_id'];
    if ($d >= 6) {
        $hasWeekend = true;
    }
    $slotsByService[$sid][] = $r;

    if ($sid === 1) {
        continue; // ฟิตเนสให้บริการทุกวันจันทร์-ศุกร์ แสดงในหมายเหตุสำคัญด้านล่างตารางหลัก และแสดงรอบเวลาครบในตารางที่ 2
    }
    $hour = (int)substr((string)$r['start_time'], 0, 2);
    if ($hour < 12) {
        $dayMatrix[$d]['morning'][$sid] = $r['service_name'];
    } elseif ($hour >= 13) {
        $dayMatrix[$d]['afternoon'][$sid] = $r['service_name'];
    }
    if (!empty($r['schedule_note'])) {
        $noteParts = explode('|', $r['schedule_note']);
        $noteText = trim((string)end($noteParts));
        $dayMatrix[$d]['notes'][$noteText] = $noteText;
    }
}

$maxDayCol = $hasWeekend ? 7 : 5;
$autoprint = isset($_GET['autoprint']) && $_GET['autoprint'] === '1';
$hasCustomLogo = !empty($siteSettings['logo_path']) && is_file(__DIR__ . '/../' . ltrim($siteSettings['logo_path'], '/'));
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตารางบริการและรอบเวลา | <?= e($siteSettings['app_full_title']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --sk-navy: #0B2D5C;
            --sk-gold: #D4AF37;
        }
        body {
            font-family: 'Prompt', 'Sarabun', sans-serif;
            background: #F1F5F9;
            color: #0F172A;
            margin: 0;
        }
        .pdf-toolbar {
            background: var(--sk-navy);
            color: #FFFFFF;
            border-bottom: 3px solid var(--sk-gold);
            padding: 0.75rem 1.25rem;
        }
        .pdf-sheet {
            max-width: 1100px;
            margin: 1.5rem auto;
            background: #FFFFFF;
            padding: 1.5rem 2rem;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(15, 23, 42, 0.08);
        }
        .pdf-title-box {
            border-bottom: 2.5px solid var(--sk-navy);
            padding-bottom: 0.85rem;
            margin-bottom: 1rem;
        }
        .schedule-pdf-table {
            border-collapse: collapse;
            width: 100%;
            font-size: 0.9rem;
        }
        .schedule-pdf-table th {
            background: #0B2D5C !important;
            color: #FFFFFF !important;
            text-align: center;
            padding: 0.55rem 0.5rem;
            border: 1.5px solid #0F172A;
            font-weight: 600;
        }
        .schedule-pdf-table td {
            border: 1.5px solid #0F172A;
            padding: 0.55rem 0.65rem;
            vertical-align: middle;
        }
        .schedule-lunch-pdf {
            background: #DC2626 !important;
            color: #FFFFFF !important;
            font-weight: 600;
            writing-mode: vertical-rl;
            transform: rotate(180deg);
            text-align: center;
            white-space: nowrap;
            letter-spacing: 0.5px;
            width: 40px;
        }
        .detail-pdf-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84rem;
        }
        .detail-pdf-table th {
            background: #E2E8F0 !important;
            color: #0B2D5C !important;
            border: 1px solid #94A3B8;
            padding: 0.45rem 0.55rem;
            font-weight: 600;
        }
        .detail-pdf-table td {
            border: 1px solid #CBD5E1;
            padding: 0.42rem 0.55rem;
            vertical-align: top;
        }
        .slot-chip {
            display: inline-block;
            background: #F8FAFC;
            border: 1px solid #CBD5E1;
            border-radius: 6px;
            padding: 0.12rem 0.45rem;
            margin: 0.1rem 0.2rem 0.1rem 0;
            font-family: 'JetBrains Mono', 'Prompt', monospace;
            font-size: 0.78rem;
            white-space: nowrap;
        }
        @page {
            size: A4 landscape;
            margin: 10mm 12mm;
        }
        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            body {
                background: #FFFFFF !important;
                font-size: 11pt !important;
            }
            .no-print {
                display: none !important;
            }
            .pdf-sheet {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
            }
            .page-break-avoid {
                break-inside: avoid;
                page-break-inside: avoid;
            }
            .page-break-before {
                break-before: page;
                page-break-before: always;
            }
            h1, h2, h3 {
                break-after: avoid;
                page-break-after: avoid;
            }
            .detail-pdf-table thead {
                display: table-header-group;
            }
            .detail-pdf-table tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>

<div class="pdf-toolbar no-print d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-file-earmark-pdf-fill text-warning fs-5"></i>
        <div>
            <div class="fw-semibold">ตัวอย่างเอกสารส่งออกตารางบริการ (PDF)</div>
            <div class="small opacity-75">ดึงข้อมูลล่าสุดจากตารางบริการและรอบเวลาในระบบ กดบันทึกเป็น PDF ได้ทันที</div>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(baseUrl('services.php')) ?>" class="btn btn-sm btn-outline-light">
            <i class="bi bi-arrow-left me-1"></i>กลับหน้าบริการและตารางเวลา
        </a>
        <a href="<?= e(baseUrl('admin/schedules.php')) ?>" class="btn btn-sm btn-outline-warning">
            <i class="bi bi-calendar-week me-1"></i>แก้ไขตารางเวลา
        </a>
        <button type="button" class="btn btn-sm btn-warning fw-semibold text-dark px-3" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>บันทึกเป็น PDF / พิมพ์
        </button>
    </div>
</div>

<div class="pdf-sheet">
    <div class="pdf-title-box d-flex justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <?php if ($hasCustomLogo): ?>
                <img src="<?= e(baseUrl($siteSettings['logo_path'])) ?>" alt="โลโก้" style="height:54px;width:54px;object-fit:contain;">
            <?php else: ?>
                <div class="rounded-3 d-inline-flex align-items-center justify-content-center" style="width:52px;height:52px;background:#0B2D5C;color:#D4AF37;">
                    <i class="bi bi-heart-pulse-fill fs-3"></i>
                </div>
            <?php endif; ?>
            <div>
                <h1 class="h4 fw-bold mb-0" style="color:#0B2D5C;">
                    ตารางบริการ<?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?>
                </h1>
                <div class="small text-secondary">
                    เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย จังหวัดนครราชสีมา | โทร. 098-6238254 (กุ้ง)
                </div>
            </div>
        </div>
        <div class="text-end small text-secondary">
            <div>ข้อมูล ณ วันที่ <?= e(toThaiDigits(thaiDate(date('Y-m-d')))) ?></div>
            <div>จัดพิมพ์โดย: <?= e($actor['full_name']) ?></div>
        </div>
    </div>

    <!-- ตารางที่ 1: ภาพรวมตารางบริการประจำสัปดาห์ -->
    <div class="mb-4 page-break-avoid">
        <h2 class="h6 fw-bold mb-2" style="color:#0B2D5C;">
            1. ตารางบริการประจำสัปดาห์ (<?= $hasWeekend ? 'จันทร์ - อาทิตย์' : 'จันทร์ - ศุกร์' ?>)
        </h2>
        <table class="schedule-pdf-table">
            <thead>
                <tr>
                    <th style="width: 11%;">วัน</th>
                    <th style="width: 34%;">ช่วงเช้า (09.00 - 12.00 น.)</th>
                    <th style="width: 40px;">พัก</th>
                    <th style="width: 34%;">ช่วงบ่าย (13.00 - 16.00 น.)</th>
                    <th style="width: 17%;">หมายเหตุ / จำกัดจำนวน</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($d = 1; $d <= $maxDayCol; $d++):
                    $morn = $dayMatrix[$d]['morning'];
                    $aft = $dayMatrix[$d]['afternoon'];
                    $notes = $dayMatrix[$d]['notes'];
                    $rowTint = [
                        1 => '#FEFCE8',
                        2 => '#FDF2F8',
                        3 => '#F0FDF4',
                        4 => '#FFF7ED',
                        5 => '#ECFEFF',
                        6 => '#F8FAFC',
                        7 => '#F8FAFC',
                    ][$d] ?? '#FFFFFF';
                ?>
                    <tr style="background-color: <?= $rowTint ?> !important;">
                        <td class="fw-bold text-center"><?= e(thaiDayName($d)) ?></td>
                        <td>
                            <?= !empty($morn) ? e(implode(' / ', $morn)) : '<span class="text-muted">-</span>' ?>
                        </td>
                        <?php if ($d === 1): ?>
                            <td rowspan="<?= $maxDayCol ?>" class="schedule-lunch-pdf">พักกลางวัน 12.00 - 13.00 น.</td>
                        <?php endif; ?>
                        <td>
                            <?= !empty($aft) ? e(implode(' / ', $aft)) : '<span class="text-muted">งดให้บริการช่วงบ่าย</span>' ?>
                        </td>
                        <td class="small fw-semibold" style="color:#0B2D5C;">
                            <?= !empty($notes) ? e(implode(', ', $notes)) : '-' ?>
                        </td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
        <div class="mt-2 p-2 rounded border bg-light small">
            <strong class="text-danger">หมายเหตุ:</strong>
            การออกกำลังกาย/กายภาพด้วยตนเอง (ฟิตเนส) ให้บริการทุกวันจันทร์ - ศุกร์ (ไม่เกิน 3 ท่าน/ชั่วโมง) |
            การอบสมุนไพร ต้องได้รับการคัดกรองสุขภาพเบื้องต้นก่อนรับบริการ
        </div>
    </div>

    <!-- ตารางที่ 2: รายละเอียดรอบเวลาและจำนวนรับทั้งหมดตามฐานข้อมูลปัจจุบัน -->
    <div class="page-break-before page-break-avoid">
        <h2 class="h6 fw-bold mb-2" style="color:#0B2D5C;">
            2. รายละเอียดบริการ รอบเวลาที่เปิดจอง และจำนวนรับสูงสุด (เชื่อมโยงฐานข้อมูลปัจจุบัน)
        </h2>
        <table class="detail-pdf-table">
            <thead>
                <tr>
                    <th style="width: 18%;">โซน / หมวดหมู่</th>
                    <th style="width: 24%;">ชื่อบริการ</th>
                    <th style="width: 40%;">วันและรอบเวลาให้บริการ (จำนวนรับ/รอบ)</th>
                    <th style="width: 18%;">โควตา / เงื่อนไข</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($services as $svc):
                    $sid = (int)$svc['id'];
                    $svcSlots = $slotsByService[$sid] ?? [];
                    $byDay = [];
                    foreach ($svcSlots as $sl) {
                        $byDay[(int)$sl['day_of_week']][] = $sl;
                    }
                ?>
                    <tr>
                        <td class="fw-semibold" style="color:#0B2D5C;"><?= e($svc['category']) ?></td>
                        <td>
                            <div class="fw-semibold"><?= e($svc['service_name']) ?></div>
                            <?php if (!empty($svc['schedule_note'])): ?>
                                <div class="text-secondary" style="font-size:0.76rem;"><?= e($svc['schedule_note']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (empty($byDay)): ?>
                                <span class="text-muted">ยังไม่มีรอบเวลาที่เปิดใช้งาน</span>
                            <?php else: ?>
                                <?php foreach ($byDay as $dw => $daySlots): ?>
                                    <div class="mb-1">
                                        <strong class="me-1">วัน<?= e(thaiDayName($dw)) ?>:</strong>
                                        <?php foreach ($daySlots as $sl): ?>
                                            <span class="slot-chip">
                                                <?= e(substr($sl['start_time'], 0, 5) . '-' . substr($sl['end_time'], 0, 5)) ?> น.
                                                (<?= (int)$sl['max_capacity'] ?> ท่าน)
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <div><?= $svc['daily_limit'] !== null ? 'จำกัด ' . (int)$svc['daily_limit'] . ' ท่าน/วัน' : 'ไม่จำกัดรายวัน' ?></div>
                            <?php if ((int)$svc['requires_screening'] === 1): ?>
                                <span class="text-danger fw-semibold">ต้องคัดกรองสุขภาพ</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($autoprint): ?>
<script>
window.addEventListener('load', () => {
    setTimeout(() => window.print(), 350);
});
</script>
<?php endif; ?>
</body>
</html>
