<?php
// ส่วนแสดงผลใบตรวจรักษาผู้ป่วยนอก (OPD) ใช้ร่วมกันระหว่างหน้าตัวอย่างใน staff/patients.php และหน้าพิมพ์ staff/opd_print.php
// ต้องมีตัวแปร: $selectedPatient (array), $activeOpd (array|null), $opdFallbackHistory (array|null), $siteSettings (array)
$opdData = $activeOpd ?? [];
$opdPt = $selectedPatient ?? [];
$opdFallback = $opdFallbackHistory ?? [];

$opdHn = trim((string)($opdPt['citizen_id'] ?? ''));
if ($opdHn === '') {
    $opdHn = trim((string)($opdData['hn'] ?? ''));
}
if ($opdHn === '') {
    $opdHn = '-';
}
$opdVisitDate = !empty($opdData['visit_date']) ? thaiDate($opdData['visit_date']) : (!empty($opdFallback['service_date']) ? thaiDate($opdFallback['service_date']) : thaiDate(date('Y-m-d')));
$opdVisitTime = trim((string)($opdData['visit_time'] ?? '')) ?: date('H:i:s');
$opdAgeStr = ($opdPt['age'] ? (int)$opdPt['age'] . ' ปี ' : '- ') . (!empty($opdData['age_months']) ? (int)$opdData['age_months'] . ' เดือน' : '');
$opdFullCenterName = $siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน';
$opdBlood = trim((string)($opdData['blood_group'] ?? '')) ?: '-';
$opdAllergy = trim((string)($opdData['drug_allergy'] ?? '')) ?: 'ปฏิเสธการแพ้ยา';
$opdDisease = trim((string)($opdPt['underlying_disease'] ?? '')) ?: 'ไม่มี';
$opdAn = trim((string)($opdData['an_number'] ?? '')) ?: 'NO';
$opdRight = trim((string)($opdData['insurance_right'] ?? '')) ?: '-';
$opdHospital = trim((string)($opdData['main_hospital'] ?? '')) ?: 'โรงพยาบาลพิมาย';
$opdOccupation = trim((string)($opdData['occupation'] ?? '')) ?: '-';
$opdReligion = trim((string)($opdData['religion'] ?? '')) ?: 'พุทธ';
$opdRelName = trim((string)($opdData['relative_name'] ?? '')) ?: '-';
$opdRelRelation = trim((string)($opdData['relative_relation'] ?? '')) ?: '-';
$opdRelAddr = trim((string)($opdData['relative_address'] ?? '')) ?: '-';
$opdFirstVisit = trim((string)($opdData['first_visit_date'] ?? '')) ?: (!empty($opdPt['created_at']) ? thaiDate(substr((string)$opdPt['created_at'], 0, 10)) : '-');
$opdReferred = trim((string)($opdData['referred_by'] ?? '')) ?: '';

$opdUrgency = trim((string)($opdData['urgency'] ?? '')) ?: 'ปกติ';
$opdCondition = trim((string)($opdData['patient_condition'] ?? '')) ?: 'เดินมา';
$opdScreener = trim((string)($opdData['screener_name'] ?? '')) ?: '';
$opdT = trim((string)($opdData['temp_c'] ?? '')) ?: '-';
$opdP = trim((string)($opdData['pulse_bpm'] ?? '')) ?: '-';
$opdRR = trim((string)($opdData['resp_rate'] ?? '')) ?: '-';
$opdBP = trim((string)($opdData['blood_pressure'] ?? '')) ?: '-';
$opdWaist = trim((string)($opdData['waist_cm'] ?? '')) ?: '-';
$opdWeight = trim((string)($opdData['weight_kg'] ?? '')) ?: '-';
$opdHeight = trim((string)($opdData['height_cm'] ?? '')) ?: '-';
$opdBmi = trim((string)($opdData['bmi'] ?? '')) ?: '-';
$opdFbs = trim((string)($opdData['fbs'] ?? '')) ?: '-';
$opdDtx = trim((string)($opdData['dtx'] ?? '')) ?: '-';
$opdPain = trim((string)($opdData['pain_score'] ?? '')) ?: '0/0';

