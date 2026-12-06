import flatpickr from 'flatpickr';
import { Indonesian } from 'flatpickr/dist/l10n/id.js';
import 'flatpickr/dist/flatpickr.min.css';

const nativeValue = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

function enhance(input) {
    if (input._fp) return;

    const fp = flatpickr(input, {
        locale: Indonesian,
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd M Y',
        allowInput: false,
        disableMobile: true,
        monthSelectorType: 'static',
        defaultDate: input.value || null,
        minDate: input.min || null,
        maxDate: input.max || null,
    });

    input._fp = fp;

    fp.altInput.placeholder = 'Pilih tanggal';
    fp.altInput.setAttribute(
        'aria-label',
        input.getAttribute('aria-label') || 'Pilih tanggal'
    );

    // kode lama yang mengisi input.value = '' (reset filter) ikut membersihkan tampilan
    let syncing = false;

    Object.defineProperty(input, 'value', {
        configurable: true,

        get() {
            return nativeValue.get.call(this);
        },

        set(v) {
            nativeValue.set.call(this, v);

            if (syncing) return;

            syncing = true;

            try {
                if (v) {
                    fp.setDate(v, false);
                } else {
                    fp.clear(false);
                }
            } finally {
                syncing = false;
            }
        },
    });

    // class "invalid" yang diberikan JS ke input asli ikut tampil di kolom yang terlihat
    new MutationObserver(function () {
        fp.altInput.classList.toggle('invalid', input.classList.contains('invalid'));
    }).observe(input, { attributes: true, attributeFilter: ['class'] });
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('input[type="date"]').forEach(enhance);
});

/*
   Klik di dalam kalender jangan dianggap "klik di luar" oleh popover/modal lain
   (contoh: popover filter tanggal Dashboard Owner). Dipasang di body pada fase
   bubbling, jadi berjalan sebelum handler di document, dan handler flatpickr
   sendiri (di dalam kalender) tidak terganggu.
*/
document.body.addEventListener('click', function (e) {
    const inCalendar = e.composedPath().some(function (node) {
        return node.classList && node.classList.contains('flatpickr-calendar');
    });

    if (inCalendar) {
        e.stopPropagation();
    }
});