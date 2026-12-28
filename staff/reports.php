<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['staff', 'admin', 'executive']);
$pdo = getPDO();

$mode = in_array($_GET['mode'] ?? '', ['daily', 'monthly', 'yearly'], true) ? $_GET['mode'] : 'monthly';
$dayVal = trim((string)($_GET['day'] ?? date('Y-m-d')));
$monthVal = trim((string)($_GET['month'] ?? date('Y-m')));
$yearVal = trim((string)($_GET['year'] ?? date('Y')));
$serviceFilter = (int)($_GET['service_id'] ?? 0);

// ข้อมูลหัวบันทึกข้อความ (ปรับแก้ก่อนพิมพ์ได้)
$memoDocNo = trim((string)($_GET['doc_no'] ?? 'นม ๕๒๔๖๔/๒๔๒'));
$memoDateText = trim((string)($_GET['doc_date'] ?? toThaiDigits(thaiDate(date('Y-m-d')))));
$memoSigner1 = trim((string)($_GET['signer1'] ?? 'นางสาวยุพา มะธิมาตา'));
$memoPos1 = trim((string)($_GET['pos1'] ?? 'พยาบาลวิชาชีพชำนาญการ'));
$memoSigner2 = trim((string)($_GET['signer2'] ?? 'นายพสิษฐ์ ฐิติเมธีรัตน์'));
$memoPos2 = trim((string)($_GET['pos2'] ?? 'ผู้อำนวยการกองสาธารณสุขและสิ่งแวดล้อม'));

$where = ['b.status <> \'cancelled\''];
$recWhere = ['1=1'];
$params = [];
$recParams = [];
$periodTitle = '';
$memoPeriodLabel = '';

if ($mode === 'daily') {
    $where[] = 'b.booking_date = ?';
    $params[] = $dayVal;
    $recWhere[] = 'sr.service_date = ?';
    $recParams[] = $dayVal;
    $periodTitle = 'รายงานรายวัน ประจำวันที่ ' . thaiDate($dayVal);
    $memoPeriodLabel = 'วันที่ ' . toThaiDigits(thaiDate($dayVal));
} elseif ($mode === 'monthly') {
    $where[] = 'DATE_FORMAT(b.booking_date, \'%Y-%m\') = ?';
    $params[] = $monthVal;
    $recWhere[] = 'DATE_FORMAT(sr.service_date, \'%Y-%m\') = ?';
    $recParams[] = $monthVal;
    $ts = strtotime($monthVal . '-01');
    $monthsFull = [1=>'มกราคม',2=>'กุมภาพันธ์',3=>'มีนาคม',4=>'เมษายน',5=>'พฤษภาคม',6=>'มิถุนายน',7=>'กรกฎาคม',8=>'สิงหาคม',9=>'กันยายน',10=>'ตุลาคม',11=>'พฤศจิกายน',12=>'ธันวาคม'];
    $mName = $ts ? $monthsFull[(int)date('n', $ts)] . ' ' . ((int)date('Y', $ts) + 543) : $monthVal;
    $periodTitle = 'รายงานรายเดือน ประจำเดือน ' . $mName;
    $memoPeriodLabel = 'เดือน ' . toThaiDigits($mName);
} else {
    $where[] = 'YEAR(b.booking_date) = ?';
    $params[] = (int)$yearVal;
    $recWhere[] = 'YEAR(sr.service_date) = ?';
    $recParams[] = (int)$yearVal;
    $beYear = (int)$yearVal + 543;
    $periodTitle = 'รายงานรายปี พ.ศ. ' . $beYear;
    $memoPeriodLabel = 'ปี พ.ศ. ' . toThaiDigits((string)$beYear);
}

if ($serviceFilter > 0) {
    $where[] = 'b.service_id = ?';
    $params[] = $serviceFilter;
    $recWhere[] = 'sr.service_id = ?';
    $recParams[] = $serviceFilter;
}

// ดึงข้อมูลรายละเอียดการใช้บริการ
$sql = '
    SELECT b.booking_code, b.booking_date, b.time_slot, b.status, b.cancel_reason,
           u.full_name AS patient_name, u.age, u.phone,
           s.category, s.service_name,
           sr.patient_type, sr.activities_performed, sr.treatment_result, sr.next_appointment_date
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    JOIN services s ON s.id = b.service_id
    LEFT JOIN service_records sr ON sr.booking_id = b.id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY b.booking_date ASC, b.time_slot ASC
';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// สรุปจำนวนผู้รับบริการ 5 กลุ่ม (คน & ครั้ง) สำหรับบันทึกข้อความ
$officialGroups = officialPatientTypes();
$memoStats = [];
foreach ($officialGroups as $grp) {
    $memoStats[$grp] = ['persons' => 0, 'visits' => 0];
}

