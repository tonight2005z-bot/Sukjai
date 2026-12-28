<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireRole(['staff', 'admin', 'executive']);
$pdo = getPDO();
$siteSettings = getSiteSettings($pdo);
$canEditLink = in_array($user['role'], ['staff', 'admin'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEditLink) {
    verifyCsrf();
    $surveyUrl = trim((string)($_POST['survey_url'] ?? ''));
    if ($surveyUrl !== '' && !preg_match('/^https?:\/\//i', $surveyUrl)) {
        setFlash('danger', 'ลิงก์แบบประเมินต้องขึ้นต้นด้วย http:// หรือ https://');
    } else {
        $pdo->prepare('UPDATE site_settings SET survey_url = ?, updated_by = ? WHERE id = 1')
            ->execute([$surveyUrl !== '' ? $surveyUrl : null, (int)$user['id']]);
        setFlash('success', 'บันทึกลิงก์แบบประเมินความพึงพอใจเรียบร้อยแล้ว');
    }
    redirect('staff/satisfaction_survey.php');
}

$siteSettings = getSiteSettings($pdo, true);
$surveyUrl = trim((string)($siteSettings['survey_url'] ?? ''));
$qrImgRel = 'assets/img/satisfaction_qr.jpg';
$qrImgUrl = baseUrl($qrImgRel);

$pageTitle = 'แบบประเมินความพึงพอใจ';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
.survey-poster {
    background: #FFFFFF;
    color: #000000;
    border: 1.5px solid #CBD5E1;
    border-radius: 16px;
    padding: 2.5rem 2rem;
    max-width: 680px;
    margin: 0 auto;
    text-align: center;
    box-shadow: 0 10px 30px rgba(11, 45, 92, 0.08);
}
.survey-poster-heading {
    font-size: 2.15rem;
    font-weight: 700;
    color: #000000;
    line-height: 1.35;
    margin-bottom: 0.25rem;
}
.survey-poster-sub {
    font-size: 1.8rem;
    font-weight: 700;
    color: #000000;
    margin-bottom: 1.5rem;
}
.survey-qr-img {
    width: 310px;
    max-width: 100%;
    height: auto;
    display: inline-block;
    border-radius: 14px;
}
@page { size: A4 portrait; margin: 12mm; }
@media print {
    .no-print, .navbar, .footer-sk, .sk-chat-widget, .sk-toast-alert { display: none !important; }
    body { background: #FFFFFF !important; }
    main.sk-container { max-width: 100% !important; padding: 0 !important; margin: 0 !important; }
    .survey-poster {
        border: none !important;
        box-shadow: none !important;
        padding: 2cm 1cm !important;
        max-width: 100% !important;
    }
    .survey-poster-heading { font-size: 30pt !important; }
    .survey-poster-sub { font-size: 24pt !important; }
    .survey-qr-img { width: 340px !important; }
}
</style>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 no-print animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">แบบประเมินความพึงพอใจ ศพส.สุขใจใกล้บ้าน</h1>
        <p class="text-secondary mb-0">แสดง QR Code ให้ผู้รับบริการสแกนประเมินความพึงพอใจ สั่งพิมพ์ติดประกาศ หรือส่งลิงก์ผ่านแชท/LINE ได้ทันที</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e($qrImgUrl) ?>" download="satisfaction_survey_qr.jpg" class="btn btn-outline-sk">
            <i class="bi bi-download me-1"></i>ดาวน์โหลด QR Code
        </a>
        <button type="button" class="btn btn-sk" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>พิมพ์ใบ QR แบบประเมิน
        </button>
    </div>
</div>

<div class="survey-poster animate-in stagger-1">
    <div class="survey-poster-heading">เทศบาลตำบลรังกาใหญ่</div>
    <div class="survey-poster-sub">อ.พิมาย</div>
    <div class="mb-3">
        <img src="<?= e($qrImgUrl) ?>" alt="QR Code แบบประเมินความพึงพอใจ ศพส.สุขใจใกล้บ้าน เทศบาลตำบลรังกาใหญ่" class="survey-qr-img">
    </div>
    <div class="small text-secondary mt-2 no-print">
        สแกน QR Code เพื่อตอบแบบประเมินความพึงพอใจการให้บริการของศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน
    </div>
    <?php if ($surveyUrl !== ''): ?>
        <div class="mt-3 pt-3 border-top no-print">
            <div class="input-group input-group-sm mx-auto" style="max-width:460px;">
                <input type="text" id="surveyLinkInput" class="form-control font-mono" value="<?= e($surveyUrl) ?>" readonly>
                <button type="button" class="btn btn-outline-sk" onclick="navigator.clipboard?.writeText(document.getElementById('surveyLinkInput').value); this.textContent='คัดลอกแล้ว';">
                    คัดลอกลิงก์
                </button>
                <a href="<?= e($surveyUrl) ?>" target="_blank" rel="noopener" class="btn btn-sk">เปิดแบบประเมิน</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($canEditLink): ?>
    <div class="card-sk p-4 mt-4 mx-auto no-print animate-in stagger-2" style="max-width:680px;">
        <h2 class="h6 fw-bold text-navy mb-2">
            <i class="bi bi-link-45deg text-gold me-1"></i>แนบลิงก์แบบประเมินความพึงพอใจ (สำหรับคัดลอกส่งให้ผู้รับบริการ)
        </h2>
        <form method="post" class="row g-2 align-items-end">
            <?= csrfField() ?>
            <div class="col-md-9">
                <label for="surveyUrlField" class="form-label small">URL แบบประเมิน (เช่น Google Form)</label>
                <input type="url" id="surveyUrlField" name="survey_url" class="form-control" value="<?= e($surveyUrl) ?>" placeholder="https://forms.gle/...">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-sk w-100"><i class="bi bi-save me-1"></i>บันทึกลิงก์</button>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
