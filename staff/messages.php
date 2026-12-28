<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/helpers.php';
$actor = requireRole(['staff', 'admin']);
$pdo = getPDO();
ensureSupportChatTables($pdo);

$selectedChatId = (int)($_GET['chat_id'] ?? 0);

$pageTitle = 'กล่องข้อความติดต่อสอบถาม';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 animate-in">
    <div>
        <h1 class="h3 fw-bold text-navy mb-1">กล่องข้อความแชทติดต่อเจ้าหน้าที่</h1>
        <p class="text-secondary mb-0">ตรวจสอบคำถามจากผู้รับบริการและประชาชนที่ส่งเข้ามาผ่านช่องแชทมุมขวาล่าง พร้อมตอบกลับแบบเรียลไทม์</p>
    </div>
    <a href="<?= e(baseUrl(roleHomePath($actor['role']))) ?>" class="btn btn-outline-sk">
        <i class="bi bi-arrow-left me-1"></i>กลับหน้าหลัก
    </a>
</div>

<div class="row g-4 animate-in stagger-1" id="staffInboxApp"
     data-api-url="<?= e(baseUrl('api/chat.php')) ?>"
     data-csrf="<?= e(csrfToken()) ?>"
     data-initial-chat-id="<?= $selectedChatId ?>">

    <!-- รายการผู้ติดต่อ (ซ้าย) -->
    <div class="col-lg-4">
        <div class="card-sk overflow-hidden h-100 d-flex flex-column">
            <div class="p-3 border-bottom bg-light">
                <div class="input-group input-group-sm mb-2">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="text" id="inboxSearch" class="form-control" placeholder="ค้นหาชื่อหรือเบอร์โทร...">
                </div>
                <div class="btn-group btn-group-sm w-100" role="group">
                    <button type="button" class="btn btn-sk inbox-filter-btn active" data-filter="all">ทั้งหมด</button>
                    <button type="button" class="btn btn-outline-sk inbox-filter-btn" data-filter="unread">
                        ยังไม่อ่าน <span class="badge bg-danger ms-1 js-staff-chat-badge <?= $unreadStaffChats > 0 ? '' : 'd-none' ?>"><?= $unreadStaffChats ?></span>
                    </button>
                    <button type="button" class="btn btn-outline-sk inbox-filter-btn" data-filter="open">เปิดอยู่</button>
                </div>
            </div>
            <div id="inboxList" class="sk-inbox-list flex-grow-1">
                <div class="text-center text-secondary small py-5">กำลังโหลดรายการแชท...</div>
            </div>
        </div>
    </div>

    <!-- หน้าต่างสนทนา (ขวา) -->
    <div class="col-lg-8">
        <div class="card-sk overflow-hidden d-flex flex-column" style="min-height: 560px; max-height: 700px;">
            <div id="threadHeader" class="p-3 border-bottom bg-navy text-white d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="fw-bold" id="threadTitle">เลือกบทสนทนาจากรายการด้านซ้าย</div>
                    <div class="small opacity-75" id="threadSubtitle">เมื่อมีผู้สอบถามเข้ามา ข้อความจะปรากฏทันที</div>
                </div>
                <div id="threadActions" class="d-none align-items-center gap-2">
                    <span id="threadStatusBadge" class="badge bg-gold text-navy">เปิดอยู่</span>
                    <button type="button" id="toggleStatusBtn" class="btn btn-sm btn-nav-outline">ปิดเรื่อง</button>
                </div>
            </div>

            <div id="threadMessages" class="sk-chat-messages flex-grow-1" style="background:#F4F7FB;">
                <div class="empty-state my-auto">
                    <div class="empty-state-icon"><i class="bi bi-chat-dots"></i></div>
                    <div class="fw-semibold mb-1">ยังไม่ได้เลือกบทสนทนา</div>
                    <p class="small text-secondary mb-0">คลิกเลือกรายชื่อผู้ติดต่อทางด้านซ้ายเพื่ออ่านและตอบกลับข้อความ</p>
                </div>
            </div>

            <form id="staffReplyForm" class="p-3 border-top bg-white d-none">
                <div id="replyError" class="text-danger small mb-2 d-none"></div>
                <div class="d-flex gap-2 align-items-end">
                    <textarea id="replyInput" rows="2" class="form-control" placeholder="พิมพ์ข้อความตอบกลับผู้รับบริการ... (กด Enter เพื่อส่ง, Shift+Enter เพื่อขึ้นบรรทัดใหม่)" maxlength="1500"></textarea>
                    <button type="submit" id="replySendBtn" class="btn btn-sk px-4 text-nowrap" style="height: 58px;">
                        <i class="bi bi-send-fill me-1"></i>ส่งตอบกลับ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('staffInboxApp');
    const apiUrl = app.dataset.apiUrl;
    const csrfToken = app.dataset.csrf;
    let activeChatId = Number(app.dataset.initialChatId || 0);
    let currentFilter = 'all';
    let currentStatus = 'open';

    const inboxListEl = document.getElementById('inboxList');
    const searchEl = document.getElementById('inboxSearch');
    const threadTitleEl = document.getElementById('threadTitle');
    const threadSubEl = document.getElementById('threadSubtitle');
    const threadActionsEl = document.getElementById('threadActions');
    const threadStatusBadge = document.getElementById('threadStatusBadge');
    const toggleStatusBtn = document.getElementById('toggleStatusBtn');
    const threadMsgEl = document.getElementById('threadMessages');
    const replyForm = document.getElementById('staffReplyForm');
    const replyInput = document.getElementById('replyInput');
    const replyErr = document.getElementById('replyError');
    const replySendBtn = document.getElementById('replySendBtn');

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function updateNavBadges(totalUnread) {
        const n = Number(totalUnread) || 0;
        document.querySelectorAll('.js-staff-chat-badge').forEach(el => {
            el.textContent = n;
            el.classList.toggle('d-none', n <= 0);
        });
    }

    async function loadList() {
        const q = encodeURIComponent(searchEl.value.trim());
        try {
            const res = await fetch(`${apiUrl}?mode=staff_list&filter=${encodeURIComponent(currentFilter)}&q=${q}`, { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok) return;
            updateNavBadges(data.total_unread || 0);

            if (!data.chats || data.chats.length === 0) {
                inboxListEl.innerHTML = `
                    <div class="empty-state py-5">
                        <div class="empty-state-icon"><i class="bi bi-chat-square-dots"></i></div>
                        <div class="fw-semibold mb-1">ไม่มีข้อความสอบถาม</div>
                        <p class="small text-secondary mb-0">ข้อความจากช่องแชทมุมขวาล่างจะมาแสดงที่นี่</p>
                    </div>
                `;
                return;
            }

            if (!activeChatId && data.chats.length > 0) {
                activeChatId = data.chats[0].id;
                loadThread(true);
            }

            inboxListEl.innerHTML = data.chats.map(c => {
                const activeCls = Number(c.id) === Number(activeChatId) ? 'active' : '';
                const unread = Number(c.unread_by_staff) > 0
                    ? `<span class="badge bg-danger rounded-pill">${c.unread_by_staff}</span>` : '';
                const memberTag = c.user_id
                    ? '<span class="badge bg-navy-soft text-navy">สมาชิก</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary">ผู้เยี่ยมชม</span>';
                const closedTag = c.status === 'closed'
                    ? '<span class="badge bg-light text-muted border ms-1">ปิดเรื่อง</span>' : '';
                const prefix = c.last_sender_role === 'staff' ? '<span class="text-navy fw-medium">คุณ: </span>' : '';

                return `
                    <div class="sk-inbox-item p-3 ${activeCls}" data-chat-id="${c.id}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div class="fw-semibold text-navy text-truncate">${esc(c.sender_name)}</div>
                            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                ${unread}
                                <small class="text-muted font-mono">${esc(c.last_time_label)}</small>
                            </div>
                        </div>
                        <div class="mb-1 d-flex flex-wrap align-items-center gap-1">
                            ${memberTag}${closedTag}
                            ${c.sender_phone ? `<small class="text-secondary font-mono ms-1">${esc(c.sender_phone)}</small>` : ''}
                        </div>
                        <div class="small text-secondary text-truncate">${prefix}${esc(c.last_message || '')}</div>
                    </div>
                `;
            }).join('');

            inboxListEl.querySelectorAll('.sk-inbox-item').forEach(el => {
                el.addEventListener('click', () => {
                    activeChatId = Number(el.dataset.chatId);
                    loadThread(true);
                    loadList();
                });
            });
        } catch (e) {}
    }

    async function loadThread(markRead = false) {
        if (!activeChatId) return;
        try {
            const res = await fetch(`${apiUrl}?mode=staff_thread&chat_id=${activeChatId}&mark_read=${markRead ? '1' : '0'}`, { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok || !data.chat) return;

            updateNavBadges(data.total_unread || 0);
            const c = data.chat;
            currentStatus = c.status;

            threadTitleEl.textContent = c.sender_name;
            const infoParts = [];
            if (c.sender_phone) infoParts.push('โทร. ' + c.sender_phone);
            if (c.member_username) infoParts.push('บัญชีผู้ใช้: ' + c.member_username);
            else infoParts.push('ผู้ติดต่อทั่วไป (ไม่ได้เข้าสู่ระบบ)');
            threadSubEl.textContent = infoParts.join(' • ');

            threadActionsEl.classList.remove('d-none');
            threadActionsEl.classList.add('d-flex');
            if (c.status === 'closed') {
                threadStatusBadge.textContent = 'ปิดเรื่องแล้ว';
                threadStatusBadge.className = 'badge bg-secondary';
                toggleStatusBtn.textContent = 'เปิดเรื่องอีกครั้ง';
            } else {
                threadStatusBadge.textContent = 'กำลังสนทนา';
                threadStatusBadge.className = 'badge bg-gold text-navy';
                toggleStatusBtn.textContent = 'ปิดเรื่อง';
            }

            replyForm.classList.remove('d-none');

            const atBottom = (threadMsgEl.scrollHeight - threadMsgEl.scrollTop - threadMsgEl.clientHeight) < 50;
            if (!data.messages || data.messages.length === 0) {
                threadMsgEl.innerHTML = '<div class="text-center text-secondary small my-auto">ยังไม่มีข้อความในบทสนทนานี้</div>';
            } else {
                threadMsgEl.innerHTML = data.messages.map(m => {
                    const isStaffMsg = m.sender_role === 'staff';
                    // มุมมองเจ้าหน้าที่: ข้อความผู้รับบริการอยู่ซ้าย (ขาวขอบทอง), คำตอบเจ้าหน้าที่อยู่ขวา (น้ำเงินเข้ม)
                    const cls = isStaffMsg ? 'sk-chat-msg-visitor' : 'sk-chat-msg-staff';
                    const who = `<div class="sk-chat-sender ${isStaffMsg ? 'text-gold' : 'text-navy'}">${esc(m.sender_display_name)}</div>`;
                    return `<div class="sk-chat-msg ${cls}">${who}<div class="sk-chat-text">${esc(m.message)}</div><div class="sk-chat-meta text-end">${esc(m.time_label)}</div></div>`;
                }).join('');
                if (atBottom || markRead) {
                    threadMsgEl.scrollTop = threadMsgEl.scrollHeight;
                }
            }
        } catch (e) {}
    }

    document.querySelectorAll('.inbox-filter-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.inbox-filter-btn').forEach(b => {
                b.classList.remove('btn-sk', 'active');
                b.classList.add('btn-outline-sk');
            });
            btn.classList.remove('btn-outline-sk');
            btn.classList.add('btn-sk', 'active');
            currentFilter = btn.dataset.filter;
            loadList();
        });
    });

    let searchTimer = null;
    searchEl.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadList, 250);
    });

    replyInput.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter' && !ev.shiftKey) {
            ev.preventDefault();
            replyForm.requestSubmit();
        }
    });

    replyForm.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!activeChatId) return;
        const msg = replyInput.value.trim();
        replyErr.classList.add('d-none');
        if (!msg) return;

        replySendBtn.disabled = true;
        try {
            const res = await fetch(apiUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'send_staff',
                    csrf_token: csrfToken,
                    chat_id: activeChatId,
                    message: msg
                })
            });
            const data = await res.json();
            if (!data.ok) {
                replyErr.textContent = data.message || 'ส่งข้อความไม่สำเร็จ';
                replyErr.classList.remove('d-none');
            } else {
                replyInput.value = '';
                await loadThread(true);
                await loadList();
            }
        } catch (e) {
            replyErr.textContent = 'เกิดข้อผิดพลาดในการเชื่อมต่อ';
            replyErr.classList.remove('d-none');
        } finally {
            replySendBtn.disabled = false;
            replyInput.focus();
        }
    });

    toggleStatusBtn.addEventListener('click', async () => {
        if (!activeChatId) return;
        const nextStatus = currentStatus === 'closed' ? 'open' : 'closed';
        try {
            const res = await fetch(apiUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'toggle_status',
                    csrf_token: csrfToken,
                    chat_id: activeChatId,
                    status: nextStatus
                })
            });
            const data = await res.json();
            if (data.ok) {
                await loadThread(true);
                await loadList();
            }
        } catch (e) {}
    });

    loadList();
    if (activeChatId > 0) {
        loadThread(true);
    }
    setInterval(() => {
        loadList();
        if (activeChatId > 0) {
            loadThread(true);
        }
    }, 5000);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
