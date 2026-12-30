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

if (!function_exists('skNavIcon3d')) {
    /**
     * สร้างไอคอนเมนูแบบ 3D SVG คมชัดทุกขนาด (มี gradient และมิติเงาสำหรับทั้งแถบเมนูและ Dropdown)
     */
    function skNavIcon3d(string $name, string $variant = 'nav'): string
    {
        static $seq = 0;
        $seq++;
        $p = 'sk3d_' . $seq . '_';
        $cls = $variant === 'dd' ? 'sk-dd-3d-icon' : 'sk-nav-3d-icon';

        $inner = match ($name) {
            'home' => <<<SVG
<defs>
  <linearGradient id="{$p}roof" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FDE047"/><stop offset="100%" stop-color="#D97706"/></linearGradient>
  <linearGradient id="{$p}wall" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#CBD5E1"/></linearGradient>
  <linearGradient id="{$p}door" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#3B82F6"/><stop offset="100%" stop-color="#1D4ED8"/></linearGradient>
</defs>
<path d="M6 15.5V26.5C6 27.6 6.9 28.5 8 28.5H24C25.1 28.5 26 27.6 26 26.5V15.5L16 7.5L6 15.5Z" fill="#94A3B8" transform="translate(0 1.2)"/>
<path d="M6 15V26C6 27.1 6.9 28 8 28H24C25.1 28 26 27.1 26 26V15L16 7L6 15Z" fill="url(#{$p}wall)"/>
<rect x="13" y="18" width="6" height="10" rx="1.6" fill="url(#{$p}door)"/>
<circle cx="17.3" cy="23" r="0.8" fill="#FDE047"/>
<path d="M3 16.2L14.7 5.9C15.4 5.2 16.6 5.2 17.3 5.9L29 16.2C29.6 16.7 29.3 17.8 28.5 18L27 18.2L16 8.5L5 18.2L3.5 18C2.7 17.8 2.4 16.7 3 16.2Z" fill="#B45309" transform="translate(0 0.8)"/>
<path d="M3 15.5L14.7 5.2C15.4 4.5 16.6 4.5 17.3 5.2L29 15.5C29.7 16.1 29.3 17.3 28.3 17.3H26.4L16 8.1L5.6 17.3H3.7C2.7 17.3 2.3 16.1 3 15.5Z" fill="url(#{$p}roof)"/>
SVG,
            'services_grid' => <<<SVG
<defs>
  <linearGradient id="{$p}b1" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#60A5FA"/><stop offset="100%" stop-color="#2563EB"/></linearGradient>
  <linearGradient id="{$p}b2" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FDE047"/><stop offset="100%" stop-color="#D97706"/></linearGradient>
  <linearGradient id="{$p}b3" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#4ADE80"/><stop offset="100%" stop-color="#15803D"/></linearGradient>
  <linearGradient id="{$p}b4" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#A78BFA"/><stop offset="100%" stop-color="#6D28D9"/></linearGradient>
</defs>
<rect x="4" y="5.2" width="11" height="11" rx="3.2" fill="#1E3A8A"/>
<rect x="17" y="5.2" width="11" height="11" rx="3.2" fill="#92400E"/>
<rect x="4" y="18.2" width="11" height="11" rx="3.2" fill="#14532D"/>
<rect x="17" y="18.2" width="11" height="11" rx="3.2" fill="#4C1D95"/>
<rect x="4" y="4" width="11" height="11" rx="3.2" fill="url(#{$p}b1)"/>
<rect x="17" y="4" width="11" height="11" rx="3.2" fill="url(#{$p}b2)"/>
<rect x="4" y="17" width="11" height="11" rx="3.2" fill="url(#{$p}b3)"/>
<rect x="17" y="17" width="11" height="11" rx="3.2" fill="url(#{$p}b4)"/>
<path d="M6.2 6.2H12.8M19.2 6.2H25.8M6.2 19.2H12.8M19.2 19.2H25.8" stroke="rgba(255,255,255,0.45)" stroke-width="1.2" stroke-linecap="round"/>
SVG,
            'calendar_plus' => <<<SVG
<defs>
  <linearGradient id="{$p}cal" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#CBD5E1"/></linearGradient>
  <linearGradient id="{$p}top" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FB7185"/><stop offset="100%" stop-color="#E11D48"/></linearGradient>
  <linearGradient id="{$p}plus" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#4ADE80"/><stop offset="100%" stop-color="#15803D"/></linearGradient>
</defs>
<rect x="4" y="7.5" width="22" height="21" rx="4" fill="#94A3B8"/>
<rect x="4" y="6" width="22" height="21" rx="4" fill="url(#{$p}cal)"/>
<path d="M4 10C4 7.8 5.8 6 8 6H22C24.2 6 26 7.8 26 10V12.5H4V10Z" fill="url(#{$p}top)"/>
<rect x="9" y="3.5" width="2.6" height="4.8" rx="1.3" fill="#FDE047"/>
<rect x="18.4" y="3.5" width="2.6" height="4.8" rx="1.3" fill="#FDE047"/>
<rect x="8" y="16" width="6" height="3.2" rx="1" fill="#CBD5E1"/>
<circle cx="22.5" cy="22.5" r="7" fill="#14532D" transform="translate(0 0.8)"/>
<circle cx="22.5" cy="22.5" r="7" fill="url(#{$p}plus)"/>
<path d="M22.5 19V26M19 22.5H26" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round"/>
SVG,
            'ticket' => <<<SVG
<defs>
  <linearGradient id="{$p}tk" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FDE047"/><stop offset="55%" stop-color="#F59E0B"/><stop offset="100%" stop-color="#D97706"/></linearGradient>
</defs>
<path d="M4 9.5C4 8.1 5.1 7 6.5 7H25.5C26.9 7 28 8.1 28 9.5V13C26.5 13 25.4 14.2 25.4 15.8C25.4 17.4 26.5 18.6 28 18.6V22.5C28 23.9 26.9 25 25.5 25H6.5C5.1 25 4 23.9 4 22.5V18.6C5.5 18.6 6.6 17.4 6.6 15.8C6.6 14.2 5.5 13 4 13V9.5Z" fill="#92400E" transform="translate(0 1.4)"/>
<path d="M4 9.5C4 8.1 5.1 7 6.5 7H25.5C26.9 7 28 8.1 28 9.5V13C26.5 13 25.4 14.2 25.4 15.8C25.4 17.4 26.5 18.6 28 18.6V22.5C28 23.9 26.9 25 25.5 25H6.5C5.1 25 4 23.9 4 22.5V18.6C5.5 18.6 6.6 17.4 6.6 15.8C6.6 14.2 5.5 13 4 13V9.5Z" fill="url(#{$p}tk)"/>
<line x1="11.5" y1="8.5" x2="11.5" y2="23.5" stroke="rgba(120,53,15,0.45)" stroke-width="1.5" stroke-dasharray="2.2 2.2"/>
<path d="M15 16L17.6 18.5L22.8 13.3" fill="none" stroke="#FFFFFF" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>
SVG,
            'history_clock', 'auto_cancel_clock' => (static function () use ($p, $name): string {
                $isWarn = $name === 'auto_cancel_clock';
                $rimA = $isWarn ? '#FB923C' : '#38BDF8';
                $rimB = $isWarn ? '#EA580C' : '#0284C7';
                $rimD = $isWarn ? '#9A3412' : '#075985';
                $hand = $isWarn ? '#DC2626' : '#0B2D5C';
                return <<<SVG
<defs>
  <linearGradient id="{$p}rim" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="{$rimA}"/><stop offset="100%" stop-color="{$rimB}"/></linearGradient>
  <linearGradient id="{$p}face" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#E2E8F0"/></linearGradient>
</defs>
<circle cx="16" cy="17.2" r="12" fill="{$rimD}"/>
<circle cx="16" cy="16" r="12" fill="url(#{$p}rim)"/>
<circle cx="16" cy="16" r="9" fill="url(#{$p}face)"/>
<path d="M16 10.5V16.2L20 18.4" fill="none" stroke="{$hand}" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>
<circle cx="16" cy="16" r="1.6" fill="#F59E0B"/>
<path d="M7.5 8.5L5 11.2L8.5 12" fill="none" stroke="#FDE047" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
SVG;
            })(),
            'queue_clipboard' => <<<SVG
<defs>
  <linearGradient id="{$p}bd" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#60A5FA"/><stop offset="100%" stop-color="#1D4ED8"/></linearGradient>
  <linearGradient id="{$p}pg" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#E2E8F0"/></linearGradient>
  <linearGradient id="{$p}cl" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FDE047"/><stop offset="100%" stop-color="#D97706"/></linearGradient>
</defs>
<rect x="6" y="6.2" width="20" height="23.5" rx="3.8" fill="#1E3A8A"/>
<rect x="6" y="5" width="20" height="23.5" rx="3.8" fill="url(#{$p}bd)"/>
<rect x="8.8" y="8" width="14.4" height="17.5" rx="2" fill="url(#{$p}pg)"/>
<rect x="11.2" y="2.8" width="9.6" height="4.4" rx="2" fill="url(#{$p}cl)"/>
<path d="M10.5 17H13L14.7 13L17.2 20.5L19 15.5L20.3 17H22" fill="none" stroke="#EF4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
SVG,
            'patients' => <<<SVG
<defs>
  <linearGradient id="{$p}p1" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#7DD3FC"/><stop offset="100%" stop-color="#0284C7"/></linearGradient>
  <linearGradient id="{$p}p2" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FDE047"/><stop offset="100%" stop-color="#D97706"/></linearGradient>
</defs>
<circle cx="21.5" cy="11.5" r="4" fill="#92400E" transform="translate(0 0.8)"/>
<circle cx="21.5" cy="11.5" r="4" fill="url(#{$p}p2)"/>
<path d="M16 24.5C16 20.6 18.8 18 22.5 18C26.2 18 28.5 20.6 28.5 24.5V26.2C28.5 27.1 27.8 27.8 26.9 27.8H16V24.5Z" fill="#B45309" transform="translate(0 0.9)"/>
<path d="M16 24C16 20.1 18.8 17.5 22.5 17.5C26.2 17.5 28.5 20.1 28.5 24V25.6C28.5 26.5 27.8 27.2 26.9 27.2H16V24Z" fill="url(#{$p}p2)"/>
<circle cx="12" cy="11" r="4.8" fill="#075985" transform="translate(0 0.9)"/>
<circle cx="12" cy="11" r="4.8" fill="url(#{$p}p1)"/>
<path d="M3.5 25C3.5 20.2 7.2 17 12 17C16.8 17 20.5 20.2 20.5 25V26.8C20.5 27.8 19.7 28.5 18.8 28.5H5.2C4.3 28.5 3.5 27.8 3.5 26.8V25Z" fill="#0369A1" transform="translate(0 1)"/>
<path d="M3.5 24.5C3.5 19.7 7.2 16.5 12 16.5C16.8 16.5 20.5 19.7 20.5 24.5V26.3C20.5 27.2 19.7 27.9 18.8 27.9H5.2C4.3 27.9 3.5 27.2 3.5 26.3V24.5Z" fill="url(#{$p}p1)"/>
SVG,
            'report_doc' => <<<SVG
<defs>
  <linearGradient id="{$p}doc" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#CBD5E1"/></linearGradient>
  <linearGradient id="{$p}hd" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#38BDF8"/><stop offset="100%" stop-color="#2563EB"/></linearGradient>
</defs>
<path d="M6 5C6 3.9 6.9 3 8 3H19L26 10V26.5C26 27.6 25.1 28.5 24 28.5H8C6.9 28.5 6 27.6 6 26.5V5Z" fill="#64748B" transform="translate(0 1.2)"/>
<path d="M6 4.5C6 3.4 6.9 2.5 8 2.5H19L26 9.5V26C26 27.1 25.1 28 24 28H8C6.9 28 6 27.1 6 26V4.5Z" fill="url(#{$p}doc)"/>
<path d="M19 2.5V8C19 8.8 19.7 9.5 20.5 9.5H26L19 2.5Z" fill="#93C5FD"/>
<rect x="9.5" y="12.5" width="13" height="3" rx="1.2" fill="url(#{$p}hd)"/>
<rect x="9.5" y="17.8" width="13" height="2.4" rx="1.1" fill="#F59E0B"/>
<rect x="9.5" y="22.2" width="9" height="2.4" rx="1.1" fill="#94A3B8"/>
SVG,
            'printer' => <<<SVG
<defs>
  <linearGradient id="{$p}pr" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#60A5FA"/><stop offset="100%" stop-color="#1D4ED8"/></linearGradient>
  <linearGradient id="{$p}pp" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#E2E8F0"/></linearGradient>
</defs>
<rect x="8" y="3.5" width="16" height="8" rx="1.8" fill="url(#{$p}pp)"/>
<rect x="4" y="10.5" width="24" height="12" rx="3.2" fill="#1E3A8A" transform="translate(0 1.2)"/>
<rect x="4" y="10" width="24" height="12" rx="3.2" fill="url(#{$p}pr)"/>
<circle cx="23.5" cy="14" r="1.4" fill="#4ADE80"/>
<rect x="8" y="18" width="16" height="10.5" rx="1.8" fill="url(#{$p}pp)"/>
<line x1="11" y1="21.5" x2="21" y2="21.5" stroke="#94A3B8" stroke-width="1.8" stroke-linecap="round"/>
<line x1="11" y1="25" x2="18" y2="25" stroke="#F59E0B" stroke-width="1.8" stroke-linecap="round"/>
SVG,
            'data_folder' => <<<SVG
<defs>
  <linearGradient id="{$p}fb" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FBBF24"/><stop offset="100%" stop-color="#B45309"/></linearGradient>
  <linearGradient id="{$p}ff" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FDE047"/><stop offset="100%" stop-color="#F59E0B"/></linearGradient>
</defs>
<path d="M4 8.5C4 6.8 5.3 5.5 7 5.5H12.5L15 8.5H25.5C27.2 8.5 28.5 9.8 28.5 11.5V24C28.5 25.7 27.2 27 25.5 27H7C5.3 27 4 25.7 4 24V8.5Z" fill="url(#{$p}fb)"/>
<rect x="7" y="10.5" width="18" height="7" rx="1.8" fill="#FFFFFF"/>
<path d="M2.8 14.5C2.5 13.4 3.4 12.5 4.5 12.5H27.5C28.6 12.5 29.5 13.4 29.2 14.5L27 24.8C26.7 26.1 25.6 27 24.3 27H7.7C6.4 27 5.3 26.1 5 24.8L2.8 14.5Z" fill="#92400E" transform="translate(0 1)"/>
<path d="M2.8 14C2.5 12.9 3.4 12 4.5 12H27.5C28.6 12 29.5 12.9 29.2 14L27 24.3C26.7 25.6 25.6 26.5 24.3 26.5H7.7C6.4 26.5 5.3 25.6 5 24.3L2.8 14Z" fill="url(#{$p}ff)"/>
SVG,
            'dashboard' => <<<SVG
<defs>
  <linearGradient id="{$p}dg" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#60A5FA"/><stop offset="100%" stop-color="#1E40AF"/></linearGradient>
  <linearGradient id="{$p}df" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#E2E8F0"/></linearGradient>
</defs>
<circle cx="16" cy="17.2" r="12.5" fill="#172554"/>
<circle cx="16" cy="16" r="12.5" fill="url(#{$p}dg)"/>
<circle cx="16" cy="16" r="9.3" fill="url(#{$p}df)"/>
<path d="M9.5 19.5A7.2 7.2 0 0 1 22.5 19.5" fill="none" stroke="#CBD5E1" stroke-width="2.5" stroke-linecap="round"/>
<path d="M9.5 19.5A7.2 7.2 0 0 1 17 9" fill="none" stroke="#22C55E" stroke-width="2.5" stroke-linecap="round"/>
<path d="M16 17L21.2 11.8" stroke="#EF4444" stroke-width="2.4" stroke-linecap="round"/>
<circle cx="16" cy="17" r="2.2" fill="#F59E0B"/>
SVG,
            'user_gear' => <<<SVG
<defs>
  <linearGradient id="{$p}ug" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#60A5FA"/><stop offset="100%" stop-color="#2563EB"/></linearGradient>
  <linearGradient id="{$p}gr" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FDE047"/><stop offset="100%" stop-color="#D97706"/></linearGradient>
</defs>
<circle cx="13" cy="10.5" r="4.8" fill="#1E3A8A" transform="translate(0 0.8)"/>
<circle cx="13" cy="10.5" r="4.8" fill="url(#{$p}ug)"/>
<path d="M4.5 24.8C4.5 20.1 8.1 17 13 17C16.2 17 18.8 18.3 20.3 20.6V26.5C20.3 27.3 19.6 28 18.8 28H6C5.2 28 4.5 27.3 4.5 26.5V24.8Z" fill="#1E40AF" transform="translate(0 0.8)"/>
<path d="M4.5 24.2C4.5 19.5 8.1 16.4 13 16.4C16.2 16.4 18.8 17.7 20.3 20V25.9C20.3 26.7 19.6 27.4 18.8 27.4H6C5.2 27.4 4.5 26.7 4.5 25.9V24.2Z" fill="url(#{$p}ug)"/>
<circle cx="22.8" cy="21.8" r="5.5" fill="#92400E" transform="translate(0 0.7)"/>
<circle cx="22.8" cy="21.8" r="5.5" fill="url(#{$p}gr)"/>
<circle cx="22.8" cy="21.8" r="2.1" fill="#FFFFFF"/>
SVG,
            'exec_chart' => <<<SVG
<defs>
  <linearGradient id="{$p}ec" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#CBD5E1"/></linearGradient>
  <linearGradient id="{$p}ea" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#4ADE80"/><stop offset="100%" stop-color="#15803D"/></linearGradient>
</defs>
<rect x="4" y="5" width="24" height="23" rx="4" fill="#64748B" transform="translate(0 1)"/>
<rect x="4" y="4.5" width="24" height="23" rx="4" fill="url(#{$p}ec)"/>
<rect x="8" y="18" width="4" height="6.5" rx="1.2" fill="#3B82F6"/>
<rect x="14" y="14.5" width="4" height="10" rx="1.2" fill="#F59E0B"/>
<rect x="20" y="11" width="4" height="13.5" rx="1.2" fill="url(#{$p}ea)"/>
<path d="M8 14L14.5 10L18.5 12L24.5 7.5" fill="none" stroke="#16A34A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
<path d="M21 7.2H24.8V11" fill="none" stroke="#16A34A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
SVG,
            'calendar_day', 'schedule_week' => (static function () use ($p, $name): string {
                $isWeek = $name === 'schedule_week';
                $topA = $isWeek ? '#60A5FA' : '#FDE047';
                $topB = $isWeek ? '#2563EB' : '#D97706';
                return <<<SVG
<defs>
  <linearGradient id="{$p}cd" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#CBD5E1"/></linearGradient>
  <linearGradient id="{$p}ct" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="{$topA}"/><stop offset="100%" stop-color="{$topB}"/></linearGradient>
</defs>
<rect x="4" y="6.5" width="24" height="22" rx="4" fill="#64748B" transform="translate(0 1)"/>
<rect x="4" y="6" width="24" height="22" rx="4" fill="url(#{$p}cd)"/>
<path d="M4 10C4 7.8 5.8 6 8 6H24C26.2 6 28 7.8 28 10V13H4V10Z" fill="url(#{$p}ct)"/>
<rect x="9.5" y="3.5" width="2.6" height="4.8" rx="1.3" fill="#0B2D5C"/>
<rect x="19.9" y="3.5" width="2.6" height="4.8" rx="1.3" fill="#0B2D5C"/>
<rect x="8.5" y="16" width="6.5" height="4" rx="1" fill="#3B82F6"/>
<rect x="17" y="16" width="6.5" height="4" rx="1" fill="#22C55E"/>
<rect x="8.5" y="21.5" width="15" height="3.2" rx="1" fill="#F59E0B"/>
SVG;
            })(),
            'table_month' => <<<SVG
<defs>
  <linearGradient id="{$p}tb" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#CBD5E1"/></linearGradient>
  <linearGradient id="{$p}th" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#22C55E"/><stop offset="100%" stop-color="#15803D"/></linearGradient>
</defs>
<rect x="4" y="5.5" width="24" height="22" rx="3.8" fill="#64748B" transform="translate(0 1)"/>
<rect x="4" y="5" width="24" height="22" rx="3.8" fill="url(#{$p}tb)"/>
<path d="M4 8.8C4 6.7 5.7 5 7.8 5H24.2C26.3 5 28 6.7 28 8.8V11.5H4V8.8Z" fill="url(#{$p}th)"/>
<rect x="7" y="14" width="5" height="4" rx="0.8" fill="#93C5FD"/>
<rect x="13.5" y="14" width="5" height="4" rx="0.8" fill="#FDE047"/>
<rect x="20" y="14" width="5" height="4" rx="0.8" fill="#93C5FD"/>
<rect x="7" y="20" width="5" height="4" rx="0.8" fill="#CBD5E1"/>
<rect x="13.5" y="20" width="5" height="4" rx="0.8" fill="#86EFAC"/>
<rect x="20" y="20" width="5" height="4" rx="0.8" fill="#CBD5E1"/>
SVG,
            'qr_survey' => <<<SVG
<defs>
  <linearGradient id="{$p}qc" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#CBD5E1"/></linearGradient>
</defs>
<rect x="4" y="5" width="24" height="24" rx="4" fill="#64748B" transform="translate(0 1)"/>
<rect x="4" y="4.5" width="24" height="24" rx="4" fill="url(#{$p}qc)"/>
<rect x="7.5" y="8" width="7" height="7" rx="1.4" fill="#0B2D5C"/>
<rect x="9.3" y="9.8" width="3.4" height="3.4" rx="0.6" fill="#FDE047"/>
<rect x="17.5" y="8" width="7" height="7" rx="1.4" fill="#0B2D5C"/>
<rect x="19.3" y="9.8" width="3.4" height="3.4" rx="0.6" fill="#FFFFFF"/>
<rect x="7.5" y="18" width="7" height="7" rx="1.4" fill="#0B2D5C"/>
<rect x="9.3" y="19.8" width="3.4" height="3.4" rx="0.6" fill="#FFFFFF"/>
<rect x="17.5" y="18" width="3.2" height="3.2" rx="0.6" fill="#2563EB"/>
<rect x="21.3" y="21.8" width="3.2" height="3.2" rx="0.6" fill="#F59E0B"/>
<rect x="21.3" y="18" width="3.2" height="3.2" rx="0.6" fill="#0B2D5C"/>
SVG,
            'services_list' => <<<SVG
<defs>
  <linearGradient id="{$p}sl" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#FFFFFF"/><stop offset="100%" stop-color="#CBD5E1"/></linearGradient>
</defs>
<rect x="4.5" y="4.5" width="23" height="24" rx="4" fill="#64748B" transform="translate(0 1)"/>
<rect x="4.5" y="4" width="23" height="24" rx="4" fill="url(#{$p}sl)"/>
<circle cx="9.8" cy="11" r="2.2" fill="#22C55E"/>
<path d="M8.7 11L9.5 11.8L11.1 10.1" fill="none" stroke="#FFFFFF" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/>
<rect x="14" y="9.8" width="10" height="2.6" rx="1.2" fill="#3B82F6"/>
<circle cx="9.8" cy="17" r="2.2" fill="#22C55E"/>
<path d="M8.7 17L9.5 17.8L11.1 16.1" fill="none" stroke="#FFFFFF" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/>
<rect x="14" y="15.8" width="10" height="2.6" rx="1.2" fill="#F59E0B"/>
<circle cx="9.8" cy="23" r="2.2" fill="#3B82F6"/>
<rect x="14" y="21.8" width="8" height="2.6" rx="1.2" fill="#94A3B8"/>
SVG,
            'line_chat', 'support_chat' => (static function () use ($p, $name): string {
                $isLine = $name === 'line_chat';
                $cA = $isLine ? '#4ADE80' : '#38BDF8';
                $cB = $isLine ? '#16A34A' : '#2563EB';
                $cD = $isLine ? '#14532D' : '#1E3A8A';
                return <<<SVG
<defs>
  <linearGradient id="{$p}lc" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="{$cA}"/><stop offset="100%" stop-color="{$cB}"/></linearGradient>
</defs>
<path d="M4.5 14.5C4.5 9.2 9.6 5 16 5C22.4 5 27.5 9.2 27.5 14.5C27.5 19.8 22.4 24 16 24C14.3 24 12.6 23.7 11.1 23.1L6.2 26.5L7.6 21C5.6 19.3 4.5 17 4.5 14.5Z" fill="{$cD}" transform="translate(0 1.2)"/>
<path d="M4.5 14C4.5 8.7 9.6 4.5 16 4.5C22.4 4.5 27.5 8.7 27.5 14C27.5 19.3 22.4 23.5 16 23.5C14.3 23.5 12.6 23.2 11.1 22.6L6.2 26L7.6 20.5C5.6 18.8 4.5 16.5 4.5 14Z" fill="url(#{$p}lc)"/>
<circle cx="11.2" cy="14" r="1.7" fill="#FFFFFF"/>
<circle cx="16" cy="14" r="1.7" fill="#FFFFFF"/>
<circle cx="20.8" cy="14" r="1.7" fill="#FFFFFF"/>
SVG;
            })(),
            'profile_card' => <<<SVG
<defs>
  <linearGradient id="{$p}pc" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#60A5FA"/><stop offset="100%" stop-color="#1D4ED8"/></linearGradient>
  <linearGradient id="{$p}pg" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FDE047"/><stop offset="100%" stop-color="#F59E0B"/></linearGradient>
</defs>
<rect x="3.5" y="6.8" width="25" height="19.5" rx="3.8" fill="#1E3A8A" transform="translate(0 1)"/>
<rect x="3.5" y="6.3" width="25" height="19.5" rx="3.8" fill="url(#{$p}pc)"/>
<circle cx="11" cy="14" r="3" fill="url(#{$p}pg)"/>
<path d="M6.8 21.8C6.8 19.3 8.6 17.8 11 17.8C13.4 17.8 15.2 19.3 15.2 21.8H6.8Z" fill="url(#{$p}pg)"/>
<rect x="17.5" y="12.5" width="7.5" height="2.4" rx="1.1" fill="#FFFFFF"/>
<rect x="17.5" y="17" width="6" height="2.4" rx="1.1" fill="rgba(255,255,255,0.75)"/>
SVG,
            'logout' => <<<SVG
<defs>
  <linearGradient id="{$p}lg" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FB7185"/><stop offset="100%" stop-color="#DC2626"/></linearGradient>
</defs>
<rect x="5" y="5" width="13.5" height="22" rx="3.2" fill="#991B1B" transform="translate(0 1)"/>
<rect x="5" y="4.5" width="13.5" height="22" rx="3.2" fill="url(#{$p}lg)"/>
<circle cx="15" cy="15.5" r="1.4" fill="#FDE047"/>
<path d="M16 15.5H27M23 11.5L27 15.5L23 19.5" fill="none" stroke="#F59E0B" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
SVG,
            'security_shield' => <<<SVG
<defs>
  <linearGradient id="{$p}sh" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#38BDF8"/><stop offset="100%" stop-color="#1D4ED8"/></linearGradient>
  <linearGradient id="{$p}lk" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#FDE047"/><stop offset="100%" stop-color="#D97706"/></linearGradient>
</defs>
<path d="M16 3.5L26.5 7.5V15.5C26.5 21.8 21.9 26.8 16 28.8C10.1 26.8 5.5 21.8 5.5 15.5V7.5L16 3.5Z" fill="#1E3A8A" transform="translate(0 1)"/>
<path d="M16 3L26.5 7V15C26.5 21.3 21.9 26.3 16 28.3C10.1 26.3 5.5 21.3 5.5 15V7L16 3Z" fill="url(#{$p}sh)"/>
<rect x="11.8" y="14" width="8.4" height="6.8" rx="1.8" fill="url(#{$p}lk)"/>
<path d="M13.5 14V12.2C13.5 10.8 14.6 9.8 16 9.8C17.4 9.8 18.5 10.8 18.5 12.2V14" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round"/>
SVG,
            'reset_undo' => <<<SVG
<defs>
  <linearGradient id="{$p}ru" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#94A3B8"/><stop offset="100%" stop-color="#475569"/></linearGradient>
</defs>
<circle cx="16" cy="16.8" r="11" fill="#334155"/>
<circle cx="16" cy="16" r="11" fill="url(#{$p}ru)"/>
<path d="M11 12.5H16.5C19.8 12.5 22 14.7 22 17.5C22 20.3 19.8 22.2 16.8 22.2H12.5" fill="none" stroke="#FFFFFF" stroke-width="2.3" stroke-linecap="round"/>
<path d="M13 9.5L10 12.5L13 15.5" fill="none" stroke="#FDE047" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>
SVG,
            default => '<circle cx="16" cy="16" r="10" fill="#3B82F6"/>',
        };

        return '<span class="' . $cls . '" aria-hidden="true"><svg viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg">' . $inner . '</svg></span>';
    }
}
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
                    <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_ends_with($currentScript, '/index.php') ? 'active' : '' ?>" href="<?= e(baseUrl('index.php')) ?>">
                        <?= skNavIcon3d('home') ?><span>หน้าแรก</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_ends_with($currentScript, '/services.php') ? 'active' : '' ?>" href="<?= e(baseUrl('services.php')) ?>">
                        <?= skNavIcon3d('services_grid') ?><span>บริการและตารางเวลา</span>
                    </a>
                </li>

                <?php if ($user && $user['role'] === 'user'): ?>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/user/book.php') ? 'active' : '' ?>" href="<?= e(baseUrl('user/book.php')) ?>">
                            <?= skNavIcon3d('calendar_plus') ?><span>จองคิวบริการ</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/user/bookings.php') ? 'active' : '' ?>" href="<?= e(baseUrl('user/bookings.php')) ?>">
                            <?= skNavIcon3d('ticket') ?><span>การจองของฉัน</span>
                            <span class="sk-nav-alert-badge js-user-booking-updates <?= $userBookingUpdateCount > 0 ? '' : 'd-none' ?>" title="เจ้าหน้าที่อัปเดตสถานะการจองของท่านแล้ว"><?= $userBookingUpdateCount ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/user/history.php') ? 'active' : '' ?>" href="<?= e(baseUrl('user/history.php')) ?>">
                            <?= skNavIcon3d('history_clock') ?><span>ประวัติ/นัดหมาย</span>
                        </a>
                    </li>
                <?php elseif ($user && $user['role'] === 'staff'): ?>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/staff/dashboard.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/dashboard.php')) ?>">
                            <?= skNavIcon3d('queue_clipboard') ?><span>จัดการคิวบริการ</span>
                            <span class="sk-nav-alert-badge js-alert-queue-total <?= $queueMenuAlertTotal > 0 ? '' : 'd-none' ?>" title="มีคิวใหม่หรือคิวเลยเวลาที่ยังไม่ปิดงาน"><?= $queueMenuAlertTotal ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/staff/patients.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/patients.php')) ?>">
                            <?= skNavIcon3d('patients') ?><span>ผู้รับบริการ</span>
                            <span class="sk-nav-alert-badge js-alert-patients <?= $newPatientsAlert > 0 ? '' : 'd-none' ?>" title="มีผู้รับบริการลงทะเบียนใหม่"><?= $newPatientsAlert ?></span>
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isReportMenuActive = str_contains($currentScript, '/staff/reports.php') || str_contains($currentScript, '/staff/daily_attendance.php') || str_contains($currentScript, '/staff/monthly_attendance.php') || str_contains($currentScript, '/staff/satisfaction_survey.php') || str_contains($currentScript, '/staff/system_dashboard.php'); ?>
                        <a class="nav-link dropdown-toggle d-inline-flex align-items-center gap-1 <?= $isReportMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?= skNavIcon3d('report_doc') ?><span>ออกรายงาน</span>
                            <span class="sk-nav-alert-badge js-alert-data-menu <?= $newBookingsAlert > 0 ? '' : 'd-none' ?>" title="มีข้อมูลใหม่รอตรวจสอบ"><?= $newBookingsAlert ?></span>
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/reports.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/reports.php')) ?>">
                                    <?= skNavIcon3d('report_doc', 'dd') ?><span>รายงานบันทึกข้อความ</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/daily_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/daily_attendance.php')) ?>">
                                    <?= skNavIcon3d('calendar_day', 'dd') ?><span>แบบตารางผู้เข้ารับบริการรายวัน</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/monthly_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/monthly_attendance.php')) ?>">
                                    <?= skNavIcon3d('table_month', 'dd') ?><span>แบบตารางผู้เข้ารับบริการรายเดือน</span>
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/satisfaction_survey.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/satisfaction_survey.php')) ?>">
                                    <?= skNavIcon3d('qr_survey', 'dd') ?><span>แบบประเมินความพึงพอใจ</span>
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item py-2 justify-content-between <?= str_contains($currentScript, '/staff/system_dashboard.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/system_dashboard.php')) ?>">
                                    <span class="d-inline-flex align-items-center gap-2"><?= skNavIcon3d('dashboard', 'dd') ?><span>แดชบอร์ดของระบบ</span></span>
                                    <span class="sk-nav-alert-badge js-alert-bookings <?= $newBookingsAlert > 0 ? '' : 'd-none' ?>"><?= $newBookingsAlert ?></span>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isDataMenuActive = str_contains($currentScript, '/admin/services.php') || str_contains($currentScript, '/admin/schedules.php') || str_contains($currentScript, '/admin/auto_cancel_settings.php'); ?>
                        <a class="nav-link dropdown-toggle d-inline-flex align-items-center gap-1 <?= $isDataMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?= skNavIcon3d('data_folder') ?><span>จัดการข้อมูล</span>
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/services.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/services.php')) ?>">
                                    <?= skNavIcon3d('services_list', 'dd') ?><span>จัดการบริการ</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/schedules.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/schedules.php')) ?>">
                                    <?= skNavIcon3d('schedule_week', 'dd') ?><span>จัดการตารางเวลา</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/auto_cancel_settings.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/auto_cancel_settings.php')) ?>">
                                    <?= skNavIcon3d('auto_cancel_clock', 'dd') ?><span>ตั้งค่าการยกเลิกคิวอัตโนมัติ</span>
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php elseif ($user && $user['role'] === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/admin/dashboard.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/dashboard.php')) ?>">
                            <?= skNavIcon3d('dashboard') ?><span>แดชบอร์ด</span>
                            <span class="sk-nav-alert-badge js-alert-queue-total <?= $queueMenuAlertTotal > 0 ? '' : 'd-none' ?>" title="มีรายการจองใหม่หรือคิวเลยเวลา"><?= $queueMenuAlertTotal ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/admin/users.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/users.php')) ?>">
                            <?= skNavIcon3d('user_gear') ?><span>ผู้ใช้/เจ้าหน้าที่</span>
                            <span class="sk-nav-alert-badge js-alert-admin-users <?= $newAdminUsersAlert > 0 ? '' : 'd-none' ?>" title="มีบัญชีผู้ใช้งานใหม่"><?= $newAdminUsersAlert ?></span>
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isReportMenuActive = str_contains($currentScript, '/staff/reports.php') || str_contains($currentScript, '/staff/daily_attendance.php') || str_contains($currentScript, '/staff/monthly_attendance.php') || str_contains($currentScript, '/staff/satisfaction_survey.php'); ?>
                        <a class="nav-link dropdown-toggle d-inline-flex align-items-center gap-1 <?= $isReportMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?= skNavIcon3d('report_doc') ?><span>ออกรายงาน</span>
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/reports.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/reports.php')) ?>">
                                    <?= skNavIcon3d('report_doc', 'dd') ?><span>รายงานบันทึกข้อความ</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/daily_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/daily_attendance.php')) ?>">
                                    <?= skNavIcon3d('calendar_day', 'dd') ?><span>แบบตารางผู้เข้ารับบริการรายวัน</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/monthly_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/monthly_attendance.php')) ?>">
                                    <?= skNavIcon3d('table_month', 'dd') ?><span>แบบตารางผู้เข้ารับบริการรายเดือน</span>
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/satisfaction_survey.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/satisfaction_survey.php')) ?>">
                                    <?= skNavIcon3d('qr_survey', 'dd') ?><span>แบบประเมินความพึงพอใจ</span>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isDataMenuActive = str_contains($currentScript, '/admin/services.php') || str_contains($currentScript, '/admin/schedules.php') || str_contains($currentScript, '/admin/auto_cancel_settings.php') || str_contains($currentScript, '/admin/line_settings.php') || str_contains($currentScript, '/admin/security_settings.php'); ?>
                        <a class="nav-link dropdown-toggle d-inline-flex align-items-center gap-1 <?= $isDataMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?= skNavIcon3d('data_folder') ?><span>จัดการข้อมูล</span>
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/services.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/services.php')) ?>">
                                    <?= skNavIcon3d('services_list', 'dd') ?><span>จัดการบริการ</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/schedules.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/schedules.php')) ?>">
                                    <?= skNavIcon3d('schedule_week', 'dd') ?><span>จัดการตารางเวลา</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/auto_cancel_settings.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/auto_cancel_settings.php')) ?>">
                                    <?= skNavIcon3d('auto_cancel_clock', 'dd') ?><span>ตั้งค่าการยกเลิกคิวอัตโนมัติ</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/line_settings.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/line_settings.php')) ?>">
                                    <?= skNavIcon3d('line_chat', 'dd') ?><span>แจ้งเตือน LINE (Admin)</span>
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/admin/security_settings.php') ? 'active' : '' ?>" href="<?= e(baseUrl('admin/security_settings.php')) ?>">
                                    <?= skNavIcon3d('security_shield', 'dd') ?><span>ความปลอดภัยเว็บไซต์ (รหัสเข้าเว็บ)</span>
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php elseif ($user && $user['role'] === 'executive'): ?>
                    <li class="nav-item">
                        <a class="nav-link d-inline-flex align-items-center gap-1 <?= str_contains($currentScript, '/executive/dashboard.php') ? 'active' : '' ?>" href="<?= e(baseUrl('executive/dashboard.php')) ?>">
                            <?= skNavIcon3d('exec_chart') ?><span>ภาพรวมผู้บริหาร</span>
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <?php $isReportMenuActive = str_contains($currentScript, '/staff/reports.php') || str_contains($currentScript, '/staff/daily_attendance.php') || str_contains($currentScript, '/staff/monthly_attendance.php') || str_contains($currentScript, '/staff/satisfaction_survey.php'); ?>
                        <a class="nav-link dropdown-toggle d-inline-flex align-items-center gap-1 <?= $isReportMenuActive ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?= skNavIcon3d('report_doc') ?><span>ออกรายงาน</span>
                        </a>
                        <ul class="dropdown-menu shadow-sm border rounded-3">
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/reports.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/reports.php')) ?>">
                                    <?= skNavIcon3d('printer', 'dd') ?><span>รายงานบันทึกข้อความ</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/daily_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/daily_attendance.php')) ?>">
                                    <?= skNavIcon3d('calendar_day', 'dd') ?><span>แบบตารางผู้เข้ารับบริการรายวัน</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/monthly_attendance.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/monthly_attendance.php')) ?>">
                                    <?= skNavIcon3d('table_month', 'dd') ?><span>แบบตารางผู้เข้ารับบริการรายเดือน</span>
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item py-2 <?= str_contains($currentScript, '/staff/satisfaction_survey.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/satisfaction_survey.php')) ?>">
                                    <?= skNavIcon3d('qr_survey', 'dd') ?><span>แบบประเมินความพึงพอใจ</span>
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
                                <?= skNavIcon3d('reset_undo', 'dd') ?><span>รีเซ็ตเป็นขนาดปกติ</span>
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
                                    <?= skNavIcon3d('dashboard', 'dd') ?><span>หน้าหลักของฉัน</span>
                                </a>
                            </li>
                            <?php if (in_array($user['role'], ['staff', 'admin'], true)): ?>
                                <li>
                                    <a class="dropdown-item py-2 justify-content-between <?= str_contains($currentScript, '/staff/messages.php') ? 'active' : '' ?>" href="<?= e(baseUrl('staff/messages.php')) ?>">
                                        <span class="d-inline-flex align-items-center gap-2"><?= skNavIcon3d('support_chat', 'dd') ?><span>แชทสอบถาม</span></span>
                                        <span class="sk-nav-alert-badge js-staff-chat-badge <?= $unreadStaffChats > 0 ? '' : 'd-none' ?>"><?= $unreadStaffChats ?></span>
                                    </a>
                                </li>
                            <?php endif; ?>
                            <li>
                                <a class="dropdown-item py-2" href="<?= e(baseUrl('user/profile.php')) ?>">
                                    <?= skNavIcon3d('profile_card', 'dd') ?><span>ข้อมูลส่วนตัว / LINE</span>
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item text-danger py-2" href="<?= e(baseUrl('auth/logout.php')) ?>">
                                    <?= skNavIcon3d('logout', 'dd') ?><span>ออกจากระบบ</span>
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
