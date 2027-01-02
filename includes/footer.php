</main>

<footer class="footer-sk py-4 py-md-5 no-print">
    <div class="sk-inner-container">
        <div class="row gy-3 align-items-center">
            <div class="col-md-7">
                <h6 class="fw-semibold text-white mb-1 d-flex align-items-center gap-2">
                    <i class="bi bi-heart-pulse-fill text-gold"></i>
                    <span><?= e($siteSettings['app_full_title'] ?? 'ศูนย์ฟื้นฟูสุขภาพ สุขใจใกล้บ้าน') ?></span>
                </h6>
                <p class="small mb-1 text-light opacity-75">
                    <i class="bi bi-geo-alt me-1 text-gold"></i>เทศบาลตำบลรังกาใหญ่ อำเภอพิมาย จังหวัดนครราชสีมา
                    <span class="mx-2">|</span>
                    <i class="bi bi-clock me-1 text-gold"></i>จันทร์ - ศุกร์ เวลา 09:00 - 16:00 น. (พัก 12:00 - 13:00 น.)
                </p>
                <p class="small mb-0 text-light opacity-75">
                    <i class="bi bi-telephone me-1 text-gold"></i>สอบถาม/จองคิว โทร. 098-6238254 (กุ้ง)
                    <span class="mx-2">|</span>
                    สาขาระบบสารสนเทศ คณะบริหารธุรกิจ มทร.อีสาน (2/2569)
                </p>
            </div>
            <div class="col-md-5 text-md-end small text-light opacity-75">
                <div>ผู้จัดทำ: ปัทมาภรณ์ ลีฬหาวุฒิ / ทักษดนัย เผยกลาง / พงศกร ธัญญเจริญ</div>
                <div>อาจารย์ที่ปรึกษา: อ.ดร.ศศิกานต์ ไพลกลาง / อ.ดร.วิรัตร บุตรวาปี</div>
            </div>
        </div>
    </div>
</footer>

<?php
$chatCurrentUser = $user ?? currentUser();
$chatIsStaffOrAdmin = $chatCurrentUser && in_array($chatCurrentUser['role'], ['staff', 'admin'], true);
$chatCurrentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$hideChatOnInbox = str_contains($chatCurrentScript, '/staff/messages.php');
$chatIcon3d = chatIconUrl();
?>
<?php if (!$hideChatOnInbox): ?>
<div id="skChatWidget" class="sk-chat-widget no-print"
     data-api-url="<?= e(baseUrl('api/chat.php')) ?>"
     data-csrf="<?= e(csrfToken()) ?>"
     data-is-staff="<?= $chatIsStaffOrAdmin ? '1' : '0' ?>"
     data-is-logged-in="<?= $chatCurrentUser ? '1' : '0' ?>"
     data-staff-inbox-url="<?= e(baseUrl('staff/messages.php')) ?>">

    <div id="skChatWindow" class="sk-chat-window d-none" role="dialog" aria-label="ช่องแชทติดต่อเจ้าหน้าที่">
        <div class="sk-chat-header">
            <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                <?php if ($chatIcon3d): ?>
                    <img src="<?= e($chatIcon3d) ?>" alt="ไอคอนแชท" class="chat-3d-icon-header">
                <?php else: ?>
                    <span class="bg-gold rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:34px;height:34px;">
                        <i class="bi bi-headset text-navy"></i>
                    </span>
                <?php endif; ?>
                <div class="lh-sm min-w-0 flex-grow-1">
                    <div class="fw-bold small text-white text-truncate">
                        <?= $chatIsStaffOrAdmin ? 'ข้อความสอบถามจากผู้รับบริการ' : 'แชทติดต่อเจ้าหน้าที่โดยตรง' ?>
                    </div>
                    <div id="skChatHeaderSub" class="opacity-75 text-truncate" style="font-size:0.72rem;color:#E2E8F0;">
                        <?= $chatIsStaffOrAdmin ? 'ข้อความล่าสุดที่ส่งเข้ามา' : ($siteSettings['app_name'] ?? 'สุขใจใกล้บ้าน') . ' • ตอบกลับโดยเจ้าหน้าที่ศูนย์ฯ' ?>
                    </div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <?php if (!$chatIsStaffOrAdmin): ?>
                    <button type="button" id="skChatResetBtn" class="sk-chat-reset-btn" title="รีเซ็ต/ล้างข้อความในแชทนี้ทั้งหมด">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ต
                    </button>
                <?php endif; ?>
                <button type="button" id="skChatCloseBtn" class="sk-chat-close-btn" aria-label="ปิดหน้าต่างแชท" title="ปิดหน้าต่างแชท">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </div>

        <?php if ($chatIsStaffOrAdmin): ?>
            <div id="skChatStaffPreview" class="sk-chat-messages">
                <div class="text-center text-secondary small py-4">กำลังโหลดข้อความล่าสุด...</div>
            </div>
            <div class="sk-chat-footer d-grid">
                <a href="<?= e(baseUrl('staff/messages.php')) ?>" class="btn btn-sk btn-sm">
                    <i class="bi bi-chat-square-text me-1"></i>เปิดกล่องข้อความและตอบกลับทั้งหมด
                </a>
            </div>
        <?php else: ?>
            <div id="skChatMessages" class="sk-chat-messages">
                <div class="sk-chat-msg sk-chat-msg-staff"><div class="sk-chat-sender text-navy"><i class="bi bi-hospital me-1 text-gold"></i>เจ้าหน้าที่ศูนย์ฟื้นฟูสุขภาพ</div><div class="sk-chat-text">สวัสดีครับ/ค่ะ ยินดีให้บริการสอบถามข้อมูลการจองคิว ตารางบริการ หรือคำแนะนำก่อนเข้ารับบริการ พิมพ์ข้อความส่งถึงเจ้าหน้าที่ได้เลยครับ/ค่ะ</div></div>
            </div>
            <form id="skChatForm" class="sk-chat-footer">
                <?php if (!$chatCurrentUser): ?>
                    <div id="skChatGuestFields" class="row g-2 mb-2">
                        <div class="col-7">
                            <input type="text" id="skChatGuestName" class="form-control form-control-sm" placeholder="ชื่อ-นามสกุลผู้ติดต่อ *" maxlength="100" required>
                        </div>
                        <div class="col-5">
                            <input type="tel" id="skChatGuestPhone" class="form-control form-control-sm font-mono" placeholder="เบอร์โทร (ถ้ามี)" maxlength="20">
                        </div>
                    </div>
                <?php endif; ?>
                <div id="skChatError" class="text-danger small mb-1 d-none"></div>
                <div id="skChatImagePreview" class="sk-chat-paste-preview d-none">
                    <img id="skChatImageThumb" src="" alt="ตัวอย่างรูปภาพ" class="sk-chat-paste-thumb">
                    <div class="small text-secondary flex-grow-1 text-truncate" id="skChatImageName">รูปภาพที่แนบ</div>
                    <button type="button" id="skChatImageClearBtn" class="btn btn-sm btn-outline-danger py-0 px-2" title="ลบรูปที่เลือก">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="sk-chat-composer">
                    <input type="file" id="skChatImageFile" accept="image/png,image/jpeg,image/webp" class="d-none">
                    <button type="button" id="skChatAttachBtn" class="sk-chat-attach-btn" title="แนบรูปภาพ หรือกด Ctrl+V เพื่อวางรูป">
                        <i class="bi bi-image"></i>
                    </button>
                    <input type="text" id="skChatInput" class="sk-chat-input-clean" placeholder="พิมพ์ข้อความ หรือวางรูป (Ctrl+V)..." maxlength="1000" autocomplete="off">
                    <button type="submit" id="skChatSendBtn" class="sk-chat-send-pill" title="ส่งข้อความ">
                        <i class="bi bi-send-fill"></i>
                        <span>ส่ง</span>
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <div class="text-end">
        <button type="button" id="skChatLauncher" class="sk-chat-launcher position-relative" aria-expanded="false">
            <?php if ($chatIcon3d): ?>
                <img src="<?= e($chatIcon3d) ?>" alt="แชท" class="chat-3d-icon">
            <?php else: ?>
                <i class="bi <?= $chatIsStaffOrAdmin ? 'bi-inbox-fill' : 'bi-chat-dots-fill' ?> fs-5 text-gold"></i>
            <?php endif; ?>
            <span><?= $chatIsStaffOrAdmin ? 'ข้อความติดต่อสอบถาม' : 'แชทติดต่อเจ้าหน้าที่' ?></span>
            <span id="skChatUnreadBadge" class="badge rounded-pill bg-danger <?= ($chatIsStaffOrAdmin && ($unreadStaffChats ?? 0) > 0) ? '' : 'd-none' ?>">
                <?= $chatIsStaffOrAdmin ? (int)($unreadStaffChats ?? 0) : 0 ?>
            </span>
        </button>
    </div>
