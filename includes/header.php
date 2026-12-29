<?php
require_once __DIR__ . '/../config/helpers.php';

$pdo = getPDO();
autoCancelNoShowBookings($pdo);
lineMaybeRunScheduledReminders($pdo);
$siteSettings = getSiteSettings($pdo);
$pageTitle = $pageTitle ?? $siteSettings['app_full_title'];
$user = currentUser();
$unreadCount = $user ? unreadNotificationCount($pdo, (int)$user['id']) : 0;
$userBookingUpdateAlerts = ($user && $user['role'] === 'user')
    ? getUnreadBookingUpdateAlerts($pdo, (int)$user['id'])
    : ['count' => 0, 'booking_ids' => [], 'items' => []];
$userBookingUpdateCount = (int)$userBookingUpdateAlerts['count'];
$isStaffAdminRole = $user && in_array($user['role'], ['staff', 'admin'], true);
$staffAlerts = $isStaffAdminRole
    ? getStaffIncomingAlerts($pdo, (int)$user['id'], (string)$user['role'])
    : ['new_bookings' => 0, 'new_patients' => 0, 'new_admin_users' => 0, 'pending_screenings' => 0, 'unread_chats' => 0, 'auto_cancelled_today_count' => 0];
$unreadStaffChats = (int)$staffAlerts['unread_chats'];
$newBookingsAlert = (int)$staffAlerts['new_bookings'];
$newPatientsAlert = (int)$staffAlerts['new_patients'];
$newAdminUsersAlert = (int)$staffAlerts['new_admin_users'];
$overdueCloseAlert = (int)($staffAlerts['overdue_close_count'] ?? 0);
$autoCancelledTodayAlert = (int)($staffAlerts['auto_cancelled_today_count'] ?? 0);
$queueMenuAlertTotal = $newBookingsAlert + $overdueCloseAlert;
$staffTotalAlertCount = $newBookingsAlert + $newPatientsAlert + $unreadStaffChats + $overdueCloseAlert + ($user && $user['role'] === 'admin' ? $newAdminUsersAlert : 0);
$recentNotifs = [];
if ($user) {
    $nStmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 8');
    $nStmt->execute([(int)$user['id']]);
    $recentNotifs = $nStmt->fetchAll();
}
$currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$flash = getFlash();
$customLogoUrl = siteLogoUrl($pdo, $siteSettings['logo_path'] ?? null);
$hasCustomLogo = $customLogoUrl !== null;
$currentUserAvatarUrl = $user ? userAvatarUrl($pdo, $user) : '';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0B2D5C">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= e($siteSettings['app_name']) ?>">
    <link rel="manifest" href="<?= e(baseUrl('manifest.webmanifest')) ?>">
    <link rel="apple-touch-icon" href="<?= e(baseUrl('assets/img/icon-192.png')) ?>">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= e(baseUrl('assets/img/icon-192.png')) ?>">
    <title><?= e($pageTitle) ?> | <?= e($siteSettings['app_full_title']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Prompt:wght@300;400;500;600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(baseUrl('assets/css/style.css')) ?>?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">
    <script>
        (function () {
            try {
                var lv = localStorage.getItem('sk_font_level');
                if (lv === null && localStorage.getItem('sk_large_text') === '1') lv = '1';
                var n = Math.max(0, Math.min(3, parseInt(lv || '0', 10) || 0));
                if (n > 0) document.documentElement.classList.add('font-level-' + n);
            } catch (e) {}
        })();
    </script>
</head>
<body<?= !empty($bodyClass) ? ' class="' . e((string)$bodyClass) . '"' : '' ?>>
<nav class="navbar navbar-expand-lg navbar-dark navbar-sk sticky-top no-print">
    <div class="sk-inner-container d-flex flex-wrap align-items-center justify-content-between py-1">
        <div class="d-flex align-items-center gap-2 me-auto me-lg-3">
            <a class="navbar-brand d-flex align-items-center gap-2 fw-semibold me-0" href="<?= e(baseUrl('index.php')) ?>">
                <?php if ($hasCustomLogo): ?>
                    <img src="<?= e($customLogoUrl) ?>" alt="โลโก้ <?= e($siteSettings['app_name']) ?>" class="brand-logo-img">
                <?php else: ?>
                    <span class="bg-gold rounded-3 p-2 d-inline-flex align-items-center justify-content-center" style="width:40px;height:40px;">
                        <i class="bi bi-heart-pulse-fill fs-5 text-navy"></i>
                    </span>
                <?php endif; ?>
                <span class="d-flex flex-column lh-sm">
                    <span class="brand-title-text"><?= e($siteSettings['app_name']) ?></span>
                    <small class="fw-normal opacity-75 brand-subtitle-text"><?= e($siteSettings['app_subtitle']) ?></small>
                </span>
            </a>
            <?php if ($user && in_array($user['role'], ['admin', 'staff'], true)): ?>
                <a href="<?= e(baseUrl('admin/site_settings.php')) ?>"
                   class="btn btn-sm btn-nav-outline py-1 px-2 ms-1 <?= str_contains($currentScript, '/admin/site_settings.php') ? 'active' : '' ?>"
                   title="ปรับแต่งโลโก้และชื่อเว็บแอปพลิเคชัน"
                   style="white-space:nowrap;">
                    <i class="bi bi-palette me-1"></i>โลโก้/ชื่อเว็บ
                </a>
            <?php endif; ?>
        </div>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-label="สลับเมนูนำทาง">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-1">
                <li class="nav-item">
                    <a class="nav-link <?= str_ends_with($currentScript, '/index.php') ? 'active' : '' ?>" href="<?= e(baseUrl('index.php')) ?>">
                        <i class="bi bi-house-door me-1"></i>หน้าแรก
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= str_ends_with($currentScript, '/services.php') ? 'active' : '' ?>" href="<?= e(baseUrl('services.php')) ?>">
                        <i class="bi bi-grid me-1"></i>บริการและตารางเวลา
                    </a>
                </li>

                <?php if ($user && $user['role'] === 'user'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/user/book.php') ? 'active' : '' ?>" href="<?= e(baseUrl('user/book.php')) ?>">
                            <i class="bi bi-calendar-plus me-1"></i>จองคิวบริการ
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/user/bookings.php') ? 'active' : '' ?>" href="<?= e(baseUrl('user/bookings.php')) ?>">
                            <i class="bi bi-ticket-perforated me-1"></i>การจองของฉัน
                            <span class="sk-nav-alert-badge js-user-booking-updates <?= $userBookingUpdateCount > 0 ? '' : 'd-none' ?>" title="เจ้าหน้าที่อัปเดตสถานะการจองของท่านแล้ว"><?= $userBookingUpdateCount ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/user/history.php') ? 'active' : '' ?>" href="<?= e(baseUrl('user/history.php')) ?>">
                            <i class="bi bi-clock-history me-1"></i>ประวัติ/นัดหมาย
                        </a>
                    </li>
                <?php elseif ($user && $user['role'] === 'staff'): ?>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/staff/dashboard.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/dashboard.php')) ?>">
                            <i class="bi bi-clipboard2-pulse me-1"></i>จัดการคิวบริการ
                            <span class="sk-nav-alert-badge js-alert-queue-total <?= $queueMenuAlertTotal > 0 ? '' : 'd-none' ?>" title="มีคิวใหม่หรือคิวเลยเวลาที่ยังไม่ปิดงาน"><?= $queueMenuAlertTotal ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/staff/patients.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/patients.php')) ?>">
                            <i class="bi bi-people me-1"></i>ผู้รับบริการ
                            <span class="sk-nav-alert-badge js-alert-patients <?= $newPatientsAlert > 0 ? '' : 'd-none' ?>" title="มีผู้รับบริการลงทะเบียนใหม่"><?= $newPatientsAlert ?></span>
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isReportMenuActive = str_contains($currentScript, '/staff/reports.php') || str_contains($currentScript, '/staff/daily_attendance.php') || str_contains($currentScript, '/staff/monthly_attendance.php') || str_contains($currentScript, '/staff/satisfaction_survey.php') || str_contains($currentScript, '/staff/system_dashboard.php'); ?>
                        <a class="nav-link dropdown-toggle d-inline-flex align-items-center gap-1 <?= $isReportMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-file-earmark-text me-1"></i>ออกรายงาน
                            <span class="sk-nav-alert-badge js-alert-data-menu <?= $newBookingsAlert > 0 ? '' : 'd-none' ?>" title="มีข้อมูลใหม่รอตรวจสอบ"><?= $newBookingsAlert ?></span>
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/reports.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/reports.php')) ?>">
                                    <i class="bi bi-file-earmark-text me-2 text-navy"></i>รายงานบันทึกข้อความ
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/daily_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/daily_attendance.php')) ?>">
                                    <i class="bi bi-calendar-day me-2 text-navy"></i>แบบตารางผู้เข้ารับบริการรายวัน
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/monthly_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/monthly_attendance.php')) ?>">
                                    <i class="bi bi-table me-2 text-navy"></i>แบบตารางผู้เข้ารับบริการรายเดือน
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/satisfaction_survey.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/satisfaction_survey.php')) ?>">
                                    <i class="bi bi-qr-code me-2 text-navy"></i>แบบประเมินความพึงพอใจ
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item py-2 d-flex justify-content-between align-items-center <?= str_contains($currentScript, '/staff/system_dashboard.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/system_dashboard.php')) ?>">
                                    <span><i class="bi bi-speedometer2 me-2 text-navy"></i>แดชบอร์ดของระบบ</span>
                                    <span class="sk-nav-alert-badge js-alert-bookings <?= $newBookingsAlert > 0 ? '' : 'd-none' ?>"><?= $newBookingsAlert ?></span>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isDataMenuActive = str_contains($currentScript, '/admin/services.php') || str_contains($currentScript, '/admin/schedules.php') || str_contains($currentScript, '/admin/auto_cancel_settings.php'); ?>
                        <a class="nav-link dropdown-toggle <?= $isDataMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-folder2-open me-1"></i>จัดการข้อมูล
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/services.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/services.php')) ?>">
                                    <i class="bi bi-list-check me-2 text-navy"></i>จัดการบริการ
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/schedules.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/schedules.php')) ?>">
                                    <i class="bi bi-calendar-week me-2 text-navy"></i>จัดการตารางเวลา
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/auto_cancel_settings.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/auto_cancel_settings.php')) ?>">
                                    <i class="bi bi-clock-history me-2 text-navy"></i>ตั้งค่าการยกเลิกคิวอัตโนมัติ
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php elseif ($user && $user['role'] === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/admin/dashboard.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/dashboard.php')) ?>">
                            <i class="bi bi-speedometer2 me-1"></i>แดชบอร์ด
                            <span class="sk-nav-alert-badge js-alert-queue-total <?= $queueMenuAlertTotal > 0 ? '' : 'd-none' ?>" title="มีรายการจองใหม่หรือคิวเลยเวลา"><?= $queueMenuAlertTotal ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/admin/users.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/users.php')) ?>">
                            <i class="bi bi-person-gear me-1"></i>ผู้ใช้/เจ้าหน้าที่
                            <span class="sk-nav-alert-badge js-alert-admin-users <?= $newAdminUsersAlert > 0 ? '' : 'd-none' ?>" title="มีบัญชีผู้ใช้งานใหม่"><?= $newAdminUsersAlert ?></span>
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isReportMenuActive = str_contains($currentScript, '/staff/reports.php') || str_contains($currentScript, '/staff/daily_attendance.php') || str_contains($currentScript, '/staff/monthly_attendance.php') || str_contains($currentScript, '/staff/satisfaction_survey.php'); ?>
                        <a class="nav-link dropdown-toggle <?= $isReportMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-file-earmark-text me-1"></i>ออกรายงาน
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/reports.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/reports.php')) ?>">
                                    <i class="bi bi-file-earmark-text me-2 text-navy"></i>รายงานบันทึกข้อความ
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/daily_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/daily_attendance.php')) ?>">
                                    <i class="bi bi-calendar-day me-2 text-navy"></i>แบบตารางผู้เข้ารับบริการรายวัน
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/monthly_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/monthly_attendance.php')) ?>">
                                    <i class="bi bi-table me-2 text-navy"></i>แบบตารางผู้เข้ารับบริการรายเดือน
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/satisfaction_survey.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/satisfaction_survey.php')) ?>">
                                    <i class="bi bi-qr-code me-2 text-navy"></i>แบบประเมินความพึงพอใจ
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isDataMenuActive = str_contains($currentScript, '/admin/services.php') || str_contains($currentScript, '/admin/schedules.php') || str_contains($currentScript, '/admin/auto_cancel_settings.php') || str_contains($currentScript, '/admin/line_settings.php'); ?>
                        <a class="nav-link dropdown-toggle <?= $isDataMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-folder2-open me-1"></i>จัดการข้อมูล
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/services.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/services.php')) ?>">
                                    <i class="bi bi-list-check me-2 text-navy"></i>จัดการบริการ
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/schedules.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/schedules.php')) ?>">
                                    <i class="bi bi-calendar-week me-2 text-navy"></i>จัดการตารางเวลา
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/auto_cancel_settings.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/auto_cancel_settings.php')) ?>">
                                    <i class="bi bi-clock-history me-2 text-navy"></i>ตั้งค่าการยกเลิกคิวอัตโนมัติ
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/line_settings.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/line_settings.php')) ?>">
                                    <i class="bi bi-chat-dots me-2 text-success"></i>แจ้งเตือน LINE (Admin)
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php elseif ($user && $user['role'] === 'executive'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentScript, '/executive/dashboard.php') ? 'active' : '' ?>" href="<?= e(baseUrl('executive/dashboard.php')) ?>">
                            <i class="bi bi-graph-up-arrow me-1"></i>ภาพรวมผู้บริหาร
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isReportMenuActive = str_contains($currentScript, '/staff/reports.php') || str_contains($currentScript, '/staff/daily_attendance.php') || str_contains($currentScript, '/staff/monthly_attendance.php') || str_contains($currentScript, '/staff/satisfaction_survey.php'); ?>
                        <a class="nav-link dropdown-toggle <?= $isReportMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-file-earmark-text me-1"></i>ออกรายงาน
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/reports.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/reports.php')) ?>">
                                    <i class="bi bi-printer me-2 text-navy"></i>รายงานบันทึกข้อความ
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/daily_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/daily_attendance.php')) ?>">
                                    <i class="bi bi-calendar-day me-2 text-navy"></i>แบบตารางผู้เข้ารับบริการรายวัน
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/monthly_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/monthly_attendance.php')) ?>">
                                    <i class="bi bi-table me-2 text-navy"></i>แบบตารางผู้เข้ารับบริการรายเดือน
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/satisfaction_survey.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/satisfaction_survey.php')) ?>">
                                    <i class="bi bi-qr-code me-2 text-navy"></i>แบบประเมินความพึงพอใจ
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center gap-2 flex-wrap pt-2 pt-lg-0">
                <div class="dropdown sk-font-controls">
                    <button type="button" id="toggleLargeText" class="btn btn-sm btn-nav-outline dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="ปรับขนาดตัวอักษร (ปกติ / ใหญ่ / ใหญ่มาก / เต็มจอ)">
                        <i class="bi bi-fonts me-1"></i><span id="fontLevelLabel">ปกติ</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm rounded-3 px-2 py-2">
                        <li class="px-2 pb-1 d-flex justify-content-between align-items-center">
                            <span class="small fw-semibold text-navy">ปรับขนาดตัวอักษร</span>
                            <span id="fontCurrentPercent" class="badge bg-navy-soft text-navy" style="font-size:0.7rem;">ปกติ (100%)</span>
                        </li>
                        <li class="px-2 py-1 mb-1">
                            <div class="sk-font-quick-row">
                                <button type="button" class="btn btn-outline-sk js-font-decrease" title="ลดขนาดตัวอักษร">A− ลด</button>
                                <button type="button" class="btn btn-outline-secondary js-font-reset" title="รีเซ็ตกลับขนาดปกติ">รีเซ็ต</button>
                                <button type="button" class="btn btn-outline-sk js-font-increase" title="เพิ่มขนาดตัวอักษร">A+ เพิ่ม</button>
                            </div>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><a class="dropdown-item rounded-2 py-1 font-level-option" href="#" data-level="0">ปกติ (ค่าเริ่มต้น — 100%)</a></li>
                        <li><a class="dropdown-item rounded-2 py-1 font-level-option" href="#" data-level="1">1. ใหญ่ (112.5%)</a></li>
                        <li><a class="dropdown-item rounded-2 py-1 font-level-option" href="#" data-level="2">2. ใหญ่มาก (125%)</a></li>
                        <li><a class="dropdown-item rounded-2 py-1 font-level-option" href="#" data-level="3">3. เต็มจอ (137.5%)</a></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <a class="dropdown-item rounded-2 py-1 text-danger" href="#" id="fontResetBtn">
                                <i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ตเป็นขนาดปกติ
                            </a>
                        </li>
                    </ul>
                </div>
                <button type="button" class="btn btn-sm btn-nav-outline" data-bs-toggle="modal" data-bs-target="#centerQrModal" title="สแกน QR Code เพื่อเข้าหน้าจองคิว">
                    <i class="bi bi-qr-code"></i>
                </button>

                <?php if ($user): ?>
                    <button type="button" class="btn btn-sm btn-nav-outline position-relative" data-bs-toggle="offcanvas" data-bs-target="#notifOffcanvas" title="การแจ้งเตือน">
                        <i class="bi bi-bell"></i>
                        <?php if ($unreadCount > 0): ?>
                            <span id="notifUnreadBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                <?= $unreadCount ?>
                            </span>
                        <?php endif; ?>
                    </button>

                    <div class="dropdown">
                        <button class="btn btn-sm btn-sk dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown">
                            <img src="<?= e($currentUserAvatarUrl) ?>" alt="โปรไฟล์" class="sk-avatar sk-avatar-nav">
                            <span class="text-truncate" style="max-width:140px;"><?= e($user['full_name']) ?></span>
                            <?php if (in_array($user['role'], ['staff', 'admin'], true)): ?>
                                <span class="sk-nav-alert-badge js-staff-chat-badge <?= $unreadStaffChats > 0 ? '' : 'd-none' ?>"><?= $unreadStaffChats ?></span>
                            <?php endif; ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border rounded-3">
                            <li class="px-3 py-2 border-bottom d-flex align-items-center gap-2">
                                <img src="<?= e($currentUserAvatarUrl) ?>" alt="โปรไฟล์" class="sk-avatar sk-avatar-sm flex-shrink-0">
                                <div class="min-w-0">
                                    <div class="fw-semibold small text-navy text-truncate"><?= e($user['full_name']) ?></div>
                                    <div class="text-muted" style="font-size:0.78rem;"><?= e(roleLabel($user['role'])) ?></div>
                                </div>
                            </li>
                            <li>
                                <a class="dropdown-item py-2" href="<?= e(baseUrl(roleHomePath($user['role']))) ?>">
                                    <i class="bi bi-speedometer2 me-2 text-navy"></i>หน้าหลักของฉัน
                                </a>
                            </li>
                            <?php if (in_array($user['role'], ['staff', 'admin'], true)): ?>
                                <li>
                                    <a class="dropdown-item py-2 d-flex justify-content-between align-items-center <?= str_contains($currentScript, '/staff/messages.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/messages.php')) ?>">
                                        <span><i class="bi bi-chat-dots me-2 text-navy"></i>แชทสอบถาม</span>
                                        <span class="sk-nav-alert-badge js-staff-chat-badge <?= $unreadStaffChats > 0 ? '' : 'd-none' ?>"><?= $unreadStaffChats ?></span>
                                    </a>
                                </li>
                            <?php endif; ?>
                            <li>
                                <a class="dropdown-item py-2" href="<?= e(baseUrl('user/profile.php')) ?>">
                                    <i class="bi bi-person-lines-fill me-2 text-navy"></i>ข้อมูลส่วนตัว / LINE
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item text-danger py-2" href="<?= e(baseUrl('auth/logout.php')) ?>">
                                    <i class="bi bi-box-arrow-right me-2"></i>ออกจากระบบ
                                </a>
                            </li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="<?= e(baseUrl('auth/login.php')) ?>" class="btn btn-sm btn-nav-outline">
                        <i class="bi bi-box-arrow-in-right me-1"></i>เข้าสู่ระบบ
                    </a>
                    <a href="<?= e(baseUrl('auth/register.php')) ?>" class="btn btn-sm btn-sk">
                        สมัครสมาชิก
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<?php if ($user): ?>
<!-- Offcanvas การแจ้งเตือน (Web & LINE Simulation) -->
<div class="offcanvas offcanvas-end no-print" tabindex="-1" id="notifOffcanvas">
    <div class="offcanvas-header border-bottom bg-navy text-white">
        <h5 class="offcanvas-title fw-semibold">
            <i class="bi bi-bell-fill text-gold me-2"></i>การแจ้งเตือน (Web &amp; LINE)
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="ปิด"></button>
    </div>
    <div class="offcanvas-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <small class="text-muted">แจ้งเตือนสถานะคิวและนัดหมายล่าสุด</small>
            <button type="button" id="markAllReadBtn" class="btn btn-sm btn-outline-sk" data-api-url="<?= e(baseUrl('api/notifications.php')) ?>">
                ทำเครื่องหมายว่าอ่านแล้ว
            </button>
        </div>
        <?php if (empty($recentNotifs)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i class="bi bi-bell-slash"></i></div>
                <div class="fw-semibold mb-1">ยังไม่มีการแจ้งเตือน</div>
                <p class="small text-muted mb-0">การอัปเดตคิวและนัดหมายจะแสดงที่นี่</p>
            </div>
        <?php else: ?>
            <div class="list-group list-group-flush">
                <?php foreach ($recentNotifs as $n): ?>
                    <div class="list-group-item px-3 py-3 rounded-3 mb-2 border <?= (int)$n['is_read'] === 0 ? 'notif-item-unread bg-navy-soft' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="badge <?= $n['channel'] === 'line' ? 'bg-green-soft text-green' : 'bg-navy-soft text-navy' ?>">
                                <?= $n['channel'] === 'line' ? '<i class="bi bi-chat-dots me-1"></i>LINE Notify' : '<i class="bi bi-globe me-1"></i>ระบบเว็บ' ?>
                            </span>
                            <small class="text-muted font-mono"><?= e(date('d/m H:i', strtotime($n['created_at']))) ?></small>
                        </div>
                        <div class="fw-semibold small"><?= e($n['title']) ?></div>
                        <div class="small text-secondary mt-1"><?= e($n['message']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Modal QR Code สำหรับสแกนเข้าสู่หน้าจองคิว -->
<div class="modal fade no-print" id="centerQrModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom bg-navy text-white rounded-top-4">
                <h5 class="modal-title fw-semibold">
                    <i class="bi bi-qr-code-scan text-gold me-2"></i>QR Code เข้าใช้งานระบบจองคิว
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body text-center py-4">
                <div id="centerQrBox" class="d-inline-block p-3 bg-white border rounded-4 shadow-sm mb-3"></div>
                <div class="fw-semibold text-navy">ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน</div>
                <div class="small text-muted mb-3">เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย จังหวัดนครราชสีมา</div>
                <div class="input-group input-group-sm">
                    <input type="text" id="centerBookingLinkInput" class="form-control font-mono" readonly>
                    <button class="btn btn-sk" type="button" onclick="navigator.clipboard?.writeText(document.getElementById('centerBookingLinkInput').value)">
                        <i class="bi bi-clipboard me-1"></i>คัดลอกลิงก์
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($flash):
    $flashType = in_array($flash['type'] ?? '', ['success', 'danger', 'warning', 'info'], true) ? $flash['type'] : 'info';
    $flashIcon = match ($flashType) {
        'success' => 'bi-check-circle-fill',
        'danger' => 'bi-exclamation-triangle-fill',
        'warning' => 'bi-exclamation-circle-fill',
        default => 'bi-info-circle-fill',
    };
?>
<div id="skFlashToastWrap" class="sk-flash-toast-wrap no-print" aria-live="polite" aria-atomic="true">
    <div id="skFlashToast" class="sk-flash-toast is-<?= e($flashType) ?>" role="alert">
        <span class="sk-flash-icon" aria-hidden="true">
            <i class="bi <?= e($flashIcon) ?>"></i>
        </span>
        <div class="sk-flash-body"><?= e($flash['message']) ?></div>
        <button type="button" class="btn-close sk-flash-close" id="skFlashCloseBtn" aria-label="ปิด"></button>
        <div class="sk-flash-progress" aria-hidden="true"></div>
    </div>
</div>
<?php endif; ?>

<main class="sk-container <?= !empty($isFullBleedPage) ? 'pt-0 pb-4 pb-md-5' : 'py-4 py-md-5' ?>">
