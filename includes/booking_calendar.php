<?php
if (!isset($user) || !$user || !in_array($user['role'], ['staff', 'admin', 'executive'], true)) {
    return;
}
$calCanEdit = in_array($user['role'], ['staff', 'admin'], true);

$calServices = $pdo->query('SELECT id, service_name FROM services WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$calDefaultDate = isset($filterDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filterDate)
    ? $filterDate
    : date('Y-m-d');
$calDefaultView = $calDefaultView ?? 'week';
?>

<section id="bookingCalendarSection" class="card-sk p-4 animate-in" style="border-top: 4px solid var(--sk-navy);">
    <div id="calHeaderRow" class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <span class="badge bg-navy px-2 py-1"><i class="bi bi-calendar3 text-gold me-1"></i>Staff, Admin &amp; Executive</span>
                <h2 class="h5 fw-bold text-navy mb-0">ปฏิทินตารางนัดหมายผู้รับบริการ (Booking Calendar)</h2>
            </div>
            <p class="small text-secondary mb-0">
                <?= $calCanEdit
                    ? ''
                    : 'แสดงปฏิทินตารางนัดหมายผู้รับบริการภาพรวมของศูนย์ฯ (คลิกที่การ์ดเพื่อดูรายละเอียด)' ?>
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <?php if ($calCanEdit): ?>
                <a href="<?= e(baseUrl('admin/schedules.php')) ?>" class="btn btn-sm btn-outline-sk">
                    <i class="bi bi-sliders me-1"></i>จัดการตารางเปิดบริการ
                </a>
                <a href="<?= e(baseUrl('user/book.php')) ?>" class="btn btn-sm btn-sk">
                    <i class="bi bi-plus-circle me-1"></i>จองคิวให้ผู้รับบริการ
                </a>
            <?php endif; ?>
            <button type="button"
                    id="calToggleCollapseBtn"
                    class="btn btn-sm btn-outline-sk"
                    data-bs-toggle="collapse"
                    data-bs-target="#calCollapseBody"
                    aria-expanded="true"
                    aria-controls="calCollapseBody"
                    title="ย่อ / เปิดแสดงปฏิทินตารางนัดหมาย">
                <i class="bi bi-chevron-up me-1" id="calToggleCollapseIcon"></i>
                <span id="calToggleCollapseText">ย่อปฏิทิน</span>
            </button>
        </div>
    </div>

    <div id="calCollapseBody" class="collapse show">
    <!-- แถบควบคุมปฏิทิน -->
    <div class="bg-light rounded-4 p-3 border mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-lg-4 col-md-6">
                <label class="form-label mb-1">มุมมอง &amp; การเลื่อนวัน</label>
                <div class="d-flex gap-1 flex-wrap">
                    <div class="btn-group btn-group-sm" role="group" aria-label="สลับมุมมองปฏิทิน">
                        <button type="button" class="btn btn-outline-sk cal-view-btn <?= $calDefaultView === 'week' ? 'active' : '' ?>" data-view="week">รายสัปดาห์</button>
                        <button type="button" class="btn btn-outline-sk cal-view-btn <?= $calDefaultView === '2weeks' ? 'active' : '' ?>" data-view="2weeks">2 สัปดาห์</button>
                        <button type="button" class="btn btn-outline-sk cal-view-btn <?= $calDefaultView === 'day' ? 'active' : '' ?>" data-view="day">รายวัน</button>
                    </div>
                    <div class="btn-group btn-group-sm" role="group" aria-label="เลื่อนช่วงเวลา">
                        <button type="button" id="calPrevBtn" class="btn btn-outline-sk" title="ก่อนหน้า"><i class="bi bi-chevron-left"></i></button>
                        <button type="button" id="calTodayBtn" class="btn btn-outline-sk">วันนี้</button>
                        <button type="button" id="calNextBtn" class="btn btn-outline-sk" title="ถัดไป"><i class="bi bi-chevron-right"></i></button>
                    </div>
                </div>
            </div>

            <div class="col-lg-2 col-md-6">
                <label for="calDateInput" class="form-label mb-1">เลือกวันที่</label>
                <input type="date" id="calDateInput" class="form-control form-control-sm" value="<?= e($calDefaultDate) ?>">
            </div>

            <div class="col-lg-3 col-md-6">
                <label for="calServiceFilter" class="form-label mb-1">กรองตามประเภทบริการ</label>
                <select id="calServiceFilter" class="form-select form-select-sm">
                    <option value="0">-- ทุกบริการ --</option>
                    <?php foreach ($calServices as $cs): ?>
                        <option value="<?= (int)$cs['id'] ?>"><?= e($cs['service_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-lg-3 col-md-6">
                <label for="calSearchInput" class="form-label mb-1">ค้นหาชื่อผู้รับบริการ / รหัสคิว</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-navy"></i></span>
                    <input type="search" id="calSearchInput" class="form-control" placeholder="พิมพ์ชื่อ หรือ SK-2026...">
                    <button type="button" id="calResetBtn" class="btn btn-outline-sk">ล้าง</button>
                </div>
            </div>
        </div>
    </div>

    <!-- แถบแจ้งเตือนผลการลากวาง (แสดงเมื่อไม่ผ่านเงื่อนไข หรือสำเร็จ) -->
    <div id="calDragFeedback" class="alert d-none border-0 rounded-3 py-2 px-3 small mb-3"></div>

    <!-- แถบพื้นที่วางเพื่อย้ายข้ามสัปดาห์อย่างรวดเร็ว (แสดงขึ้นอัตโนมัติขณะกำลังลาก) -->
    <div id="calCrossWeekBar" class="cal-crossweek-bar">
        <div class="cal-crossweek-zone" data-week-shift="-7">
            <i class="bi bi-arrow-left-circle me-1"></i>วางที่นี่เพื่อย้ายไป: <strong>วันเดียวกันสัปดาห์ก่อน (-7 วัน)</strong>
        </div>
        <div class="cal-crossweek-zone" data-week-shift="7">
            <i class="bi bi-arrow-right-circle me-1"></i>วางที่นี่เพื่อย้ายไป: <strong>วันเดียวกันสัปดาห์ถัดไป (+7 วัน)</strong>
        </div>
    </div>

    <!-- แถบสถานะสีและสรุปยอดรวม -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="fw-bold text-navy d-flex align-items-center gap-2">
            <i class="bi bi-calendar-range text-gold"></i>
            <span id="calRangeLabel">กำลังโหลดปฏิทิน...</span>
        </div>
        <div class="d-flex flex-wrap gap-2 small" id="calLegendBar">
            <span class="badge bg-navy-soft text-navy border border-primary-subtle">ยืนยันแล้ว (<span id="sumConfirmed">0</span>)</span>
            <span class="badge bg-gold-soft text-gold-dark border border-warning-subtle">รอรับการจองคิว (<span id="sumWaiting">0</span>)</span>
            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">กำลังรับบริการ (<span id="sumInProgress">0</span>)</span>
            <span class="badge bg-green-soft text-green border border-success-subtle">เสร็จสิ้น (<span id="sumCompleted">0</span>)</span>
            <span class="badge bg-red-soft text-red border border-danger-subtle">ยกเลิก (<span id="sumCancelled">0</span>)</span>
        </div>
    </div>

    <!-- ตารางปฏิทินนัดหมาย -->
    <div id="calGridWrapper" class="table-responsive rounded-3 border">
        <div class="p-4">
            <div class="skeleton-box mb-2"></div>
            <div class="skeleton-box"></div>
        </div>
    </div>
    </div>
</section>

<!-- Modal ยืนยันการย้ายวัน/เวลานัดหมาย (Drag & Drop Confirmation) -->
<div class="modal fade" id="calMoveConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom bg-navy text-white rounded-top-4">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-arrows-move text-gold me-2"></i>ยืนยันการเปลี่ยนแปลงนัดหมาย
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <div class="small text-secondary">ผู้รับบริการ / บริการ</div>
                    <div class="fw-bold text-navy fs-6" id="mvPatientService"></div>
                    <small class="font-mono text-secondary" id="mvBookingCode"></small>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-12">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="small text-secondary mb-1">วันและเวลาเดิม:</div>
                            <div class="fw-semibold text-dark" id="mvOldSlot"></div>
                        </div>
                    </div>
                    <div class="col-12 text-center text-navy">
                        <i class="bi bi-arrow-down-circle-fill fs-5 text-gold"></i>
                    </div>
                    <div class="col-12">
                        <div class="p-3 rounded-3 bg-navy-soft border border-primary-subtle">
                            <div class="small text-navy fw-semibold mb-1">วันและเวลาใหม่:</div>
                            <div class="fw-bold text-navy" id="mvNewSlot"></div>
                            <div class="small text-secondary mt-1" id="mvCapacityInfo"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-sk" data-bs-dismiss="modal">ยกเลิก (คืนตำแหน่งเดิม)</button>
                <button type="button" id="mvConfirmBtn" class="btn btn-sk">
                    <i class="bi bi-check2-circle me-1"></i>ยืนยันการย้ายนัดหมาย
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal แสดงรายละเอียดการจองเพิ่มเติมเมื่อคลิกการ์ดในปฏิทิน -->
<div class="modal fade" id="calBookingModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom bg-navy text-white rounded-top-4">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-calendar2-check text-gold me-2"></i>รายละเอียดการจอง <span id="cmCode" class="font-mono"></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="small text-secondary mb-1">ข้อมูลผู้รับบริการ</div>
                            <div class="fw-bold text-navy fs-6" id="cmPatientName"></div>
                            <div class="small text-secondary mt-1" id="cmPatientMeta"></div>
                            <div class="small text-danger mt-1" id="cmPatientDisease"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <div class="small text-secondary mb-1">รายละเอียดนัดหมาย</div>
                            <div class="fw-bold text-navy" id="cmServiceName"></div>
                            <div class="small text-secondary" id="cmCategory"></div>
                            <div class="small mt-2">
                                <i class="bi bi-calendar3 text-navy me-1"></i><span id="cmDate"></span>
                                <span class="mx-1">|</span>
                                <i class="bi bi-clock text-navy me-1"></i><span id="cmTime" class="font-mono fw-semibold"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-3 rounded-3 border bg-white mb-3 small">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <strong>ลำดับคิว:</strong> <span id="cmQueue" class="badge bg-navy-soft text-navy font-mono"></span>
                        </div>
                        <div class="col-md-6">
                            <strong>สถานะปัจจุบัน:</strong> <span id="cmStatusBadge" class="badge"></span>
                        </div>
                        <div class="col-12" id="cmScreeningRow"></div>
                        <div class="col-12"><strong>หมายเหตุ:</strong> <span id="cmNotes" class="text-secondary"></span></div>
                    </div>
                </div>

                <?php if ($calCanEdit): ?>
                    <div class="p-3 rounded-3 bg-navy-soft border">
                        <label for="cmStatusSelect" class="form-label mb-2">อัปเดตสถานะการรับบริการ</label>
                        <div class="d-flex gap-2 flex-wrap">
                            <select id="cmStatusSelect" class="form-select form-select-sm" style="max-width: 240px;">
                                <option value="confirmed">ยืนยันแล้ว (จองสำเร็จ)</option>
                                <option value="waiting">รอรับการจองคิว</option>
                                <option value="in_progress">กำลังรับบริการ</option>
                                <option value="completed">เสร็จสิ้น</option>
                                <option value="cancelled">ยกเลิก</option>
                            </select>
                            <button type="button" id="cmSaveStatusBtn" class="btn btn-sm btn-sk">
                                <i class="bi bi-check2-circle me-1"></i>บันทึกสถานะ
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer border-top d-flex justify-content-between flex-wrap gap-2">
                <div class="d-flex gap-2 flex-wrap">
                    <?php if ($calCanEdit): ?>
                        <a href="#" id="cmPatientHistLink" class="btn btn-sm btn-outline-sk">
                            <i class="bi bi-clock-history me-1"></i>ประวัติผู้รับบริการ
                        </a>
                        <a href="#" id="cmScreenLink" class="btn btn-sm btn-outline-sk">
                            <i class="bi bi-heart-pulse me-1"></i>คัดกรองสุขภาพ
                        </a>
                        <a href="#" id="cmRecordLink" class="btn btn-sm btn-navy">
                            <i class="bi bi-journal-medical me-1"></i>บันทึกผล / นัดถัดไป
                        </a>
                    <?php endif; ?>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const apiCalUrl = <?= json_encode(baseUrl('api/calendar_bookings.php')) ?>;
    const calCanEdit = <?= $calCanEdit ? 'true' : 'false' ?>;
    const csrfToken = <?= json_encode(csrfToken()) ?>;
    const baseStaffScreen = <?= json_encode(baseUrl('staff/screening.php?booking_id=')) ?>;
    const baseStaffRecord = <?= json_encode(baseUrl('staff/record_service.php?booking_id=')) ?>;
    const baseStaffPatient = <?= json_encode(baseUrl('staff/patients.php?patient_id=')) ?>;
    const todayStr = <?= json_encode(date('Y-m-d')) ?>;

    let currentView = <?= json_encode($calDefaultView) ?>;
    let currentDate = <?= json_encode($calDefaultDate) ?>;
    let activeBookingId = null;
    let draggedBooking = null;
    let isDraggingNow = false;
    let pendingMove = null;
    let bookingMap = {};
    let searchTimer = null;

    const dateInput = document.getElementById('calDateInput');
    const serviceFilter = document.getElementById('calServiceFilter');
    const searchInput = document.getElementById('calSearchInput');
    const gridWrapper = document.getElementById('calGridWrapper');
    const rangeLabel = document.getElementById('calRangeLabel');
    const feedbackEl = document.getElementById('calDragFeedback');
    const crossWeekBar = document.getElementById('calCrossWeekBar');
    const detailModal = new bootstrap.Modal(document.getElementById('calBookingModal'));
    const moveConfirmModal = new bootstrap.Modal(document.getElementById('calMoveConfirmModal'));

    function escHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    function shiftDate(baseStr, deltaDays) {
        const parts = baseStr.split('-').map(Number);
        const dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
        dt.setUTCDate(dt.getUTCDate() + deltaDays);
        return dt.toISOString().slice(0, 10);
    }

    function showFeedback(type, text) {
        feedbackEl.className = 'alert border-0 rounded-3 py-2 px-3 small mb-3 ' + (
            type === 'error' ? 'bg-red-soft text-red' : 'bg-green-soft text-green'
        );
        feedbackEl.innerHTML = `<i class="bi ${type === 'error' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill'} me-2"></i>${escHtml(text)}`;
        feedbackEl.classList.remove('d-none');
    }

    function clearFeedback() {
        feedbackEl.classList.add('d-none');
    }

    function statusBadgeClass(status) {
        return {
            confirmed: 'bg-navy-soft text-navy border border-primary-subtle',
            waiting: 'bg-gold-soft text-gold-dark border border-warning-subtle',
            in_progress: 'bg-info-subtle text-info-emphasis border border-info-subtle',
            completed: 'bg-green-soft text-green border border-success-subtle',
            cancelled: 'bg-red-soft text-red border border-danger-subtle',
        }[status] || 'bg-light text-dark';
    }

    // ตรวจสอบเบื้องต้นบนหน้าเว็บเพื่อให้ Highlight สีเขียว/แดงทันทีขณะลาก
    function canDropQuickCheck(booking, targetDate, targetDow, targetHour) {
        if (!booking) return false;
        if (targetHour === 'lunch' || targetHour === '12') return false;
        if (targetDow >= 6) return false;
        if (targetDate !== booking.booking_date && targetDate < todayStr) return false;
        if (booking.is_fitness) return true;
        if (targetDow !== booking.day_of_week) return false;
        // วันพุธ ฟื้นฟูสุขภาพผู้ป่วยรายเก่า เปิดเฉพาะช่วงเช้า (9, 10, 11)
        if (booking.service_id === 4 && Number(targetHour) >= 13) return false;
        return true;
    }

    async function handleDropAttempt(bookingId, targetDate, targetHour) {
        clearFeedback();
        const formData = new URLSearchParams({
            csrf_token: csrfToken,
            action: 'validate_move',
            booking_id: String(bookingId),
            target_date: targetDate,
            target_hour: String(targetHour),
        });

        try {
            const res = await fetch(apiCalUrl, { method: 'POST', body: formData });
            const data = await res.json();
            if (!data.ok || !data.valid) {
                showFeedback('error', data.message || 'ไม่สามารถย้ายรายการนัดหมายไปยังตำแหน่งนี้ได้');
                return;
            }

            const p = data.preview;
            pendingMove = { bookingId, targetDate, targetHour };
            document.getElementById('mvPatientService').textContent = `${p.patient_name} — ${p.service_name}`;
            document.getElementById('mvBookingCode').textContent = `รหัสคิว: ${p.booking_code}`;
            document.getElementById('mvOldSlot').textContent = `${p.old_date_text} เวลา ${p.old_time_slot}`;
            document.getElementById('mvNewSlot').textContent = `${p.new_date_text} เวลา ${p.new_time_slot}`;
            document.getElementById('mvCapacityInfo').textContent = `คงเหลือว่างก่อนย้าย: ${p.slot_remaining}/${p.slot_capacity} ที่`;
            moveConfirmModal.show();
        } catch (err) {
            showFeedback('error', 'เกิดข้อผิดพลาดในการตรวจสอบเงื่อนไขการย้ายนัดหมาย');
        }
    }

    document.getElementById('mvConfirmBtn').addEventListener('click', async () => {
        if (!pendingMove) return;
        const btn = document.getElementById('mvConfirmBtn');
        btn.disabled = true;
        try {
            const formData = new URLSearchParams({
                csrf_token: csrfToken,
                action: 'move_booking',
                booking_id: String(pendingMove.bookingId),
                target_date: pendingMove.targetDate,
                target_hour: String(pendingMove.targetHour),
            });
            const res = await fetch(apiCalUrl, { method: 'POST', body: formData });
            const data = await res.json();
            moveConfirmModal.hide();
            if (data.ok) {
                showFeedback('success', data.message || 'ย้ายรายการนัดหมายเรียบร้อยแล้ว');
                await loadCalendar();
            } else {
                showFeedback('error', data.message || 'ไม่สามารถบันทึกการย้ายได้');
            }
        } catch (err) {
            moveConfirmModal.hide();
            showFeedback('error', 'เกิดข้อผิดพลาดในการบันทึกการย้ายนัดหมาย');
        } finally {
            btn.disabled = false;
            pendingMove = null;
        }
    });

    async function loadCalendar() {
        gridWrapper.innerHTML = '<div class="p-4"><div class="skeleton-box mb-2"></div><div class="skeleton-box"></div></div>';
        const params = new URLSearchParams({
            view: currentView,
            date: currentDate,
            service_id: serviceFilter.value || '0',
            q: searchInput.value.trim(),
        });

        try {
            const res = await fetch(`${apiCalUrl}?${params.toString()}`);
            const data = await res.json();
            if (!data.ok) {
                gridWrapper.innerHTML = `<div class="p-4 text-danger small">${escHtml(data.message || 'ไม่สามารถโหลดปฏิทินได้')}</div>`;
                return;
            }

            const viewPrefix = currentView === 'day'
                ? 'ตารางรายวัน: '
                : (currentView === '2weeks' ? 'ตาราง 2 สัปดาห์: ' : 'ตารางรายสัปดาห์: ');
            rangeLabel.textContent = viewPrefix + data.range_label;

            document.getElementById('sumConfirmed').textContent = data.summary.confirmed;
            document.getElementById('sumWaiting').textContent = data.summary.waiting;
            document.getElementById('sumInProgress').textContent = data.summary.in_progress;
            document.getElementById('sumCompleted').textContent = data.summary.completed;
            document.getElementById('sumCancelled').textContent = data.summary.cancelled;

            bookingMap = {};
            const cellIndex = {};
            const colCounts = {};

            data.weeks.forEach(wk => {
                wk.columns.forEach(c => {
                    cellIndex[c.date] = {};
                    colCounts[c.date] = 0;
                });
            });

            data.bookings.forEach(b => {
                bookingMap[b.id] = b;
                const h = [9, 10, 11, 13, 14, 15].includes(b.start_hour) ? String(b.start_hour) : 'other';
                if (!cellIndex[b.booking_date]) cellIndex[b.booking_date] = {};
                if (!cellIndex[b.booking_date][h]) cellIndex[b.booking_date][h] = [];
                cellIndex[b.booking_date][h].push(b);
                if (b.status !== 'cancelled') {
                    colCounts[b.booking_date] = (colCounts[b.booking_date] || 0) + 1;
                }
            });

            let html = '';
            data.weeks.forEach((wk, wkIdx) => {
                if (data.weeks.length > 1) {
                    html += `<div class="cal-week-divider">${escHtml(wk.label)}</div>`;
                }
                html += `<table class="booking-calendar-table ${currentView === 'day' ? 'min-w-0' : ''}">`;
                html += '<thead><tr><th class="time-col-head">ช่วงเวลา</th>';
                wk.columns.forEach(col => {
                    const cnt = colCounts[col.date] || 0;
                    html += `<th class="${col.is_today ? 'is-today' : ''}">
                        <div>${escHtml(col.day_name)}</div>
                        <div class="small fw-normal opacity-90 font-mono">${escHtml(col.short_date)}</div>
                        <span class="badge bg-gold text-navy mt-1 font-mono">${cnt} นัด</span>
                    </th>`;
                });
                html += '</tr></thead><tbody>';

                data.time_rows.forEach(row => {
                    if (row.is_lunch) {
                        html += `<tr class="lunch-row" data-hour="lunch"><td colspan="${wk.columns.length + 1}"><i class="bi bi-cup-hot me-1"></i>พักกลางวัน (${escHtml(row.label)}) — ห้ามวางนัดหมาย</td></tr>`;
                        return;
                    }
                    html += `<tr><td class="time-col-cell">
                        <div class="text-nowrap">${escHtml(row.label)}</div>
                        ${row.sub ? `<div class="fw-normal text-muted text-wrap" style="font-size:0.68rem;">${escHtml(row.sub)}</div>` : ''}
                    </td>`;

                    wk.columns.forEach(col => {
                        const list = (cellIndex[col.date] && cellIndex[col.date][row.key]) ? cellIndex[col.date][row.key] : [];
                        const cls = [
                            'slot-cell',
                            col.is_today ? 'is-today-col' : '',
                            col.is_weekend ? 'is-weekend-col' : '',
                        ].join(' ');

                        html += `<td class="${cls}" data-date="${escHtml(col.date)}" data-dow="${col.day_of_week}" data-hour="${escHtml(row.key)}">`;
                        if (list.length > 0) {
                            html += `<div class="cal-slot-header">
                                <span class="badge bg-navy-soft text-navy font-mono">${list.length} รายการ</span>
                            </div><div class="cal-events-stack">`;
                            list.forEach(b => {
                                const canDrag = calCanEdit && !['completed', 'cancelled'].includes(b.status);
                                html += `<div role="button" tabindex="0"
                                        class="cal-event-card status-${escHtml(b.status)} ${canDrag ? 'is-draggable' : ''}"
                                        draggable="${canDrag ? 'true' : 'false'}"
                                        title="${canDrag ? 'คลิกเพื่อดูรายละเอียด หรือลากเพื่อย้ายเวลา/สัปดาห์' : 'คลิกเพื่อดูรายละเอียด'}"
                                        data-booking-id="${b.id}">
                                    <div class="d-flex justify-content-between align-items-start gap-1">
                                        <div class="cal-event-patient">${escHtml(b.patient_name)}</div>
                                        ${canDrag ? '<i class="bi bi-grip-vertical text-muted small"></i>' : ''}
                                    </div>
                                    <div class="cal-event-service">${escHtml(b.service_name)}</div>
                                    <div class="cal-event-meta">
                                        <span class="font-mono text-secondary text-nowrap"><i class="bi bi-clock me-1"></i>${escHtml(b.time_slot)}</span>
                                        <span class="badge ${statusBadgeClass(b.status)}">${escHtml(b.status_label)}</span>
                                    </div>
                                </div>`;
                            });
                            html += '</div>';
                        } else {
                            html += '<div class="text-center text-muted small py-2 opacity-50">-</div>';
                        }
                        html += '</td>';
                    });
                    html += '</tr>';
                });

                html += '</tbody></table>';
            });

            gridWrapper.innerHTML = html;

            // Click & Drag Events (ใช้ div[draggable="true"] เพื่อให้เบราว์เซอร์ลากได้ 100%)
            gridWrapper.querySelectorAll('.cal-event-card').forEach(card => {
                card.addEventListener('click', () => {
                    if (isDraggingNow) return;
                    openDetailModal(Number(card.dataset.bookingId));
                });

                if (card.getAttribute('draggable') === 'true') {
                    card.addEventListener('dragstart', (e) => {
                        isDraggingNow = true;
                        draggedBooking = bookingMap[Number(card.dataset.bookingId)] || null;
                        card.classList.add('is-dragging');
                        crossWeekBar.classList.add('is-active');
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', String(card.dataset.bookingId));
                    });

                    card.addEventListener('dragend', () => {
                        card.classList.remove('is-dragging');
                        crossWeekBar.classList.remove('is-active');
                        gridWrapper.querySelectorAll('.drop-valid-hover, .drop-invalid-hover').forEach(el => {
                            el.classList.remove('drop-valid-hover', 'drop-invalid-hover');
                        });
                        draggedBooking = null;
                        setTimeout(() => { isDraggingNow = false; }, 120);
                    });
                }
            });

            // Drop Targets: อนุญาต dropEffect = 'move' เสมอเพื่อให้ event drop ทำงานและแสดงเหตุผลจากระบบเมื่อไม่ผ่านเงื่อนไข
            gridWrapper.querySelectorAll('td.slot-cell').forEach(cell => {
                cell.addEventListener('dragenter', (e) => {
                    e.preventDefault();
                });

                cell.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';
                    if (!draggedBooking) return;
                    const tDate = cell.dataset.date;
                    const tDow = Number(cell.dataset.dow);
                    const tHour = cell.dataset.hour;
                    const ok = canDropQuickCheck(draggedBooking, tDate, tDow, tHour);
                    cell.classList.toggle('drop-valid-hover', ok);
                    cell.classList.toggle('drop-invalid-hover', !ok);
                });

                cell.addEventListener('dragleave', () => {
                    cell.classList.remove('drop-valid-hover', 'drop-invalid-hover');
                });

                cell.addEventListener('drop', (e) => {
                    e.preventDefault();
                    cell.classList.remove('drop-valid-hover', 'drop-invalid-hover');
                    const bId = Number(e.dataTransfer.getData('text/plain') || (draggedBooking && draggedBooking.id));
                    if (!bId) return;
                    handleDropAttempt(bId, cell.dataset.date, cell.dataset.hour);
                });
            });

            // Drop Target on Lunch Row (แจ้งเตือนชัดเจนว่าห้ามวางช่วงพักกลางวัน)
            gridWrapper.querySelectorAll('tr.lunch-row').forEach(lRow => {
                lRow.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';
                    lRow.classList.add('drop-invalid-hover');
                });
                lRow.addEventListener('dragleave', () => {
                    lRow.classList.remove('drop-invalid-hover');
                });
                lRow.addEventListener('drop', (e) => {
                    e.preventDefault();
                    lRow.classList.remove('drop-invalid-hover');
                    const bId = Number(e.dataTransfer.getData('text/plain') || (draggedBooking && draggedBooking.id));
                    if (!bId) return;
                    const bk = bookingMap[bId];
                    handleDropAttempt(bId, bk ? bk.booking_date : currentDate, 'lunch');
                });
            });
        } catch (err) {
            gridWrapper.innerHTML = '<div class="p-4 text-danger small">เกิดข้อผิดพลาดในการโหลดข้อมูลปฏิทิน</div>';
        }
    }

    // Cross-week Quick Drop Zones (-7 วัน / +7 วัน)
    crossWeekBar.querySelectorAll('.cal-crossweek-zone').forEach(zone => {
        zone.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            zone.classList.add('drop-valid-hover');
        });
        zone.addEventListener('dragleave', () => {
            zone.classList.remove('drop-valid-hover');
        });
        zone.addEventListener('drop', (e) => {
            e.preventDefault();
            zone.classList.remove('drop-valid-hover');
            crossWeekBar.classList.remove('is-active');
            const bId = Number(e.dataTransfer.getData('text/plain') || (draggedBooking && draggedBooking.id));
            const bk = bookingMap[bId];
            if (!bk) return;
            const shift = Number(zone.dataset.weekShift);
            const targetDate = shiftDate(bk.booking_date, shift);
            handleDropAttempt(bId, targetDate, 'same_time');
        });
    });

    function openDetailModal(id) {
        const b = bookingMap[id];
        if (!b) return;
        activeBookingId = id;
        document.getElementById('cmCode').textContent = b.booking_code;
        document.getElementById('cmPatientName').textContent = b.patient_name;
        document.getElementById('cmPatientMeta').textContent = (b.patient_age ? `อายุ ${b.patient_age} ปี | ` : '') + `โทร ${b.patient_phone}`;
        document.getElementById('cmPatientDisease').textContent = b.patient_disease ? `โรคประจำตัว: ${b.patient_disease}` : 'โรคประจำตัว: ไม่ระบุ';
        document.getElementById('cmServiceName').textContent = b.service_name;
        document.getElementById('cmCategory').textContent = b.category;
        document.getElementById('cmDate').textContent = b.thai_date;
        document.getElementById('cmTime').textContent = b.time_slot;
        document.getElementById('cmQueue').textContent = `คิวที่ #${b.queue_number}`;
        const stBadge = document.getElementById('cmStatusBadge');
        stBadge.className = 'badge ' + statusBadgeClass(b.status);
        stBadge.textContent = b.status_label;
        document.getElementById('cmStatusSelect').value = b.status;

        const scRow = document.getElementById('cmScreeningRow');
        if (b.screening_label) {
            scRow.innerHTML = `<strong>คัดกรองสุขภาพ:</strong> <span class="badge bg-gold-soft text-gold-dark">${escHtml(b.screening_label)}</span>` +
                (b.blood_pressure ? ` <span class="font-mono text-secondary ms-1">(BP ${escHtml(b.blood_pressure)}, T ${escHtml(b.temperature)}°C)</span>` : '');
        } else if (b.requires_screening) {
            scRow.innerHTML = '<strong>คัดกรองสุขภาพ:</strong> <span class="badge bg-gold-soft text-gold-dark">รอเจ้าหน้าที่คัดกรอง</span>';
        } else {
            scRow.innerHTML = '';
        }

        document.getElementById('cmNotes').textContent = b.notes || (b.cancel_reason ? `เหตุผลที่ยกเลิก: ${b.cancel_reason}` : '-');
        document.getElementById('cmPatientHistLink').href = baseStaffPatient + b.patient_id;
        document.getElementById('cmScreenLink').href = baseStaffScreen + b.id;
        document.getElementById('cmRecordLink').href = baseStaffRecord + b.id;
        detailModal.show();
    }

    document.getElementById('cmSaveStatusBtn').addEventListener('click', async () => {
        if (!activeBookingId) return;
        const newStatus = document.getElementById('cmStatusSelect').value;
        const formData = new URLSearchParams({
            csrf_token: csrfToken,
            action: 'update_status',
            booking_id: String(activeBookingId),
            status: newStatus,
        });
        const res = await fetch(apiCalUrl, { method: 'POST', body: formData });
        const data = await res.json();
        if (data.ok) {
            detailModal.hide();
            loadCalendar();
        } else {
            alert(data.message || 'ไม่สามารถอัปเดตสถานะได้');
        }
    });

    document.querySelectorAll('.cal-view-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            currentView = btn.dataset.view;
            document.querySelectorAll('.cal-view-btn').forEach(el => el.classList.toggle('active', el === btn));
            loadCalendar();
        });
    });

    document.getElementById('calPrevBtn').addEventListener('click', () => {
        const step = currentView === 'day' ? -1 : (currentView === '2weeks' ? -14 : -7);
        currentDate = shiftDate(currentDate, step);
        dateInput.value = currentDate;
        loadCalendar();
    });

    document.getElementById('calNextBtn').addEventListener('click', () => {
        const step = currentView === 'day' ? 1 : (currentView === '2weeks' ? 14 : 7);
        currentDate = shiftDate(currentDate, step);
        dateInput.value = currentDate;
        loadCalendar();
    });

    document.getElementById('calTodayBtn').addEventListener('click', () => {
        currentDate = new Date().toISOString().slice(0, 10);
        dateInput.value = currentDate;
        loadCalendar();
    });

    dateInput.addEventListener('change', () => {
        if (dateInput.value) {
            currentDate = dateInput.value;
            loadCalendar();
        }
    });

    serviceFilter.addEventListener('change', loadCalendar);
    searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadCalendar, 250);
    });

    document.getElementById('calResetBtn').addEventListener('click', () => {
        serviceFilter.value = '0';
        searchInput.value = '';
        currentDate = todayStr;
        dateInput.value = currentDate;
        clearFeedback();
        loadCalendar();
    });

    // ย่อ/เปิดปิดการมองเห็นปฏิทินตารางนัดหมาย พร้อมจดจำสถานะตามหน้าเว็บ
    const calCollapseEl = document.getElementById('calCollapseBody');
    const calHeaderRow = document.getElementById('calHeaderRow');
    const calToggleBtn = document.getElementById('calToggleCollapseBtn');
    const calToggleIcon = document.getElementById('calToggleCollapseIcon');
    const calToggleText = document.getElementById('calToggleCollapseText');
    const calCollapseKey = 'sk_booking_cal_collapsed:' + window.location.pathname;

    function syncCalToggleUi(isOpen) {
        if (calToggleIcon) {
            calToggleIcon.classList.toggle('bi-chevron-up', isOpen);
            calToggleIcon.classList.toggle('bi-chevron-down', !isOpen);
        }
        if (calToggleText) {
            calToggleText.textContent = isOpen ? 'ย่อปฏิทิน' : 'แสดงปฏิทิน';
        }
        if (calToggleBtn) {
            calToggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }
        if (calHeaderRow) {
            calHeaderRow.classList.toggle('mb-3', isOpen);
            calHeaderRow.classList.toggle('mb-0', !isOpen);
        }
    }

    if (calCollapseEl) {
        try {
            if (localStorage.getItem(calCollapseKey) === '1') {
                calCollapseEl.classList.remove('show');
                syncCalToggleUi(false);
            } else {
                syncCalToggleUi(true);
            }
        } catch (e) {
            syncCalToggleUi(calCollapseEl.classList.contains('show'));
        }

        calCollapseEl.addEventListener('show.bs.collapse', () => {
            syncCalToggleUi(true);
        });
        calCollapseEl.addEventListener('shown.bs.collapse', () => {
            syncCalToggleUi(true);
            try { localStorage.setItem(calCollapseKey, '0'); } catch (e) {}
        });
        calCollapseEl.addEventListener('hide.bs.collapse', () => {
            syncCalToggleUi(false);
        });
        calCollapseEl.addEventListener('hidden.bs.collapse', () => {
            syncCalToggleUi(false);
            try { localStorage.setItem(calCollapseKey, '1'); } catch (e) {}
        });
    }

    window.skReloadCalendar = loadCalendar;
    loadCalendar();
});
</script>
