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
            <div class="sk-inbox-toolbar">
                <div class="sk-inbox-search">
                    <i class="bi bi-search text-secondary"></i>
                    <input type="text" id="inboxSearch" placeholder="ค้นหาชื่อหรือเบอร์โทร...">
                </div>
                <div class="sk-inbox-filter-pills" role="tablist">
                    <button type="button" class="sk-inbox-filter-pill inbox-filter-btn active" data-filter="all">ทั้งหมด</button>
                    <button type="button" class="sk-inbox-filter-pill inbox-filter-btn" data-filter="unread">
                        ยังไม่อ่าน <span class="badge bg-danger rounded-pill ms-1 js-staff-chat-badge <?= $unreadStaffChats > 0 ? '' : 'd-none' ?>"><?= $unreadStaffChats ?></span>
                    </button>
                    <button type="button" class="sk-inbox-filter-pill inbox-filter-btn" data-filter="open">เปิดอยู่</button>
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
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <div id="threadHeaderAvatar" class="d-none flex-shrink-0"></div>
                    <div class="min-w-0">
                        <div class="fw-bold text-truncate" id="threadTitle">เลือกบทสนทนาจากรายการด้านซ้าย</div>
                        <div class="small opacity-75 text-truncate" id="threadSubtitle">เมื่อมีผู้สอบถามเข้ามา ข้อความจะปรากฏทันที</div>
                    </div>
                </div>
                <div id="threadActions" class="d-none align-items-center gap-2 flex-wrap">
                    <span id="threadStatusBadge" class="badge bg-gold text-navy">เปิดอยู่</span>
                    <button type="button" id="resetThreadBtn" class="btn btn-sm btn-outline-light" title="รีเซ็ต/ล้างข้อความทั้งหมดในแชทของบุคคลนี้">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ตแชท
                    </button>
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
                <div id="replyImagePreview" class="sk-chat-paste-preview d-none">
                    <img id="replyImageThumb" src="" alt="ตัวอย่างรูปภาพ" class="sk-chat-paste-thumb">
                    <div class="small text-secondary flex-grow-1 text-truncate" id="replyImageName">รูปภาพที่แนบ</div>
                    <button type="button" id="replyImageClearBtn" class="btn btn-sm btn-outline-danger py-0 px-2" title="ลบรูปที่เลือก">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="sk-chat-composer sk-chat-composer-staff">
                    <input type="file" id="replyImageFile" accept="image/png,image/jpeg,image/webp" class="d-none">
                    <button type="button" id="replyAttachBtn" class="sk-chat-attach-btn" title="แนบรูปภาพ หรือกด Ctrl+V เพื่อวางรูป">
                        <i class="bi bi-image fs-5"></i>
                    </button>
                    <textarea id="replyInput" rows="2" class="sk-chat-input-clean" placeholder="พิมพ์ข้อความ หรือวางรูปภาพ (Ctrl+V) ได้เลย..." maxlength="1500"></textarea>
                    <button type="submit" id="replySendBtn" class="sk-chat-send-pill px-3 text-nowrap">
                        <i class="bi bi-send-fill"></i>
                        <span>ส่งตอบกลับ</span>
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
    let staffEditingMsgId = null;
    let lastStaffTypingSentAt = 0;
    let staffTypingStopTimer = null;

    const inboxListEl = document.getElementById('inboxList');
    const searchEl = document.getElementById('inboxSearch');
    const threadHeaderAvatarEl = document.getElementById('threadHeaderAvatar');
    const threadTitleEl = document.getElementById('threadTitle');
    const threadSubEl = document.getElementById('threadSubtitle');
    const threadActionsEl = document.getElementById('threadActions');
    const threadStatusBadge = document.getElementById('threadStatusBadge');
    const resetThreadBtn = document.getElementById('resetThreadBtn');
    const toggleStatusBtn = document.getElementById('toggleStatusBtn');
    const threadMsgEl = document.getElementById('threadMessages');
    const replyForm = document.getElementById('staffReplyForm');
    const replyInput = document.getElementById('replyInput');
    const replyErr = document.getElementById('replyError');
    const replySendBtn = document.getElementById('replySendBtn');
    const replyImageFile = document.getElementById('replyImageFile');
    const replyAttachBtn = document.getElementById('replyAttachBtn');
    const replyImagePreview = document.getElementById('replyImagePreview');
    const replyImageThumb = document.getElementById('replyImageThumb');
    const replyImageName = document.getElementById('replyImageName');
    const replyImageClearBtn = document.getElementById('replyImageClearBtn');

    let pendingReplyImage = null;
    let pendingReplyObjectUrl = null;
    let lastInboxSig = '';
    let lastThreadSig = '';
    let forceScrollBottomOnce = false;

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function firstCharInitial(name) {
        const s = String(name ?? '').trim();
        return s !== '' ? s.charAt(0).toUpperCase() : '?';
    }

    function renderAvatar(url, name, cls, guestCls) {
        if (url) {
            return `<img src="${esc(url)}" alt="${esc(name)}" class="${cls}">`;
        }
        return `<span class="${guestCls}">${esc(firstCharInitial(name))}</span>`;
    }

    function setPendingReplyImage(file) {
        if (!file) return;
        const allowed = ['image/png', 'image/jpeg', 'image/webp'];
        if (!allowed.includes(file.type)) {
            replyErr.textContent = 'รองรับเฉพาะไฟล์รูปภาพ PNG, JPG, JPEG หรือ WEBP เท่านั้น';
            replyErr.classList.remove('d-none');
            return;
        }
        if (file.size > 3 * 1024 * 1024) {
            replyErr.textContent = 'ขนาดรูปภาพต้องไม่เกิน 3 MB';
            replyErr.classList.remove('d-none');
            return;
        }
        replyErr.classList.add('d-none');
        if (pendingReplyObjectUrl) URL.revokeObjectURL(pendingReplyObjectUrl);
        pendingReplyImage = file;
        pendingReplyObjectUrl = URL.createObjectURL(file);
        replyImageThumb.src = pendingReplyObjectUrl;
        replyImageName.textContent = file.name || 'รูปภาพจากคลิปบอร์ด';
        replyImagePreview.classList.remove('d-none');
    }

    function clearPendingReplyImage() {
        pendingReplyImage = null;
        if (pendingReplyObjectUrl) {
            URL.revokeObjectURL(pendingReplyObjectUrl);
            pendingReplyObjectUrl = null;
        }
        if (replyImageFile) replyImageFile.value = '';
        replyImageThumb.src = '';
        replyImagePreview.classList.add('d-none');
    }

    replyAttachBtn?.addEventListener('click', () => replyImageFile?.click());
    replyImageFile?.addEventListener('change', () => {
        if (replyImageFile.files && replyImageFile.files[0]) {
            setPendingReplyImage(replyImageFile.files[0]);
        }
    });
    replyImageClearBtn?.addEventListener('click', clearPendingReplyImage);

    replyInput?.addEventListener('paste', (ev) => {
        const items = ev.clipboardData?.items;
        if (!items) return;
        for (const item of items) {
            if (item.type && item.type.startsWith('image/')) {
                const file = item.getAsFile();
                if (file) {
                    ev.preventDefault();
                    const ext = item.type === 'image/jpeg' ? 'jpg' : (item.type === 'image/webp' ? 'webp' : 'png');
                    const namedFile = new File([file], `pasted_${Date.now()}.${ext}`, { type: item.type });
                    setPendingReplyImage(namedFile);
                }
                break;
            }
        }
    });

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
                lastInboxSig = '';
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
                forceScrollBottomOnce = true;
                loadThread(true, true);
            }

            const inboxSig = data.chats.map(c =>
                `${c.id}|${c.unread_by_staff}|${c.status}|${c.visitor_typing ? 1 : 0}|${c.last_time_label}|${c.last_has_image ? 1 : 0}|${c.last_message || ''}|${c.avatar_url || ''}`
            ).join(';;') + `::active=${activeChatId}`;

            if (inboxSig === lastInboxSig) {
                return;
            }
            lastInboxSig = inboxSig;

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
                const previewMsg = c.last_message
                    ? esc(c.last_message)
                    : (c.last_has_image ? '<i class="bi bi-image me-1"></i>ส่งรูปภาพ' : 'ยังไม่มีข้อความ');
                const typingPreview = c.visitor_typing
                    ? '<span class="text-success fw-semibold"><i class="bi bi-three-dots me-1"></i>กำลังพิมพ์...</span>'
                    : `${prefix}${previewMsg}`;
                const avatarHtml = renderAvatar(c.avatar_url, c.sender_name, 'sk-chat-avatar-inbox', 'sk-chat-avatar-inbox-guest');

                return `
                    <div class="sk-inbox-item p-3 ${activeCls}" data-chat-id="${c.id}">
                        <div class="d-flex align-items-start gap-2">
                            ${avatarHtml}
                            <div class="min-w-0 flex-grow-1">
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
                                <div class="small text-secondary text-truncate">${typingPreview}</div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');

            inboxListEl.querySelectorAll('.sk-inbox-item').forEach(el => {
                el.addEventListener('click', () => {
                    activeChatId = Number(el.dataset.chatId);
                    staffEditingMsgId = null;
                    lastThreadSig = '';
                    forceScrollBottomOnce = true;
                    loadThread(true, true);
                    loadList();
                });
            });
        } catch (e) {}
    }

    async function sendStaffTyping(isTyping) {
        if (!activeChatId) return;
        try {
            await fetch(apiUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'typing',
                    csrf_token: csrfToken,
                    chat_id: activeChatId,
                    is_typing: isTyping ? 1 : 0
                })
            });
        } catch (e) {}
    }

    async function loadThread(markRead = false, forceRender = false) {
        if (!activeChatId) return;
        try {
            const res = await fetch(`${apiUrl}?mode=staff_thread&chat_id=${activeChatId}&mark_read=${markRead ? '1' : '0'}`, { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok || !data.chat) return;

            updateNavBadges(data.total_unread || 0);
            const c = data.chat;
            currentStatus = c.status;

            threadTitleEl.textContent = c.sender_name;
            if (threadHeaderAvatarEl) {
                threadHeaderAvatarEl.innerHTML = renderAvatar(c.avatar_url, c.sender_name, 'sk-chat-avatar-inbox', 'sk-chat-avatar-inbox-guest');
                threadHeaderAvatarEl.classList.remove('d-none');
            }
            const infoParts = [];
            if (c.sender_phone) infoParts.push('โทร. ' + c.sender_phone);
            if (c.member_username) infoParts.push('บัญชีผู้ใช้: ' + c.member_username);
            else infoParts.push('ผู้ติดต่อทั่วไป (ไม่ได้เข้าสู่ระบบ)');
            if (data.visitor_typing) infoParts.push('กำลังพิมพ์ข้อความ...');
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

            if (staffEditingMsgId !== null && !forceRender) {
                return;
            }

            const threadSig = (data.messages || []).map(m =>
                `${m.id}|${m.edited_at || ''}|${m.image_url || ''}|${m.sender_avatar_url || ''}|${m.message}`
            ).join(';;') + `::typing=${data.visitor_typing ? 1 : 0}::edit=${staffEditingMsgId || ''}`;

            if (!forceRender && threadSig === lastThreadSig) {
                return;
            }
            lastThreadSig = threadSig;

            const prevScrollTop = threadMsgEl.scrollTop;
            const atBottom = (threadMsgEl.scrollHeight - prevScrollTop - threadMsgEl.clientHeight) < 60;
            const typingHtml = data.visitor_typing
                ? `<div class="sk-typing-bubble"><span class="sk-typing-dots"><span></span><span></span><span></span></span><span>${esc(c.sender_name)} กำลังพิมพ์...</span></div>`
                : '';

            if ((!data.messages || data.messages.length === 0) && !typingHtml) {
                threadMsgEl.innerHTML = '<div class="text-center text-secondary small my-auto">ยังไม่มีข้อความในบทสนทนานี้ (ถูกรีเซ็ตหรือยังไม่เริ่มสนทนา)</div>';
            } else {
                const msgHtml = (data.messages || []).map(m => {
                    const isStaffMsg = m.sender_role === 'staff';
                    const cls = isStaffMsg ? 'sk-chat-msg-visitor' : 'sk-chat-msg-staff';
                    const rowCls = isStaffMsg ? 'sk-chat-row sk-chat-row-right' : 'sk-chat-row sk-chat-row-left';
                    const avatarHtml = renderAvatar(m.sender_avatar_url, m.sender_display_name, 'sk-chat-avatar', 'sk-chat-avatar-guest');
                    const who = `<div class="sk-chat-sender ${isStaffMsg ? 'text-gold' : 'text-navy'}">${esc(m.sender_display_name)}</div>`;
                    const editedTag = m.is_edited ? '<span>(แก้ไขแล้ว)</span>' : '';
                    const imgHtml = m.image_url
                        ? `<img src="${esc(m.image_url)}" alt="รูปภาพแนบ" class="sk-chat-msg-img mb-1 js-chat-img-zoom">`
                        : '';
                    const textHtml = m.message ? `<div class="sk-chat-text">${esc(m.message)}</div>` : '';

                    let actionsHtml = '';
                    if (m.can_edit || m.can_delete) {
                        actionsHtml = `<span class="sk-chat-msg-actions">`;
                        if (m.can_edit) {
                            actionsHtml += `<button type="button" class="sk-chat-act-btn js-s-edit-msg" data-id="${m.id}" title="แก้ไขข้อความ"><i class="bi bi-pencil"></i></button>`;
                        }
                        if (m.can_delete) {
                            actionsHtml += `<button type="button" class="sk-chat-act-btn js-s-del-msg" data-id="${m.id}" title="ลบข้อความ"><i class="bi bi-trash3"></i></button>`;
                        }
                        actionsHtml += `</span>`;
                    }

                    if (staffEditingMsgId === m.id) {
                        return `
                            <div class="${rowCls}">
                                ${isStaffMsg ? '' : avatarHtml}
                                <div class="sk-chat-msg ${cls} sk-chat-inline-edit" data-msg-id="${m.id}">
                                    ${who}
                                    ${imgHtml}
                                    <textarea class="form-control form-control-sm mb-1 js-s-edit-input" rows="2" maxlength="1500">${esc(m.message)}</textarea>
                                    <div class="d-flex justify-content-end gap-1">
                                        <button type="button" class="btn btn-sm btn-light py-0 px-2 js-s-edit-cancel" style="font-size:0.75rem;">ยกเลิก</button>
                                        <button type="button" class="btn btn-sm btn-sk py-0 px-2 js-s-edit-save" data-id="${m.id}" style="font-size:0.75rem;">บันทึก</button>
                                    </div>
                                </div>
                                ${isStaffMsg ? avatarHtml : ''}
                            </div>
                        `;
                    }

                    return `
                        <div class="${rowCls}">
                            ${isStaffMsg ? '' : avatarHtml}
                            <div class="sk-chat-msg ${cls}" data-msg-id="${m.id}">${who}${imgHtml}${textHtml}<div class="sk-chat-meta">${editedTag}<span>${esc(m.time_label)}</span>${actionsHtml}</div></div>
                            ${isStaffMsg ? avatarHtml : ''}
                        </div>
                    `;
                }).join('');
                threadMsgEl.innerHTML = msgHtml + typingHtml;
                if (atBottom || forceScrollBottomOnce) {
                    threadMsgEl.scrollTop = threadMsgEl.scrollHeight;
                    forceScrollBottomOnce = false;
                } else {
                    threadMsgEl.scrollTop = prevScrollTop;
                }

                threadMsgEl.querySelectorAll('.js-s-edit-msg').forEach(btn => {
                    btn.addEventListener('click', () => {
                        staffEditingMsgId = Number(btn.dataset.id);
                        loadThread(false, true).then(() => {
                            const inp = threadMsgEl.querySelector('.js-s-edit-input');
                            if (inp) { inp.focus(); inp.setSelectionRange(inp.value.length, inp.value.length); }
                        });
                    });
                });
                threadMsgEl.querySelectorAll('.js-s-edit-cancel').forEach(btn => {
                    btn.addEventListener('click', () => {
                        staffEditingMsgId = null;
                        loadThread(false, true);
                    });
                });
                threadMsgEl.querySelectorAll('.js-s-edit-save').forEach(btn => {
                    btn.addEventListener('click', async () => {
                        const msgId = Number(btn.dataset.id);
                        const box = btn.closest('.sk-chat-inline-edit');
                        const val = (box?.querySelector('.js-s-edit-input')?.value || '').trim();
                        if (!val) return;
                        btn.disabled = true;
                        try {
                            const r = await fetch(apiUrl, {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ action: 'edit_message', csrf_token: csrfToken, message_id: msgId, message: val })
                            });
                            const d = await r.json();
                            if (d.ok) {
                                staffEditingMsgId = null;
                                await loadThread(false, true);
                                await loadList();
                            } else {
                                alert(d.message || 'แก้ไขข้อความไม่สำเร็จ');
                                btn.disabled = false;
                            }
                        } catch (e) { btn.disabled = false; }
                    });
                });
                threadMsgEl.querySelectorAll('.js-s-del-msg').forEach(btn => {
                    btn.addEventListener('click', async () => {
                        const msgId = Number(btn.dataset.id);
                        if (!confirm('ต้องการลบข้อความนี้หรือไม่?')) return;
                        try {
                            const r = await fetch(apiUrl, {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ action: 'delete_message', csrf_token: csrfToken, message_id: msgId })
                            });
                            const d = await r.json();
                            if (d.ok) {
                                if (staffEditingMsgId === msgId) staffEditingMsgId = null;
                                await loadThread(false, true);
                                await loadList();
                            } else {
                                alert(d.message || 'ลบข้อความไม่สำเร็จ');
                            }
                        } catch (e) {}
                    });
                });
            }
        } catch (e) {}
    }

    document.querySelectorAll('.inbox-filter-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.inbox-filter-btn').forEach(b => {
                b.classList.remove('active');
            });
            btn.classList.add('active');
            currentFilter = btn.dataset.filter;
            loadList();
        });
    });

    let searchTimer = null;
    searchEl.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadList, 250);
    });

    replyInput.addEventListener('input', () => {
        if (!activeChatId) return;
        const now = Date.now();
        if (replyInput.value.trim() !== '') {
            if (now - lastStaffTypingSentAt > 1800) {
                lastStaffTypingSentAt = now;
                sendStaffTyping(true);
            }
            clearTimeout(staffTypingStopTimer);
            staffTypingStopTimer = setTimeout(() => sendStaffTyping(false), 3200);
        } else {
            clearTimeout(staffTypingStopTimer);
            sendStaffTyping(false);
        }
    });

    replyInput.addEventListener('blur', () => {
        clearTimeout(staffTypingStopTimer);
        sendStaffTyping(false);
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
        if (!msg && !pendingReplyImage) return;

        clearTimeout(staffTypingStopTimer);
        lastStaffTypingSentAt = 0;
        replySendBtn.disabled = true;
        try {
            const fd = new FormData();
            fd.append('action', 'send_staff');
            fd.append('csrf_token', csrfToken);
            fd.append('chat_id', String(activeChatId));
            fd.append('message', msg);
            if (pendingReplyImage) {
                fd.append('image', pendingReplyImage, pendingReplyImage.name || 'image.png');
            }
            const res = await fetch(apiUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: fd
            });
            const data = await res.json();
            if (!data.ok) {
                replyErr.textContent = data.message || 'ส่งข้อความไม่สำเร็จ';
                replyErr.classList.remove('d-none');
            } else {
                replyInput.value = '';
                clearPendingReplyImage();
                forceScrollBottomOnce = true;
                await loadThread(true, true);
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

    if (resetThreadBtn) {
        resetThreadBtn.addEventListener('click', async () => {
            if (!activeChatId) return;
            if (!confirm('ต้องการรีเซ็ตและล้างข้อความทั้งหมดในแชทของบุคคลนี้หรือไม่?')) return;
            resetThreadBtn.disabled = true;
            try {
                const res = await fetch(apiUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'reset_chat',
                        csrf_token: csrfToken,
                        chat_id: activeChatId
                    })
                });
                const data = await res.json();
                if (data.ok) {
                    staffEditingMsgId = null;
                    lastThreadSig = '';
                    await loadThread(true, true);
                    await loadList();
                } else {
                    alert(data.message || 'รีเซ็ตข้อความไม่สำเร็จ');
                }
            } catch (e) {}
            finally {
                resetThreadBtn.disabled = false;
            }
        });
    }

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
                await loadThread(true, true);
                await loadList();
            }
        } catch (e) {}
    });

    loadList();
    if (activeChatId > 0) {
        loadThread(true, true);
    }
    setInterval(() => {
        loadList();
        if (activeChatId > 0) {
            loadThread(true);
        }
    }, 2500);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