$opdCc = trim((string)($opdData['cc'] ?? '')) ?: ($opdFallback['notes'] ?? '-');
$opdHpi = trim((string)($opdData['hpi'] ?? '')) ?: '';
$opdPtNote = trim((string)($opdData['pt_note'] ?? '')) ?: ($opdFallback['treatment_result'] ?? '');
$opdPmh = trim((string)($opdData['pmh'] ?? '')) ?: '';
$opdPast = trim((string)($opdData['past_illness'] ?? '')) ?: '-';
$opdFam = trim((string)($opdData['family_history'] ?? '')) ?: '-';
$opdSurg = trim((string)($opdData['surgery_history'] ?? '')) ?: '-';
$opdSub = trim((string)($opdData['substance_history'] ?? '')) ?: '-';
$opdAllergyHist = trim((string)($opdData['allergy_med_history'] ?? '')) ?: $opdAllergy;
$opdVac = trim((string)($opdData['vaccine_history'] ?? '')) ?: '-';
$opdLmp = trim((string)($opdData['lmp_history'] ?? '')) ?: '-';
$opdUd = trim((string)($opdData['ud_note'] ?? '')) ?: '';
$opdExam = trim((string)($opdData['physical_exam'] ?? '')) ?: '';

$opdDx = trim((string)($opdData['diagnosis'] ?? '')) ?: '';
$opdDxBy = trim((string)($opdData['diagnosis_by'] ?? '')) ?: '';
$opdIcd = trim((string)($opdData['icd10_code'] ?? '')) ?: '';
$opdIcdBy = trim((string)($opdData['icd10_by'] ?? '')) ?: '';
$opdPtTtm = trim((string)($opdData['pt_ttm_items'] ?? '')) ?: ($opdFallback['activities_performed'] ?? '');
$opdMeds = trim((string)($opdData['medications'] ?? '')) ?: '';
$opdSigner = trim((string)($opdData['signer_name'] ?? '')) ?: ($opdFallback['staff_name'] ?? '');
$opdSignerPos = trim((string)($opdData['signer_position'] ?? '')) ?: 'นักกายภาพบำบัด / เจ้าหน้าที่ศูนย์ฯ';

// ข้อมูลใบต่อ หน้าที่ 2
$opdPrintMode = $opdPrintMode ?? 'both';
$opdHasP2 = opdHasPage2($opdData);
$showOpdPage1 = ($opdPrintMode === 'both' || $opdPrintMode === 'page1');
$showOpdPage2 = ($opdPrintMode === 'page2' || ($opdPrintMode === 'both' && $opdHasP2));

