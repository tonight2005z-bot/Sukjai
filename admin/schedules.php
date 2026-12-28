<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$actor = requireRole(['admin', 'staff']);
$pdo = getPDO();

$services = $pdo->query('SELECT id, service_name, category, daily_limit, daily_group, schedule_note, is_active FROM services ORDER BY id ASC')->fetchAll();
$serviceInfoMap = [];
foreach ($services as $sv) {
    $serviceInfoMap[(int)$sv['id']] = $sv;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');
    $filterServicePost = (int)($_POST['filter_service'] ?? 0);
    $redirUrl = 'admin/schedules.php' . ($filterServicePost > 0 ? '?service_id=' . $filterServicePost : '');

    if ($action === 'add_schedule') {
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $dayOfWeek = (int)($_POST['day_of_week'] ?? 1);
        $startTime = trim((string)($_POST['start_time'] ?? ''));
        $endTime = trim((string)($_POST['end_time'] ?? ''));
        $maxCap = max(1, min(100, (int)($_POST['max_capacity'] ?? 4)));
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $batchHourly = ($_POST['batch_mode'] ?? 'single') === 'hourly_period';

        if (strlen($startTime) === 5) $startTime .= ':00';
        if (strlen($endTime) === 5) $endTime .= ':00';

        if ($serviceId <= 0 || $dayOfWeek < 1 || $dayOfWeek > 7 || $startTime === '' || $endTime === '') {
            setFlash('danger', 'กรุณากรอกข้อมูลบริการ วัน และเวลาให้ครบถ้วน');
            redirect($redirUrl);
        }
        if ($endTime <= $startTime) {
            setFlash('danger', 'เวลาสิ้นสุดต้องมากกว่าเวลาเริ่มต้น');
            redirect($redirUrl);
        }

        if ($batchHourly) {
            $startH = (int)substr($startTime, 0, 2);
            $endH = (int)substr($endTime, 0, 2);
            $added = 0;
            $ins = $pdo->prepare('INSERT INTO service_schedules (service_id, day_of_week, start_time, end_time, max_capacity, is_active) VALUES (?, ?, ?, ?, ?, ?)');
            for ($h = $startH; $h < $endH; $h++) {
                if ($h === 12) continue;
                $sStr = sprintf('%02d:00:00', $h);
                $eStr = sprintf('%02d:00:00', $h + 1);
                $ins->execute([$serviceId, $dayOfWeek, $sStr, $eStr, $maxCap, $isActive]);
                $added++;
            }
            setFlash('success', "เพิ่มรอบเวลาให้บริการแบบรายชั่วโมง {$added} รอบเรียบร้อยแล้ว");
        } else {
            $ins = $pdo->prepare('INSERT INTO service_schedules (service_id, day_of_week, start_time, end_time, max_capacity, is_active) VALUES (?, ?, ?, ?, ?, ?)');
            $ins->execute([$serviceId, $dayOfWeek, $startTime, $endTime, $maxCap, $isActive]);
            setFlash('success', 'เพิ่มรอบบริการลงในตารางเรียบร้อยแล้ว');
        }
        redirect($redirUrl);
    }

    if ($action === 'update_schedule') {
        $id = (int)($_POST['id'] ?? 0);
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $dayOfWeek = (int)($_POST['day_of_week'] ?? 1);
        $startTime = trim((string)($_POST['start_time'] ?? ''));
        $endTime = trim((string)($_POST['end_time'] ?? ''));
        $maxCap = max(1, min(100, (int)($_POST['max_capacity'] ?? 4)));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if (strlen($startTime) === 5) $startTime .= ':00';
        if (strlen($endTime) === 5) $endTime .= ':00';

        if ($id <= 0 || $serviceId <= 0 || $dayOfWeek < 1 || $dayOfWeek > 7 || $startTime === '' || $endTime === '') {
            setFlash('danger', 'ข้อมูลรอบบริการไม่ครบถ้วน');
            redirect($redirUrl);
        }
        if ($endTime <= $startTime) {
            setFlash('danger', 'เวลาสิ้นสุดต้องมากกว่าเวลาเริ่มต้น');
            redirect($redirUrl);
        }

        $upd = $pdo->prepare('
            UPDATE service_schedules
            SET service_id = ?, day_of_week = ?, start_time = ?, end_time = ?, max_capacity = ?, is_active = ?
            WHERE id = ?
        ');
        $upd->execute([$serviceId, $dayOfWeek, $startTime, $endTime, $maxCap, $isActive, $id]);
        setFlash('success', 'บันทึกการแก้ไขตารางบริการเรียบร้อยแล้ว');
        redirect($redirUrl);
    }

    if ($action === 'update_capacity') {
        $id = (int)($_POST['id'] ?? 0);
        $maxCap = max(1, min(100, (int)($_POST['max_capacity'] ?? 5)));
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $pdo->prepare('UPDATE service_schedules SET max_capacity = ?, is_active = ? WHERE id = ?')->execute([$maxCap, $isActive, $id]);
        setFlash('success', 'อัปเดตจำนวนรับบริการ/สถานะเรียบร้อยแล้ว');
        redirect($redirUrl);
    }

    if ($action === 'delete_schedule') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('DELETE FROM service_schedules WHERE id = ?')->execute([$id]);
            setFlash('info', 'ลบรอบบริการออกจากตารางเรียบร้อยแล้ว');
        }
        redirect($redirUrl);
    }
}

