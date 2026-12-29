<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['staff', 'admin']);
$pdo = getPDO();
ensureOpdTable($pdo);
$siteSettings = getSiteSettings($pdo);

function collectOpdPostFields(): array
{
    $nullable = static function (string $key): ?string {
        $v = trim((string)($_POST[$key] ?? ''));
        return $v === '' ? null : $v;
    };
    $weight = $nullable('weight_kg');
    $height = $nullable('height_cm');
    $bmi = $nullable('bmi');
    if ($bmi === null && $weight !== null && $height !== null && is_numeric($weight) && is_numeric($height) && (float)$height > 0) {
        $hm = (float)$height / 100.0;
        $bmi = number_format((float)$weight / ($hm * $hm), 3, '.', '');
    }

    return [
        'hn' => $nullable('hn'),
        'an_number' => $nullable('an_number') ?? 'NO',
        'visit_date' => $nullable('visit_date') ?? date('Y-m-d'),
        'visit_time' => $nullable('visit_time') ?? date('H:i:s'),
        'first_visit_date' => $nullable('first_visit_date'),
        'age_months' => ($_POST['age_months'] ?? '') !== '' ? max(0, min(11, (int)$_POST['age_months'])) : null,
        'insurance_right' => $nullable('insurance_right'),
        'main_hospital' => $nullable('main_hospital') ?? 'โรงพยาบาลพิมาย',
        'drug_allergy' => $nullable('drug_allergy') ?? 'ปฏิเสธการแพ้ยา',
        'blood_group' => $nullable('blood_group'),
        'occupation' => $nullable('occupation'),
        'religion' => $nullable('religion') ?? 'พุทธ',
        'referred_by' => $nullable('referred_by'),
        'relative_name' => $nullable('relative_name'),
        'relative_relation' => $nullable('relative_relation'),
        'relative_address' => $nullable('relative_address'),
        'urgency' => $nullable('urgency') ?? 'ปกติ',
        'patient_condition' => $nullable('patient_condition') ?? 'เดินมา',
        'screener_name' => $nullable('screener_name'),
        'temp_c' => $nullable('temp_c'),
        'pulse_bpm' => $nullable('pulse_bpm'),
        'resp_rate' => $nullable('resp_rate'),
        'blood_pressure' => $nullable('blood_pressure'),
        'waist_cm' => $nullable('waist_cm'),
        'weight_kg' => $weight,
        'height_cm' => $height,
        'bmi' => $bmi,
        'fbs' => $nullable('fbs'),
        'dtx' => $nullable('dtx'),
        'pain_score' => $nullable('pain_score'),
        'cc' => $nullable('cc'),
        'hpi' => $nullable('hpi'),
        'pt_note' => $nullable('pt_note'),
        'pmh' => $nullable('pmh'),
        'past_illness' => $nullable('past_illness'),
        'family_history' => $nullable('family_history'),
        'surgery_history' => $nullable('surgery_history'),
        'substance_history' => $nullable('substance_history'),
        'allergy_med_history' => $nullable('allergy_med_history'),
        'vaccine_history' => $nullable('vaccine_history'),
        'lmp_history' => $nullable('lmp_history'),
        'ud_note' => $nullable('ud_note'),
        'physical_exam' => $nullable('physical_exam'),
        'diagnosis' => $nullable('diagnosis'),
        'diagnosis_by' => $nullable('diagnosis_by'),
        'icd10_code' => $nullable('icd10_code'),
        'icd10_by' => $nullable('icd10_by'),
        'pt_ttm_items' => $nullable('pt_ttm_items'),
        'medications' => $nullable('medications'),
        'signer_name' => $nullable('signer_name'),
        'signer_position' => $nullable('signer_position'),
        'p2_enabled' => ((isset($_POST['p2_enabled']) && $_POST['p2_enabled'] === '1')
            || $nullable('p2_exam_text') !== null
            || $nullable('p2_pt_note') !== null
            || $nullable('p2_tx') !== null
            || $nullable('p2_assessment') !== null
            || $nullable('p2_plan') !== null) ? 1 : 0,
        'p2_visit_date' => $nullable('p2_visit_date'),
        'p2_visit_time' => $nullable('p2_visit_time'),
        'p2_exam_text' => $nullable('p2_exam_text'),
        'p2_pt_note' => $nullable('p2_pt_note'),
        'p2_tx' => $nullable('p2_tx'),
        'p2_assessment' => $nullable('p2_assessment'),
        'p2_plan' => $nullable('p2_plan'),
        'p2_signer_name' => $nullable('p2_signer_name'),
        'p2_signer_position' => $nullable('p2_signer_position'),
    ];
}

function saveOpdRecord(PDO $pdo, int $userId, array $fields, int $actorId, int $opdId = 0): int
{
    $cols = array_keys($fields);
    if ($opdId > 0) {
        $sets = array_map(static fn($c) => "`{$c}` = ?", $cols);
        $sql = 'UPDATE `patient_opd_records` SET ' . implode(', ', $sets) . ' WHERE `id` = ? AND `user_id` = ?';
        $params = array_values($fields);
        $params[] = $opdId;
        $params[] = $userId;
        $pdo->prepare($sql)->execute($params);
        return $opdId;
    }

    $colSql = '`user_id`, `created_by`, ' . implode(', ', array_map(static fn($c) => "`{$c}`", $cols));
    $phSql = '?, ?, ' . implode(', ', array_fill(0, count($cols), '?'));
    $params = array_merge([$userId, $actorId], array_values($fields));
    $pdo->prepare("INSERT INTO `patient_opd_records` ({$colSql}) VALUES ({$phSql})")->execute($params);
    return (int)$pdo->lastInsertId();
}