$grpStmt = $pdo->prepare('
    SELECT sr.patient_type, COUNT(DISTINCT sr.user_id) AS person_cnt, COUNT(*) AS visit_cnt
    FROM service_records sr
    WHERE ' . implode(' AND ', $recWhere) . '
    GROUP BY sr.patient_type
');
$grpStmt->execute($recParams);
foreach ($grpStmt->fetchAll() as $gRow) {
    $pt = $gRow['patient_type'];
    if (!isset($memoStats[$pt])) {
        $pt = 'กลุ่มอื่นๆ';
    }
    $memoStats[$pt]['persons'] += (int)$gRow['person_cnt'];
    $memoStats[$pt]['visits'] += (int)$gRow['visit_cnt'];
}

$totalUniqueStmt = $pdo->prepare('SELECT COUNT(DISTINCT sr.user_id) AS total_persons, COUNT(*) AS total_visits FROM service_records sr WHERE ' . implode(' AND ', $recWhere));
$totalUniqueStmt->execute($recParams);
$totalRow = $totalUniqueStmt->fetch();
$totalPersons = (int)($totalRow['total_persons'] ?? 0);
$totalVisits = (int)($totalRow['total_visits'] ?? 0);

// Export CSV สำหรับ Microsoft Excel
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sukjai_report_' . $mode . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM
    fputcsv($out, ['รหัสคิว', 'วันที่', 'ช่วงเวลา', 'ผู้รับบริการ', 'อายุ', 'เบอร์โทร', 'โซนบริการ', 'ชื่อบริการ', 'สถานะ', 'ประเภทผู้รับบริการ', 'ผลการรักษา', 'นัดถัดไป']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['booking_code'],
            $r['booking_date'],
            $r['time_slot'],
            $r['patient_name'],
            $r['age'] ?? '-',
            $r['phone'],
            $r['category'],
            $r['service_name'],
            bookingStatusMeta($r['status'], $r['cancel_reason'] ?? null)['label'],
            $r['patient_type'] ?? '-',
            $r['treatment_result'] ?? '-',
            $r['next_appointment_date'] ?? '-',
        ]);
    }
    fclose($out);
    exit;
}

$services = $pdo->query('SELECT id, service_name FROM services ORDER BY id ASC')->fetchAll();

$pageTitle = 'รายงานข้อมูลผู้รับบริการ (บันทึกข้อความ)';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 no-print animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">รายงานผลการให้บริการ (รูปแบบบันทึกข้อความ)</h1>
        <p class="text-secondary mb-0">ออกรายงานสรุปประจำวัน / ประจำเดือน / ประจำปี ในรูปแบบบันทึกข้อความราชการ พร้อมสั่งพิมพ์และส่งออก CSV</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(baseUrl('staff/reports.php?' . http_build_query(array_merge($_GET, ['export' => 'csv'])))) ?>" class="btn btn-outline-sk">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i>ส่งออก CSV
        </a>
        <button type="button" class="btn btn-sk" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>สั่งพิมพ์บันทึกข้อความ
        </button>
    </div>
</div>

