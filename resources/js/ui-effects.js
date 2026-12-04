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
        if (!el || el.children.length || el.id === 'uiToastStack') return;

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