document.addEventListener('DOMContentLoaded', () => {
    // 1. ระบบปรับขนาดตัวอักษรทั่วทั้งเว็บไซต์ (0=ปกติ, 1=ใหญ่, 2=ใหญ่มาก, 3=เต็มจอ)
    const STORAGE_KEY = 'sk_font_level';
    const MIN_LEVEL = 0;
    const MAX_LEVEL = 3;
    const levelNames = {
        0: 'ปกติ',
        1: 'ใหญ่',
        2: 'ใหญ่มาก',
        3: 'เต็มจอ',
    };
    const levelFullNames = {
        0: 'ปกติ (100%)',
        1: '1. ใหญ่ (112.5%)',
        2: '2. ใหญ่มาก (125%)',
        3: '3. เต็มจอ (137.5%)',
    };

    const fontMenuBtn = document.getElementById('toggleLargeText');
    const fontLabelEl = document.getElementById('fontLevelLabel');
    const decreaseBtns = document.querySelectorAll('#fontDecreaseBtn, .js-font-decrease');
    const increaseBtns = document.querySelectorAll('#fontIncreaseBtn, .js-font-increase');
    const resetBtns = document.querySelectorAll('#fontResetBtn, .js-font-reset');
    const statusBadge = document.getElementById('fontCurrentPercent');

    function getSavedLevel() {
        let raw = localStorage.getItem(STORAGE_KEY);
        if (raw === null && localStorage.getItem('sk_large_text') === '1') {
            raw = '1';
        }
        const num = Number(raw);
        if (Number.isNaN(num)) return 0;
        return Math.max(MIN_LEVEL, Math.min(MAX_LEVEL, Math.round(num)));
    }

    function applyFontLevel(level, persist = true) {
        const parsed = Math.max(MIN_LEVEL, Math.min(MAX_LEVEL, Number(level) || 0));
        const classes = ['font-level-1', 'font-level-2', 'font-level-3'];

        document.documentElement.classList.remove(...classes);
        document.body.classList.remove(...classes);
        if (parsed > 0) {
            document.documentElement.classList.add('font-level-' + parsed);
            document.body.classList.add('font-level-' + parsed);
        }

        if (persist) {
            try {
                localStorage.setItem(STORAGE_KEY, String(parsed));
                localStorage.removeItem('sk_large_text');
            } catch (e) {}
        }

        if (fontLabelEl) {
            fontLabelEl.textContent = levelNames[parsed];
        }
        if (statusBadge) {
            statusBadge.textContent = levelFullNames[parsed];
        }
        if (fontMenuBtn) {
            fontMenuBtn.classList.toggle('active', parsed > 0);
            fontMenuBtn.setAttribute('title', 'ขนาดตัวอักษรปัจจุบัน: ' + levelFullNames[parsed]);
        }

        decreaseBtns.forEach(btn => {
            btn.disabled = parsed <= MIN_LEVEL;
            btn.classList.toggle('is-disabled', parsed <= MIN_LEVEL);
        });
        increaseBtns.forEach(btn => {
            btn.disabled = parsed >= MAX_LEVEL;
            btn.classList.toggle('is-disabled', parsed >= MAX_LEVEL);
        });
        resetBtns.forEach(btn => {
            btn.classList.toggle('disabled', parsed === 0);
            if (btn.tagName === 'BUTTON') {
                btn.disabled = parsed === 0;
            }
        });

        document.querySelectorAll('.font-level-option').forEach(item => {
            const isMatch = Number(item.dataset.level) === parsed;
            item.classList.toggle('active', isMatch);
            item.setAttribute('aria-current', isMatch ? 'true' : 'false');
        });
    }

    // ใช้งานค่าที่บันทึกไว้ทันทีเมื่อโหลดหน้า
    applyFontLevel(getSavedLevel(), false);

    // ปุ่มลดขนาด (A-)
    decreaseBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const cur = getSavedLevel();
            if (cur > MIN_LEVEL) {
                applyFontLevel(cur - 1, true);
            }
        });
    });

    // ปุ่มเพิ่มขนาด (A+)
    increaseBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const cur = getSavedLevel();
            if (cur < MAX_LEVEL) {
                applyFontLevel(cur + 1, true);
            }
        });
    });

    // ปุ่มรีเซ็ตกลับเป็นขนาดปกติ
    resetBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            applyFontLevel(0, true);
        });
    });

    // เลือกจากรายการใน Dropdown (ปกติ / 1. ใหญ่ / 2. ใหญ่มาก / 3. เต็มจอ)
    document.querySelectorAll('.font-level-option').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            applyFontLevel(btn.dataset.level, true);
        });
    });

    // ซิงก์ขนาดตัวอักษรข้ามแท็บที่เปิดพร้อมกัน
    window.addEventListener('storage', (ev) => {
        if (ev.key === STORAGE_KEY) {
            applyFontLevel(getSavedLevel(), false);
        }
    });

    // 2. กดอ่านการแจ้งเตือนทั้งหมดผ่าน API
    const markAllReadBtn = document.getElementById('markAllReadBtn');
    if (markAllReadBtn) {
        markAllReadBtn.addEventListener('click', async () => {
            try {
                const url = markAllReadBtn.dataset.apiUrl;
                const res = await fetch(url, { method: 'POST' });
                if (res.ok) {
                    const badge = document.getElementById('notifUnreadBadge');
                    if (badge) badge.remove();
                    document.querySelectorAll('.notif-item-unread').forEach(el => {
                        el.classList.remove('notif-item-unread', 'bg-light', 'bg-navy-soft');
                    });
                    markAllReadBtn.disabled = true;
                    markAllReadBtn.textContent = 'อ่านทั้งหมดแล้ว';
                }
            } catch (err) {
                console.error(err);
            }
        });
    }

    // 3. ระบบซ่อน/แสดงกล่องแจ้งเตือนหรือรายการล่าสุดชั่วคราว (จำสถานะใน sessionStorage ตามลายเซ็นข้อมูล)
    document.querySelectorAll('[data-sk-dismiss-box]').forEach(box => {
        const key = box.dataset.skDismissBox || '';
        if (!key) return;
        const storageKey = 'sk_hidden_box_' + key;
        const sig = box.dataset.skDismissSig || '1';
        const persist = box.dataset.skDismissPersist !== '0';
        const restoreWrap = document.querySelector(`[data-sk-restore-for="${key}"]`);

        const applyHiddenState = (hidden) => {
            box.classList.toggle('d-none', hidden);
            if (restoreWrap) {
                restoreWrap.classList.toggle('d-none', !hidden);
            }
        };

        if (persist) {
            try {
                if (sessionStorage.getItem(storageKey) === sig) {
                    applyHiddenState(true);
                }
            } catch (e) {}
        }

        box.querySelectorAll('.js-sk-hide-box').forEach(btn => {
            btn.addEventListener('click', () => {
                if (persist) {
                    try {
                        sessionStorage.setItem(storageKey, sig);
                    } catch (e) {}
                }
                applyHiddenState(true);
            });
        });

        if (restoreWrap) {
            restoreWrap.querySelectorAll('.js-sk-show-box').forEach(btn => {
                btn.addEventListener('click', () => {
                    if (persist) {
                        try {
                            sessionStorage.removeItem(storageKey);
                        } catch (e) {}
                    }
                    applyHiddenState(false);
                });
            });
        }
    });

    // 4. ระบบปิดการแจ้งเตือน Flash Toast อัตโนมัติ (แบบลอยไม่กินพื้นที่หน้าเว็บ)
    const flashToast = document.getElementById('skFlashToast');
    const flashWrap = document.getElementById('skFlashToastWrap');
    const flashCloseBtn = document.getElementById('skFlashCloseBtn');
    if (flashToast && flashWrap) {
        let dismissTimer = null;
        const closeFlashToast = () => {
            if (flashToast.classList.contains('is-closing')) return;
            flashToast.classList.add('is-closing');
            setTimeout(() => {
                flashWrap.remove();
            }, 230);
        };
        const startDismissTimer = (ms = 5000) => {
            clearTimeout(dismissTimer);
            dismissTimer = setTimeout(closeFlashToast, ms);
        };

        startDismissTimer(5000);
        flashToast.addEventListener('mouseenter', () => clearTimeout(dismissTimer));
        flashToast.addEventListener('mouseleave', () => startDismissTimer(2200));
        if (flashCloseBtn) {
            flashCloseBtn.addEventListener('click', closeFlashToast);
        }
    }
});