</div>
<?php endif; ?>

<!-- Lightbox แสดงรูปภาพขนาดใหญ่ในแชท -->
<div id="skChatImgLightbox" class="sk-chat-lightbox d-none" role="dialog" aria-label="ดูรูปภาพขนาดใหญ่">
    <button type="button" id="skChatLightboxClose" class="btn btn-light btn-sm position-fixed top-0 end-0 m-3 rounded-circle shadow" style="width:36px;height:36px;" aria-label="ปิดรูปภาพ">
        <i class="bi bi-x-lg"></i>
    </button>
    <img id="skChatLightboxImg" src="" alt="รูปภาพในแชท">
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="<?= e(baseUrl('assets/js/app.js')) ?>?v=<?= (int)@filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const qrModal = document.getElementById('centerQrModal');
    if (qrModal) {
        qrModal.addEventListener('shown.bs.modal', () => {
            const targetUrl = window.location.origin + <?= json_encode(baseUrl('user/book.php')) ?>;
            const input = document.getElementById('centerBookingLinkInput');
            if (input) input.value = targetUrl;
            const box = document.getElementById('centerQrBox');
            if (box && box.childElementCount === 0 && typeof QRCode !== 'undefined') {
                new QRCode(box, { text: targetUrl, width: 180, height: 180, colorDark: '#0B2D5C', colorLight: '#ffffff' });
            }
        });
    }

    const widget = document.getElementById('skChatWidget');
    if (widget) {
        const apiUrl = widget.dataset.apiUrl;
        const csrfToken = widget.dataset.csrf;
        const isStaff = widget.dataset.isStaff === '1';
        const staffInboxUrl = widget.dataset.staffInboxUrl;
        const winEl = document.getElementById('skChatWindow');
        const launcher = document.getElementById('skChatLauncher');
        const closeBtn = document.getElementById('skChatCloseBtn');
        const unreadBadge = document.getElementById('skChatUnreadBadge');
        const navBadges = document.querySelectorAll('.js-staff-chat-badge');

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function updateBadge(count) {
            const n = Number(count) || 0;
            if (unreadBadge) {
                unreadBadge.textContent = n;
                unreadBadge.classList.toggle('d-none', n <= 0);
            }
            if (isStaff) {
                navBadges.forEach(el => {
                    el.textContent = n;
                    el.classList.toggle('d-none', n <= 0);
                });
            }
        }

        function isOpen() {
            return !winEl.classList.contains('d-none');
        }

        async function loadStaffPreview() {
            const listEl = document.getElementById('skChatStaffPreview');
            if (!listEl) return;
            try {
                const res = await fetch(`${apiUrl}?mode=staff_list`, { credentials: 'same-origin' });
                const data = await res.json();
                if (!data.ok) return;
                updateBadge(data.total_unread || 0);
                if (!isOpen()) return;
                if (!data.chats || data.chats.length === 0) {
                    listEl.innerHTML = '<div class="text-center text-secondary small py-4"><i class="bi bi-chat-square fs-3 d-block mb-2 opacity-50"></i>ยังไม่มีข้อความสอบถามเข้ามา</div>';
                    return;
                }
                listEl.innerHTML = data.chats.slice(0, 8).map(c => {
                    const unread = Number(c.unread_by_staff) > 0
                        ? `<span class="badge bg-danger rounded-pill">${c.unread_by_staff}</span>` : '';
                    const phone = c.sender_phone ? `<span class="text-muted ms-1">(${escapeHtml(c.sender_phone)})</span>` : '';
                    const avHtml = c.avatar_url
                        ? `<img src="${escapeHtml(c.avatar_url)}" alt="${escapeHtml(c.sender_name)}" class="sk-chat-avatar">`
                        : `<span class="sk-chat-avatar-guest">${escapeHtml((String(c.sender_name || '').trim().charAt(0) || '?').toUpperCase())}</span>`;
                    const msgPreview = c.last_message
                        ? escapeHtml(c.last_message)
                        : (c.last_has_image ? '<i class="bi bi-image me-1"></i>ส่งรูปภาพ' : '');
                    return `
                        <a href="${staffInboxUrl}?chat_id=${c.id}" class="sk-inbox-item text-decoration-none bg-white border rounded-3 p-2 mb-1 d-flex align-items-start gap-2 shadow-sm">
                            ${avHtml}
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex justify-content-between align-items-center mb-1 gap-1">
                                    <span class="fw-semibold text-navy small text-truncate">${escapeHtml(c.sender_name)}${phone}</span>
                                    <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                        ${unread}
                                        <small class="text-muted font-mono" style="font-size:0.7rem;">${escapeHtml(c.last_time_label)}</small>
                                    </div>
                                </div>
                                <div class="small text-secondary text-truncate">${msgPreview}</div>
                            </div>
                        </a>
                    `;
                }).join('');
            } catch (e) {}
        }

        let visitorEditingId = null;
        let lastTypingSentAt = 0;
        let typingStopTimer = null;
        let lastVisitorThreadSig = '';
        let visitorForceScrollBottom = false;
        let pendingVisitorImage = null;
        let pendingVisitorObjUrl = null;
        const defaultSubTitle = <?= json_encode(($siteSettings['app_name'] ?? 'สุขใจใกล้บ้าน') . ' • ตอบกลับโดยเจ้าหน้าที่ศูนย์ฯ') ?>;

        function renderMsgAvatar(url, name) {
            if (url) {
                return `<img src="${escapeHtml(url)}" alt="${escapeHtml(name)}" class="sk-chat-avatar">`;
            }
            const ch = (String(name || '').trim().charAt(0) || '?').toUpperCase();
            return `<span class="sk-chat-avatar-guest">${escapeHtml(ch)}</span>`;
        }

        async function sendVisitorTyping(isTyping) {
            if (isStaff) return;
            try {
                await fetch(apiUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'typing',
                        csrf_token: csrfToken,
                        is_typing: isTyping ? 1 : 0
                    })
                });
            } catch (e) {}
        }

        async function loadVisitorMessages(markRead = false, forceRender = false) {
            const msgBox = document.getElementById('skChatMessages');
            const guestFields = document.getElementById('skChatGuestFields');
            const guestName = document.getElementById('skChatGuestName');
            const guestPhone = document.getElementById('skChatGuestPhone');
            const headerSub = document.getElementById('skChatHeaderSub');
            if (!msgBox) return;
            try {
                const res = await fetch(`${apiUrl}?mode=my&mark_read=${markRead ? '1' : '0'}`, { credentials: 'same-origin' });
                const data = await res.json();
                if (!data.ok) return;
                updateBadge(markRead ? 0 : (data.unread_count || 0));

                if (data.chat && guestFields) {
                    if (guestName && !guestName.value) guestName.value = data.chat.sender_name || '';
                    if (guestPhone && !guestPhone.value) guestPhone.value = data.chat.sender_phone || '';
                    if (data.messages && data.messages.length > 0) {
                        guestFields.classList.add('d-none');
                    } else {
                        guestFields.classList.remove('d-none');
                    }
                }

                if (headerSub && !isStaff) {
                    headerSub.textContent = data.staff_typing
                        ? ((data.staff_typing_name || 'เจ้าหน้าที่') + ' กำลังพิมพ์...')
                        : defaultSubTitle;
                }

                if (!isOpen()) return;
                if (visitorEditingId !== null && !forceRender) {
                    return;
                }

                const vSig = (data.messages || []).map(m =>
                    `${m.id}|${m.edited_at || ''}|${m.image_url || ''}|${m.sender_avatar_url || ''}|${m.message}`
                ).join(';;') + `::typing=${data.staff_typing ? 1 : 0}::edit=${visitorEditingId || ''}`;

                if (!forceRender && vSig === lastVisitorThreadSig) {
                    return;
                }
                lastVisitorThreadSig = vSig;

                const welcome = `<div class="sk-chat-msg sk-chat-msg-staff"><div class="sk-chat-sender text-navy"><i class="bi bi-hospital me-1 text-gold"></i>เจ้าหน้าที่ศูนย์ฟื้นฟูสุขภาพ</div><div class="sk-chat-text">สวัสดีครับ/ค่ะ ยินดีให้บริการสอบถามข้อมูลการจองคิว ตารางบริการ หรือคำแนะนำก่อนเข้ารับบริการ พิมพ์ข้อความส่งถึงเจ้าหน้าที่ได้เลยครับ/ค่ะ</div></div>`;
                const items = (data.messages || []).map(m => {
                    const isVisitorMsg = m.sender_role === 'visitor';
                    const cls = isVisitorMsg ? 'sk-chat-msg-visitor' : 'sk-chat-msg-staff';
                    const rowCls = isVisitorMsg ? 'sk-chat-row sk-chat-row-right' : 'sk-chat-row sk-chat-row-left';
                    const avatarHtml = renderMsgAvatar(m.sender_avatar_url, m.sender_display_name);
                    const who = m.sender_role === 'staff'
                        ? `<div class="sk-chat-sender text-navy"><i class="bi bi-person-badge me-1 text-gold"></i>${escapeHtml(m.sender_display_name)}</div>`
                        : '';
                    const editedTag = m.is_edited ? '<span>(แก้ไขแล้ว)</span>' : '';
                    const imgHtml = m.image_url
                        ? `<img src="${escapeHtml(m.image_url)}" alt="รูปภาพแนบ" class="sk-chat-msg-img mb-1 js-chat-img-zoom">`
                        : '';
                    const textHtml = m.message ? `<div class="sk-chat-text">${escapeHtml(m.message)}</div>` : '';

                    let actionsHtml = '';
                    if (m.can_edit || m.can_delete) {
                        actionsHtml = `<span class="sk-chat-msg-actions">`;
                        if (m.can_edit) {
                            actionsHtml += `<button type="button" class="sk-chat-act-btn js-v-edit-msg" data-id="${m.id}" title="แก้ไขข้อความ"><i class="bi bi-pencil"></i></button>`;
                        }
                        if (m.can_delete) {
                            actionsHtml += `<button type="button" class="sk-chat-act-btn js-v-del-msg" data-id="${m.id}" title="ลบข้อความ"><i class="bi bi-trash3"></i></button>`;
                        }
                        actionsHtml += `</span>`;
                    }

                    if (visitorEditingId === m.id) {
                        return `
                            <div class="${rowCls}">
                                ${isVisitorMsg ? '' : avatarHtml}
                                <div class="sk-chat-msg ${cls} sk-chat-inline-edit" data-msg-id="${m.id}">
                                    ${who}
                                    ${imgHtml}
                                    <textarea class="form-control form-control-sm mb-1 js-v-edit-input" rows="2" maxlength="1500">${escapeHtml(m.message)}</textarea>
                                    <div class="d-flex justify-content-end gap-1">
                                        <button type="button" class="btn btn-sm btn-light py-0 px-2 js-v-edit-cancel" style="font-size:0.72rem;">ยกเลิก</button>
                                        <button type="button" class="btn btn-sm btn-sk py-0 px-2 js-v-edit-save" data-id="${m.id}" style="font-size:0.72rem;">บันทึก</button>
                                    </div>
                                </div>
                                ${isVisitorMsg ? avatarHtml : ''}
                            </div>
                        `;
                    }

                    return `
                        <div class="${rowCls}">
                            ${isVisitorMsg ? '' : avatarHtml}
                            <div class="sk-chat-msg ${cls}" data-msg-id="${m.id}" data-raw="${escapeHtml(m.message)}">${who}${imgHtml}${textHtml}<div class="sk-chat-meta">${editedTag}<span>${escapeHtml(m.time_label)}</span>${actionsHtml}</div></div>
                            ${isVisitorMsg ? avatarHtml : ''}
                        </div>
                    `;
                }).join('');

                const typingHtml = data.staff_typing
                    ? `<div class="sk-typing-bubble"><span class="sk-typing-dots"><span></span><span></span><span></span></span><span>${escapeHtml(data.staff_typing_name || 'เจ้าหน้าที่')} กำลังพิมพ์...</span></div>`
                    : '';

                const prevScrollTop = msgBox.scrollTop;
                const atBottom = (msgBox.scrollHeight - prevScrollTop - msgBox.clientHeight) < 50;
                msgBox.innerHTML = welcome + items + typingHtml;
                if (atBottom || visitorForceScrollBottom) {
                    msgBox.scrollTop = msgBox.scrollHeight;
                    visitorForceScrollBottom = false;
                } else {
                    msgBox.scrollTop = prevScrollTop;
                }

                // ผูกปุ่มแก้ไข/ลบข้อความ
                msgBox.querySelectorAll('.js-v-edit-msg').forEach(btn => {
                    btn.addEventListener('click', () => {
                        visitorEditingId = Number(btn.dataset.id);
                        loadVisitorMessages(false, true).then(() => {
                            const inp = msgBox.querySelector('.js-v-edit-input');
                            if (inp) { inp.focus(); inp.setSelectionRange(inp.value.length, inp.value.length); }
                        });
                    });
                });
                msgBox.querySelectorAll('.js-v-edit-cancel').forEach(btn => {
                    btn.addEventListener('click', () => {
                        visitorEditingId = null;
                        loadVisitorMessages(false, true);
                    });
                });
                msgBox.querySelectorAll('.js-v-edit-save').forEach(btn => {
                    btn.addEventListener('click', async () => {
                        const msgId = Number(btn.dataset.id);
                        const box = btn.closest('.sk-chat-inline-edit');
                        const val = (box?.querySelector('.js-v-edit-input')?.value || '').trim();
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
                                visitorEditingId = null;
                                await loadVisitorMessages(false, true);
                            } else {
                                alert(d.message || 'แก้ไขข้อความไม่สำเร็จ');
                                btn.disabled = false;
                            }
                        } catch (e) { btn.disabled = false; }
                    });
                });
                msgBox.querySelectorAll('.js-v-del-msg').forEach(btn => {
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
                                if (visitorEditingId === msgId) visitorEditingId = null;
                                await loadVisitorMessages(false, true);
                            } else {
                                alert(d.message || 'ลบข้อความไม่สำเร็จ');
                            }
                        } catch (e) {}
                    });
                });
            } catch (e) {}
        }

        function toggleChat(openState) {
            const next = typeof openState === 'boolean' ? openState : !isOpen();
            winEl.classList.toggle('d-none', !next);
            launcher.setAttribute('aria-expanded', next ? 'true' : 'false');
            if (next) {
                if (isStaff) {
                    loadStaffPreview();
                } else {
                    visitorForceScrollBottom = true;
                    lastVisitorThreadSig = '';
                    loadVisitorMessages(true, true);
                    document.getElementById('skChatInput')?.focus();
                }
            }
        }

        launcher.addEventListener('click', () => toggleChat());
        closeBtn.addEventListener('click', () => toggleChat(false));

        const resetBtn = document.getElementById('skChatResetBtn');
        if (resetBtn) {
            resetBtn.addEventListener('click', async () => {
                if (!confirm('ต้องการรีเซ็ตและล้างข้อความทั้งหมดในแชทนี้หรือไม่?')) return;
                resetBtn.disabled = true;
                try {
                    const res = await fetch(apiUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'reset_chat', csrf_token: csrfToken })
                    });
                    const data = await res.json();
                    if (data.ok) {
                        visitorEditingId = null;
                        await loadVisitorMessages(true, true);
                    } else {
                        alert(data.message || 'รีเซ็ตข้อความไม่สำเร็จ');
                    }
                } catch (e) {}
                finally {
                    resetBtn.disabled = false;
                }
            });
        }

        const form = document.getElementById('skChatForm');
        if (form) {
            const chatInputEl = document.getElementById('skChatInput');
            const errEl = document.getElementById('skChatError');
            const attachBtn = document.getElementById('skChatAttachBtn');
            const fileInputEl = document.getElementById('skChatImageFile');
            const previewWrap = document.getElementById('skChatImagePreview');
            const previewThumb = document.getElementById('skChatImageThumb');
            const previewName = document.getElementById('skChatImageName');
            const clearImgBtn = document.getElementById('skChatImageClearBtn');

            function setPendingVisitorImage(file) {
                if (!file) return;
                const allowed = ['image/png', 'image/jpeg', 'image/webp'];
                if (!allowed.includes(file.type)) {
                    errEl.textContent = 'รองรับเฉพาะไฟล์รูปภาพ PNG, JPG, JPEG หรือ WEBP เท่านั้น';
                    errEl.classList.remove('d-none');
                    return;
                }
                if (file.size > 3 * 1024 * 1024) {
                    errEl.textContent = 'ขนาดรูปภาพต้องไม่เกิน 3 MB';
                    errEl.classList.remove('d-none');
                    return;
                }
                errEl.classList.add('d-none');
                if (pendingVisitorObjUrl) URL.revokeObjectURL(pendingVisitorObjUrl);
                pendingVisitorImage = file;
                pendingVisitorObjUrl = URL.createObjectURL(file);
                previewThumb.src = pendingVisitorObjUrl;
                previewName.textContent = file.name || 'รูปภาพจากคลิปบอร์ด';
                previewWrap?.classList.remove('d-none');
            }

            function clearPendingVisitorImage() {
                pendingVisitorImage = null;
                if (pendingVisitorObjUrl) {
                    URL.revokeObjectURL(pendingVisitorObjUrl);
                    pendingVisitorObjUrl = null;
                }
                if (fileInputEl) fileInputEl.value = '';
                if (previewThumb) previewThumb.src = '';
                previewWrap?.classList.add('d-none');
            }

            attachBtn?.addEventListener('click', () => fileInputEl?.click());
            fileInputEl?.addEventListener('change', () => {
                if (fileInputEl.files && fileInputEl.files[0]) {
                    setPendingVisitorImage(fileInputEl.files[0]);
                }
            });
            clearImgBtn?.addEventListener('click', clearPendingVisitorImage);

            if (chatInputEl) {
                chatInputEl.addEventListener('paste', (ev) => {
                    const items = ev.clipboardData?.items;
                    if (!items) return;
                    for (const item of items) {
                        if (item.type && item.type.startsWith('image/')) {
                            const file = item.getAsFile();
                            if (file) {
                                ev.preventDefault();
                                const ext = item.type === 'image/jpeg' ? 'jpg' : (item.type === 'image/webp' ? 'webp' : 'png');
                                const namedFile = new File([file], `pasted_${Date.now()}.${ext}`, { type: item.type });
                                setPendingVisitorImage(namedFile);
                            }
                            break;
                        }
                    }
                });
                chatInputEl.addEventListener('input', () => {
                    const now = Date.now();
                    if (chatInputEl.value.trim() !== '') {
                        if (now - lastTypingSentAt > 1800) {
                            lastTypingSentAt = now;
                            sendVisitorTyping(true);
                        }
                        clearTimeout(typingStopTimer);
                        typingStopTimer = setTimeout(() => sendVisitorTyping(false), 3200);
                    } else {
                        clearTimeout(typingStopTimer);
                        sendVisitorTyping(false);
                    }
                });
                chatInputEl.addEventListener('blur', () => {
                    clearTimeout(typingStopTimer);
                    sendVisitorTyping(false);
                });
            }

            form.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                const inputEl = document.getElementById('skChatInput');
                const sendBtn = document.getElementById('skChatSendBtn');
                const guestNameEl = document.getElementById('skChatGuestName');
                const guestPhoneEl = document.getElementById('skChatGuestPhone');

                const msg = (inputEl?.value || '').trim();
                const senderName = guestNameEl ? guestNameEl.value.trim() : '';
                const senderPhone = guestPhoneEl ? guestPhoneEl.value.trim() : '';

                errEl.classList.add('d-none');
                if (guestNameEl && !document.getElementById('skChatGuestFields')?.classList.contains('d-none') && !senderName) {
                    errEl.textContent = 'กรุณากรอกชื่อ-นามสกุลก่อนส่งข้อความ';
                    errEl.classList.remove('d-none');
                    guestNameEl.focus();
                    return;
                }
                if (!msg && !pendingVisitorImage) {
                    inputEl?.focus();
                    return;
                }

                clearTimeout(typingStopTimer);
                lastTypingSentAt = 0;
                sendBtn.disabled = true;
                try {
                    const fd = new FormData();
                    fd.append('action', 'send_visitor');
                    fd.append('csrf_token', csrfToken);
                    fd.append('sender_name', senderName);
                    fd.append('sender_phone', senderPhone);
                    fd.append('message', msg);
                    if (pendingVisitorImage) {
                        fd.append('image', pendingVisitorImage, pendingVisitorImage.name || 'image.png');
                    }
                    const res = await fetch(apiUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: fd
                    });
                    const data = await res.json();
                    if (!data.ok) {
                        errEl.textContent = data.message || 'ส่งข้อความไม่สำเร็จ';
                        errEl.classList.remove('d-none');
                    } else {
                        inputEl.value = '';
                        clearPendingVisitorImage();
                        visitorForceScrollBottom = true;
                        await loadVisitorMessages(true, true);
                    }
                } catch (e) {
                    errEl.textContent = 'ไม่สามารถเชื่อมต่อระบบแชทได้ กรุณาลองใหม่';
                    errEl.classList.remove('d-none');
                } finally {
                    sendBtn.disabled = false;
                    inputEl?.focus();
                }
            });
        }

        // Initial check & adaptive real-time polling (2s while open, 6s in background)
        if (isStaff) {
            loadStaffPreview();
            setInterval(loadStaffPreview, 5000);
        } else {
            loadVisitorMessages(false);
            let tick = 0;
            setInterval(() => {
                tick++;
                if (isOpen()) {
                    loadVisitorMessages(true);
                } else if (tick % 3 === 0) {
                    loadVisitorMessages(false);
                }
            }, 2000);
        }
    }

    <?php if ($chatIsStaffOrAdmin): ?>
    // Live polling for ALL incoming user data alerts (bookings, patients, admin users, chats)
    (function initStaffIncomingAlerts() {
        const alertApiUrl = <?= json_encode(baseUrl('api/staff_alerts.php')) ?>;
        const staffDashUrl = <?= json_encode(baseUrl('staff/dashboard.php?date=')) ?>;
        const patientsUrl = <?= json_encode(baseUrl('staff/patients.php')) ?>;
        const messagesUrl = <?= json_encode(baseUrl('staff/messages.php')) ?>;
        let prevCounts = {
            new_bookings: <?= (int)($newBookingsAlert ?? 0) ?>,
            new_patients: <?= (int)($newPatientsAlert ?? 0) ?>,
            new_admin_users: <?= (int)($newAdminUsersAlert ?? 0) ?>,
            unread_chats: <?= (int)($unreadStaffChats ?? 0) ?>,
            overdue_close_count: <?= (int)($overdueCloseAlert ?? 0) ?>,
            auto_cancelled_today_count: <?= (int)($autoCancelledTodayAlert ?? 0) ?>
        };

        function setBellBadgeStaff(count) {
            const n = Number(count) || 0;
            let bellBadge = document.getElementById('notifUnreadBadge');
            const bellBtn = document.querySelector('[data-bs-target="#notifOffcanvas"]');
            if (n > 0) {
                if (!bellBadge && bellBtn) {
                    bellBadge = document.createElement('span');
                    bellBadge.id = 'notifUnreadBadge';
                    bellBadge.className = 'position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger';
                    bellBtn.appendChild(bellBadge);
                }
                if (bellBadge) bellBadge.textContent = n;
            } else if (bellBadge) {
                bellBadge.remove();
            }
        }

        function setBadgeGroup(selector, count) {
            const n = Number(count) || 0;
            document.querySelectorAll(selector).forEach(el => {
                el.textContent = n;
                el.classList.toggle('d-none', n <= 0);
            });
        }

        function showAlertToast(titleHtml, items, fallbackUrl, fallbackLabel) {
            const old = document.getElementById('skLiveAlertToast');
            if (old) old.remove();
            const toast = document.createElement('div');
            toast.id = 'skLiveAlertToast';
            toast.className = 'sk-toast-alert no-print';
            let bodyHtml = '';
            if (items && items.length > 0) {
                bodyHtml = items.slice(0, 3).map(it => `
                    <a href="${it.url}" class="d-block text-decoration-none bg-white bg-opacity-10 rounded-2 px-2 py-1 mt-1 text-white border border-warning border-opacity-25">
                        ${it.html}
                    </a>
                `).join('');
            } else {
                bodyHtml = `<a href="${fallbackUrl}" class="btn btn-sm btn-sk mt-2 py-0 px-2" style="font-size:0.78rem;">${fallbackLabel}</a>`;
            }
            toast.innerHTML = `
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div class="small flex-grow-1">
                        <div class="fw-bold text-warning mb-1"><i class="bi bi-bell-fill me-1"></i>${titleHtml}</div>
                        ${bodyHtml}
                    </div>
                    <button type="button" class="btn-close btn-close-white btn-sm flex-shrink-0" aria-label="ปิด"></button>
                </div>
            `;
            toast.querySelector('.btn-close').addEventListener('click', () => toast.remove());
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 12000);
        }

        async function pollAlerts() {
            try {
                const res = await fetch(alertApiUrl, { credentials: 'same-origin' });
                const data = await res.json();
                if (!data.ok) return;

                setBadgeGroup('.js-alert-bookings', data.new_bookings);
                setBadgeGroup('.js-alert-queue-total', (Number(data.new_bookings) || 0) + (Number(data.overdue_close_count) || 0));
                setBadgeGroup('.js-alert-data-menu', data.new_bookings);
                setBadgeGroup('.js-alert-patients', data.new_patients);
                setBadgeGroup('.js-alert-admin-users', data.new_admin_users);
                setBadgeGroup('.js-staff-chat-badge', data.unread_chats);
                if (typeof data.unread_notifications !== 'undefined') {
                    setBellBadgeStaff(data.unread_notifications);
                }

                const newAutoCancelled = Number(data.auto_cancelled_newly) || 0;
                const todayAutoCount = Number(data.auto_cancelled_today_count) || 0;
                if (newAutoCancelled > 0 || todayAutoCount > prevCounts.auto_cancelled_today_count) {
                    const rawList = (data.auto_cancelled_newly_items && data.auto_cancelled_newly_items.length > 0)
                        ? data.auto_cancelled_newly_items
                        : (data.auto_cancelled_today_items || []);
                    const items = rawList.map(ac => ({
                        url: ac.url,
                        html: `<div class="fw-semibold text-warning">${escapeHtml(ac.booking_code)} • ${escapeHtml(ac.patient_name)} <span class="badge bg-danger ms-1">ยกเลิกอัตโนมัติ</span></div><div style="font-size:0.76rem;">${escapeHtml(ac.service_name)} • ${escapeHtml(ac.booking_date_th)} (${escapeHtml(ac.time_slot)})</div>`
                    }));
                    const acCount = newAutoCancelled > 0 ? newAutoCancelled : Math.max(1, todayAutoCount - prevCounts.auto_cancelled_today_count);
                    showAlertToast(`ระบบยกเลิกคิวอัตโนมัติ (${acCount} รายการ)`, items, staffDashUrl, 'เปิดดูรายการคิว');

                    if (typeof window.skReloadCalendar === 'function') {
                        try { window.skReloadCalendar(); } catch (err) {}
                    }
                    // หากเจ้าหน้าที่กำลังเปิดหน้าจัดการคิวบริการอยู่ ให้รีเฟรชตารางคิวทันทีเมื่อไม่มีหน้าต่าง Modal เปิดอยู่
                    if (window.location.pathname.indexOf('/staff/dashboard.php') !== -1 && !document.querySelector('.modal.show')) {
                        setTimeout(() => { window.location.reload(); }, 1800);
                    }
                }
                if ((Number(data.overdue_close_count) || 0) > prevCounts.overdue_close_count) {
                    const items = (data.overdue_close_items || []).map(o => ({
                        url: o.url,
                        html: `<div class="fw-semibold text-warning">${escapeHtml(o.patient_name)} <span class="badge bg-danger ms-1">เลย ${escapeHtml(o.overdue_text)}</span></div><div style="font-size:0.76rem;">${escapeHtml(o.service_name)} • ${escapeHtml(o.booking_date_th)} (${escapeHtml(o.time_slot)}) — ยังไม่ปิดงาน</div>`
                    }));
                    showAlertToast(`แจ้งเตือนลืมปิดงานบริการ (${data.overdue_close_count} รายการ)`, items, staffDashUrl, 'เปิดดูและปิดงาน');
                }
                if (data.new_bookings > prevCounts.new_bookings) {
                    const items = (data.new_booking_items || []).map(b => ({
                        url: b.url,
                        html: `<div class="fw-semibold text-warning">${escapeHtml(b.patient_name)}</div><div style="font-size:0.76rem;">จอง: ${escapeHtml(b.service_name)} • ${escapeHtml(b.booking_date_th)} (${escapeHtml(b.time_slot)})</div>`
                    }));
                    showAlertToast(`มีรายการจองคิวใหม่ (${data.new_bookings} รายการ)`, items, staffDashUrl, 'เปิดดูคิวทันที');
                }
                if (data.new_patients > prevCounts.new_patients) {
                    const items = (data.new_patient_items || []).map(p => ({
                        url: p.url,
                        html: `<div class="fw-semibold text-warning">${escapeHtml(p.full_name)}</div><div style="font-size:0.76rem;">โทร. ${escapeHtml(p.phone || '-')} • คลิกเพื่อดูประวัติ/OPD</div>`
                    }));
                    showAlertToast(`มีผู้รับบริการลงทะเบียนใหม่ (${data.new_patients} ราย)`, items, patientsUrl, 'เปิดดูรายชื่อ');
                }
                if (data.unread_chats > prevCounts.unread_chats) {
                    const items = (data.unread_chat_items || []).map(c => ({
                        url: c.url,
                        html: `<div class="fw-semibold text-warning">${escapeHtml(c.sender_name)}</div><div style="font-size:0.76rem;" class="text-truncate">${escapeHtml(c.last_message || '')}</div>`
                    }));
                    showAlertToast(`มีข้อความแชทสอบถามใหม่ (${data.unread_chats} ข้อความ)`, items, messagesUrl, 'เปิดกล่องข้อความ');
                }

                prevCounts = {
                    new_bookings: Number(data.new_bookings) || 0,
                    new_patients: Number(data.new_patients) || 0,
                    new_admin_users: Number(data.new_admin_users) || 0,
                    unread_chats: Number(data.unread_chats) || 0,
                    overdue_close_count: Number(data.overdue_close_count) || 0,
                    auto_cancelled_today_count: todayAutoCount
                };
            } catch (e) {}
        }

        setInterval(pollAlerts, 6000);
    })();
    <?php endif; ?>

    <?php if (!empty($user) && $user['role'] === 'user'): ?>
    // Live polling for user booking status updates ("การจองของฉัน" highlight badge)
    (function initUserBookingUpdateAlerts() {
        const userAlertUrl = <?= json_encode(baseUrl('api/user_alerts.php')) ?>;
        const myBookingsUrl = <?= json_encode(baseUrl('user/bookings.php')) ?>;
        let prevUpdates = <?= (int)($userBookingUpdateCount ?? 0) ?>;

        function setUserBadge(count) {
            const n = Number(count) || 0;
            document.querySelectorAll('.js-user-booking-updates').forEach(el => {
                el.textContent = n;
                el.classList.toggle('d-none', n <= 0);
            });
        }

        function setBellBadge(count) {
            const n = Number(count) || 0;
            let bellBadge = document.getElementById('notifUnreadBadge');
            const bellBtn = document.querySelector('[data-bs-target="#notifOffcanvas"]');
            if (n > 0) {
                if (!bellBadge && bellBtn) {
                    bellBadge = document.createElement('span');
                    bellBadge.id = 'notifUnreadBadge';
                    bellBadge.className = 'position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger';
                    bellBtn.appendChild(bellBadge);
                }
                if (bellBadge) bellBadge.textContent = n;
            } else if (bellBadge) {
                bellBadge.remove();
            }
        }

        function showUserUpdateToast(count, items) {
            const old = document.getElementById('skUserAlertToast');
            if (old) old.remove();
            const toast = document.createElement('div');
            toast.id = 'skUserAlertToast';
            toast.className = 'sk-toast-alert no-print';
            let bodyHtml = '';
            if (items && items.length > 0) {
                bodyHtml = items.slice(0, 3).map(it => `
                    <a href="${it.url}" class="d-block text-decoration-none bg-white bg-opacity-10 rounded-2 px-2 py-1 mt-1 text-white border border-warning border-opacity-25">
                        <div class="fw-semibold text-warning">${escapeHtml(it.title)}</div>
                        <div style="font-size:0.76rem;">${escapeHtml(it.message)}</div>
                    </a>
                `).join('');
            } else {
                bodyHtml = `<a href="${myBookingsUrl}" class="btn btn-sm btn-sk mt-2 py-0 px-2" style="font-size:0.78rem;">เปิดดูการจองของฉัน</a>`;
            }
            toast.innerHTML = `
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div class="small flex-grow-1">
                        <div class="fw-bold text-warning mb-1"><i class="bi bi-bell-fill me-1"></i>สถานะการจองของท่านมีการอัปเดต (${count} รายการ)</div>
                        ${bodyHtml}
                    </div>
                    <button type="button" class="btn-close btn-close-white btn-sm flex-shrink-0" aria-label="ปิด"></button>
                </div>
            `;
            toast.querySelector('.btn-close').addEventListener('click', () => toast.remove());
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 12000);
        }

        async function pollUserAlerts() {
            try {
                const res = await fetch(userAlertUrl, { credentials: 'same-origin' });
                const data = await res.json();
                if (!data.ok) return;

                const newCount = Number(data.unread_booking_updates) || 0;
                setUserBadge(newCount);
                setBellBadge(data.unread_notifications);

                if (newCount > prevUpdates) {
                    showUserUpdateToast(newCount, data.items || []);
                }
                prevUpdates = newCount;
            } catch (e) {}
        }

        setInterval(pollUserAlerts, 6000);
    })();
    <?php endif; ?>

    const chatLightbox = document.getElementById('skChatImgLightbox');
    const chatLightboxImg = document.getElementById('skChatLightboxImg');
    const chatLightboxClose = document.getElementById('skChatLightboxClose');
    if (chatLightbox && chatLightboxImg) {
        document.addEventListener('click', (ev) => {
            const imgEl = ev.target.closest?.('.js-chat-img-zoom');
            if (imgEl && imgEl.getAttribute('src')) {
                chatLightboxImg.src = imgEl.getAttribute('src');
                chatLightbox.classList.remove('d-none');
            }
        });
        const closeLb = () => {
            chatLightbox.classList.add('d-none');
            chatLightboxImg.src = '';
        };
        chatLightboxClose?.addEventListener('click', closeLb);
        chatLightbox.addEventListener('click', (ev) => {
            if (ev.target === chatLightbox) closeLb();
        });
        document.addEventListener('keydown', (ev) => {
            if (ev.key === 'Escape' && !chatLightbox.classList.contains('d-none')) {
                closeLb();
            }
        });
    }
});

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register(<?= json_encode(baseUrl('sw.js')) ?>).catch(() => {});
    });
}
</script>
</body>
</html>