<!-- ตัวกรองช่วงเวลาและปรับข้อมูลหัวบันทึกข้อความ -->
<form method="get" class="card-sk p-4 mb-4 filter-form no-print animate-in stagger-1">
    <div class="row g-3 align-items-end">
        <div class="col-md-2">
            <label for="reportMode" class="form-label">ประเภทรายงาน</label>
            <select name="mode" id="reportMode" class="form-select" onchange="this.form.submit()">
                <option value="daily" <?= $mode === 'daily' ? 'selected' : '' ?>>รายวัน</option>
                <option value="monthly" <?= $mode === 'monthly' ? 'selected' : '' ?>>รายเดือน</option>
                <option value="yearly" <?= $mode === 'yearly' ? 'selected' : '' ?>>รายปี</option>
            </select>
        </div>
        <?php if ($mode === 'daily'): ?>
            <div class="col-md-3">
                <label for="rDay" class="form-label">เลือกวันที่</label>
                <input type="date" id="rDay" name="day" value="<?= e($dayVal) ?>" class="form-control">
            </div>
        <?php elseif ($mode === 'monthly'): ?>
            <div class="col-md-3">
                <label for="rMonth" class="form-label">เลือกเดือน/ปี</label>
                <input type="month" id="rMonth" name="month" value="<?= e($monthVal) ?>" class="form-control">
            </div>
        <?php else: ?>
            <div class="col-md-3">
                <label for="rYear" class="form-label">เลือกปี (ค.ศ.)</label>
                <input type="number" id="rYear" name="year" value="<?= e($yearVal) ?>" min="2024" max="2035" class="form-control font-mono">
            </div>
        <?php endif; ?>
        <div class="col-md-4">
            <label for="rService" class="form-label">กรองตามบริการ</label>
            <select id="rService" name="service_id" class="form-select">
                <option value="0">-- ทุกบริการ --</option>
                <?php foreach ($services as $s): ?>
                    <option value="<?= (int)$s['id'] ?>" <?= $serviceFilter === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['service_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-sk w-100"><i class="bi bi-funnel me-1"></i>สร้างรายงาน</button>
        </div>
    </div>

    <div class="mt-3 pt-3 border-top">
        <a class="small text-navy fw-semibold text-decoration-none" data-bs-toggle="collapse" href="#memoSettingsCollapse">
            <i class="bi bi-sliders me-1 text-gold"></i>ปรับแต่งเลขที่หนังสือ วันที่ และผู้ลงนามในบันทึกข้อความ
        </a>
        <div class="collapse mt-3" id="memoSettingsCollapse">
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label">ที่ (เลขที่หนังสือ)</label>
                    <input type="text" name="doc_no" value="<?= e($memoDocNo) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label">วันที่ (แสดงบนบันทึกข้อความ)</label>
                    <input type="text" name="doc_date" value="<?= e($memoDateText) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label">ผู้จัดทำรายงาน</label>
                    <input type="text" name="signer1" value="<?= e($memoSigner1) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label">ตำแหน่งผู้จัดทำ</label>
                    <input type="text" name="pos1" value="<?= e($memoPos1) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-4">
                    <label class="form-label">ผู้บังคับบัญชา (ซ้าย)</label>
                    <input type="text" name="signer2" value="<?= e($memoSigner2) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-4">
                    <label class="form-label">ตำแหน่ง (ซ้าย)</label>
                    <input type="text" name="pos2" value="<?= e($memoPos2) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-sm btn-navy w-100">อัปเดตข้อความบนบันทึก</button>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- เอกสารบันทึกข้อความ (ตรงตามแบบภาพถ่ายราชการ เทศบาลตำบลรังกาใหญ่) -->
<section class="memo-paper print-keep-together mb-5 animate-in stagger-2">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <!-- ตราครุฑสำหรับเอกสารราชการไทย -->
        <div style="width:72px;">
            <img src="<?= e(baseUrl('assets/img/garuda.png')) ?>" alt="ตราครุฑ" class="memo-garuda">
        </div>
        <h2 class="h2 fw-bold text-center mb-0 flex-grow-1" style="letter-spacing: 1px;">บันทึกข้อความ</h2>
        <div style="width:72px;"></div>
    </div>

    <div class="mb-2" style="font-size: 1.05rem;">
        <div class="mb-1">
            <strong>ส่วนราชการ</strong>
            <span class="memo-field-line" style="width: calc(100% - 110px);">
                งานส่งเสริมสุขภาพ กองสาธารณสุขและสิ่งแวดล้อม เทศบาลตำบลรังกาใหญ่
            </span>
        </div>
        <div class="row g-2 mb-1">
            <div class="col-6">
                <strong>ที่</strong>
                <span class="memo-field-line" style="width: calc(100% - 35px);"><?= e($memoDocNo) ?></span>
            </div>
            <div class="col-6">
                <strong>วันที่</strong>
                <span class="memo-field-line" style="width: calc(100% - 50px);"><?= e($memoDateText) ?></span>
            </div>
        </div>
        <div class="mb-1">
            <strong>เรื่อง</strong>
            <span class="memo-field-line" style="width: calc(100% - 55px);">
                รายงานผลการให้บริการศูนย์ฟื้นฟูสุขภาพสุขใจใกล้บ้านฯ ประจำ<?= e($memoPeriodLabel) ?>
            </span>
        </div>
        <div class="mb-3 pb-2 border-bottom border-dark">
            <strong>เรียน</strong> &nbsp; นายกเทศมนตรีตำบลรังกาใหญ่
        </div>
    </div>

    <p class="mb-3" style="text-indent: 2.5rem; font-size: 1.05rem;">
        งานส่งเสริมสุขภาพ ขอรายงานการให้บริการศูนย์ฟื้นฟูสุขภาพสุขใจใกล้บ้านฯ ประจำ<?= e($memoPeriodLabel) ?> โดยมีรายละเอียดดังนี้
    </p>

    <div class="table-responsive mb-4">
        <table class="table memo-table mb-0" style="font-size: 1.02rem;">
            <thead>
                <tr class="text-center align-middle">
                    <th rowspan="2" style="width: 58%;">ประเภทผู้รับบริการ</th>
                    <th colspan="2">จำนวน</th>
                </tr>
                <tr class="text-center">
                    <th style="width: 21%;">คน</th>
                    <th style="width: 21%;">ครั้ง</th>
                </tr>
            </thead>
            <tbody>
                <?php $no = 1; foreach ($officialGroups as $grpName):
                    $pCnt = $memoStats[$grpName]['persons'] ?? 0;
                    $vCnt = $memoStats[$grpName]['visits'] ?? 0;
                ?>
                    <tr>
                        <td><?= toThaiDigits($no++) ?>. <?= e($grpName) ?></td>
                        <td class="text-center"><?= $pCnt > 0 ? toThaiDigits($pCnt) : '-' ?></td>
                        <td class="text-center"><?= $vCnt > 0 ? toThaiDigits($vCnt) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="fw-bold bg-light">
                    <td class="text-center">รวม</td>
                    <td class="text-center"><?= $totalPersons > 0 ? toThaiDigits($totalPersons) : '-' ?></td>
                    <td class="text-center"><?= $totalVisits > 0 ? toThaiDigits($totalVisits) : '-' ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <p class="mb-3" style="text-indent: 2.5rem; font-size: 1.05rem;">
        จึงเรียนมาเพื่อโปรดทราบ
    </p>

    <div class="print-keep-together">
        <div class="row mt-3 mb-4">
            <div class="col-6"></div>
            <div class="col-6 text-center">
                <div class="mb-2">....................................................</div>
                <div>(<?= e($memoSigner1) ?>)</div>
                <div><?= e($memoPos1) ?></div>
            </div>
        </div>

        <div class="row mt-3 pt-2">
            <div class="col-6 text-center">
                <div class="mb-2 text-start ps-4">(ลงชื่อ) ....................................................</div>
                <div>(<?= e($memoSigner2) ?>)</div>
                <div><?= e($memoPos2) ?></div>
            </div>
            <div class="col-6 text-center">
                <div class="mb-2 text-start ps-4">(ลงชื่อ) ....................................................</div>
                <div>(นายกเทศมนตรีตำบลรังกาใหญ่)</div>
                <div>ผู้บังคับบัญชา / ผู้รับทราบ</div>
            </div>
        </div>
    </div>
</section>

<!-- ตารางแนบท้ายรายละเอียดรายบุคคล (ซ่อนได้ตอนสั่งพิมพ์ หรือดูประกอบ) -->
<div class="card-sk p-4 no-print animate-in stagger-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h2 class="h6 fw-bold text-navy mb-0">
            รายละเอียดรายการรับบริการประกอบรายงาน (<?= e($periodTitle) ?>)
        </h2>
        <span class="badge bg-navy-soft text-navy font-mono"><?= count($rows) ?> รายการ</span>
    </div>
    <?php if (empty($rows)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="bi bi-file-earmark-bar-graph"></i></div>
            <div class="fw-semibold mb-1">ไม่มีข้อมูลการจองหรือการใช้บริการในช่วงเวลาที่เลือก</div>
            <p class="small text-secondary mb-0">ลองเลือกช่วงเวลาอื่นหรือล้างตัวกรองประเภทบริการ</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>รหัสคิว</th>
                        <th>วันที่ / เวลา</th>
                        <th>ชื่อ-นามสกุล (อายุ)</th>
                        <th>บริการ</th>
                        <th>กลุ่มผู้รับบริการ</th>
                        <th>สถานะ / ผลการให้บริการ</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="fw-semibold font-mono text-navy"><?= e($r['booking_code']) ?></td>
                            <td class="text-nowrap"><?= e(thaiDate($r['booking_date'], true)) ?><br><span class="font-mono text-secondary text-nowrap"><?= e($r['time_slot']) ?></span></td>
                            <td>
                                <div class="fw-medium"><?= e($r['patient_name']) ?> <?= $r['age'] ? '(' . (int)$r['age'] . ' ปี)' : '' ?></div>
                                <div class="text-secondary font-mono"><?= e($r['phone']) ?></div>
                            </td>
                            <td>
                                <div class="fw-medium"><?= e($r['service_name']) ?></div>
                                <small class="text-secondary"><?= e($r['category']) ?></small>
                            </td>
                            <td><?= e($r['patient_type'] ?: '-') ?></td>
                            <td>
                                <span class="badge <?= e(bookingStatusMeta($r['status'], $r['cancel_reason'] ?? null)['class']) ?> mb-1"><?= e(bookingStatusMeta($r['status'], $r['cancel_reason'] ?? null)['label']) ?></span>
                                <div class="text-secondary"><?= e($r['treatment_result'] ?: '-') ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