$filterService = (int)($_GET['service_id'] ?? 0);

$stmt = $pdo->prepare('
    SELECT ss.*, s.service_name, s.category, s.daily_limit, s.daily_group, s.schedule_note, s.is_active AS service_active
    FROM service_schedules ss
    JOIN services s ON s.id = ss.service_id
    WHERE (? = 0 OR ss.service_id = ?)
    ORDER BY ss.day_of_week ASC, ss.start_time ASC, ss.service_id ASC, ss.id ASC
');
$stmt->execute([$filterService, $filterService]);
$allSchedules = $stmt->fetchAll();

// จัดกลุ่มลงตารางรายสัปดาห์ (จันทร์ - ศุกร์) แยกช่วงเช้า / ช่วงบ่าย พร้อมสรุปโควตาต่อวัน & ต่อรอบ
$matrix = [];
for ($d = 1; $d <= 5; $d++) {
    $matrix[$d] = [
        'morning' => ['regular' => [], 'fitness' => []],
        'afternoon' => ['regular' => [], 'fitness' => []],
        'services_summary' => [],
    ];
}
$weekendSchedules = [];

foreach ($allSchedules as $sc) {
    $d = (int)$sc['day_of_week'];
    if ($d < 1 || $d > 5) {
        $weekendSchedules[] = $sc;
        continue;
    }
    $sid = (int)$sc['service_id'];
    $hour = (int)substr((string)$sc['start_time'], 0, 2);
    $period = ($hour < 12) ? 'morning' : 'afternoon';
    $isFitness = ($sid === 1);

    if ($isFitness) {
        $matrix[$d][$period]['fitness'][] = $sc;
    } else {
        $matrix[$d][$period]['regular'][] = $sc;
    }

    if (!isset($matrix[$d]['services_summary'][$sid])) {
        $matrix[$d]['services_summary'][$sid] = [
            'service_id' => $sid,
            'service_name' => (string)$sc['service_name'],
            'daily_limit' => $sc['daily_limit'] !== null ? (int)$sc['daily_limit'] : null,
            'daily_group' => $sc['daily_group'] ?? null,
            'active_rounds' => 0,
            'round_caps' => [],
            'sum_active_cap' => 0,
        ];
    }
    if ((int)$sc['is_active'] === 1) {
        $capVal = (int)$sc['max_capacity'];
        $matrix[$d]['services_summary'][$sid]['active_rounds']++;
        $matrix[$d]['services_summary'][$sid]['round_caps'][$capVal] = $capVal;
        $matrix[$d]['services_summary'][$sid]['sum_active_cap'] += $capVal;
    }
}

function buildSchedulePayload(array $sc): string
{
    return (string)json_encode([
        'id' => (int)$sc['id'],
        'service_id' => (int)$sc['service_id'],
        'day_of_week' => (int)$sc['day_of_week'],
        'start_time' => substr((string)$sc['start_time'], 0, 5),
        'end_time' => substr((string)$sc['end_time'], 0, 5),
        'max_capacity' => (int)$sc['max_capacity'],
        'is_active' => (int)$sc['is_active'],
        'service_name' => (string)$sc['service_name'],
        'daily_limit' => $sc['daily_limit'] !== null ? (int)$sc['daily_limit'] : null,
    ], JSON_UNESCAPED_UNICODE);
}

function formatDailyQuotaText(array $sc, int $dayActiveSumCap = 0): string
{
    if ($sc['daily_limit'] !== null) {
        $dl = (int)$sc['daily_limit'];
        return !empty($sc['daily_group']) ? "ไม่เกิน {$dl} ท่าน/วัน (รวมกลุ่ม)" : "ไม่เกิน {$dl} ท่าน/วัน";
    }
    if ($dayActiveSumCap > 0) {
        return "รวมสูงสุด {$dayActiveSumCap} ท่าน/วัน";
    }
    return 'ไม่จำกัดต่อวัน';
}

function renderRegularSlotChip(array $sc, int $daySumCap): void
{
    $isAct = (int)$sc['is_active'] === 1;
    $dailyTxt = formatDailyQuotaText($sc, $daySumCap);
    ?>
    <button type="button"
            class="sched-slot-chip <?= $isAct ? '' : 'is-inactive' ?> js-edit-slot-btn"
            data-slot='<?= e(buildSchedulePayload($sc)) ?>'
            title="คลิกเพื่อแก้ไขหรือลบรอบบริการนี้">
        <div class="min-w-0 flex-grow-1">
            <div class="sched-slot-title">
                <?= e($sc['service_name']) ?>
                <?php if (!$isAct): ?>
                    <span class="badge bg-secondary-subtle text-secondary ms-1" style="font-size:0.68rem;">ปิดชั่วคราว</span>
                <?php endif; ?>
            </div>
            <div class="sched-slot-time font-mono">
                <i class="bi bi-clock me-1 text-gold"></i><?= e(substr((string)$sc['start_time'], 0, 5)) ?> - <?= e(substr((string)$sc['end_time'], 0, 5)) ?> น.
            </div>
            <div class="sched-quota-row">
                <span class="sched-quota-pill <?= $isAct ? 'bg-green-soft text-green' : 'bg-secondary-subtle text-secondary' ?>">
                    ต่อรอบ: <?= (int)$sc['max_capacity'] ?> ท่าน
                </span>
                <span class="sched-quota-pill bg-navy-soft text-navy">
                    ต่อวัน: <?= e($dailyTxt) ?>
                </span>
            </div>
        </div>
        <span class="sched-edit-icon" aria-label="แก้ไขบริการ">
            <i class="bi bi-pencil-fill"></i>
        </span>
    </button>
    <?php
}

function renderFitnessGroupBox(array $fitSlots, int $dayNum, string $periodKey, int $daySumCap): void
{
    if (empty($fitSlots)) {
        return;
    }
    $collapseId = 'fitGrp_' . $periodKey . '_' . $dayNum;
    $activeCnt = count(array_filter($fitSlots, static fn($x) => (int)$x['is_active'] === 1));
    $caps = array_unique(array_map(static fn($x) => (int)$x['max_capacity'], $fitSlots));
    $perRoundText = count($caps) === 1 ? ("{$caps[0]} ท่าน/ชม.") : 'หลายโควตา';
    $periodDailyCap = array_sum(array_map(static fn($x) => (int)$x['is_active'] === 1 ? (int)$x['max_capacity'] : 0, $fitSlots));
    ?>
    <div class="sched-fitness-group">
        <button type="button"
                class="sched-fitness-toggle"
                data-bs-toggle="collapse"
                data-bs-target="#<?= e($collapseId) ?>"
                aria-expanded="false"
                aria-controls="<?= e($collapseId) ?>">
            <div class="min-w-0">
                <div class="d-flex align-items-center gap-1 flex-wrap">
                    <i class="bi bi-bicycle text-primary"></i>
                    <span>ฟิตเนส (<?= $activeCnt ?>/<?= count($fitSlots) ?> รอบ)</span>
                </div>
                <div class="fw-normal text-secondary mt-1" style="font-size:0.73rem;">
                    ต่อรอบ: <strong class="text-navy"><?= e($perRoundText) ?></strong>
                    <span class="mx-1">•</span>
                    ช่วงนี้: <strong class="text-navy"><?= $periodDailyCap ?> ท่าน</strong>
                    <?= $daySumCap > 0 ? "<span class=\"mx-1\">•</span>รวมทั้งวัน: <strong class=\"text-navy\">{$daySumCap} ท่าน</strong>" : '' ?>
                </div>
            </div>
            <span class="d-inline-flex align-items-center gap-1 flex-shrink-0 text-primary">
                <small style="font-size:0.72rem;">ดู/แก้ไข</small>
                <i class="bi bi-chevron-down sched-chev"></i>
            </span>
        </button>

        <div id="<?= e($collapseId) ?>" class="collapse mt-2 pt-2 border-top">
            <?php foreach ($fitSlots as $sc):
                $isAct = (int)$sc['is_active'] === 1;
            ?>
                <button type="button"
                        class="sched-slot-chip is-fitness <?= $isAct ? '' : 'is-inactive' ?> js-edit-slot-btn"
                        data-slot='<?= e(buildSchedulePayload($sc)) ?>'
                        title="คลิกเพื่อแก้ไขรอบฟิตเนสนี้">
                    <div class="min-w-0 flex-grow-1">
                        <div class="font-mono small fw-semibold text-navy">
                            <i class="bi bi-clock me-1 text-primary"></i><?= e(substr((string)$sc['start_time'], 0, 5)) ?> - <?= e(substr((string)$sc['end_time'], 0, 5)) ?> น.
                        </div>
                        <div class="text-secondary mt-1" style="font-size:0.74rem;">
                            ต่อรอบ: <strong class="text-navy"><?= (int)$sc['max_capacity'] ?> ท่าน</strong>
                            <?= $isAct ? '' : '<span class="badge bg-secondary-subtle text-secondary ms-1">ปิด</span>' ?>
                        </div>
                    </div>
                    <span class="sched-edit-icon" aria-label="แก้ไขรอบเวลา">
                        <i class="bi bi-pencil-fill"></i>
                    </span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

$pageTitle = 'จัดการตารางเวลาและจำนวนรับบริการ';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">จัดการตารางวัน-เวลา และจำนวนผู้รับบริการ</h1>
        <p class="text-secondary mb-0">กำหนดวัน เวลา และจำนวนผู้รับบริการต่อรอบในแต่ละวัน (จันทร์–ศุกร์) ข้อมูลเชื่อมกับหน้าตารางบริการและระบบจองคิวอัตโนมัติ</p>
    </div>
    <a href="<?= e(baseUrl('services.php')) ?>" class="btn btn-outline-sk">
        <i class="bi bi-grid me-1"></i>ดูหน้าบริการและตารางเวลา
    </a>
</div>

<!-- แถบกรองบริการแบบ Dropdown (สะอาด อ่านง่าย) -->
<div class="card-sk p-3 p-md-4 mb-4 animate-in stagger-1">
    <form method="get" class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <label for="schedFilterService" class="form-label small fw-semibold text-navy mb-0">
                <i class="bi bi-funnel text-gold me-1"></i>กรองแสดงตามบริการ:
            </label>
            <select id="schedFilterService" name="service_id" class="form-select form-select-sm" style="width:auto;min-width:250px;" onchange="this.form.submit()">
                <option value="0">-- แสดงบริการทั้งหมดในตาราง --</option>
                <?php foreach ($services as $s): ?>
                    <option value="<?= (int)$s['id'] ?>" <?= $filterService === (int)$s['id'] ? 'selected' : '' ?>>
                        <?= e($s['service_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($filterService > 0): ?>
                <a href="<?= e(baseUrl('admin/schedules.php')) ?>" class="btn btn-sm btn-outline-secondary">แสดงทั้งหมด</a>
            <?php endif; ?>
        </div>

        <div class="d-flex align-items-center flex-wrap gap-2">
            <span class="badge bg-navy-soft text-navy px-2 py-2 font-mono">ทั้งหมด <?= count($allSchedules) ?> รอบ</span>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="quickAddTopBtn">
                <i class="bi bi-plus me-1"></i>เพิ่มรอบบริการ
            </button>
        </div>
    </form>
</div>

<!-- ตารางรายสัปดาห์ จันทร์–ศุกร์ แบ่งช่วงเช้า / พักกลางวัน / ช่วงบ่าย -->
<div class="card-sk p-3 p-md-4 animate-in stagger-2" style="border-top: 4px solid var(--sk-navy);">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h2 class="h5 fw-bold text-navy mb-0">
                <i class="bi bi-calendar3-week text-gold me-2"></i>ตารางให้บริการรายสัปดาห์ (จันทร์ - ศุกร์)
            </h2>
            <small class="text-secondary">กดที่ไอคอนดินสอหรือรายการบริการเพื่อแก้ไข / ลบ หรือกดปุ่มเพิ่มบริการแบบย่อด้านล่างของแต่ละช่อง</small>
        </div>
        <div class="d-flex flex-wrap gap-2 small">
            <span class="badge bg-green-soft text-green border border-success-subtle">ต่อรอบ</span>
            <span class="badge bg-navy-soft text-navy border border-primary-subtle">ต่อวัน</span>
            <span class="badge bg-secondary-subtle text-secondary border">ปิดชั่วคราว</span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered sched-editor-table mb-3">
            <thead>
                <tr>
                    <th style="width: 10%;">วัน</th>
                    <th style="width: 34%;">ช่วงเช้า (09.00 - 12.00 น.)</th>
                    <th style="width: 44px;">พัก</th>
                    <th style="width: 34%;">ช่วงบ่าย (13.00 - 16.00 น.)</th>
                    <th style="width: 18%;">จำนวนรับบริการ (ต่อวัน / ต่อรอบ)</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($d = 1; $d <= 5; $d++):
                    $rowTint = [
                        1 => '#FEFCE8',
                        2 => '#FDF2F8',
                        3 => '#F0FDF4',
                        4 => '#FFF7ED',
                        5 => '#ECFEFF',
                    ][$d] ?? '#FFFFFF';

                    $morningReg = $matrix[$d]['morning']['regular'];
                    $morningFit = $matrix[$d]['morning']['fitness'];
                    $afternoonReg = $matrix[$d]['afternoon']['regular'];
                    $afternoonFit = $matrix[$d]['afternoon']['fitness'];
                    $daySummaryList = $matrix[$d]['services_summary'];
                    $fitnessDayCap = $daySummaryList[1]['sum_active_cap'] ?? 0;

                    $dayTotalActive = 0;
                    foreach (array_merge($morningReg, $morningFit, $afternoonReg, $afternoonFit) as $item) {
                        if ((int)$item['is_active'] === 1) {
                            $dayTotalActive++;
                        }
                    }
                ?>
                    <tr style="background-color: <?= $rowTint ?>;">
                        <td class="fw-bold text-navy text-center align-middle text-nowrap">
                            <div><?= e(thaiDayName($d)) ?></div>
                            <span class="badge bg-white text-navy border mt-1 font-mono" style="font-size:0.7rem;">
                                <?= $dayTotalActive ?> รอบ
                            </span>
                        </td>

                        <!-- ช่วงเช้า -->
                        <td class="sched-editor-cell">
                            <?php if (empty($morningReg) && empty($morningFit)): ?>
                                <div class="text-muted small text-center py-2 mb-2 border rounded-3 bg-white bg-opacity-50">
                                    ยังไม่มีบริการในช่วงเช้า
                                </div>
                            <?php else: ?>
                                <?php foreach ($morningReg as $sc):
                                    $sSumCap = $daySummaryList[(int)$sc['service_id']]['sum_active_cap'] ?? 0;
                                    renderRegularSlotChip($sc, $sSumCap);
                                endforeach; ?>
                                <?php renderFitnessGroupBox($morningFit, $d, 'morn', $fitnessDayCap); ?>
                            <?php endif; ?>

                            <button type="button"
                                    class="sched-add-slot-btn js-add-slot-btn"
                                    data-day="<?= $d ?>"
                                    data-period="morning">
                                <i class="bi bi-plus me-1"></i>เพิ่มบริการช่วงเช้า
                            </button>
                        </td>

                        <!-- พักกลางวัน -->
                        <?php if ($d === 1): ?>
                            <td rowspan="5" class="schedule-lunch-col">พักกลางวัน 12.00 - 13.00 น.</td>
                        <?php endif; ?>

                        <!-- ช่วงบ่าย -->
                        <td class="sched-editor-cell">
                            <?php if (empty($afternoonReg) && empty($afternoonFit)): ?>
                                <div class="text-muted small text-center py-2 mb-2 border rounded-3 bg-white bg-opacity-50">
                                    งดให้บริการช่วงบ่าย
                                </div>
                            <?php else: ?>
                                <?php foreach ($afternoonReg as $sc):
                                    $sSumCap = $daySummaryList[(int)$sc['service_id']]['sum_active_cap'] ?? 0;
                                    renderRegularSlotChip($sc, $sSumCap);
                                endforeach; ?>
                                <?php renderFitnessGroupBox($afternoonFit, $d, 'aft', $fitnessDayCap); ?>
                            <?php endif; ?>

                            <button type="button"
                                    class="sched-add-slot-btn js-add-slot-btn"
                                    data-day="<?= $d ?>"
                                    data-period="afternoon">
                                <i class="bi bi-plus me-1"></i>เพิ่มบริการช่วงบ่าย
                            </button>
                        </td>

                        <!-- สรุปจำนวนรับบริการต่อวันและต่อรอบ -->
                        <td>
                            <?php if (empty($daySummaryList)): ?>
                                <div class="text-muted small">-</div>
                            <?php else: ?>
                                <?php foreach ($daySummaryList as $ds):
                                    $capsArr = array_values($ds['round_caps']);
                                    sort($capsArr);
                                    $perRoundTxt = empty($capsArr)
                                        ? 'ปิดชั่วคราว'
                                        : (count($capsArr) === 1 ? "{$capsArr[0]} ท่าน/รอบ" : implode('/', $capsArr) . ' ท่าน/รอบ');
                                    if ($ds['daily_limit'] !== null) {
                                        $perDayTxt = $ds['daily_limit'] . ' ท่าน/วัน' . (!empty($ds['daily_group']) ? ' (รวมกลุ่ม)' : '');
                                    } else {
                                        $perDayTxt = $ds['sum_active_cap'] > 0 ? ($ds['sum_active_cap'] . ' ท่าน/วัน') : '-';
                                    }
                                ?>
                                    <div class="sched-summary-item">
                                        <div class="fw-semibold text-navy"><?= e($ds['service_name']) ?></div>
                                        <div class="text-secondary mt-1">
                                            <span>ต่อรอบ: <strong class="text-success font-mono"><?= e($perRoundTxt) ?></strong></span><br>
                                            <span>ต่อวัน: <strong class="text-navy font-mono"><?= e($perDayTxt) ?></strong></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>

    <div class="bg-light rounded-3 p-3 border small text-secondary">
        <i class="bi bi-arrow-repeat text-navy me-1"></i>
        <strong>ซิงค์ข้อมูลอัตโนมัติ:</strong> การเพิ่ม แก้ไข หรือลบในตารางนี้จะอัปเดตไปยังหน้า
        <a href="<?= e(baseUrl('services.php')) ?>" class="text-navy fw-semibold">บริการและตารางเวลา</a> และ
        <a href="<?= e(baseUrl('user/book.php')) ?>" class="text-navy fw-semibold">หน้าจองคิว</a> ทันทีโดยไม่กระทบโครงสร้างหน้าแสดงตารางบริการเดิม
    </div>
</div>

<?php if (!empty($weekendSchedules)): ?>
    <div class="card-sk p-4 mt-4 animate-in">
        <h3 class="h6 fw-bold text-navy mb-3">รอบเวลาเพิ่มเติม (วันเสาร์ - วันอาทิตย์)</h3>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($weekendSchedules as $sc): ?>
                <button type="button"
                        class="sched-slot-chip js-edit-slot-btn"
                        style="width:auto;min-width:250px;"
                        data-slot='<?= e(buildSchedulePayload($sc)) ?>'>
                    <div>
                        <div class="sched-slot-title">วัน<?= e(thaiDayName((int)$sc['day_of_week'])) ?> — <?= e($sc['service_name']) ?></div>
                        <div class="sched-slot-time font-mono"><?= e(substr((string)$sc['start_time'], 0, 5)) ?> - <?= e(substr((string)$sc['end_time'], 0, 5)) ?> น.</div>
                        <div class="sched-quota-row">
                            <span class="sched-quota-pill bg-green-soft text-green">ต่อรอบ: <?= (int)$sc['max_capacity'] ?> ท่าน</span>
                        </div>
                    </div>
                    <span class="sched-edit-icon"><i class="bi bi-pencil-fill"></i></span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Modal เพิ่ม / แก้ไข / ลบบริการในตารางเวลา -->
<div class="modal fade" id="scheduleEditorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom bg-navy text-white rounded-top-4">
                <h5 class="modal-title fw-bold" id="schedModalTitle">
                    <i class="bi bi-calendar-plus text-gold me-2"></i>เพิ่มรอบบริการในตาราง
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <form method="post" id="schedModalForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="smAction" value="add_schedule">
                <input type="hidden" name="id" id="smId" value="0">
                <input type="hidden" name="filter_service" value="<?= $filterService ?>">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="smServiceId" class="form-label">เลือกบริการ <span class="text-danger">*</span></label>
                        <select id="smServiceId" name="service_id" class="form-select" required>
                            <?php foreach ($services as $s): ?>
                                <option value="<?= (int)$s['id'] ?>"
                                        data-daily-limit="<?= e($s['daily_limit'] !== null ? (string)$s['daily_limit'] : '') ?>"
                                        data-daily-group="<?= e($s['daily_group'] ?? '') ?>">
                                    <?= e($s['service_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div id="smDailyLimitHint" class="form-text small text-navy mt-1"></div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="smDayOfWeek" class="form-label">วันให้บริการ <span class="text-danger">*</span></label>
                            <select id="smDayOfWeek" name="day_of_week" class="form-select" required>
                                <?php for ($d = 1; $d <= 7; $d++): ?>
                                    <option value="<?= $d ?>">วัน<?= e(thaiDayName($d)) ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="smMaxCapacity" class="form-label">จำนวนผู้รับบริการต่อรอบ (คน) <span class="text-danger">*</span></label>
                            <input type="number" id="smMaxCapacity" name="max_capacity" min="1" max="100" value="4" class="form-control font-mono" required>
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label for="smStartTime" class="form-label">เวลาเริ่ม <span class="text-danger">*</span></label>
                            <input type="time" id="smStartTime" name="start_time" value="09:00" class="form-control font-mono" required>
                        </div>
                        <div class="col-6">
                            <label for="smEndTime" class="form-label">เวลาสิ้นสุด <span class="text-danger">*</span></label>
                            <input type="time" id="smEndTime" name="end_time" value="12:00" class="form-control font-mono" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="small text-secondary mb-1">ตั้งเวลาด่วน:</div>
                        <div class="d-flex flex-wrap gap-1">
                            <button type="button" class="btn btn-sm btn-outline-sk js-time-preset" data-start="09:00" data-end="12:00">เต็มเช้า 09:00-12:00</button>
                            <button type="button" class="btn btn-sm btn-outline-sk js-time-preset" data-start="13:00" data-end="16:00">เต็มบ่าย 13:00-16:00</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-time-preset" data-start="09:00" data-end="10:00">09:00-10:00</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-time-preset" data-start="10:00" data-end="11:00">10:00-11:00</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-time-preset" data-start="11:00" data-end="12:00">11:00-12:00</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-time-preset" data-start="13:00" data-end="14:00">13:00-14:00</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-time-preset" data-start="14:00" data-end="15:00">14:00-15:00</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-time-preset" data-start="15:00" data-end="16:00">15:00-16:00</button>
                        </div>
                    </div>

                    <div id="smLunchWarning" class="alert bg-gold-soft border border-warning-subtle text-gold-dark small py-2 px-3 d-none mb-3">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>ช่วงเวลาที่เลือกทับกับเวลาพักกลางวัน (12:00 - 13:00 น.) กรุณาตรวจสอบอีกครั้ง
                    </div>

                    <div id="smBatchWrap" class="mb-3 p-2 rounded-3 bg-light border small">
                        <label for="smBatchMode" class="form-label small fw-semibold mb-1">รูปแบบการเพิ่มรอบเวลา</label>
                        <select name="batch_mode" id="smBatchMode" class="form-select form-select-sm">
                            <option value="single">เพิ่ม 1 รอบตามช่วงเวลาที่ระบุ</option>
                            <option value="hourly_period">แบ่งเพิ่มเป็นรอบรายชั่วโมงอัตโนมัติ (เหมาะสำหรับฟิตเนส)</option>
                        </select>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="smIsActive" name="is_active" checked>
                        <label class="form-check-label small fw-semibold text-navy" for="smIsActive">เปิดให้บริการรอบเวลานี้ (แสดงในตารางบริการและหน้าจองคิว)</label>
                    </div>
                </div>

                <div class="modal-footer border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <button type="button" id="smDeleteBtn" class="btn btn-outline-danger d-none">
                            <i class="bi bi-trash me-1"></i>ลบบริการรอบนี้
                        </button>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-sk" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" class="btn btn-sk px-4">
                            <i class="bi bi-save me-1"></i>บันทึกตารางเวลา
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ฟอร์มซ่อนสำหรับสั่งลบรายการ -->
<form method="post" id="schedDeleteForm" class="d-none">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="delete_schedule">
    <input type="hidden" name="id" id="sdId" value="0">
    <input type="hidden" name="filter_service" value="<?= $filterService ?>">
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('scheduleEditorModal');
    const modal = new bootstrap.Modal(modalEl);

    const modalTitle = document.getElementById('schedModalTitle');
    const smAction = document.getElementById('smAction');
    const smId = document.getElementById('smId');
    const smServiceId = document.getElementById('smServiceId');
    const smDailyHint = document.getElementById('smDailyLimitHint');
    const smDay = document.getElementById('smDayOfWeek');
    const smStart = document.getElementById('smStartTime');
    const smEnd = document.getElementById('smEndTime');
    const smCap = document.getElementById('smMaxCapacity');
    const smActive = document.getElementById('smIsActive');
    const smBatchWrap = document.getElementById('smBatchWrap');
    const smBatchMode = document.getElementById('smBatchMode');
    const smDeleteBtn = document.getElementById('smDeleteBtn');
    const smLunchWarn = document.getElementById('smLunchWarning');
    const defaultFilterService = <?= (int)$filterService ?>;

    function updateDailyHint() {
        const opt = smServiceId.options[smServiceId.selectedIndex];
        if (!opt || !smDailyHint) return;
        const dl = opt.dataset.dailyLimit || '';
        const dg = opt.dataset.dailyGroup || '';
        if (dl !== '') {
            smDailyHint.textContent = dg !== ''
                ? `โควตาต่อวันของบริการนี้: ไม่เกิน ${dl} ท่าน/วัน (นับรวมกลุ่มบริการวันพฤหัส-ศุกร์)`
                : `โควตาต่อวันของบริการนี้: ไม่เกิน ${dl} ท่าน/วัน`;
        } else {
            smDailyHint.textContent = 'โควตาต่อวัน: คิดตามจำนวนรอบที่เปิดให้บริการจริงในวันนั้น';
        }
    }

    function checkLunchOverlap() {
        const s = smStart.value || '';
        const e = smEnd.value || '';
        const overlaps = (s !== '' && e !== '' && s < '13:00' && e > '12:00');
        smLunchWarn.classList.toggle('d-none', !overlaps);
    }

    function openAddModal(dayOfWeek, period) {
        modalTitle.innerHTML = '<i class="bi bi-calendar-plus text-gold me-2"></i>เพิ่มรอบบริการในตาราง';
        smAction.value = 'add_schedule';
        smId.value = '0';
        if (defaultFilterService > 0) {
            smServiceId.value = String(defaultFilterService);
        }
        smDay.value = String(dayOfWeek || 1);
        if (period === 'afternoon') {
            smStart.value = '13:00';
            smEnd.value = '16:00';
        } else {
            smStart.value = '09:00';
            smEnd.value = '12:00';
        }
        smCap.value = '4';
        smActive.checked = true;
        smBatchMode.value = 'single';
        smBatchWrap.classList.remove('d-none');
        smDeleteBtn.classList.add('d-none');
        updateDailyHint();
        checkLunchOverlap();
        modal.show();
    }

    function openEditModal(slot) {
        modalTitle.innerHTML = '<i class="bi bi-pencil-square text-gold me-2"></i>แก้ไข / ลบรอบบริการ';
        smAction.value = 'update_schedule';
        smId.value = String(slot.id);
        smServiceId.value = String(slot.service_id);
        smDay.value = String(slot.day_of_week);
        smStart.value = slot.start_time;
        smEnd.value = slot.end_time;
        smCap.value = String(slot.max_capacity);
        smActive.checked = Number(slot.is_active) === 1;
        smBatchWrap.classList.add('d-none');
        smDeleteBtn.classList.remove('d-none');
        updateDailyHint();
        checkLunchOverlap();
        modal.show();
    }

    smServiceId.addEventListener('change', updateDailyHint);
    document.getElementById('quickAddTopBtn')?.addEventListener('click', () => openAddModal(1, 'morning'));

    document.querySelectorAll('.js-add-slot-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            openAddModal(Number(btn.dataset.day || 1), btn.dataset.period || 'morning');
        });
    });

    document.querySelectorAll('.js-edit-slot-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const slot = JSON.parse(btn.dataset.slot);
            openEditModal(slot);
        });
    });

    document.querySelectorAll('.js-time-preset').forEach(btn => {
        btn.addEventListener('click', () => {
            smStart.value = btn.dataset.start;
            smEnd.value = btn.dataset.end;
            checkLunchOverlap();
        });
    });

    smStart.addEventListener('change', checkLunchOverlap);
    smEnd.addEventListener('change', checkLunchOverlap);

    smDeleteBtn?.addEventListener('click', () => {
        const id = Number(smId.value || 0);
        if (id <= 0) return;
        const svcName = smServiceId.options[smServiceId.selectedIndex]?.text || 'บริการนี้';
        if (confirm(`ยืนยันลบรอบบริการ "${svcName}" (${smStart.value} - ${smEnd.value} น.) ออกจากตาราง?`)) {
            document.getElementById('sdId').value = String(id);
            document.getElementById('schedDeleteForm').submit();
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
