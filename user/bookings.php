<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireLogin();
$pdo = getPDO();
ensureServiceImageColumn($pdo);
ensureScreeningColumns($pdo);

// ยกเลิกการจองคิวตามเงื่อนไขที่ระบบกำหนด
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    verifyCsrf();
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $reason = trim((string)($_POST['cancel_reason'] ?? 'ผู้รับบริการขอยกเลิก'));

    $stmt = $pdo->prepare('
        SELECT b.*, s.service_name
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        WHERE b.id = ? AND b.user_id = ?
    ');
    $stmt->execute([$bookingId, (int)$user['id']]);
    $bk = $stmt->fetch();

    if (!$bk) {
        setFlash('danger', 'ไม่พบข้อมูลการจองนี้');
    } elseif (!in_array($bk['status'], ['confirmed', 'waiting'], true)) {
        setFlash('warning', 'ไม่สามารถยกเลิกรายการที่กำลังรับบริการหรือเสร็จสิ้นแล้ว');
    } elseif ($bk['booking_date'] < date('Y-m-d')) {
        setFlash('warning', 'ไม่สามารถยกเลิกการจองย้อนหลังได้');
    } else {
        $upd = $pdo->prepare('UPDATE bookings SET status = \'cancelled\', cancel_reason = ?, cancelled_at = NOW() WHERE id = ?');
        $upd->execute([$reason ?: 'ผู้รับบริการขอยกเลิก', $bookingId]);
        createNotification(
            $pdo,
            (int)$user['id'],
            $bookingId,
            'ยกเลิกการจองคิว ' . $bk['booking_code'],
            'ยกเลิกคิวบริการ "' . $bk['service_name'] . '" วันที่ ' . thaiDate($bk['booking_date'], true) . ' เรียบร้อยแล้ว'
        );
        notifyActiveStaffAndAdmins(
            $pdo,
            $bookingId,
            'ผู้รับบริการยกเลิกคิว ' . $bk['booking_code'],
            sprintf(
                '%s ยกเลิกคิวบริการ "%s" วันที่ %s เวลา %s (%s)',
                $user['full_name'],
                $bk['service_name'],
                thaiDate($bk['booking_date'], true),
                $bk['time_slot'],
                $reason ?: 'ผู้รับบริการขอยกเลิก'
            )
        );
        lineNotifyBookingEvent($pdo, $bookingId, 'booking_cancelled', [
            'actor_user_id' => (int)$user['id'],
        ]);
        setFlash('info', 'ยกเลิกการจองคิวรหัส ' . $bk['booking_code'] . ' เรียบร้อยแล้ว');
    }
    redirect('user/bookings.php');
}