$opdP2Date = !empty($opdData['p2_visit_date']) ? thaiDate($opdData['p2_visit_date']) : $opdVisitDate;
$opdP2Time = trim((string)($opdData['p2_visit_time'] ?? '')) ?: $opdVisitTime;
$opdP2Exam = trim((string)($opdData['p2_exam_text'] ?? ''));
$opdP2PtNote = trim((string)($opdData['p2_pt_note'] ?? ''));
$opdP2Tx = trim((string)($opdData['p2_tx'] ?? ''));
$opdP2Ass = trim((string)($opdData['p2_assessment'] ?? ''));
$opdP2Plan = trim((string)($opdData['p2_plan'] ?? ''));
$opdP2Signer = trim((string)($opdData['p2_signer_name'] ?? '')) ?: $opdSigner;
$opdP2SignerPos = trim((string)($opdData['p2_signer_position'] ?? '')) ?: ($opdSignerPos === 'นักกายภาพบำบัด / เจ้าหน้าที่ศูนย์ฯ' ? 'นักกายภาพบำบัด' : $opdSignerPos);
?>
<?php if ($showOpdPage1): ?>
<div class="opd-sheet opd-sheet-page1<?= $showOpdPage2 ? ' opd-has-next-page' : '' ?>">
    <!-- ส่วนหัว 3 คอลัมน์ แบบใบ OPD โรงพยาบาล -->
    <div class="opd-header-grid">
        <div class="opd-col-left">
            <div class="opd-hn text-nowrap">HN : <?= e($opdHn) ?></div>
            <div><strong>ชื่อ :</strong> <?= e($opdPt['full_name'] ?? '-') ?> &nbsp;&nbsp; <strong>อายุ</strong> <?= e($opdAgeStr) ?></div>
            <div><strong>เพศ :</strong> <?= e($opdPt['gender'] ?? '-') ?> &nbsp; <strong>สิทธิการรักษา :</strong> <?= e($opdRight) ?></div>
            <div><strong>อาชีพ :</strong> <?= e($opdOccupation) ?> &nbsp;&nbsp;&nbsp; <strong>ศาสนา :</strong> <?= e($opdReligion) ?></div>
            <div><strong>AN :</strong> <?= e($opdAn) ?> &nbsp;&nbsp;&nbsp; <strong>ชื่อญาติ :</strong> <?= e($opdRelName) ?></div>
        </div>
        <div class="opd-col-center">
            <div class="opd-title">ใบตรวจรักษาผู้ป่วยนอก (OPD) <?= e($opdFullCenterName) ?></div>
            <div><strong>เลขประจำตัว :</strong> <span class="font-mono text-nowrap"><?= e($opdPt['citizen_id'] ?: '-') ?></span> &nbsp;&nbsp; <strong>โรคประจำตัว :</strong> <?= e($opdDisease) ?></div>
            <div><strong>สถานพยาบาลหลัก :</strong> <?= e($opdHospital) ?></div>
            <div><strong>ที่อยู่ :</strong> <?= e($opdPt['address'] ?: '-') ?> &nbsp; <strong>โทร.</strong> <span class="font-mono text-nowrap"><?= e($opdPt['phone'] ?: '-') ?></span></div>
            <div><strong>เกี่ยวข้องเป็น :</strong> <?= e($opdRelRelation) ?> &nbsp; <strong>ที่อยู่ญาติ :</strong> <?= e($opdRelAddr) ?></div>
        </div>
        <div class="opd-col-right">
            <div class="text-nowrap"><strong>วันที่</strong> <?= e($opdVisitDate) ?> &nbsp; <strong>เวลา</strong> <span class="font-mono"><?= e($opdVisitTime) ?></span></div>
            <div class="text-end text-nowrap"><strong>หมู่เลือด :</strong> <?= e($opdBlood) ?></div>
            <div><strong>การแพ้ยา :</strong> <?= e($opdAllergy) ?></div>
            <div><strong>ผู้ส่งตรวจ :</strong> <?= e($opdReferred ?: '-') ?></div>
            <div class="text-end text-nowrap"><strong>รับบริการครั้งแรก</strong> <?= e($opdFirstVisit) ?></div>
        </div>
    </div>

    <!-- แถบข้อมูลซักประวัติทั่วไป & สัญญาณชีพ -->
    <div class="opd-vital-bar">
        <div class="opd-section-head d-flex justify-content-between flex-wrap gap-2">
            <span>ข้อมูลซักประวัติทั่วไป</span>
            <?php if ($opdScreener !== ''): ?>
                <span class="fw-normal">( เจ้าหน้าที่ซักประวัติ : <?= e($opdScreener) ?> )</span>
            <?php endif; ?>
        </div>
        <div class="opd-vital-grid">
            <div><strong>ความเร่งด่วน :</strong> <?= e($opdUrgency) ?></div>
            <div><strong>สภาพผู้ป่วย :</strong> <?= e($opdCondition) ?></div>
            <div></div>
            <div><strong>T.</strong> <?= e($opdT) ?> C &nbsp; <strong>P.</strong> <?= e($opdP) ?> /min.</div>
            <div><strong>RR.</strong> <?= e($opdRR) ?> /min. &nbsp; <strong>BP.</strong> <?= e($opdBP) ?> mmHg</div>
            <div><strong>รอบเอว :</strong> <?= e($opdWaist) ?></div>
            <div><strong>นน.</strong> <?= e($opdWeight) ?> กก. &nbsp; <strong>สูง</strong> <?= e($opdHeight) ?> ซม.</div>
            <div><strong>BMI :</strong> <?= e($opdBmi) ?> &nbsp; <strong>FBS :</strong> <?= e($opdFbs) ?> mg/dL.</div>
            <div><strong>DTX :</strong> <?= e($opdDtx) ?> &nbsp; <strong>pain_score :</strong> <?= e($opdPain) ?></div>
        </div>
    </div>

    <!-- ตัวเอกสารหลัก 2 คอลัมน์ -->
    <div class="opd-body-grid">
        <!-- คอลัมน์ซ้าย: อาการสำคัญ / ประวัติเจ็บป่วย / การตรวจร่างกาย -->
        <div class="opd-body-left">
            <div class="opd-section-head">อาการสำคัญ / ประวัติการเจ็บป่วยปัจจุบัน / ประวัติการเจ็บป่วยในอดีต</div>
            <div class="opd-block"><strong>CC :</strong> <span class="opd-pre"><?= e($opdCc) ?></span></div>

            <?php if ($opdHpi !== ''): ?>
                <div class="opd-block opd-dashed"><strong>HPI :</strong> <span class="opd-pre"><?= e($opdHpi) ?></span></div>
            <?php endif; ?>

            <?php if ($opdPtNote !== ''): ?>
                <div class="opd-block opd-dashed"><strong>PT note</strong><div class="opd-pre ps-2"><?= e($opdPtNote) ?></div></div>
            <?php endif; ?>

            <?php if ($opdPmh !== ''): ?>
                <div class="opd-block opd-dashed"><strong>PMH :</strong> <span class="opd-pre"><?= e($opdPmh) ?></span></div>
            <?php endif; ?>

            <div class="opd-block mt-2">
                <div><strong>โรคและการเจ็บป่วยในอดีต :</strong> <?= e($opdPast) ?></div>
                <div><strong>ประวัติการเจ็บป่วยในครอบครัว :</strong> <?= e($opdFam) ?></div>
                <div><strong>ประวัติการผ่าตัด :</strong> <?= e($opdSurg) ?></div>
                <div><strong>ประวัติการดื่มเหล้า/สูบบุหรี่ :</strong> <?= e($opdSub) ?></div>
                <div><strong>ประวัติการแพ้ยา/ใช้ยา :</strong> <?= e($opdAllergyHist) ?></div>
                <div><strong>ประวัติการฉีดวัคซีน :</strong> <?= e($opdVac) ?></div>
                <div><strong>ประวัติ LMP :</strong> <?= e($opdLmp) ?></div>
            </div>

            <?php if ($opdUd !== ''): ?>
                <div class="opd-block mt-2 opd-pre"><?= e($opdUd) ?></div>
            <?php endif; ?>

            <div class="opd-exam-box">
                <div class="fw-bold text-decoration-underline mb-1">การตรวจร่างกาย</div>
                <div class="opd-pre"><?= e($opdExam) ?></div>
            </div>
        </div>

        <!-- คอลัมน์ขวา: คำวินิจฉัย / ICD10 / กายภาพ / รายการสั่งยา / ลายเซ็น -->
        <div class="opd-body-right">
            <div class="opd-section-head">
                คำวินิจฉัย
                <?php if ($opdDxBy !== ''): ?>
                    <span class="fw-normal ms-2">ผู้ให้คำวินิจฉัย : <?= e($opdDxBy) ?></span>
                <?php endif; ?>
            </div>
            <div class="opd-right-box opd-pre"><?= e($opdDx ?: '-') ?></div>

            <div class="opd-section-head">
                รหัส ICD10
                <?php if ($opdIcdBy !== ''): ?>
                    <span class="fw-normal ms-2">ผู้ให้รหัส : <?= e($opdIcdBy) ?></span>
                <?php endif; ?>
            </div>
            <div class="opd-right-box opd-pre"><?= e($opdIcd ?: '-') ?></div>

            <div class="opd-section-head">กายภาพบำบัด / แพทย์แผนไทย</div>
            <div class="opd-right-box opd-right-box-pt opd-pre"><?= e($opdPtTtm ?: '-') ?></div>

            <div class="opd-section-head">รายการสั่งยา</div>
            <div class="opd-right-box opd-right-box-med opd-pre"><?= e($opdMeds ?: '-') ?></div>

            <div class="opd-signature">
                <div class="opd-sig-line"></div>
                <div class="fw-semibold"><?= e($opdSigner ?: '................................................') ?></div>
                <div><?= e($opdSignerPos) ?></div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($showOpdPage2): ?>
