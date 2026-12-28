<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$user = requireLogin();
$pdo = getPDO();

$stmt = $pdo->prepare('
    SELECT sr.*, s.service_name, s.category, b.booking_code, u_staff.full_name AS staff_name
    FROM service_records sr
    JOIN services s ON s.id = sr.service_id
    JOIN bookings b ON b.id = sr.booking_id
    LEFT JOIN users u_staff ON u_staff.id = sr.staff_id
    WHERE sr.user_id = ?
    ORDER BY sr.service_date DESC, sr.id DESC
');
$stmt->execute([(int)$user['id']]);
$records = $stmt->fetchAll();

$upcoming = array_values(array_filter($records, static fn($r) => !empty($r['next_appointment_date']) && $r['next_appointment_date'] >= date('Y-m-d')));

$pageTitle = 'ประวัติการรับบริการและนัดหมาย';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">ประวัติการเข้ารับบริการและนัดหมายครั้งถัดไป</h1>
        <p class="text-secondary mb-0">ติดตามผลการฟื้นฟูสุขภาพและวันนัดหมายต่อเนื่องจากเจ้าหน้าที่</p>
    </div>
    <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk">
        <i class="bi bi-calendar-plus me-2"></i>จองคิวตามนัด
    </a>
</div>

<?php if (!empty($upcoming)): ?>
    <!-- การ์ดนัดหมายครั้งถัดไป ตามแบบ 16.8.7 -->
    <div class="card-sk p-4 mb-4 bg-navy text-white border-0 animate-in" style="border-bottom: 4px solid var(--sk-gold) !important;">
        <h2 class="h6 fw-bold text-gold mb-3 d-flex align-items-center gap-2">
            <i class="bi bi-calendar2-heart-fill"></i>
            <span>นัดหมายครั้งถัดไปของคุณ</span>
        </h2>
        <div class="row g-3">
            <?php foreach ($upcoming as $up): ?>
                <div class="col-md-6">
                    <div class="bg-white text-dark rounded-3 p-3 shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <div class="fw-bold text-navy"><?= e(thaiDate($up['next_appointment_date'])) ?></div>
                            <div class="fw-semibold small"><?= e($up['service_name']) ?></div>
                            <small class="text-secondary"><?= e($up['next_appointment_note'] ?: 'ติดตามผลการฟื้นฟู') ?></small>
                        </div>
                        <a href="<?= e(baseUrl('user/book.php?service_id=' . (int)$up['service_id'] . '&date=' . urlencode($up['next_appointment_date']))) ?>" class="btn btn-sm btn-sk flex-shrink-0">
                            <i class="bi bi-calendar-check me-1"></i>จองคิววันนัด
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="card-sk p-4 animate-in stagger-1">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h2 class="h5 fw-bold text-navy mb-0">ประวัติการเข้ารับบริการย้อนหลัง</h2>
        <span class="badge bg-navy-soft text-navy font-mono px-3 py-2"><?= count($records) ?> ครั้ง</span>
    </div>

    <?php if (empty($records)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="bi bi-journal-medical"></i></div>
            <div class="fw-semibold mb-1">ยังไม่มีประวัติการเข้ารับบริการที่เสร็จสิ้น</div>
            <p class="small text-secondary mb-3">เมื่อท่านเข้ารับบริการและเจ้าหน้าที่บันทึกผลการฟื้นฟูแล้ว ข้อมูลจะแสดงที่นี่</p>
            <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sk">จองคิวรับบริการ</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>วันที่รับบริการ</th>
                        <th>บริการ</th>
                        <th>กิจกรรมที่ดำเนินการ</th>
                        <th>ผลการฟื้นฟู / คำแนะนำ</th>
                        <th>นัดหมายครั้งถัดไป</th>
                        <th>เจ้าหน้าที่ผู้บันทึก</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r): ?>
                        <tr>
                            <td class="text-nowrap fw-medium"><?= e(thaiDate($r['service_date'], true)) ?></td>
                            <td>
                                <div class="fw-semibold text-navy"><?= e($r['service_name']) ?></div>
                                <small class="text-secondary font-mono"><?= e($r['booking_code']) ?> / <?= e($r['patient_type']) ?></small>
                            </td>
                            <td class="small"><?= e($r['activities_performed']) ?></td>
                            <td class="small"><?= e($r['treatment_result']) ?></td>
                            <td class="small">
                                <?php if (!empty($r['next_appointment_date'])): ?>
                                    <span class="badge bg-navy-soft text-navy"><?= e(thaiDate($r['next_appointment_date'], true)) ?></span>
                                    <div class="text-secondary mt-1"><?= e($r['next_appointment_note']) ?></div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= e($r['staff_name'] ?? 'เจ้าหน้าที่ศูนย์ฯ') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
