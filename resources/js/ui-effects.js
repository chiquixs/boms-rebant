import './ui-datepicker.js';

(() => {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* =========================
       TOAST
    ========================= */

    const svg = (path) =>
        `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${path}"/></svg>`;

    const ICONS = {
        success: svg('M5 13l4 4L19 7'),
        error: svg('M6 6l12 12M18 6L6 18'),
        info: svg('M12 8h.01M11 12h1v5h1'),
    };

    const TITLES = { success: 'Berhasil', error: 'Gagal', info: 'Informasi' };

    let stack = null;

    function getStack() {
        if (!stack || !stack.isConnected) {
            stack = document.createElement('div');
            stack.id = 'uiToastStack';
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }
        return stack;
    }

    // appToast('success' | 'error' | 'info', 'Pesan', { title, duration })
    window.appToast = function (type = 'success', message = '', opts = {}) {
        if (!ICONS[type]) type = 'info';

       const duration = opts.duration || (type === 'error' ? 9000 : 7000);
        const host = getStack();

        const el = document.createElement('div');
        el.className = `ui-toast ui-toast--${type}`;
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.style.setProperty('--dur', duration + 'ms');

        el.innerHTML = `
            <span class="ui-toast__icon">${ICONS[type]}</span>
            <div class="ui-toast__body"><strong></strong><p></p></div>
            <button type="button" class="ui-toast__close" aria-label="Tutup notifikasi">&times;</button>
            <i class="ui-toast__bar"></i>
        `;

        el.querySelector('strong').textContent = opts.title || TITLES[type];
        el.querySelector('p').textContent = message;

        let closed = false;

        const close = () => {
            if (closed) return;
            closed = true;
            el.classList.add('is-leaving');
            setTimeout(() => el.remove(), 320);
        };

        el.querySelector('.ui-toast__close').addEventListener('click', close);

        const bar = el.querySelector('.ui-toast__bar');
        bar.addEventListener('animationend', close);

        // reduced-motion: bar tidak beranimasi, pakai timer biasa
        if (reduceMotion) setTimeout(close, duration);

        // maksimal 4 toast sekaligus
        while (host.children.length >= 4) host.firstElementChild.remove();

        host.appendChild(el);

        return el;
    };

    // Banner flash Blade: <div data-flash="success" hidden>{{ session('success') }}</div>
    function convertFlash() {
        document.querySelectorAll('[data-flash]').forEach((node) => {
            const msg = node.textContent.trim();
            if (msg) window.appToast(node.dataset.flash || 'info', msg);
            node.remove();
        });
    }


    /* =========================
       COUNT-UP ANGKA KARTU RINGKASAN
    ========================= */

    const COUNT_SELECTOR = [
        '.pq-stat-value',
        '#totalRevenue',
        '#averageOrderValue',
        '#totalOrders',
        '[data-countup]',
    ].join(',');

    function parseNumber(text) {
        const m = text.trim().match(/^([^\d-]*?)(-?\d[\d.,]*)(\D*)$/);
        if (!m) return null;

        const [, pre, num, suf] = m;
        let int, dec = '';

        if (/^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(num)) {
            const parts = num.split(',');
            int = parts[0].replace(/\./g, '');
            dec = parts[1] || '';
        } else if (/^-?\d+(,\d+)?$/.test(num)) {
            const parts = num.split(',');
            int = parts[0];
            dec = parts[1] || '';
        } else {
            return null;
        }

        return {
            pre,
            suf,
            dec: dec.length,
            value: parseFloat(int + (dec ? '.' + dec : '')),
        };
    }

    function format(value, dec) {
        return value.toLocaleString('id-ID', {
            minimumFractionDigits: dec,
            maximumFractionDigits: dec,
        });
    }

    function countUp(el) {
        if (reduceMotion || el.children.length) return;

        const raw = el.textContent;

        // sedang beranimasi dan teks masih buatan kita: abaikan
        if (el._cuBusy && raw === el._cuLast) return;

        // data baru datang saat animasi jalan: batalkan animasi lama
        if (el._cuBusy) {
            cancelAnimationFrame(el._cuRaf);
            el._cuBusy = false;
        }

        if (el._cuDone === raw) return;

        const p = parseNumber(raw);

        if (!p || p.value === 0) {
            el._cuDone = raw;
            return;
        }

        const total = 800;
        const start = performance.now();

        el._cuBusy = true;

        const step = (now) => {
            const t = Math.min((now - start) / total, 1);
            const eased = 1 - Math.pow(1 - t, 3);

            if (t < 1) {
                const text = p.pre + format(p.value * eased, p.dec) + p.suf;
                el._cuLast = text;
                el.textContent = text;
                el._cuRaf = requestAnimationFrame(step);
            } else {
                el._cuDone = raw;
                el.textContent = raw; // nilai akhir persis seperti aslinya
                el._cuBusy = false;
            }
        };

        el._cuRaf = requestAnimationFrame(step);
    }


    /* =========================
       SKELETON: gantikan teks "Memuat…"
    ========================= */

    const LOADING_RE = /^\s*memuat/i;

    function markLoading(el) {
        if (!el || el.children.length || el.closest('#uiToastStack, #uiDialogOverlay, #uiLoaderOverlay')) return;

        const text = el.textContent;
        const isLoading = text.length < 60 && LOADING_RE.test(text);

        el.classList.toggle('ui-sk-text', isLoading);
    }


    /* =========================
       OBSERVER
    ========================= */

    function handle(node) {
        if (node.nodeType === 3) node = node.parentElement;
        if (!node || node.nodeType !== 1) return;

        markLoading(node);

        const stat = node.closest(COUNT_SELECTOR);
        if (stat) countUp(stat);
    }

    function scan(root) {
        if (root.nodeType !== 1) return;

        handle(root);

        root.querySelectorAll(COUNT_SELECTOR).forEach(countUp);
        root.querySelectorAll('td, p, span, div, li, strong').forEach(markLoading);
    }

    const observer = new MutationObserver((mutations) => {
        const seen = new Set();

        for (const m of mutations) {
            if (m.type === 'characterData') {
                handle(m.target);
                continue;
            }

            if (m.target.nodeType === 1 && !seen.has(m.target)) {
                seen.add(m.target);
                handle(m.target);
            }

            m.addedNodes.forEach((n) => {
                if (n.nodeType === 1) scan(n);
            });
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        convertFlash();
        scan(document.body);

        observer.observe(document.body, {
            childList: true,
            subtree: true,
            characterData: true,
        });
    });
})();

/* =========================
   TOGGLE SIDEBAR
========================= */

(() => {
    const KEY = 'rebantSidebarCollapsed';

    const readState = () => {
        try {
            return localStorage.getItem(KEY) === '1';
        } catch (e) {
            return false;
        }
    };

    const saveState = (collapsed) => {
        try {
            localStorage.setItem(KEY, collapsed ? '1' : '0');
        } catch (e) {}
    };

    document.addEventListener('DOMContentLoaded', () => {
        const button = document.getElementById('sidebarToggle');
        if (!button) return;

        const body = document.body;

        const apply = (collapsed) => {
            body.classList.toggle('sidebar-collapsed', collapsed);
            button.setAttribute('aria-expanded', String(!collapsed));
        };

        // kondisi awal tanpa animasi
        body.classList.add('sidebar-booting');
        apply(readState());

        requestAnimationFrame(() => {
            requestAnimationFrame(() => body.classList.remove('sidebar-booting'));
        });

        button.addEventListener('click', () => {
            const collapsed = !body.classList.contains('sidebar-collapsed');
            apply(collapsed);
            saveState(collapsed);
        });
    });
})();


/* =========================
   REBANT POPUP DIALOG (CONFIRM & ALERT)
========================= */

(() => {
    const SVG_ATTR = 'viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';

    const DIALOG_ICONS = {
        primary: `<svg ${SVG_ATTR}><circle cx="12" cy="12" r="9"/><path d="m9 12 2 2 4-4"/></svg>`,
        success: `<svg ${SVG_ATTR}><circle cx="12" cy="12" r="9"/><path d="m9 12 2 2 4-4"/></svg>`,
        danger: `<svg ${SVG_ATTR}><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/><path d="M10 11v5M14 11v5"/></svg>`,
        warning: `<svg ${SVG_ATTR}><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>`,
        error: `<svg ${SVG_ATTR}><circle cx="12" cy="12" r="9"/><path d="m15 9-6 6M9 9l6 6"/></svg>`,
        info: `<svg ${SVG_ATTR}><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>`,
    };

    const VALID_TONES = ['primary', 'danger', 'warning', 'error', 'success', 'info'];

    const DEFAULT_TITLES = {
        confirm: {
            danger: 'Konfirmasi Hapus',
            warning: 'Konfirmasi Perubahan',
            primary: 'Konfirmasi Tindakan',
            info: 'Konfirmasi',
            success: 'Konfirmasi',
            error: 'Konfirmasi',
        },
        alert: {
            danger: 'Perhatian',
            warning: 'Perhatian',
            error: 'Terjadi Kesalahan',
            success: 'Berhasil',
            info: 'Informasi',
            primary: 'Informasi',
        },
    };

    let els = null;
    const queue = [];
    let current = null;
    let closeTimer = null;

    function getElements() {
        if (els && els.overlay && els.overlay.isConnected) {
            return els;
        }

        const overlay = document.getElementById('uiDialogOverlay');
        if (!overlay) return null;

        els = {
            overlay,
            card: document.getElementById('uiDialogCard'),
            icon: document.getElementById('uiDialogIcon'),
            title: document.getElementById('uiDialogTitle'),
            message: document.getElementById('uiDialogMessage'),
            close: document.getElementById('uiDialogClose'),
            cancel: document.getElementById('uiDialogCancel'),
            confirm: document.getElementById('uiDialogConfirm'),
        };

        if (!overlay.dataset.bound) {
            overlay.dataset.bound = '1';

            els.confirm.addEventListener('click', () => finishCurrent(true));
            els.cancel.addEventListener('click', () => finishCurrent(false));
            els.close.addEventListener('click', () => finishCurrent(false));

            overlay.addEventListener('mousedown', (event) => {
                if (event.target === overlay) {
                    finishCurrent(false);
                }
            });
        }

        return els;
    }

    function inferTone(mode, message, explicitTone) {
        if (explicitTone && VALID_TONES.includes(explicitTone)) {
            return explicitTone;
        }

        if (mode === 'confirm') {
            if (/hapus|delete|dibatalkan/i.test(message)) return 'danger';
            if (/belum disimpan|tutup modal/i.test(message)) return 'warning';
            return 'primary';
        }

        return 'warning';
    }

    function normalizeOptions(mode, input, extraOpts = {}) {
        const opts = (typeof input === 'string' || input == null)
            ? Object.assign({ message: String(input ?? '') }, extraOpts)
            : Object.assign({}, input);

        const message = String(opts.message || '');
        const tone = inferTone(mode, message, opts.tone);

        return {
            mode,
            tone,
            title: opts.title || DEFAULT_TITLES[mode][tone] || 'Informasi',
            message,
            confirmText: opts.confirmText || (mode === 'confirm'
                ? (tone === 'danger' ? 'Ya, Hapus' : 'Ya, Lanjutkan')
                : 'Mengerti'),
            cancelText: opts.cancelText || 'Batal',
        };
    }

    function renderEntry(entry) {
        const ui = getElements();
        if (!ui) {
            entry.resolve(entry.mode === 'confirm' ? false : undefined);
            return;
        }

        clearTimeout(closeTimer);
        current = entry;

        VALID_TONES.forEach((t) => ui.card.classList.remove(`ui-dialog-card--${t}`));
        ui.card.classList.add(`ui-dialog-card--${entry.tone}`);

        ui.icon.innerHTML = DIALOG_ICONS[entry.tone] || DIALOG_ICONS.info;
        ui.title.textContent = entry.title;
        ui.message.textContent = entry.message;
        ui.confirm.textContent = entry.confirmText;

        if (entry.mode === 'confirm') {
            ui.cancel.textContent = entry.cancelText;
            ui.cancel.hidden = false;
        } else {
            ui.cancel.hidden = true;
        }

        entry.previousFocus = document.activeElement;
        document.body.classList.add('ui-dialog-open');

        ui.overlay.hidden = false;
        void ui.overlay.offsetWidth;
        ui.overlay.classList.add('is-open');

        requestAnimationFrame(() => {
            const target = (entry.mode === 'confirm' && entry.tone === 'danger')
                ? ui.cancel
                : ui.confirm;
            if (target && !target.hidden && target.focus) {
                target.focus();
            }
        });
    }

    function finishCurrent(confirmed) {
        if (!current) return;

        const done = current;
        current = null;

        const ui = getElements();

        if (queue.length > 0) {
            done.resolve(done.mode === 'confirm' ? Boolean(confirmed) : undefined);
            renderEntry(queue.shift());
            return;
        }

        document.body.classList.remove('ui-dialog-open');

        if (ui) {
            ui.overlay.classList.remove('is-open');
            closeTimer = setTimeout(() => {
                if (!current) {
                    ui.overlay.hidden = true;
                }
            }, 190);
        }

        if (done.previousFocus && typeof done.previousFocus.focus === 'function' && done.previousFocus.isConnected) {
            done.previousFocus.focus();
        }

        done.resolve(done.mode === 'confirm' ? Boolean(confirmed) : undefined);
    }

    function openDialog(mode, input, extraOpts) {
        const ui = getElements();
        const config = normalizeOptions(mode, input, extraOpts);

        if (!ui) {
            return Promise.resolve(mode === 'confirm' ? false : undefined);
        }

        return new Promise((resolve) => {
            const entry = Object.assign(config, { resolve, previousFocus: null });

            if (current) {
                queue.push(entry);
            } else {
                renderEntry(entry);
            }
        });
    }

    window.addEventListener('keydown', (event) => {
        if (!current) return;

        const ui = getElements();
        if (!ui || ui.overlay.hidden) return;

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            event.stopImmediatePropagation();
            finishCurrent(false);
            return;
        }

        if (event.key === 'Tab') {
            const focusables = [ui.close, ui.cancel, ui.confirm].filter(
                (el) => el && !el.hidden && !el.disabled
            );
            if (!focusables.length) return;

            const first = focusables[0];
            const last = focusables[focusables.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    }, true);

    window.appConfirm = (input, extraOpts) => openDialog('confirm', input, extraOpts);
    window.appAlert = (input, extraOpts) => openDialog('alert', input, extraOpts);

    // Form declarative confirmation: <form data-confirm="...">
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!form || !form.matches || !form.matches('form[data-confirm]')) return;

        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const ok = await window.appConfirm({
            title: form.dataset.confirmTitle || undefined,
            message: form.dataset.confirm || 'Lanjutkan tindakan ini?',
            confirmText: form.dataset.confirmOk || undefined,
            cancelText: form.dataset.confirmCancel || undefined,
            tone: form.dataset.confirmTone || undefined,
        });

        if (!ok) return;

        form.dataset.confirmed = '1';
        window.RebantLoader?.show(form.dataset.loaderText || 'Memproses data...', {
            delay: 60,
            barImmediate: true,
        });

        HTMLFormElement.prototype.submit.call(form);
    }, true);
})();


