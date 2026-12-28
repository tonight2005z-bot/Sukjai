<?php
// ตารางบริการประจำสัปดาห์ (สร้างจากข้อมูลจริงใน service_schedules และอ้างอิงตามประกาศศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน)
$weeklyMatrixStmt = $pdo->query('
    SELECT ss.day_of_week, ss.start_time, ss.end_time, ss.max_capacity,
           s.id AS service_id, s.service_name, s.daily_limit, s.schedule_note
    FROM service_schedules ss
    JOIN services s ON s.id = ss.service_id
    WHERE ss.is_active = 1 AND s.is_active = 1
    ORDER BY ss.day_of_week ASC, ss.start_time ASC, s.id ASC
');
$weeklyRaw = $weeklyMatrixStmt->fetchAll();

$dayMatrix = [];
for ($d = 1; $d <= 5; $d++) {
    $dayMatrix[$d] = ['morning' => [], 'afternoon' => [], 'notes' => []];
}
foreach ($weeklyRaw as $r) {
    $d = (int)$r['day_of_week'];
    if ($d < 1 || $d > 5) continue;
    $sid = (int)$r['service_id'];
    if ($sid === 1) continue;
    $hour = (int)substr($r['start_time'], 0, 2);
    if ($hour < 12) {
        $dayMatrix[$d]['morning'][$sid] = $r['service_name'];
    } elseif ($hour >= 13) {
        $dayMatrix[$d]['afternoon'][$sid] = $r['service_name'];
    }
    if (!empty($r['schedule_note'])) {
        $noteParts = explode('|', $r['schedule_note']);
        $noteText = trim(end($noteParts));
        $dayMatrix[$d]['notes'][$noteText] = $noteText;
    }
}
?>
<div class="card-sk p-4 animate-in">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h2 class="h5 fw-bold text-navy mb-0">
                <i class="bi bi-calendar3 text-gold me-2"></i>ตารางบริการศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน (จันทร์ - ศุกร์)
            </h2>
            <small class="text-secondary"></small>
        </div>
        <?php if ($user && in_array($user['role'], ['admin', 'staff'], true)): ?>
            <div class="d-flex flex-wrap gap-2 no-print">
                <a href="<?= e(baseUrl('admin/schedule_pdf.php?autoprint=1')) ?>" target="_blank" class="btn btn-sm btn-sk">
                    <i class="bi bi-file-earmark-pdf-fill me-1"></i>ส่งออก PDF
                </a>
                <a href="<?= e(baseUrl('admin/schedules.php')) ?>" class="btn btn-sm btn-outline-sk">
                    <i class="bi bi-pencil-square me-1"></i>จัดการตาราง
                </a>
            </div>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered schedule-matrix mb-3">
            <thead>
                <tr>
                    <th style="width: 11%;">วัน</th>
                    <th style="width: 34%;">ช่วงเช้า (09.00 - 12.00 น.)</th>
                    <th style="width: 44px;">พัก</th>
                    <th style="width: 34%;">ช่วงบ่าย (13.00 - 16.00 น.)</th>
                    <th style="width: 17%;">หมายเหตุ / จำกัดจำนวน</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($d = 1; $d <= 5; $d++):
                    $morn = $dayMatrix[$d]['morning'];
                    $aft = $dayMatrix[$d]['afternoon'];
                    $notes = $dayMatrix[$d]['notes'];
                    $rowTint = [
                        1 => '#FEFCE8',
                        2 => '#FDF2F8',
                        3 => '#F0FDF4',
                        4 => '#FFF7ED',
                        5 => '#ECFEFF',
                    ][$d] ?? '#FFFFFF';
                ?>
                    <tr style="background-color: <?= $rowTint ?>;">
                        <td class="fw-bold text-navy text-nowrap"><?= e(thaiDayName($d)) ?></td>
                        <td class="fw-medium">
                            <?php if (!empty($morn)): ?>
                                <?= implode(' / ', array_map(static fn($n) => '<span class="text-keep">' . e($n) . '</span>', $morn)) ?>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($d === 1): ?>
                            <td rowspan="5" class="schedule-lunch-col">พักกลางวัน 12.00 - 13.00 น.</td>
                        <?php endif; ?>
                        <td class="fw-medium">
                            <?php if (!empty($aft)): ?>
                                <?= implode(' / ', array_map(static fn($n) => '<span class="text-keep">' . e($n) . '</span>', $aft)) ?>
                            <?php else: ?>
                                <span class="text-keep text-muted">งดให้บริการช่วงบ่าย</span>
                            <?php endif; ?>
                        </td>
                        <td class="small fw-semibold text-navy">
                            <?php if (!empty($notes)): ?>
                                <?= implode(', ', array_map(static fn($n) => '<span class="text-keep">' . e($n) . '</span>', $notes)) ?>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>

    <div class="bg-light rounded-3 p-3 border small text-secondary">
        <div class="fw-bold text-danger mb-1"><i class="bi bi-info-circle-fill me-1"></i>หมายเหตุสำคัญ:</div>
        <ul class="mb-0 ps-3">
            <li><strong>การออกกำลังกาย/กายภาพด้วยตนเอง (ฟิตเนส)</strong> <span class="text-danger fw-medium">ให้บริการทุกวันจันทร์ - ศุกร์</span> (ผู้รับบริการไม่เกิน 3 ท่าน/ชั่วโมง)</li>
            <li><strong>การอบสมุนไพร</strong> ต้องได้รับการคัดกรองสุขภาพเบื้องต้นก่อนเข้ารับบริการ</li>
            <li>สอบถาม/จองคิว โทร. <strong class="text-navy font-mono">098-6238254 (กุ้ง)</strong></li>
        </ul>
    </div>
</div>