// ดึงรายการที่เจ้าหน้าที่อัปเดตสถานะล่าสุดและยังไม่ได้เปิดดู เพื่อให้ไฮไลท์ชัดเจนในหน้านี้
$unreadUpdateInfo = getUnreadBookingUpdateAlerts($pdo, (int)$user['id']);
$updatedBookingIdSet = array_flip($unreadUpdateInfo['booking_ids']);
if ($unreadUpdateInfo['count'] > 0 && $user['role'] === 'user') {
    $pdo->prepare('
        UPDATE notifications
        SET is_read = 1
        WHERE user_id = ?
          AND channel = \'web\'
          AND is_read = 0
          AND booking_id IS NOT NULL
          AND (
              title LIKE \'อัปเดตสถานะคิว%\'
              OR title LIKE \'ผลการคัดกรองสุขภาพ%\'
          )
    ')->execute([(int)$user['id']]);
}

$stmt = $pdo->prepare('
    SELECT b.*, s.service_name, s.category, s.requires_screening, s.image_path, s.icon_class,
           hs.screening_result, hs.blood_pressure, hs.temperature,
           hs.no_symptoms, hs.has_other_symptom, hs.other_symptom_detail,
           hs.staff_note
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    LEFT JOIN health_screenings hs ON hs.booking_id = b.id
    WHERE b.user_id = ?
    ORDER BY b.id DESC
');
$stmt->execute([(int)$user['id']]);
$bookings = $stmt->fetchAll();

// แยกกลุ่ม "การจองปัจจุบัน (ที่เพิ่งจอง/ยังไม่จบ)" และ "การจองที่ผ่านมา (รายการเก่า)" ให้ดูง่ายชัดเจน
$todayStr = date('Y-m-d');
$currentBookings = [];
$pastBookings = [];
foreach ($bookings as $bk) {
    $isActiveStatus = in_array($bk['status'], ['confirmed', 'waiting', 'in_progress'], true);
    if ($isActiveStatus && $bk['booking_date'] >= $todayStr) {
        $currentBookings[] = $bk;
    } else {
        $pastBookings[] = $bk;
    }
}
$latestCurrentBookingId = !empty($currentBookings) ? (int)$currentBookings[0]['id'] : 0;

function formatBookedAtShort(?string $dt): string
{
    if (!$dt) return '';
    $ts = strtotime($dt);
    if ($ts === false) return '';
    return thaiDate(date('Y-m-d', $ts), true) . ' ' . date('H:i', $ts) . ' น.';
}

function renderUserBookingCard(array $bk, array $user, array $updatedBookingIdSet, int $latestCurrentBookingId, bool $isPastGroup): void
{
    $stMeta = bookingStatusMeta($bk['status'], $bk['cancel_reason'] ?? null);
    $canCancel = in_array($bk['status'], ['confirmed', 'waiting'], true) && $bk['booking_date'] >= date('Y-m-d');
    $isRecentlyUpdated = isset($updatedBookingIdSet[(int)$bk['id']]);
    $isLatestCurrent = !$isPastGroup && ((int)$bk['id'] === $latestCurrentBookingId);
    $bookedAtText = formatBookedAtShort($bk['created_at'] ?? null);
    $servicePhotoUrl = serviceImageUrl((int)$bk['service_id'], $bk['image_path'] ?? null);

    $cardBorderClass = '';
    if ($isRecentlyUpdated) {
        $cardBorderClass = 'border-warning border-2 shadow-sm';
    } elseif ($isLatestCurrent) {
        $cardBorderClass = 'border-primary border-2 shadow-sm';
    } elseif ($isPastGroup) {
        $cardBorderClass = 'bg-light bg-opacity-50';
    }
    ?>
    <div class="col-md-6 <?= $isPastGroup ? 'js-past-booking-col' : '' ?>"
         id="booking-<?= (int)$bk['id'] ?>"
         <?= $isPastGroup ? 'data-past-status="' . e((string)$bk['status']) . '"' : '' ?>>
        <div class="card-sk card-sk-interactive h-100 d-flex flex-column <?= !$isPastGroup ? 'sk-booking-card-current' : 'p-4' ?> <?= $cardBorderClass ?>">
            <?php if (!$isPastGroup): ?>
                <!-- การจองปัจจุบัน: แสดงรูปภาพประกอบบริการเด่นด้านบนการ์ด -->
                <div class="sk-booking-cover">
                    <?php if ($servicePhotoUrl): ?>
                        <img src="<?= e($servicePhotoUrl) ?>" alt="<?= e($bk['service_name']) ?>" class="sk-booking-cover-img">
                    <?php else: ?>
                        <div class="w-100 h-100 d-flex align-items-center justify-content-center text-white opacity-75">
                            <i class="bi <?= e($bk['icon_class'] ?: 'bi-heart-pulse') ?> display-4"></i>
                        </div>
                    <?php endif; ?>
                    <div class="sk-booking-cover-overlay"></div>
                    <div class="sk-booking-cover-top">
                        <div class="d-flex align-items-center flex-wrap gap-1">
                            <span class="badge bg-white text-navy font-mono shadow-sm">
                                <?= e($bk['booking_code']) ?> • คิวที่ <?= (int)$bk['queue_number'] ?>
                            </span>
                            <?php if ($isLatestCurrent): ?>
                                <span class="badge bg-navy text-white border border-warning shadow-sm">
                                    <i class="bi bi-stars text-gold me-1"></i>เพิ่งจองล่าสุด
                                </span>
                            <?php endif; ?>
                            <?php if ($isRecentlyUpdated): ?>
                                <span class="badge sk-badge-new shadow-sm">อัปเดตสถานะใหม่</span>
                            <?php endif; ?>
                        </div>
                        <span class="badge <?= e($stMeta['class']) ?> px-2 py-1 shadow-sm"><?= e($stMeta['label']) ?></span>
                    </div>
                    <div class="sk-booking-cover-bottom">
                        <div>
                            <div class="sk-booking-cover-title"><?= e($bk['service_name']) ?></div>
                            <div class="sk-booking-cover-cat"><?= e($bk['category']) ?></div>
                        </div>
                    </div>
                </div>
                <div class="p-4 d-flex flex-column flex-grow-1">
            <?php else: ?>
                <!-- การจองที่ผ่านมา: ใช้ Thumbnail ขนาดเล็กแบบซอฟต์ ไม่แย่งความเด่น -->
                <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                    <div class="d-flex align-items-start gap-3">
                        <div class="sk-booking-past-thumb">
                            <?php if ($servicePhotoUrl): ?>
                                <img src="<?= e($servicePhotoUrl) ?>" alt="<?= e($bk['service_name']) ?>">
                            <?php else: ?>
                                <i class="bi <?= e($bk['icon_class'] ?: 'bi-heart-pulse') ?> text-secondary fs-5"></i>
                            <?php endif; ?>
                        </div>
                        <div>
                            <div class="d-flex align-items-center flex-wrap gap-1 mb-1">
                                <span class="badge bg-secondary-subtle text-secondary font-mono">
                                    <?= e($bk['booking_code']) ?> / คิวที่ <?= (int)$bk['queue_number'] ?>
                                </span>
                                <?php if ($isRecentlyUpdated): ?>
                                    <span class="badge sk-badge-new">อัปเดตสถานะใหม่</span>
                                <?php endif; ?>
                                <span class="badge bg-secondary-subtle text-secondary border">รายการเก่า</span>
                            </div>
                            <h3 class="h6 fw-bold text-secondary mb-0"><?= e($bk['service_name']) ?></h3>
                            <small class="text-secondary"><?= e($bk['category']) ?></small>
                        </div>
                    </div>
                    <span class="badge <?= e($stMeta['class']) ?> px-2 py-2 flex-shrink-0"><?= e($stMeta['label']) ?></span>
                </div>
            <?php endif; ?>

            <div class="bg-light rounded-3 p-3 mb-3 small border">
                <div class="mb-1"><i class="bi bi-calendar3 text-navy me-2"></i><strong>วันที่นัดรับบริการ:</strong> <?= e(thaiDate($bk['booking_date'])) ?></div>
                <div class="mb-1"><i class="bi bi-clock text-navy me-2"></i><strong>เวลา:</strong> <span class="font-mono"><?= e($bk['time_slot']) ?></span></div>
                <?php if ($bookedAtText !== ''): ?>
                    <div class="mb-1 text-secondary"><i class="bi bi-clock-history me-2"></i><strong>จองเมื่อ:</strong> <?= e($bookedAtText) ?></div>
                <?php endif; ?>
                <?php if (!empty($bk['notes'])): ?>
                    <div class="mb-1"><i class="bi bi-chat-left-text text-navy me-2"></i><strong>หมายเหตุ:</strong> <?= e($bk['notes']) ?></div>
                <?php endif; ?>
                <?php if (!empty($bk['screening_result'])):
                    $isWaitingQueue = ($bk['status'] === 'waiting');
                    $scMeta = $isWaitingQueue
                        ? ['label' => 'กำลังคัดกรอง', 'class' => 'bg-gold-soft text-gold-dark border border-warning-subtle']
                        : screeningResultMeta($bk['screening_result']); ?>
                    <div class="mt-2 pt-2 border-top">
                        <span class="badge <?= e($scMeta['class']) ?>">
                            <?php if ($isWaitingQueue): ?><i class="bi bi-hourglass-split me-1"></i><?php endif; ?>คัดกรองสุขภาพ: <?= e($scMeta['label']) ?>
                        </span>
                        <?php if (!empty($bk['no_symptoms'])): ?>
                            <span class="badge bg-green-soft text-green ms-1">ไม่มีอาการป่วย</span>
                        <?php endif; ?>
                        <?php if (!empty($bk['has_other_symptom']) && !empty($bk['other_symptom_detail'])): ?>
                            <div class="small text-secondary mt-1">
                                <strong>อาการอื่นๆ:</strong> <?= e($bk['other_symptom_detail']) ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($bk['staff_note'])): ?>
                            <div class="small mt-2 p-2 rounded-3 border <?= ($bk['screening_result'] === 'fail' || $bk['status'] === 'cancelled') ? 'bg-red-soft border-danger-subtle text-danger' : 'bg-white border-primary-subtle text-navy' ?>">
                                <i class="bi bi-chat-square-quote-fill me-1"></i>
                                <strong>คำแนะนำจากเจ้าหน้าที่:</strong> <?= e($bk['staff_note']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php
                    $staffNoteTrim = trim((string)($bk['staff_note'] ?? ''));
                    $cancelReasonTrim = trim((string)($bk['cancel_reason'] ?? ''));
                ?>
                <?php if ($bk['status'] === 'cancelled' && $cancelReasonTrim !== '' && $cancelReasonTrim !== $staffNoteTrim): ?>
                    <div class="text-danger mt-2 pt-2 border-top"><strong>เหตุผลที่ยกเลิก:</strong> <?= e($cancelReasonTrim) ?></div>
                <?php elseif ($bk['status'] === 'cancelled' && $cancelReasonTrim === '' && $staffNoteTrim === '' && ($bk['screening_result'] ?? '') === 'fail'): ?>
                    <div class="small text-danger mt-2 p-2 rounded-3 bg-red-soft border border-danger-subtle">
                        <i class="bi bi-info-circle-fill me-1"></i>
                        <strong>คำแนะนำ:</strong> ไม่ผ่านเกณฑ์การคัดกรองสุขภาพในรอบนี้ กรุณาติดต่อเจ้าหน้าที่เพื่อสอบถามคำแนะนำเพิ่มเติมหรือนัดหมายวันใหม่
                    </div>
                <?php endif; ?>
            </div>

            <div class="mt-auto pt-2 d-flex flex-wrap gap-2 justify-content-between">
                <button type="button"
                        class="btn btn-sm btn-outline-sk show-ticket-btn"
                        data-code="<?= e($bk['booking_code']) ?>"
                        data-queue="<?= (int)$bk['queue_number'] ?>"
                        data-service="<?= e($bk['service_name']) ?>"
                        data-date="<?= e(thaiDate($bk['booking_date'])) ?>"
                        data-time="<?= e($bk['time_slot']) ?>"
                        data-status="<?= e($stMeta['label']) ?>"
                        data-user="<?= e($user['full_name']) ?>">
                    <i class="bi bi-qr-code me-1"></i>ดูหลักฐาน/ใบนัด
                </button>

                <?php if ($canCancel): ?>
                    <button type="button"
                            class="btn btn-sm btn-outline-danger cancel-booking-btn"
                            data-id="<?= (int)$bk['id'] ?>"
                            data-code="<?= e($bk['booking_code']) ?>">
                        <i class="bi bi-x-circle me-1"></i>ยกเลิกคิว
                    </button>
                <?php endif; ?>
            </div>
            <?php if (!$isPastGroup): ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

$pageTitle = 'การจองของฉัน';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="bookings-screen-wrap no-print">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">รายการจองคิวและหลักฐานนัดหมาย</h1>
        <p class="text-secondary mb-0">ตรวจสอบสถานะคิว ดูบัตรคิว QR Code หรือยกเลิกการจองล่วงหน้า</p>
    </div>
    <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk">
        <i class="bi bi-calendar-plus me-2"></i>จองคิวใหม่
    </a>
</div>

<?php if (empty($bookings)): ?>
    <div class="empty-state animate-in">
        <div class="empty-state-icon"><i class="bi bi-calendar-x"></i></div>
        <h2 class="h5 fw-bold text-navy mb-1">ยังไม่มีรายการจองคิว</h2>
        <p class="text-secondary mb-4">เริ่มต้นจองคิวบริการฟื้นฟูสุขภาพล่วงหน้าได้ง่ายๆ ตรวจสอบรอบเวลาว่างได้ทันที</p>
        <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk">
            <i class="bi bi-calendar-plus me-2"></i>จองคิวรับบริการเลย
        </a>
    </div>
<?php else: ?>
    <!-- ส่วนที่ 1: การจองปัจจุบัน / ล่าสุด -->
    <section class="mb-4 animate-in">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h2 class="h5 fw-bold text-navy mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-calendar-check-fill text-gold"></i>
                <span>การจองปัจจุบัน (ยังไม่ถึงวันนัด / กำลังดำเนินการ)</span>
            </h2>
            <span class="badge bg-navy text-white font-mono px-3 py-2"><?= count($currentBookings) ?> รายการ</span>
        </div>

        <?php if (empty($currentBookings)): ?>
            <div class="card-sk p-4 text-center text-secondary small">
                <i class="bi bi-info-circle me-1 text-navy"></i>ยังไม่มีรายการจองปัจจุบันที่รอดำเนินการ กดปุ่ม <strong>จองคิวใหม่</strong> ด้านบนได้เลยครับ
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($currentBookings as $bk): ?>
                    <?php renderUserBookingCard($bk, $user, $updatedBookingIdSet, $latestCurrentBookingId, false); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- ส่วนที่ 2: ประวัติการจองที่ผ่านมา (รายการเก่า) -->
    <?php if (!empty($pastBookings)):
        $pastCompletedCnt = count(array_filter($pastBookings, static fn($x) => $x['status'] === 'completed'));
        $pastCancelledCnt = count(array_filter($pastBookings, static fn($x) => $x['status'] === 'cancelled'));
    ?>
        <section class="pt-3 border-top animate-in stagger-1">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h2 class="h5 fw-bold text-secondary mb-0 d-flex align-items-center gap-2">
                    <i class="bi bi-clock-history"></i>
                    <span>การจองที่ผ่านมา (รายการเก่า)</span>
                </h2>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <div class="btn-group btn-group-sm" role="group" aria-label="กรองรายการจองเก่า">
                        <button type="button" class="btn btn-outline-secondary active js-past-filter" data-filter="all">ทั้งหมด (<?= count($pastBookings) ?>)</button>
                        <button type="button" class="btn btn-outline-secondary js-past-filter" data-filter="completed">เสร็จสิ้น (<?= $pastCompletedCnt ?>)</button>
                        <button type="button" class="btn btn-outline-secondary js-past-filter" data-filter="cancelled">ยกเลิก (<?= $pastCancelledCnt ?>)</button>
                    </div>
                </div>
            </div>
            <div class="row g-3" id="pastBookingsGrid">
                <?php foreach ($pastBookings as $bk): ?>
                    <?php renderUserBookingCard($bk, $user, $updatedBookingIdSet, $latestCurrentBookingId, true); ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>
</div>

<!-- Modal หลักฐานการจองคิว (เมื่อพิมพ์จะแสดงเฉพาะใบนี้บนพื้นหลังสีขาวล้วน) -->
<div class="modal fade" id="ticketModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow ticket-modal-content">
            <div class="modal-header border-bottom bg-navy text-white rounded-top-4 ticket-modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-ticket-perforated text-gold me-2"></i>หลักฐานการจองคิวรับบริการ
                </h5>
                <button type="button" class="btn-close btn-close-white no-print" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body text-center p-4">
                <div class="border rounded-4 p-4 bg-light ticket-card-surface">
                    <div class="fw-bold text-navy mb-1">ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน</div>
                    <div class="small text-secondary mb-3">เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย</div>
                    <div id="ticketQrBox" class="d-inline-block p-2 bg-white border rounded-3 mb-3 shadow-sm"></div>
                    <div class="h4 fw-bold font-mono text-navy mb-1" id="tkCode"></div>
                    <div class="badge bg-gold text-white fs-6 mb-3 px-3 py-2" id="tkQueue"></div>
                    <div class="text-start small bg-white rounded-3 p-3 border ticket-info-box">
                        <div class="mb-1"><strong>ผู้รับบริการ:</strong> <span id="tkUser"></span></div>
                        <div class="mb-1"><strong>บริการ:</strong> <span id="tkService"></span></div>
                        <div class="mb-1"><strong>วันที่:</strong> <span id="tkDate"></span></div>
                        <div class="mb-1"><strong>เวลา:</strong> <span id="tkTime" class="font-mono"></span></div>
                        <div><strong>สถานะ:</strong> <span id="tkStatus"></span></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top no-print">
                <button type="button" class="btn btn-outline-sk" data-bs-dismiss="modal">ปิด</button>
                <button type="button" class="btn btn-sk" id="printTicketBtn">
                    <i class="bi bi-printer me-1"></i>พิมพ์ใบนัด
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal ยืนยันการยกเลิก -->
<div class="modal fade no-print" id="cancelModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content rounded-4 border-0 shadow">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="booking_id" id="cancelBookingId">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-danger">
                    <i class="bi bi-exclamation-triangle me-2"></i>ยืนยันการยกเลิกคิว <span id="cancelBookingCode" class="font-mono"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body p-4">
                <label for="cancelReasonInput" class="form-label">เหตุผลในการยกเลิก (ไม่บังคับ)</label>
                <input type="text" id="cancelReasonInput" name="cancel_reason" class="form-control" placeholder="เช่น ติดธุระ ไม่สะดวกเดินทาง">
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-sk" data-bs-dismiss="modal">กลับ</button>
                <button type="submit" class="btn btn-danger">ยืนยันยกเลิกคิว</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const ticketModal = new bootstrap.Modal(document.getElementById('ticketModal'));
    const cancelModal = new bootstrap.Modal(document.getElementById('cancelModal'));

    document.querySelectorAll('.show-ticket-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('tkCode').textContent = btn.dataset.code;
            document.getElementById('tkQueue').textContent = 'คิวที่ ' + btn.dataset.queue;
            document.getElementById('tkUser').textContent = btn.dataset.user;
            document.getElementById('tkService').textContent = btn.dataset.service;
            document.getElementById('tkDate').textContent = btn.dataset.date;
            document.getElementById('tkTime').textContent = btn.dataset.time;
            document.getElementById('tkStatus').textContent = btn.dataset.status;

            const box = document.getElementById('ticketQrBox');
            box.innerHTML = '';
            if (typeof QRCode !== 'undefined') {
                new QRCode(box, { text: btn.dataset.code, width: 130, height: 130, colorDark: '#0B2D5C', colorLight: '#ffffff' });
            }
            ticketModal.show();
        });
    });

    document.querySelectorAll('.cancel-booking-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('cancelBookingId').value = btn.dataset.id;
            document.getElementById('cancelBookingCode').textContent = btn.dataset.code;
            cancelModal.show();
        });
    });

    // พิมพ์เฉพาะหลักฐานการจองคิวบนพื้นหลังสีขาวล้วน ไม่มีหน้าจอด้านหลังปนเข้ามา
    document.getElementById('printTicketBtn')?.addEventListener('click', () => {
        document.body.classList.add('printing-ticket');
        setTimeout(() => window.print(), 40);
    });
    window.addEventListener('beforeprint', () => {
        const modalEl = document.getElementById('ticketModal');
        if (modalEl && modalEl.classList.contains('show')) {
            document.body.classList.add('printing-ticket');
        }
    });
    window.addEventListener('afterprint', () => {
        document.body.classList.remove('printing-ticket');
    });

    // กรองรายการจองที่ผ่านมา (ทั้งหมด / เสร็จสิ้น / ยกเลิก)
    const pastFilterBtns = document.querySelectorAll('.js-past-filter');
    const pastCols = document.querySelectorAll('.js-past-booking-col');
    pastFilterBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const f = btn.dataset.filter || 'all';
            pastFilterBtns.forEach(b => b.classList.toggle('active', b === btn));
            pastCols.forEach(col => {
                const st = col.dataset.pastStatus || '';
                const show = f === 'all' || st === f;
                col.classList.toggle('d-none', !show);
            });
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
