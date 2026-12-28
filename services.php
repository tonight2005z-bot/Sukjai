<?php
declare(strict_types=1);

$pageTitle = 'บริการและตารางเวลา';
require_once __DIR__ . '/includes/header.php';
ensureServiceImageColumn($pdo);

$selectedServiceId = (int)($_GET['service_id'] ?? 0);
$selectedCat = trim((string)($_GET['category'] ?? ''));
$checkDate = trim((string)($_GET['date'] ?? date('Y-m-d')));

$services = $pdo->query('SELECT * FROM services WHERE is_active = 1 ORDER BY id ASC')->fetchAll();

// โหลดตารางวัน-เวลาทั้งหมดแยกตาม service_id
$schedStmt = $pdo->query('SELECT * FROM service_schedules WHERE is_active = 1 ORDER BY day_of_week ASC, start_time ASC');
$schedulesByService = [];
foreach ($schedStmt->fetchAll() as $row) {
    $schedulesByService[(int)$row['service_id']][(int)$row['day_of_week']][] = $row;
}

// คำนวณจำนวนคิวที่จองแล้วตามรอบสำหรับวันที่เลือก
$bookedStmt = $pdo->prepare("
    SELECT schedule_id, COUNT(*) AS cnt
    FROM bookings
    WHERE booking_date = ?
    AND status <> 'cancelled'
    AND schedule_id IS NOT NULL
    GROUP BY schedule_id
");
$bookedStmt->execute([$checkDate]);
$bookedMap = [];
foreach ($bookedStmt->fetchAll() as $b) {
    $bookedMap[(int)$b['schedule_id']] = (int)$b['cnt'];
}

// คำนวณยอดจองรายวันแยกตาม service และ daily_group
$dailyByServiceStmt = $pdo->prepare("
    SELECT service_id, COUNT(*) AS cnt
    FROM bookings
    WHERE booking_date = ?
    AND status <> 'cancelled'
    GROUP BY service_id
");
$dailyByServiceStmt->execute([$checkDate]);
$dailyBookedByService = [];
foreach ($dailyByServiceStmt->fetchAll() as $db) {
    $dailyBookedByService[(int)$db['service_id']] = (int)$db['cnt'];
}

$dailyByGroupStmt = $pdo->prepare("
    SELECT s.daily_group, COUNT(*) AS cnt
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    WHERE b.booking_date = ?
    AND b.status <> 'cancelled'
    AND s.daily_group IS NOT NULL
    GROUP BY s.daily_group
");
$dailyByGroupStmt->execute([$checkDate]);
$dailyBookedByGroup = [];
foreach ($dailyByGroupStmt->fetchAll() as $dg) {
    $dailyBookedByGroup[$dg['daily_group']] = (int)$dg['cnt'];
}

$checkDayOfWeek = (int)date('N', strtotime($checkDate) ?: time());

// จัดลำดับการแสดงผลบริการตามวันที่เลือก:
// 1) บริการออกกำลังกาย/ฟิตเนส ที่เปิดให้บริการในวันนั้น (อยู่บนสุด)
// 2) บริการอื่น ๆ ที่เปิดให้บริการในวันนั้น (ถัดจากบริการออกกำลังกาย)
// 3) บริการที่ไม่เปิดให้บริการในวันนั้น (อยู่ด้านล่างสุดเสมอ)
usort($services, static function (array $a, array $b) use ($schedulesByService, $checkDayOfWeek): int {
    $aId = (int)$a['id'];
    $bId = (int)$b['id'];
    $aOpen = !empty($schedulesByService[$aId][$checkDayOfWeek]);
    $bOpen = !empty($schedulesByService[$bId][$checkDayOfWeek]);

    $isFitness = static function (array $svc): bool {
        $cat = (string)($svc['category'] ?? '');
        $name = (string)($svc['service_name'] ?? '');
        return $cat === 'ห้องเครื่องออกกำลังกาย'
            || mb_strpos($name, 'ออกกำลังกาย') !== false
            || mb_strpos($name, 'ฟิตเนส') !== false;
    };

    $rank = static function (array $svc, bool $isOpen) use ($isFitness): int {
        if (!$isOpen) {
            return 2;
        }
        return $isFitness($svc) ? 0 : 1;
    };

    $rA = $rank($a, $aOpen);
    $rB = $rank($b, $bOpen);
    if ($rA !== $rB) {
        return $rA <=> $rB;
    }
    return $aId <=> $bId;
});
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 animate-in no-print">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">ข้อมูลบริการและตารางวัน-เวลาให้บริการ</h1>
        <p class="text-secondary mb-0">ตรวจสอบประเภทบริการ วันเวลาที่เปิดให้บริการ และจำนวนคิวว่างในแต่ละรอบ</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($user && in_array($user['role'], ['admin', 'staff'], true)): ?>
            <a href="<?= e(baseUrl('admin/services.php')) ?>" class="btn btn-outline-sk">
                <i class="bi bi-images me-1"></i>จัดการรูปภาพและบริการ
            </a>
        <?php endif; ?>
        <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk">
            <i class="bi bi-calendar-plus me-2"></i>ไปหน้าจองคิวออนไลน์
        </a>
    </div>
</div>

<form method="get" class="card-sk p-4 mb-4 animate-in stagger-1 filter-form no-print">
    <div class="row g-3 align-items-end">
        <div class="col-md-4">
            <label for="chkDateInput" class="form-label">เลือกวันที่ต้องการตรวจสอบคิวว่าง</label>
            <input type="date" id="chkDateInput" name="date" value="<?= e($checkDate) ?>" class="form-control">
        </div>
        <div class="col-md-4">
            <label for="chkCatSelect" class="form-label">หมวดหมู่บริการ</label>
            <select id="chkCatSelect" name="category" class="form-select">
                <option value="">-- แสดงทั้งหมด (3 โซน) --</option>
                <?php foreach (['ห้องเครื่องออกกำลังกาย', 'ห้องกายภาพบำบัด', 'ตู้อบสมุนไพร'] as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $selectedCat === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-sk flex-grow-1">
                <i class="bi bi-search me-1"></i>ตรวจสอบตารางและคิวว่าง
            </button>
            <a href="<?= e(baseUrl('services.php')) ?>" class="btn btn-outline-sk">รีเซ็ต</a>
        </div>
    </div>
    <div class="mt-3 pt-2 border-top small text-secondary">
        <i class="bi bi-calendar-event text-navy me-1"></i>
        กำลังแสดงคิวว่างของวันที่ <strong class="text-navy"><?= e(thaiDate($checkDate)) ?></strong> (วัน<?= e(thaiDayName($checkDayOfWeek)) ?>)
    </div>
</form>

<div class="mb-4">
    <?php require __DIR__ . '/includes/schedule_table.php'; ?>
</div>

<div class="d-flex flex-column gap-4">
    <?php $idx = 0; foreach ($services as $svc):
        $sid = (int)$svc['id'];
        if ($selectedCat !== '' && $svc['category'] !== $selectedCat) continue;
        if ($selectedServiceId > 0 && $sid !== $selectedServiceId) continue;
        $idx++;
        $daySlots = $schedulesByService[$sid][$checkDayOfWeek] ?? [];

        $dailyLimit = $svc['daily_limit'] !== null ? (int)$svc['daily_limit'] : null;
        $dailyRem = null;
        if ($dailyLimit !== null) {
            $used = !empty($svc['daily_group'])
                ? ($dailyBookedByGroup[$svc['daily_group']] ?? 0)
                : ($dailyBookedByService[$sid] ?? 0);
            $dailyRem = max(0, $dailyLimit - $used);
        }
    ?>
        <div class="card-sk p-4 animate-in stagger-<?= min(4, $idx) ?>">
            <div class="row g-4 align-items-stretch">
                <div class="col-lg-5 d-flex flex-column justify-content-between">
                    <div>
                        <?php
                            $svcPhoto = serviceImageUrl($sid, $svc['image_path'] ?? null);
                            $svcIcon3d = serviceIconUrl($sid, $svc['icon_image_path'] ?? null);
                        ?>
                        <div class="service-photo-wrap mb-3 mx-auto">
                            <?php if ($svcPhoto): ?>
                                <img src="<?= e($svcPhoto) ?>"
                                     alt="<?= e($svc['service_name']) ?>"
                                     class="service-photo-img">
                            <?php else: ?>
                                <div class="service-photo-placeholder">
                                    <i class="bi <?= e($svc['icon_class']) ?> fs-1 opacity-75"></i>
                                    <span class="small opacity-75">ยังไม่มีรูปภาพประกอบ</span>
                                </div>
                            <?php endif; ?>
                            <?php if ($user && in_array($user['role'], ['admin', 'staff'], true)): ?>
                                <a href="<?= e(baseUrl('admin/services.php?edit_id=' . $sid)) ?>"
                                   class="service-photo-edit-badge"
                                   title="แก้ไขรูปภาพ ไอคอน และข้อมูลบริการนี้">
                                    <i class="bi bi-camera-fill"></i>แก้ไขรูป/ไอคอน
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex align-items-start gap-3 mb-3">
                            <?php if ($svcIcon3d): ?>
                                <div class="service-icon-box service-icon-box-3d">
                                    <img src="<?= e($svcIcon3d) ?>" alt="ไอคอน <?= e($svc['service_name']) ?>" class="service-icon-img">
                                </div>
                            <?php else: ?>
                                <div class="service-icon-box <?= e(categoryBadgeClass($svc['category'])) ?>">
                                    <i class="bi <?= e($svc['icon_class']) ?>"></i>
                                </div>
                            <?php endif; ?>
                            <div>
                                <div class="d-flex align-items-center flex-wrap gap-1 mb-1">
                                    <span class="badge <?= e(categoryBadgeClass($svc['category'])) ?>"><?= e($svc['category']) ?></span>
                                    <?php if (!empty($daySlots)): ?>
                                        <span class="badge bg-green-soft text-green">เปิดให้บริการวัน<?= e(thaiDayName($checkDayOfWeek)) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary">ไม่เปิดวัน<?= e(thaiDayName($checkDayOfWeek)) ?></span>
                                    <?php endif; ?>
                                </div>
                                <h2 class="h5 fw-bold text-navy mb-1"><?= e($svc['service_name']) ?></h2>
                                <div class="small text-secondary">
                                    <?php if (!empty($svc['schedule_note'])): ?>
                                        <span class="fw-medium text-navy"><?= e($svc['schedule_note']) ?></span>
                                    <?php endif; ?>
                                    <?php if ((int)$svc['requires_screening'] === 1): ?>
                                        <div class="text-danger fw-medium mt-1">ต้องคัดกรองสุขภาพก่อนรับบริการ</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <p class="small text-secondary mb-3"><?= e($svc['description']) ?></p>
                    </div>
                    <div class="p-3 rounded-3 bg-light border small">
                        <?php if (!empty($svc['benefits'])): ?>
                            <div class="mb-1"><strong class="text-navy">ประโยชน์:</strong> <?= e($svc['benefits']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($svc['preparation_note'])): ?>
                            <div class="text-secondary mb-0"><strong>คำแนะนำก่อนรับบริการ:</strong> <?= e($svc['preparation_note']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="bg-light rounded-4 p-3 p-md-4 h-100 border d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <div>
                                    <span class="fw-semibold text-navy">
                                        <i class="bi bi-calendar-check text-gold me-2"></i>รอบเวลาให้บริการวัน<?= e(thaiDayName($checkDayOfWeek)) ?>
                                    </span>
                                    <?php if ($dailyRem !== null && !empty($daySlots)): ?>
                                        <span class="badge bg-gold-soft text-gold-dark ms-2 font-mono">
                                            โควตาวันนี้คงเหลือ <?= $dailyRem ?>/<?= $dailyLimit ?> ท่าน
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <a href="<?= e(baseUrl('user/book.php?service_id=' . $sid . '&date=' . urlencode($checkDate))) ?>"
                                   class="btn btn-sm btn-sk service-book-btn"
                                   data-base-url="<?= e(baseUrl('user/book.php?service_id=' . $sid . '&date=' . urlencode($checkDate))) ?>"
                                   data-service-id="<?= $sid ?>">
                                    <i class="bi bi-calendar-plus me-1"></i><span class="book-btn-text">จองบริการนี้</span>
                                </a>
                            </div>

                            <?php if (empty($daySlots)): ?>
                                <div class="empty-state py-4">
                                    <div class="empty-state-icon"><i class="bi bi-calendar-x"></i></div>
                                    <div class="fw-semibold mb-1">ไม่เปิดให้บริการในวัน<?= e(thaiDayName($checkDayOfWeek)) ?></div>
                                    <p class="small text-secondary mb-0">กรุณาเลือกวันเปิดให้บริการตามตารางด้านล่าง</p>
                                </div>
                            <?php else: ?>
                                <div class="small text-secondary mb-2">
                                    <i class="bi bi-hand-index-thumb me-1 text-navy"></i>คลิกเลือกรอบเวลาที่ต้องการ แล้วกดปุ่ม <strong>จองบริการนี้</strong>
                                </div>
                                <div class="row g-2 mb-3">
                                    <?php foreach ($daySlots as $slot):
                                        $booked = $bookedMap[(int)$slot['id']] ?? 0;
                                        $cap = (int)$slot['max_capacity'];
                                        $rem = max(0, $cap - $booked);
                                        if ($dailyRem !== null) {
                                            $rem = min($rem, $dailyRem);
                                        }
                                        $slotLabel = substr($slot['start_time'], 0, 5) . ' - ' . substr($slot['end_time'], 0, 5) . ' น.';
                                    ?>
                                        <div class="col-sm-6">
                                            <div class="bg-white rounded-3 p-3 d-flex justify-content-between align-items-center shadow-sm slot-picker-card <?= $rem <= 0 ? 'is-full' : '' ?>"
                                                 data-service-id="<?= $sid ?>"
                                                 data-schedule-id="<?= (int)$slot['id'] ?>"
                                                 data-label="<?= e($slotLabel) ?>"
                                                 data-full="<?= $rem <= 0 ? '1' : '0' ?>">
                                                <span class="small fw-semibold font-mono text-navy text-nowrap">
                                                    <i class="bi bi-clock text-gold me-1"></i>
                                                    <?= e($slotLabel) ?>
                                                </span>
                                                <span class="badge <?= $rem > 0 ? 'bg-green-soft text-green' : 'bg-red-soft text-red' ?> font-mono">
                                                    <?= $rem > 0 ? "ว่าง {$rem} ที่" : 'เต็มแล้ว' ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="small text-secondary pt-2 border-top">
                            <i class="bi bi-calendar-week text-navy me-1"></i>
                            <strong>วันเปิดให้บริการประจำสัปดาห์:</strong>
                            <?php
                            $openDays = array_keys($schedulesByService[$sid] ?? []);
                            if (empty($openDays)) {
                                echo 'ยังไม่กำหนดตาราง';
                            } else {
                                echo implode(', ', array_map('thaiDayName', $openDays));
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($selectedServiceId > 0 || $selectedCat !== ''): ?>
    <div class="mt-4">
        <a href="<?= e(baseUrl('services.php')) ?>" class="btn btn-outline-sk">
            <i class="bi bi-grid me-1"></i>ดูบริการทั้งหมด
        </a>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.slot-picker-card').forEach(card => {
        card.addEventListener('click', () => {
            if (card.dataset.full === '1') return;
            const sid = card.dataset.serviceId;
            const schedId = card.dataset.scheduleId;
            const label = card.dataset.label;

            // เอาสถานะ selected ออกจากรอบเวลาอื่นในบริการเดียวกัน
            document.querySelectorAll(`.slot-picker-card[data-service-id="${sid}"]`).forEach(el => {
                el.classList.remove('is-selected');
            });
            card.classList.add('is-selected');

            const bookBtn = document.querySelector(`.service-book-btn[data-service-id="${sid}"]`);
            if (bookBtn) {
                bookBtn.href = `${bookBtn.dataset.baseUrl}&schedule_id=${encodeURIComponent(schedId)}`;
                const txt = bookBtn.querySelector('.book-btn-text');
                if (txt) {
                    txt.textContent = `จองบริการนี้ (${label})`;
                }
            }
        });
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