// บันทึกผู้รับบริการใหม่พร้อมข้อมูล OPD หรือแก้ไข/เพิ่มใบ OPD ให้ผู้รับบริการเดิม หรือเคลียร์แจ้งเตือน
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'clear_new_patient_alert') {
        clearStaffNewPatientAlert($pdo, (int)$user['id']);
        $redirParams = [];
        $postQ = trim((string)($_POST['filter_q'] ?? ''));
        $postPatientId = (int)($_POST['patient_id'] ?? 0);
        if ($postQ !== '') {
            $redirParams['q'] = $postQ;
        }
        if ($postPatientId > 0) {
            $redirParams['patient_id'] = $postPatientId;
        }
        $redirUrl = 'staff/patients.php' . (!empty($redirParams) ? '?' . http_build_query($redirParams) : '');
        setFlash('info', 'เคลียร์การแจ้งเตือนผู้รับบริการใหม่เรียบร้อยแล้ว');
        redirect($redirUrl);
    }

    if ($action === 'add_patient' || $action === 'save_opd') {
        $existingUserId = $action === 'save_opd' ? (int)($_POST['patient_id'] ?? 0) : 0;
        $opdId = $action === 'save_opd' ? (int)($_POST['opd_id'] ?? 0) : 0;
        $returnBookingId = (int)($_POST['return_booking_id'] ?? 0);

        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $citizenId = trim((string)($_POST['citizen_id'] ?? '')) ?: null;
        $age = ($_POST['age'] ?? '') !== '' ? max(1, min(120, (int)$_POST['age'])) : null;
        $gender = in_array($_POST['gender'] ?? '', ['ชาย', 'หญิง', 'อื่นๆ'], true) ? $_POST['gender'] : 'หญิง';
        $address = trim((string)($_POST['address'] ?? '')) ?: null;
        $underlying = trim((string)($_POST['underlying_disease'] ?? '')) ?: null;

        if ($fullName === '' || $phone === '') {
            setFlash('danger', 'กรุณากรอกชื่อ-นามสกุล และเบอร์โทรศัพท์');
            redirect($existingUserId > 0 ? 'staff/patients.php?patient_id=' . $existingUserId : 'staff/patients.php');
        }

        $opdFields = collectOpdPostFields();

        if ($action === 'add_patient') {
            $username = trim((string)($_POST['username'] ?? ''));
            if ($username === '') {
                $username = 'pt_' . substr(preg_replace('/\D/', '', $phone) ?: (string)time(), -6) . rand(10, 99);
            }
            $chk = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $chk->execute([$username]);
            if ($chk->fetch()) {
                $username .= rand(10, 99);
            }

            $ins = $pdo->prepare('
                INSERT INTO users (username, password_hash, role, full_name, citizen_id, age, gender, phone, address, underlying_disease, pdpa_consent)
                VALUES (?, ?, \'user\', ?, ?, ?, ?, ?, ?, ?, 1)
            ');
            $ins->execute([
                $username,
                password_hash('123456', PASSWORD_BCRYPT),
                $fullName,
                $citizenId,
                $age,
                $gender,
                $phone,
                $address,
                $underlying,
            ]);
            $newPatientId = (int)$pdo->lastInsertId();
            if ($citizenId !== null && $citizenId !== '') {
                $opdFields['hn'] = $citizenId;
            }
            $newOpdId = saveOpdRecord($pdo, $newPatientId, $opdFields, (int)$user['id'], 0);
            setFlash('success', "บันทึกข้อมูลผู้รับบริการและใบ OPD ของ \"{$fullName}\" เรียบร้อย (รหัสผู้ใช้: {$username} / รหัสผ่านเริ่มต้น: 123456)");
            redirect("staff/patients.php?patient_id={$newPatientId}&opd_id={$newOpdId}");
        }

        if ($existingUserId > 0) {
            $pdo->prepare('
                UPDATE users
                SET full_name = ?, citizen_id = ?, age = ?, gender = ?, phone = ?, address = ?, underlying_disease = ?
                WHERE id = ? AND role = \'user\'
            ')->execute([$fullName, $citizenId, $age, $gender, $phone, $address, $underlying, $existingUserId]);

            if ($citizenId !== null && $citizenId !== '') {
                $opdFields['hn'] = $citizenId;
            }
            $savedOpdId = saveOpdRecord($pdo, $existingUserId, $opdFields, (int)$user['id'], $opdId);
            setFlash('success', $opdId > 0 ? 'อัปเดตข้อมูลใบ OPD เรียบร้อยแล้ว' : 'เพิ่มใบ OPD ฉบับใหม่เรียบร้อยแล้ว');
            $redir = "staff/patients.php?patient_id={$existingUserId}&opd_id={$savedOpdId}";
            if ($returnBookingId > 0) {
                $redir .= "&booking_id={$returnBookingId}";
            }
            redirect($redir);
        }
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$viewPatientId = (int)($_GET['patient_id'] ?? 0);
$viewOpdId = (int)($_GET['opd_id'] ?? 0);
$returnBookingId = (int)($_GET['booking_id'] ?? 0);
$autoOpenOpd = isset($_GET['open_opd']) && $_GET['open_opd'] === '1';
$bookingContext = null;

$sql = '
    SELECT u.*,
           (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id AND b.status <> \'cancelled\') AS total_bookings,
           (SELECT COUNT(*) FROM service_records sr WHERE sr.user_id = u.id) AS total_completed,
           (SELECT o.hn FROM patient_opd_records o WHERE o.user_id = u.id ORDER BY o.visit_date DESC, o.id DESC LIMIT 1) AS latest_hn,
           (SELECT COUNT(*) FROM patient_opd_records o WHERE o.user_id = u.id) AS opd_count
    FROM users u
    WHERE u.role = \'user\'
';
$params = [];
if ($search !== '') {
    $sql .= ' AND (u.full_name LIKE ? OR u.phone LIKE ? OR u.address LIKE ? OR u.citizen_id LIKE ? OR EXISTS (SELECT 1 FROM patient_opd_records o2 WHERE o2.user_id = u.id AND o2.hn LIKE ?))';
    $like = "%{$search}%";
    $params = [$like, $like, $like, $like, $like];
}
$sql .= ' ORDER BY u.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$patients = $stmt->fetchAll();

$selectedPatient = null;
$patientHistory = [];
$upcomingBookings = [];
$patientOpdList = [];
$activeOpd = null;
$opdFallbackHistory = [];

if ($viewPatientId > 0) {
    $pStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND role = \'user\'');
    $pStmt->execute([$viewPatientId]);
    $selectedPatient = $pStmt->fetch();
    if ($selectedPatient) {
        $oListStmt = $pdo->prepare('SELECT * FROM patient_opd_records WHERE user_id = ? ORDER BY visit_date DESC, id DESC');
        $oListStmt->execute([$viewPatientId]);
        $patientOpdList = $oListStmt->fetchAll();

        if (!empty($patientOpdList)) {
            if ($viewOpdId > 0) {
                foreach ($patientOpdList as $oRow) {
                    if ((int)$oRow['id'] === $viewOpdId) {
                        $activeOpd = $oRow;
                        break;
                    }
                }
            }
            if (!$activeOpd && $returnBookingId > 0) {
                $bChk = $pdo->prepare('
                    SELECT b.id, b.booking_date, b.time_slot, b.notes, s.service_name,
                           sr.activities_performed, sr.treatment_result
                    FROM bookings b
                    JOIN services s ON s.id = b.service_id
                    LEFT JOIN service_records sr ON sr.booking_id = b.id
                    WHERE b.id = ? AND b.user_id = ?
                    LIMIT 1
                ');
                $bChk->execute([$returnBookingId, $viewPatientId]);
                $bookingContext = $bChk->fetch() ?: null;
                if ($bookingContext) {
                    foreach ($patientOpdList as $oRow) {
                        if (($oRow['visit_date'] ?? '') === ($bookingContext['booking_date'] ?? '')) {
                            $activeOpd = $oRow;
                            break;
                        }
                    }
                }
            }
            if (!$activeOpd) {
                $activeOpd = $patientOpdList[0];
            }
        } elseif ($returnBookingId > 0) {
            $bChk = $pdo->prepare('
                SELECT b.id, b.booking_date, b.time_slot, b.notes, s.service_name,
                       sr.activities_performed, sr.treatment_result
                FROM bookings b
                JOIN services s ON s.id = b.service_id
                LEFT JOIN service_records sr ON sr.booking_id = b.id
                WHERE b.id = ? AND b.user_id = ?
                LIMIT 1
            ');
            $bChk->execute([$returnBookingId, $viewPatientId]);
            $bookingContext = $bChk->fetch() ?: null;
        }
        if ($returnBookingId > 0 && !$bookingContext) {
            $bChk = $pdo->prepare('
                SELECT b.id, b.booking_date, b.time_slot, b.notes, s.service_name,
                       sr.activities_performed, sr.treatment_result
                FROM bookings b
                JOIN services s ON s.id = b.service_id
                LEFT JOIN service_records sr ON sr.booking_id = b.id
                WHERE b.id = ? AND b.user_id = ?
                LIMIT 1
            ');
            $bChk->execute([$returnBookingId, $viewPatientId]);
            $bookingContext = $bChk->fetch() ?: null;
        }

        $hStmt = $pdo->prepare('
            SELECT sr.*, s.service_name, b.booking_code, b.notes, u_st.full_name AS staff_name
            FROM service_records sr
            JOIN services s ON s.id = sr.service_id
            JOIN bookings b ON b.id = sr.booking_id
            LEFT JOIN users u_st ON u_st.id = sr.staff_id
            WHERE sr.user_id = ?
            ORDER BY sr.service_date DESC
        ');
        $hStmt->execute([$viewPatientId]);
        $patientHistory = $hStmt->fetchAll();
        $opdFallbackHistory = $patientHistory[0] ?? [];

        $ubStmt = $pdo->prepare('
            SELECT b.booking_code, b.booking_date, b.time_slot, b.status, b.notes, s.service_name
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            WHERE b.user_id = ? AND b.booking_date >= CURDATE() AND b.status <> \'cancelled\'
            ORDER BY b.booking_date ASC, b.time_slot ASC
        ');
        $ubStmt->execute([$viewPatientId]);
        $upcomingBookings = $ubStmt->fetchAll();
    }
}

// ติดตามผู้รับบริการ/ผู้ใช้ที่ลงทะเบียนเข้ามาใหม่ตั้งแต่ครั้งล่าสุด
$prevSeenPatientId = markStaffSectionSeen($pdo, (int)$user['id'], 'patients');
$npItemsStmt = $pdo->prepare('SELECT id, full_name, phone FROM users WHERE role = \'user\' AND id > ? ORDER BY id DESC LIMIT 10');
$npItemsStmt->execute([$prevSeenPatientId]);
$newPatientAlertItems = $npItemsStmt->fetchAll();
$newPatientsSinceSeen = count($newPatientAlertItems);

$pageTitle = 'ทะเบียนผู้รับบริการ';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($newPatientsSinceSeen > 0):
    $newPatientAlertSig = $newPatientsSinceSeen . '_' . (int)($newPatientAlertItems[0]['id'] ?? 0);
?>
    <div class="sk-alert-banner mb-4 animate-in"
         data-sk-dismiss-box="staff_patients_new"
         data-sk-dismiss-sig="<?= e($newPatientAlertSig) ?>">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div class="d-flex align-items-start gap-2">
                <i class="bi bi-person-plus-fill text-danger fs-5 mt-1"></i>
                <div class="small">
                    <div class="mb-1"><strong>มีข้อมูลผู้รับบริการใหม่เข้ามา <?= $newPatientsSinceSeen ?> ราย</strong> (คลิกที่รายชื่อเพื่อเปิดดูประวัติ/OPD ทันที)</div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <?php foreach ($newPatientAlertItems as $np): ?>
                            <a href="<?= e(baseUrl('staff/patients.php?patient_id=' . (int)$np['id'])) ?>"
                               class="text-decoration-none bg-white border border-warning rounded-3 px-2 py-1 d-inline-flex align-items-center gap-2 shadow-sm text-dark">
                                <span class="badge sk-badge-new">ใหม่</span>
                                <strong class="text-navy"><?= e($np['full_name']) ?></strong>
                                <span class="text-secondary font-mono"><?= e($np['phone']) ?></span>
                                <i class="bi bi-arrow-right-circle text-navy"></i>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary js-sk-hide-box" title="ซ่อนแถบแจ้งเตือนนี้ชั่วคราว">
                    <i class="bi bi-eye-slash me-1"></i>ซ่อนการแจ้งเตือน
                </button>
                <form method="post" class="d-inline m-0">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="clear_new_patient_alert">
                    <input type="hidden" name="filter_q" value="<?= e($search) ?>">
                    <input type="hidden" name="patient_id" value="<?= (int)$viewPatientId ?>">
                    <button type="submit" class="btn btn-sm btn-danger" title="เคลียร์การแจ้งเตือนผู้รับบริการใหม่ทั้งหมด">
                        <i class="bi bi-check2-circle me-1"></i>เคลียร์การแจ้งเตือน
                    </button>
                </form>
            </div>
        </div>
    </div>
    <div class="d-none mb-3 text-end" data-sk-restore-for="staff_patients_new">
        <button type="button" class="btn btn-sm btn-outline-secondary js-sk-show-box">
            <i class="bi bi-eye me-1"></i>แสดงการแจ้งเตือนผู้รับบริการใหม่ที่ซ่อนไว้ (<?= $newPatientsSinceSeen ?>)
        </button>
    </div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">ทะเบียนข้อมูลผู้รับบริการและใบ OPD</h1>
        <p class="text-secondary mb-0">ค้นหา บันทึกข้อมูลแบบใบตรวจรักษาผู้ป่วยนอก (OPD) ดูประวัติย้อนหลัง และสั่งพิมพ์ได้ทันที</p>
    </div>
    <button type="button" class="btn btn-sk" id="openNewPatientOpdBtn">
        <i class="bi bi-person-plus me-2"></i>เพิ่มผู้รับบริการใหม่ (แบบ OPD)
    </button>
</div>

<form method="get" class="card-sk p-4 mb-4 animate-in stagger-1">
    <label for="ptSearch" class="form-label">ค้นหาข้อมูลผู้รับบริการ</label>
    <div class="input-group">
        <input type="text" id="ptSearch" name="q" value="<?= e($search) ?>" class="form-control" placeholder="ค้นหาจาก HN ชื่อ-นามสกุล เบอร์โทรศัพท์ หรือที่อยู่...">
        <button class="btn btn-sk px-4" type="submit"><i class="bi bi-search me-1"></i>ค้นหา</button>
        <?php if ($search !== ''): ?>
            <a href="<?= e(baseUrl('staff/patients.php')) ?>" class="btn btn-outline-sk">ล้างค่า</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($selectedPatient):
    $activeOpdId = (int)($activeOpd['id'] ?? 0);
    $activeOpdHasP2 = opdHasPage2($activeOpd);
    $printUrl = baseUrl('staff/opd_print.php?patient_id=' . (int)$selectedPatient['id'] . ($activeOpdId > 0 ? '&opd_id=' . $activeOpdId : '') . ($returnBookingId > 0 ? '&booking_id=' . $returnBookingId : '') . '&autoprint=1');
    $editOpdPayload = [
        'patient_id' => (int)$selectedPatient['id'],
        'opd_id' => $activeOpdId,
        'return_booking_id' => $returnBookingId,
        'full_name' => $selectedPatient['full_name'],
        'phone' => $selectedPatient['phone'],
        'citizen_id' => $selectedPatient['citizen_id'] ?? '',
        'age' => $selectedPatient['age'] ?? '',
        'gender' => $selectedPatient['gender'] ?? 'หญิง',
        'address' => $selectedPatient['address'] ?? '',
        'underlying_disease' => $selectedPatient['underlying_disease'] ?? '',
        'opd' => $activeOpd ?: ($bookingContext ? [
            'visit_date' => $bookingContext['booking_date'] ?? date('Y-m-d'),
            'cc' => $bookingContext['notes'] ?? '',
            'pt_ttm_items' => $bookingContext['activities_performed'] ?? '',
            'pt_note' => $bookingContext['treatment_result'] ?? '',
            'p2_visit_date' => $bookingContext['booking_date'] ?? date('Y-m-d'),
        ] : new stdClass()),
    ];
    $newOpdPayload = [
        'patient_id' => (int)$selectedPatient['id'],
        'opd_id' => 0,
        'return_booking_id' => $returnBookingId,
        'full_name' => $selectedPatient['full_name'],
        'phone' => $selectedPatient['phone'],
        'citizen_id' => $selectedPatient['citizen_id'] ?? '',
        'age' => $selectedPatient['age'] ?? '',
        'gender' => $selectedPatient['gender'] ?? 'หญิง',
        'address' => $selectedPatient['address'] ?? '',
        'underlying_disease' => $selectedPatient['underlying_disease'] ?? '',
        'opd' => [
            'hn' => $activeOpd['hn'] ?? ($selectedPatient['citizen_id'] ?: str_pad((string)$selectedPatient['id'], 7, '0', STR_PAD_LEFT)),
            'visit_date' => $bookingContext['booking_date'] ?? date('Y-m-d'),
            'cc' => $bookingContext['notes'] ?? '',
            'pt_ttm_items' => $bookingContext['activities_performed'] ?? '',
            'pt_note' => $bookingContext['treatment_result'] ?? '',
            'p2_visit_date' => $bookingContext['booking_date'] ?? date('Y-m-d'),
            'insurance_right' => $activeOpd['insurance_right'] ?? '',
            'main_hospital' => $activeOpd['main_hospital'] ?? 'โรงพยาบาลพิมาย',
            'drug_allergy' => $activeOpd['drug_allergy'] ?? 'ปฏิเสธการแพ้ยา',
            'blood_group' => $activeOpd['blood_group'] ?? '',
            'occupation' => $activeOpd['occupation'] ?? '',
            'religion' => $activeOpd['religion'] ?? 'พุทธ',
            'relative_name' => $activeOpd['relative_name'] ?? '',
            'relative_relation' => $activeOpd['relative_relation'] ?? '',
            'relative_address' => $activeOpd['relative_address'] ?? '',
            'first_visit_date' => $activeOpd['first_visit_date'] ?? '',
        ],
    ];
    $autoOpenTarget = '';
    if ($autoOpenOpd) {
        if ($bookingContext && $activeOpd && ($activeOpd['visit_date'] ?? '') !== ($bookingContext['booking_date'] ?? '')) {
            $autoOpenTarget = 'addVisitOpdBtn';
        } else {
            $autoOpenTarget = 'editOpdBtn';
        }
    }
?>
    <div class="card-sk p-3 p-md-4 mb-4 border-warning animate-in">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                    <span class="badge bg-navy-soft text-navy">
                        <i class="bi bi-file-earmark-medical me-1"></i>ใบตรวจรักษาผู้ป่วยนอก (OPD)
                    </span>
                    <?php if ($activeOpdHasP2): ?>
                        <span class="badge bg-gold-soft text-gold-dark">
                            <i class="bi bi-files me-1"></i>2 หน้า (มีใบต่อ หน้าที่ 2)
                        </span>
                    <?php endif; ?>
                </div>
                <h2 class="h5 fw-bold text-navy mb-0 d-flex align-items-center gap-2">
                    <img src="<?= e(userAvatarUrl($pdo, $selectedPatient)) ?>" alt="โปรไฟล์" class="sk-avatar sk-avatar-sm">
                    <span><?= e($selectedPatient['full_name']) ?></span>
                </h2>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <?php if ($returnBookingId > 0): ?>
                    <a href="<?= e(baseUrl('staff/record_service.php?booking_id=' . $returnBookingId)) ?>" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i>กลับหน้าบันทึกผล/นัด
                    </a>
                <?php endif; ?>
                <?php if (count($patientOpdList) > 1): ?>
                    <select class="form-select form-select-sm w-auto" onchange="if(this.value) location.href=this.value;" aria-label="เลือกวันที่ใบ OPD">
                        <?php foreach ($patientOpdList as $oItem): ?>
                            <option value="<?= e(baseUrl('staff/patients.php?patient_id=' . (int)$selectedPatient['id'] . '&opd_id=' . (int)$oItem['id'] . ($returnBookingId > 0 ? '&booking_id=' . $returnBookingId : ''))) ?>"
                                <?= (int)$oItem['id'] === $activeOpdId ? 'selected' : '' ?>>
                                ใบ OPD วันที่ <?= e(thaiDate($oItem['visit_date'], true)) ?><?= opdHasPage2($oItem) ? ' (2 หน้า)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-outline-sk" id="editOpdBtn"
                        data-payload='<?= e(json_encode($editOpdPayload, JSON_UNESCAPED_UNICODE)) ?>'>
                    <i class="bi bi-pencil-square me-1"></i><?= $activeOpd ? 'แก้ไขใบ OPD นี้' : 'กรอกข้อมูลใบ OPD' ?>
                </button>
                <?php if ($activeOpd): ?>
                    <button type="button" class="btn btn-sm btn-outline-sk" id="addVisitOpdBtn"
                            data-payload='<?= e(json_encode($newOpdPayload, JSON_UNESCAPED_UNICODE)) ?>'>
                        <i class="bi bi-plus-circle me-1"></i>เพิ่มครั้งตรวจใหม่
                    </button>
                <?php endif; ?>
                <a href="<?= e($printUrl) ?>" target="_blank" class="btn btn-sm btn-sk">
                    <i class="bi bi-printer-fill me-1"></i>พิมพ์ใบ OPD<?= $activeOpdHasP2 ? ' (2 หน้า)' : '' ?> / PDF
                </a>
                <a href="<?= e(baseUrl('staff/patients.php')) ?>" class="btn btn-sm btn-outline-secondary">ปิดประวัติ</a>
            </div>
        </div>

        <!-- แสดงตัวอย่างใบ OPD แบบเดียวกับใบตรวจรักษาผู้ป่วยนอก -->
        <div class="table-responsive mb-4">
            <?php require __DIR__ . '/../includes/opd_sheet.php'; ?>
        </div>

        <?php if (!empty($upcomingBookings)): ?>
            <div class="p-3 rounded-3 bg-gold-soft border border-warning-subtle mb-3">
                <div class="small fw-bold text-gold-dark mb-2">
                    <i class="bi bi-calendar-check me-1"></i>คิวที่ผู้รับบริการจองไว้ล่วงหน้าในระบบ:
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($upcomingBookings as $ub): ?>
                        <div class="bg-white rounded-3 px-3 py-2 border small">
                            <span class="fw-bold text-navy"><?= e(thaiDate($ub['booking_date'], true)) ?></span>
                            (<span class="font-mono"><?= e($ub['time_slot']) ?></span>)
                            — <strong>มารับบริการ: <?= e($ub['service_name']) ?></strong>
                            <?php if (!empty($ub['notes'])): ?>
                                <span class="text-secondary">| หมายเหตุ: <?= e($ub['notes']) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <h3 class="h6 fw-bold text-navy mb-2">
            <i class="bi bi-clock-history text-gold me-1"></i>ประวัติการรับบริการในระบบ (<?= count($patientHistory) ?> ครั้ง)
        </h3>
        <?php if (empty($patientHistory)): ?>
            <div class="empty-state py-3">
                <div class="empty-state-icon"><i class="bi bi-journal-x"></i></div>
                <div class="fw-semibold mb-1">ยังไม่มีประวัติการเข้ารับบริการที่เสร็จสิ้น</div>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>วันที่</th>
                            <th>บริการ</th>
                            <th>ประเภท</th>
                            <th>กิจกรรมที่ให้บริการ</th>
                            <th>ผลการรักษา</th>
                            <th>นัดถัดไป / บริการที่นัดหมาย</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php foreach ($patientHistory as $h): ?>
                            <tr>
                                <td class="text-nowrap"><?= e(thaiDate($h['service_date'], true)) ?></td>
                                <td><?= e($h['service_name']) ?></td>
                                <td><?= e($h['patient_type']) ?></td>
                                <td><?= e($h['activities_performed']) ?></td>
                                <td><?= e($h['treatment_result']) ?></td>
                                <td>
                                    <?php if (!empty($h['next_appointment_date'])): ?>
                                        <div class="fw-bold text-navy text-nowrap">
                                            <i class="bi bi-calendar-event text-gold me-1"></i><?= e(thaiDate($h['next_appointment_date'], true)) ?>
                                        </div>
                                        <div class="text-navy fw-medium mt-1">
                                            มารับบริการ: <?= e($h['service_name']) ?>
                                        </div>
                                        <?php if (!empty($h['next_appointment_note'])): ?>
                                            <div class="text-secondary">
                                                หมายเหตุ: <?= e($h['next_appointment_note']) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card-sk p-4 animate-in stagger-2">
    <?php if (empty($patients)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="bi bi-people"></i></div>
            <div class="fw-semibold mb-1">ไม่พบรายชื่อผู้รับบริการ</div>
            <p class="small text-secondary mb-0">ลองเปลี่ยนคำค้นหา หรือกดปุ่ม "เพิ่มผู้รับบริการใหม่ (แบบ OPD)"</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>HN / ชื่อ-นามสกุล</th>
                        <th>อายุ/เพศ</th>
                        <th>เบอร์โทรศัพท์</th>
                        <th>ที่อยู่</th>
                        <th>จอง / รับบริการ / OPD</th>
                        <th class="text-end">ประวัติย้อนหลัง</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($patients as $pt):
                        $isNewPatient = (int)$pt['id'] > $prevSeenPatientId;
                    ?>
                        <tr class="<?= $isNewPatient ? 'sk-row-new' : '' ?>">
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= e(userAvatarUrl($pdo, $pt)) ?>" alt="โปรไฟล์ <?= e($pt['full_name']) ?>" class="sk-avatar sk-avatar-sm flex-shrink-0">
                                    <div>
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <?php $displayHn = trim((string)($pt['citizen_id'] ?? '')) ?: trim((string)($pt['latest_hn'] ?? '')); ?>
                                            <?php if ($displayHn !== ''): ?>
                                                <span class="badge bg-navy font-mono" title="HN (เลขบัตรประชาชน)"><?= e($displayHn) ?></span>
                                            <?php endif; ?>
                                            <span class="fw-semibold text-navy"><?= e($pt['full_name']) ?></span>
                                            <?php if ($isNewPatient): ?>
                                                <span class="badge sk-badge-new">ใหม่</span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-secondary">โรคประจำตัว: <?= e($pt['underlying_disease'] ?: '-') ?></small>
                                    </div>
                                </div>
                            </td>
                            <td class="small"><?= $pt['age'] ? (int)$pt['age'] . ' ปี' : '-' ?> (<?= e($pt['gender']) ?>)</td>
                            <td class="font-mono small"><?= e($pt['phone']) ?></td>
                            <td class="small"><?= e($pt['address'] ?: '-') ?></td>
                            <td>
                                <span class="badge bg-navy-soft text-navy font-mono"><?= (int)$pt['total_bookings'] ?> จอง</span>
                                <span class="badge bg-green-soft text-green font-mono"><?= (int)$pt['total_completed'] ?> เสร็จสิ้น</span>
                                <?php if ((int)$pt['opd_count'] > 0): ?>
                                    <span class="badge bg-gold-soft text-gold-dark font-mono">OPD <?= (int)$pt['opd_count'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(baseUrl('staff/patients.php?patient_id=' . (int)$pt['id'])) ?>" class="btn btn-sm btn-outline-sk me-1">
                                    <i class="bi bi-file-earmark-medical me-1"></i>ดูประวัติ / OPD
                                </a>
                                <a href="<?= e(baseUrl('staff/opd_print.php?patient_id=' . (int)$pt['id'] . '&autoprint=1')) ?>" target="_blank" class="btn btn-sm btn-sk" title="พิมพ์ใบ OPD">
                                    <i class="bi bi-printer"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal เพิ่มผู้รับบริการใหม่ / แก้ไข-เพิ่มใบ OPD (ครบทุกหัวข้อตามใบ OPD) -->
<div class="modal fade" id="opdFormModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form method="post" class="modal-content rounded-4 border-0 shadow">
            <?= csrfField() ?>
            <input type="hidden" name="action" id="opdAction" value="add_patient">
            <input type="hidden" name="patient_id" id="opdPatientId" value="0">
            <input type="hidden" name="opd_id" id="opdRecordId" value="0">
            <input type="hidden" name="return_booking_id" id="opdReturnBookingId" value="0">

            <div class="modal-header border-bottom bg-navy text-white rounded-top-4">
                <h5 class="modal-title fw-bold" id="opdModalTitle">
                    <i class="bi bi-file-earmark-medical text-gold me-2"></i>บันทึกข้อมูลผู้รับบริการรายใหม่ (ใบ OPD)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>

            <div class="modal-body p-3 p-md-4">
                <ul class="nav nav-pills gap-2 mb-3 flex-wrap" id="opdTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="tab-opd-1" data-bs-toggle="pill" data-bs-target="#pane-opd-1" type="button" role="tab">
                            1. ข้อมูลผู้ป่วยและญาติ
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-opd-2" data-bs-toggle="pill" data-bs-target="#pane-opd-2" type="button" role="tab">
                            2. ซักประวัติทั่วไป / สัญญาณชีพ
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-opd-3" data-bs-toggle="pill" data-bs-target="#pane-opd-3" type="button" role="tab">
                            3. อาการสำคัญ / ประวัติเจ็บป่วย
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-opd-4" data-bs-toggle="pill" data-bs-target="#pane-opd-4" type="button" role="tab">
                            4. คำวินิจฉัย / กายภาพ / ยา / ผู้ลงนาม
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-opd-5" data-bs-toggle="pill" data-bs-target="#pane-opd-5" type="button" role="tab">
                            5. ใบต่อ หน้าที่ 2
                        </button>
                    </li>
                </ul>

                <div class="tab-content border rounded-4 p-3 p-md-4 bg-light-subtle">
                    <!-- แท็บ 1: ข้อมูลผู้ป่วยและญาติ -->
                    <div class="tab-pane fade show active" id="pane-opd-1" role="tabpanel">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">HN (เลขบัตรประชาชน)</label>
                                <input type="text" name="hn" id="f_hn" class="form-control font-mono bg-light" placeholder="ดึงจากเลขบัตรประชาชนอัตโนมัติ" readonly>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">AN</label>
                                <input type="text" name="an_number" id="f_an_number" class="form-control font-mono" value="NO">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">วันที่รับตรวจ</label>
                                <input type="date" name="visit_date" id="f_visit_date" class="form-control" value="<?= date('Y-m-d') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">เวลา</label>
                                <input type="text" name="visit_time" id="f_visit_time" class="form-control font-mono" value="<?= date('H:i:s') ?>">
                            </div>

                            <div class="col-md-5">
                                <label class="form-label">ชื่อ-นามสกุล <span class="text-danger">*</span></label>
                                <input type="text" name="full_name" id="f_full_name" class="form-control" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">เลขประจำตัวประชาชน</label>
                                <input type="text" name="citizen_id" id="f_citizen_id" class="form-control font-mono" placeholder="X-XXXX-XXXXX-XX-X">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">อายุ (ปี)</label>
                                <input type="number" name="age" id="f_age" min="1" max="120" class="form-control font-mono">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">เดือน</label>
                                <input type="number" name="age_months" id="f_age_months" min="0" max="11" class="form-control font-mono" placeholder="0-11">
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">เพศ</label>
                                <select name="gender" id="f_gender" class="form-select">
                                    <option value="หญิง">หญิง</option>
                                    <option value="ชาย">ชาย</option>
                                    <option value="อื่นๆ">อื่นๆ</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">เบอร์โทรศัพท์ <span class="text-danger">*</span></label>
                                <input type="text" name="phone" id="f_phone" class="form-control font-mono" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">หมู่เลือด</label>
                                <select name="blood_group" id="f_blood_group" class="form-select">
                                    <option value="">ไม่ระบุ</option>
                                    <option value="A">A</option>
                                    <option value="B">B</option>
                                    <option value="AB">AB</option>
                                    <option value="O">O</option>
                                </select>
                            </div>
                            <div class="col-md-3" id="f_username_wrap">
                                <label class="form-label">ชื่อผู้ใช้ (เว้นว่างสร้างอัตโนมัติ)</label>
                                <input type="text" name="username" id="f_username" class="form-control font-mono" placeholder="อัตโนมัติ">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">สิทธิการรักษา</label>
                                <input type="text" name="insurance_right" id="f_insurance_right" class="form-control" placeholder="เช่น บัตรทองรพ.พิมาย (ยกเว้นร่วมจ่าย)">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">สถานพยาบาลหลัก</label>
                                <input type="text" name="main_hospital" id="f_main_hospital" class="form-control" value="โรงพยาบาลพิมาย">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">การแพ้ยา</label>
                                <input type="text" name="drug_allergy" id="f_drug_allergy" class="form-control" value="ปฏิเสธการแพ้ยา">
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">อาชีพ</label>
                                <input type="text" name="occupation" id="f_occupation" class="form-control" placeholder="เช่น รับจ้าง / เกษตรกร">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">ศาสนา</label>
                                <input type="text" name="religion" id="f_religion" class="form-control" value="พุทธ">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">ผู้ส่งตรวจ</label>
                                <input type="text" name="referred_by" id="f_referred_by" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">รับบริการครั้งแรก</label>
                                <input type="text" name="first_visit_date" id="f_first_visit_date" class="form-control" placeholder="เช่น 1 พฤษภาคม 2566">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">โรคประจำตัว</label>
                                <input type="text" name="underlying_disease" id="f_underlying_disease" class="form-control" placeholder="เช่น HT., DLP, DM">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">ที่อยู่</label>
                                <input type="text" name="address" id="f_address" class="form-control" placeholder="บ้านเลขที่ หมู่ ต.รังกาใหญ่ อ.พิมาย จ.นครราชสีมา">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">ชื่อญาติ</label>
                                <input type="text" name="relative_name" id="f_relative_name" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">เกี่ยวข้องเป็น</label>
                                <input type="text" name="relative_relation" id="f_relative_relation" class="form-control" placeholder="เช่น มารดา / บุตร">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">ที่อยู่ญาติ</label>
                                <input type="text" name="relative_address" id="f_relative_address" class="form-control">
                            </div>
                        </div>
                    </div>

                    <!-- แท็บ 2: ข้อมูลซักประวัติทั่วไป & สัญญาณชีพ -->
                    <div class="tab-pane fade" id="pane-opd-2" role="tabpanel">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">ความเร่งด่วน</label>
                                <select name="urgency" id="f_urgency" class="form-select">
                                    <option value="ปกติ">ปกติ</option>
                                    <option value="ด่วน">ด่วน</option>
                                    <option value="ฉุกเฉิน">ฉุกเฉิน</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">สภาพผู้ป่วย</label>
                                <input type="text" name="patient_condition" id="f_patient_condition" class="form-control" value="เดินมา" placeholder="เดินมา / นั่งรถเข็น / เปลนอน">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">พยาบาล / เจ้าหน้าที่ซักประวัติ</label>
                                <input type="text" name="screener_name" id="f_screener_name" class="form-control" value="<?= e($user['full_name']) ?>">
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">T. (°C)</label>
                                <input type="text" name="temp_c" id="f_temp_c" class="form-control font-mono" placeholder="36.5">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">P. (/min)</label>
                                <input type="text" name="pulse_bpm" id="f_pulse_bpm" class="form-control font-mono" placeholder="75">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">RR. (/min)</label>
                                <input type="text" name="resp_rate" id="f_resp_rate" class="form-control font-mono" placeholder="18">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">BP. (mmHg)</label>
                                <input type="text" name="blood_pressure" id="f_blood_pressure" class="form-control font-mono" placeholder="120/80">
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">นน. (กก.)</label>
                                <input type="number" step="0.1" name="weight_kg" id="f_weight_kg" class="form-control font-mono" placeholder="เช่น 65.5">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">สูง (ซม.)</label>
                                <input type="number" step="0.1" name="height_cm" id="f_height_cm" class="form-control font-mono" placeholder="เช่น 160">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">BMI (คำนวณอัตโนมัติ)</label>
                                <input type="text" name="bmi" id="f_bmi" class="form-control font-mono" placeholder="อัตโนมัติ">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">รอบเอว</label>
                                <input type="text" name="waist_cm" id="f_waist_cm" class="form-control font-mono" placeholder="0">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">FBS (mg/dL)</label>
                                <input type="text" name="fbs" id="f_fbs" class="form-control font-mono">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">DTX</label>
                                <input type="text" name="dtx" id="f_dtx" class="form-control font-mono" placeholder="0/0">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">pain_score</label>
                                <input type="text" name="pain_score" id="f_pain_score" class="form-control font-mono" placeholder="0/0">
                            </div>
                        </div>
                    </div>

                    <!-- แท็บ 3: อาการสำคัญ / ประวัติเจ็บป่วย / การตรวจร่างกาย -->
                    <div class="tab-pane fade" id="pane-opd-3" role="tabpanel">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">CC : อาการสำคัญ</label>
                                <textarea name="cc" id="f_cc" rows="2" class="form-control" placeholder="เช่น ปวดไหล่ซ้ายเป็นก่อนมารพ 3 วัน"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">HPI : ประวัติการเจ็บป่วยปัจจุบัน</label>
                                <textarea name="hpi" id="f_hpi" rows="3" class="form-control"></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">PT note (บันทึกนักกายภาพ/เจ้าหน้าที่)</label>
                                <textarea name="pt_note" id="f_pt_note" rows="3" class="form-control"></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">PMH : ประวัติโรคประจำตัว / การรักษาต่อเนื่อง</label>
                                <textarea name="pmh" id="f_pmh" rows="3" class="form-control"></textarea>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">โรคและการเจ็บป่วยในอดีต</label>
                                <input type="text" name="past_illness" id="f_past_illness" class="form-control" placeholder="ปฏิเสธ">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">ประวัติการเจ็บป่วยในครอบครัว</label>
                                <input type="text" name="family_history" id="f_family_history" class="form-control" placeholder="ไม่ทราบประวัติ">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">ประวัติการผ่าตัด</label>
                                <input type="text" name="surgery_history" id="f_surgery_history" class="form-control" placeholder="ปฏิเสธ">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">ประวัติการดื่มเหล้า/สูบบุหรี่</label>
                                <input type="text" name="substance_history" id="f_substance_history" class="form-control" placeholder="ปฏิเสธ">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">ประวัติการฉีดวัคซีน</label>
                                <input type="text" name="vaccine_history" id="f_vaccine_history" class="form-control" placeholder="เช่น โควิด-19 : 2 เข็ม">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">ประวัติ LMP</label>
                                <input type="text" name="lmp_history" id="f_lmp_history" class="form-control" placeholder="เช่น ประจำเดือนหมดอายุ 50 ปี">
                            </div>

                            <div class="col-12">
                                <label class="form-label">ประวัติการแพ้ยา / ใช้ยา / สมุนไพร</label>
                                <input type="text" name="allergy_med_history" id="f_allergy_med_history" class="form-control" placeholder="ปฏิเสธการแพ้ยา/อาหาร/วัคซีน/สมุนไพร">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">U/D และหมายเหตุเพิ่มเติม</label>
                                <textarea name="ud_note" id="f_ud_note" rows="2" class="form-control"></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">การตรวจร่างกาย</label>
                                <textarea name="physical_exam" id="f_physical_exam" rows="2" class="form-control"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- แท็บ 4: คำวินิจฉัย / ICD10 / กายภาพ / ยา / ผู้ลงนาม -->
                    <div class="tab-pane fade" id="pane-opd-4" role="tabpanel">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label">คำวินิจฉัย</label>
                                <textarea name="diagnosis" id="f_diagnosis" rows="2" class="form-control"></textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">ผู้ให้คำวินิจฉัย</label>
                                <input type="text" name="diagnosis_by" id="f_diagnosis_by" class="form-control">
                            </div>

                            <div class="col-md-8">
                                <label class="form-label">รหัส ICD10</label>
                                <textarea name="icd10_code" id="f_icd10_code" rows="2" class="form-control font-mono"></textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">ผู้ให้รหัส ICD10</label>
                                <input type="text" name="icd10_by" id="f_icd10_by" class="form-control">
                            </div>

                            <div class="col-12">
                                <label class="form-label">กายภาพบำบัด / แพทย์แผนไทย</label>
                                <textarea name="pt_ttm_items" id="f_pt_ttm_items" rows="3" class="form-control" placeholder="เช่น HOT PACK, ROM exercise, TENS, Ultrasound"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">รายการสั่งยา</label>
                                <textarea name="medications" id="f_medications" rows="3" class="form-control" placeholder="ระบุชื่อยา จำนวน และวิธีใช้"></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">ชื่อผู้ลงนาม (ท้ายใบ OPD)</label>
                                <input type="text" name="signer_name" id="f_signer_name" class="form-control" value="<?= e($user['full_name']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">ตำแหน่งผู้ลงนาม</label>
                                <input type="text" name="signer_position" id="f_signer_position" class="form-control" value="นักกายภาพบำบัด / เจ้าหน้าที่ศูนย์ฯ">
                            </div>
                        </div>
                    </div>

                    <!-- แท็บ 5: ใบต่อ หน้าที่ 2 (ตรวจร่างกาย / PT note / Tx / Ass / Plan) -->
                    <div class="tab-pane fade" id="pane-opd-5" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 p-3 mb-3 rounded-3 bg-navy-soft border border-primary-subtle">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" name="p2_enabled" id="f_p2_enabled" value="1">
                                <label class="form-check-label fw-semibold text-navy" for="f_p2_enabled">
                                    มีใบต่อ หน้าที่ 2 (พิมพ์แนบเป็นหน้า 2 แยกกระดาษอัตโนมัติ)
                                </label>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-sk" id="copySignerToP2Btn">
                                <i class="bi bi-copy me-1"></i>ดึงชื่อ/ตำแหน่งผู้ลงนามจากหน้า 1
                            </button>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">วันที่ (ใบต่อ หน้าที่ 2)</label>
                                <input type="date" name="p2_visit_date" id="f_p2_visit_date" class="form-control" value="<?= date('Y-m-d') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">เวลา (ใบต่อ หน้าที่ 2)</label>
                                <input type="text" name="p2_visit_time" id="f_p2_visit_time" class="form-control font-mono" value="<?= date('H:i:s') ?>">
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <div class="small text-secondary pb-2">
                                    * หากเว้นว่างวันที่/เวลา ระบบจะใช้ค่าจากหน้า 1 อัตโนมัติ
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="form-label">ตรวจร่างกาย / text ต่อ</label>
                                <textarea name="p2_exam_text" id="f_p2_exam_text" rows="5" class="form-control" placeholder="เช่น&#10;3 เดือน ก่อนมาเริ่มมีอาการ ปวดไหล่ซ้าย มาตรวจรักษาได้ยาไปทาน อาการทุเลา&#10;Lt. shoulder: tender at ant. part, no deform, full ROM&#10;Imp: tendinitis Lt. shoulder&#10;P; PT + med + LSM&#10;Advise"></textarea>
                            </div>

                            <div class="col-md-7">
                                <label class="form-label">PT note (บันทึกนักกายภาพบำบัด)</label>
                                <textarea name="p2_pt_note" id="f_p2_pt_note" rows="6" class="form-control" placeholder="เช่น&#10;#Dx. tendinitis Lt. shoulder&#10;- ผู้ป่วยเดินมากายภาพบำบัด&#10;- pain at Lt. sh in mvt. P = 6/10&#10;- muscle power gr.V all&#10;- Full ROM of Lt. sh"></textarea>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">Tx (รายการรักษา / หัตถการ)</label>
                                <textarea name="p2_tx" id="f_p2_tx" rows="6" class="form-control" placeholder="เช่น&#10;- Hot pack + TENS at Lt. sh 20 mins&#10;- Ultrasound at Lt. bicep tendon 5 mins, 1 w/cm²&#10;- exs."></textarea>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Ass (การประเมินผล)</label>
                                <textarea name="p2_assessment" id="f_p2_assessment" rows="2" class="form-control" placeholder="เช่น decrease pain"></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Plan (แผนการรักษาต่อ / ส่งต่อ)</label>
                                <textarea name="p2_plan" id="f_p2_plan" rows="2" class="form-control" placeholder="เช่น refer รพ.สต.รังกาใหญ่ /กภ. ..."></textarea>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">ชื่อผู้ลงนาม (ใบต่อ หน้าที่ 2)</label>
                                <input type="text" name="p2_signer_name" id="f_p2_signer_name" class="form-control" value="<?= e($user['full_name']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">ตำแหน่งผู้ลงนาม (ใบต่อ หน้าที่ 2)</label>
                                <input type="text" name="p2_signer_position" id="f_p2_signer_position" class="form-control" value="นักกายภาพบำบัด">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-sk" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-sk px-4">
                    <i class="bi bi-save me-1"></i>บันทึกข้อมูลผู้รับบริการและใบ OPD
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('opdFormModal');
    const modal = new bootstrap.Modal(modalEl);
    const wInput = document.getElementById('f_weight_kg');
    const hInput = document.getElementById('f_height_cm');
    const bmiInput = document.getElementById('f_bmi');

    function calcBmi() {
        const w = parseFloat(wInput.value);
        const h = parseFloat(hInput.value);
        if (w > 0 && h > 0) {
            const hm = h / 100;
            bmiInput.value = (w / (hm * hm)).toFixed(3);
        }
    }
    wInput?.addEventListener('input', calcBmi);
    hInput?.addEventListener('input', calcBmi);

    // Sync HN automatically from เลขบัตรประชาชน (citizen_id)
    const cidInput = document.getElementById('f_citizen_id');
    const hnInput = document.getElementById('f_hn');
    cidInput?.addEventListener('input', () => {
        if (hnInput) hnInput.value = cidInput.value.trim();
    });

    const opdKeys = [
        'hn','an_number','visit_date','visit_time','first_visit_date','age_months',
        'insurance_right','main_hospital','drug_allergy','blood_group','occupation','religion',
        'referred_by','relative_name','relative_relation','relative_address',
        'urgency','patient_condition','screener_name',
        'temp_c','pulse_bpm','resp_rate','blood_pressure','waist_cm','weight_kg','height_cm','bmi','fbs','dtx','pain_score',
        'cc','hpi','pt_note','pmh','past_illness','family_history','surgery_history','substance_history',
        'allergy_med_history','vaccine_history','lmp_history','ud_note','physical_exam',
        'diagnosis','diagnosis_by','icd10_code','icd10_by','pt_ttm_items','medications',
        'signer_name','signer_position',
        'p2_visit_date','p2_visit_time','p2_exam_text','p2_pt_note','p2_tx','p2_assessment','p2_plan',
        'p2_signer_name','p2_signer_position'
    ];
    const p2TextIds = ['f_p2_exam_text','f_p2_pt_note','f_p2_tx','f_p2_assessment','f_p2_plan'];
    const p2EnabledEl = document.getElementById('f_p2_enabled');
    p2TextIds.forEach(id => {
        document.getElementById(id)?.addEventListener('input', () => {
            if (p2EnabledEl && document.getElementById(id).value.trim() !== '') {
                p2EnabledEl.checked = true;
            }
        });
    });
    document.getElementById('copySignerToP2Btn')?.addEventListener('click', () => {
        const sName = document.getElementById('f_signer_name')?.value || '';
        const sPos = document.getElementById('f_signer_position')?.value || '';
        const p2Name = document.getElementById('f_p2_signer_name');
        const p2Pos = document.getElementById('f_p2_signer_position');
        if (p2Name) p2Name.value = sName;
        if (p2Pos) p2Pos.value = sPos;
    });

    function resetFirstTab() {
        const firstTab = document.getElementById('tab-opd-1');
        if (firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
    }

    document.getElementById('openNewPatientOpdBtn')?.addEventListener('click', () => {
        document.getElementById('opdModalTitle').innerHTML = '<i class="bi bi-person-plus text-gold me-2"></i>บันทึกข้อมูลผู้รับบริการรายใหม่ (ใบ OPD)';
        document.getElementById('opdAction').value = 'add_patient';
        document.getElementById('opdPatientId').value = '0';
        document.getElementById('opdRecordId').value = '0';
        document.getElementById('opdReturnBookingId').value = '0';
        document.getElementById('f_username_wrap').classList.remove('d-none');
        document.getElementById('f_username').value = '';
        ['full_name','phone','citizen_id','age','address','underlying_disease'].forEach(k => {
            document.getElementById('f_' + k).value = '';
        });
        document.getElementById('f_gender').value = 'หญิง';
        if (p2EnabledEl) p2EnabledEl.checked = false;
        opdKeys.forEach(k => {
            const el = document.getElementById('f_' + k);
            if (!el) return;
            if (k === 'an_number') el.value = 'NO';
            else if (k === 'visit_date' || k === 'p2_visit_date') el.value = <?= json_encode(date('Y-m-d')) ?>;
            else if (k === 'visit_time' || k === 'p2_visit_time') el.value = <?= json_encode(date('H:i:s')) ?>;
            else if (k === 'main_hospital') el.value = 'โรงพยาบาลพิมาย';
            else if (k === 'drug_allergy') el.value = 'ปฏิเสธการแพ้ยา';
            else if (k === 'religion') el.value = 'พุทธ';
            else if (k === 'urgency') el.value = 'ปกติ';
            else if (k === 'patient_condition') el.value = 'เดินมา';
            else if (k === 'screener_name') el.value = <?= json_encode($user['full_name'], JSON_UNESCAPED_UNICODE) ?>;
            else if (k === 'signer_name' || k === 'p2_signer_name') el.value = <?= json_encode($user['full_name'], JSON_UNESCAPED_UNICODE) ?>;
            else if (k === 'signer_position') el.value = 'นักกายภาพบำบัด / เจ้าหน้าที่ศูนย์ฯ';
            else if (k === 'p2_signer_position') el.value = 'นักกายภาพบำบัด';
            else el.value = '';
        });
        resetFirstTab();
        modal.show();
    });

    function openPatientOpdModal(payload, titleHtml) {
        document.getElementById('opdModalTitle').innerHTML = titleHtml;
        document.getElementById('opdAction').value = 'save_opd';
        document.getElementById('opdPatientId').value = payload.patient_id || '0';
        document.getElementById('opdRecordId').value = payload.opd_id || '0';
        document.getElementById('opdReturnBookingId').value = payload.return_booking_id || '0';
        document.getElementById('f_username_wrap').classList.add('d-none');

        ['full_name','phone','citizen_id','age','gender','address','underlying_disease'].forEach(k => {
            const el = document.getElementById('f_' + k);
            if (el) el.value = payload[k] ?? '';
        });

        const o = payload.opd || {};
        if (p2EnabledEl) {
            const hasP2Content = ['p2_exam_text','p2_pt_note','p2_tx','p2_assessment','p2_plan']
                .some(k => o[k] !== undefined && o[k] !== null && String(o[k]).trim() !== '');
            p2EnabledEl.checked = String(o.p2_enabled || '0') === '1' || hasP2Content;
        }
        opdKeys.forEach(k => {
            const el = document.getElementById('f_' + k);
            if (!el) return;
            if (k === 'hn') {
                el.value = (payload.citizen_id && String(payload.citizen_id).trim() !== '')
                    ? String(payload.citizen_id).trim()
                    : (o.hn || '');
            } else if (o[k] !== undefined && o[k] !== null && o[k] !== '') {
                el.value = o[k];
            } else if (k === 'an_number') {
                el.value = 'NO';
            } else if (k === 'visit_date' || k === 'p2_visit_date') {
                el.value = <?= json_encode(date('Y-m-d')) ?>;
            } else if (k === 'visit_time' || k === 'p2_visit_time') {
                el.value = <?= json_encode(date('H:i:s')) ?>;
            } else if (k === 'main_hospital') {
                el.value = 'โรงพยาบาลพิมาย';
            } else if (k === 'drug_allergy') {
                el.value = 'ปฏิเสธการแพ้ยา';
            } else if (k === 'religion') {
                el.value = 'พุทธ';
            } else if (k === 'urgency') {
                el.value = 'ปกติ';
            } else if (k === 'patient_condition') {
                el.value = 'เดินมา';
            } else if (k === 'screener_name') {
                el.value = <?= json_encode($user['full_name'], JSON_UNESCAPED_UNICODE) ?>;
            } else if (k === 'signer_name' || k === 'p2_signer_name') {
                el.value = <?= json_encode($user['full_name'], JSON_UNESCAPED_UNICODE) ?>;
            } else if (k === 'signer_position') {
                el.value = 'นักกายภาพบำบัด / เจ้าหน้าที่ศูนย์ฯ';
            } else if (k === 'p2_signer_position') {
                el.value = 'นักกายภาพบำบัด';
            } else {
                el.value = '';
            }
        });
        resetFirstTab();
        modal.show();
    }

    document.getElementById('editOpdBtn')?.addEventListener('click', (ev) => {
        const payload = JSON.parse(ev.currentTarget.dataset.payload);
        openPatientOpdModal(payload, '<i class="bi bi-pencil-square text-gold me-2"></i>แก้ไขข้อมูลใบ OPD: ' + payload.full_name);
    });
    document.getElementById('addVisitOpdBtn')?.addEventListener('click', (ev) => {
        const payload = JSON.parse(ev.currentTarget.dataset.payload);
        openPatientOpdModal(payload, '<i class="bi bi-plus-circle text-gold me-2"></i>เพิ่มใบ OPD ครั้งตรวจใหม่: ' + payload.full_name);
    });

    <?php if (!empty($autoOpenTarget)): ?>
    const autoBtn = document.getElementById(<?= json_encode($autoOpenTarget) ?>);
    if (autoBtn) {
        setTimeout(() => autoBtn.click(), 120);
    }
    <?php endif; ?>
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