/* =========================
   REBANT BUFFERING / LOADING INDICATOR
========================= */

(() => {
    let manualHold = false;
    let activeFetches = 0;
    let overlayTimer = null;
    let fetchTimer = null;
    let hideTimer = null;
    let failsafeTimer = null;

    function getLoaderOverlay() {
        return document.getElementById('uiLoaderOverlay');
    }

    function showOverlay(text) {
        const overlay = getLoaderOverlay();
        if (!overlay) return;

        clearTimeout(hideTimer);
        overlay.setAttribute('aria-label', text || 'Memuat data');

        overlay.hidden = false;
        requestAnimationFrame(() => {
            overlay.classList.add('is-visible');
        });
    }

    function hideOverlay(immediate = false) {
        const overlay = getLoaderOverlay();
        if (!overlay) return;

        clearTimeout(hideTimer);

        if (immediate) {
            overlay.classList.remove('is-visible');
            overlay.hidden = true;
            return;
        }

        overlay.classList.remove('is-visible');
        hideTimer = setTimeout(() => {
            if (!manualHold && activeFetches === 0) {
                overlay.hidden = true;
            }
        }, 170);
    }

    function isAnyLoading() {
        return manualHold || activeFetches > 0;
    }

    window.RebantLoader = {
        show(text = 'Memuat data...', opts = {}) {
            const delay = opts.delay ?? 60;

            manualHold = true;
            clearTimeout(overlayTimer);
            clearTimeout(failsafeTimer);

            if (delay <= 0) {
                showOverlay(text);
            } else {
                overlayTimer = setTimeout(() => {
                    if (manualHold) {
                        showOverlay(text);
                    }
                }, delay);
            }

            failsafeTimer = setTimeout(() => {
                if (manualHold && activeFetches === 0) {
                    window.RebantLoader.hide(false);
                }
            }, 30000);
        },

        hide(force = false) {
            manualHold = false;
            clearTimeout(overlayTimer);
            clearTimeout(failsafeTimer);

            if (force) {
                activeFetches = 0;
                clearTimeout(fetchTimer);
            }

            if (!isAnyLoading()) {
                hideOverlay(force);
            }
        },
    };

    // Navigasi antar halaman via link internal
    document.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = event.target.closest ? event.target.closest('a[href]') : null;
        if (!link) return;

        const rawHref = (link.getAttribute('href') || '').trim();
        if (
            !rawHref ||
            rawHref.startsWith('#') ||
            rawHref.startsWith('javascript:') ||
            rawHref.startsWith('mailto:') ||
            rawHref.startsWith('tel:') ||
            rawHref.startsWith('blob:') ||
            rawHref.startsWith('data:') ||
            link.hasAttribute('download') ||
            link.target === '_blank' ||
            link.dataset.noLoader !== undefined
        ) {
            return;
        }

        let targetUrl;
        try {
            targetUrl = new URL(link.href, window.location.href);
        } catch (e) {
            return;
        }

        if (targetUrl.origin !== window.location.origin) return;
        if (
            targetUrl.pathname === window.location.pathname &&
            targetUrl.search === window.location.search &&
            targetUrl.hash
        ) {
            return;
        }

        setTimeout(() => {
            if (event.defaultPrevented || document.body.classList.contains('ui-dialog-open')) {
                return;
            }
            window.RebantLoader.show(link.dataset.loaderText || 'Memuat halaman...', {
                delay: 70,
            });
        }, 0);
    });

    // Submit form standar
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!form || (form.target && form.target !== '_self') || form.dataset.noLoader !== undefined) {
            return;
        }

        setTimeout(() => {
            if (event.defaultPrevented || document.body.classList.contains('ui-dialog-open')) {
                return;
            }
            window.RebantLoader.show(form.dataset.loaderText || 'Memproses data...', {
                delay: 60,
            });
        }, 0);
    });

    // Auto-loader pada fetch() internal ketika menunggu respons server
    if (typeof window.fetch === 'function') {
        const nativeFetch = window.fetch.bind(window);

        window.fetch = async function (input, init) {
            let cleanInit = init;
            let silent = false;
            let customText = null;
            let method = 'GET';

            if (init && typeof init === 'object') {
                silent = Boolean(init.silentLoader);
                customText = init.loaderText || null;
                method = String(init.method || 'GET').toUpperCase();

                if (init.headers) {
                    if (init.headers instanceof Headers && init.headers.has('X-Silent-Loader')) {
                        silent = true;
                    } else if (typeof init.headers === 'object' && init.headers['X-Silent-Loader']) {
                        silent = true;
                    }
                }

                if ('silentLoader' in init || 'loaderText' in init) {
                    cleanInit = Object.assign({}, init);
                    delete cleanInit.silentLoader;
                    delete cleanInit.loaderText;
                }
            } else if (input instanceof Request) {
                method = String(input.method || 'GET').toUpperCase();
            }

            let isSameOrigin = true;
            try {
                const rawUrl = typeof input === 'string' ? input : (input && input.url) || '';
                if (rawUrl) {
                    isSameOrigin = new URL(rawUrl, window.location.href).origin === window.location.origin;
                }
            } catch (e) {
                isSameOrigin = false;
            }

            if (silent || !isSameOrigin) {
                return nativeFetch(input, cleanInit);
            }

            const isMutation = ['POST', 'PUT', 'PATCH', 'DELETE'].includes(method);
            const label = customText || (isMutation ? 'Menyimpan data...' : 'Memuat data...');
            const delay = isMutation ? 100 : 200;

            activeFetches++;
            if (activeFetches === 1 && !manualHold) {
                clearTimeout(fetchTimer);
                fetchTimer = setTimeout(() => {
                    if (activeFetches > 0 && !manualHold) {
                        showOverlay(label);
                    }
                }, delay);
            }

            try {
                return await nativeFetch(input, cleanInit);
            } finally {
                activeFetches = Math.max(0, activeFetches - 1);
                if (activeFetches === 0 && !manualHold) {
                    clearTimeout(fetchTimer);
                    hideOverlay(false);
                }
            }
        };
    }

    // Bersihkan loader bila kembali lewat tombol Back/Forward browser (BFCache)
    window.addEventListener('pageshow', () => window.RebantLoader.hide(true));
    window.addEventListener('pagehide', () => window.RebantLoader.hide(true));
})();