<div class="no-print opd-page-label mt-3 mb-2">
    <span class="badge bg-navy text-white px-2 py-1">
        <i class="bi bi-file-earmark-text me-1"></i>ใบต่อ หน้าที่ 2 (พิมพ์เป็นหน้ากระดาษที่ 2 แยกต่างหาก)
    </span>
</div>
<div class="opd-sheet opd-sheet-page2">
    <!-- ส่วนหัวใบต่อ หน้าที่ 2 ตามแบบใบตรวจรักษาผู้ป่วยนอก (OPD) -->
    <div class="opd-p2-header">
        <div class="opd-p2-header-left">
            <div class="opd-hn text-nowrap">HN : <?= e($opdHn) ?></div>
        </div>
        <div class="opd-p2-header-center">
            <div class="opd-title">ใบตรวจรักษาผู้ป่วยนอก (OPD) <?= e($opdFullCenterName) ?></div>
            <div class="opd-p2-name-row"><strong>ชื่อ :</strong> <?= e($opdPt['full_name'] ?? '-') ?></div>
        </div>
        <div class="opd-p2-header-right">
            <div class="fw-bold text-nowrap">ใบต่อ หน้าที่ 2</div>
            <div class="text-nowrap"><strong>วันที่</strong> <?= e($opdP2Date) ?> &nbsp; <strong>เวลา</strong> <span class="font-mono"><?= e($opdP2Time) ?></span></div>
        </div>
    </div>

    <!-- ตัวเนื้อหาใบต่อ หน้าที่ 2 -->
    <div class="opd-p2-body">
        <div class="opd-p2-left">
            <div class="opd-p2-content">
                <div class="fw-bold text-decoration-underline mb-1">ตรวจร่างกาย</div>

                <?php if ($opdP2Exam !== ''): ?>
                    <div class="opd-p2-section">
                        <div class="opd-pre"><strong>text :</strong> <?= e($opdP2Exam) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($opdP2PtNote !== ''): ?>
                    <div class="opd-p2-section mt-2">
                        <div class="fw-bold">PT note</div>
                        <div class="opd-pre"><?= e($opdP2PtNote) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($opdP2Tx !== ''): ?>
                    <div class="opd-p2-section mt-2">
                        <div class="fw-bold">Tx</div>
                        <div class="opd-pre"><?= e($opdP2Tx) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($opdP2Exam === '' && $opdP2PtNote === '' && $opdP2Tx === ''): ?>
                    <div class="text-muted py-4">- ยังไม่ได้กรอกรายละเอียดใบต่อ หน้าที่ 2 -</div>
                <?php endif; ?>
            </div>

            <div class="opd-p2-ass-plan">
                <div><strong>Ass:</strong> <span class="opd-pre"><?= e($opdP2Ass !== '' ? $opdP2Ass : '-') ?></span></div>
                <div><strong>Plan :</strong> <span class="opd-pre"><?= e($opdP2Plan !== '' ? $opdP2Plan : '-') ?></span></div>
            </div>
        </div>

        <div class="opd-p2-right">
            <div class="opd-p2-stamp-space" aria-label="พื้นที่สำหรับประทับตรา"></div>
            <div class="opd-signature opd-p2-signature">
                <div class="opd-sig-line"></div>
                <div class="fw-semibold"><?= e($opdP2Signer ?: '................................................') ?></div>
                <div><?= e($opdP2SignerPos) ?></div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
