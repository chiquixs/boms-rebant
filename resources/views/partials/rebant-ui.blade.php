{{-- Minimalist Buffering / Loading Overlay (REBANT logo + spinning green ring) --}}
<div id="uiLoaderOverlay" class="ui-loader-overlay" role="status" aria-live="polite" aria-busy="true" aria-label="Memuat data" hidden>
    <div class="ui-loader-orbit" aria-hidden="true">
        <svg class="ui-loader-ring" viewBox="0 0 80 80">
            <circle class="ui-loader-ring__track" cx="40" cy="40" r="35" />
            <circle class="ui-loader-ring__arc ui-loader-ring__arc--primary" cx="40" cy="40" r="35" />
            <circle class="ui-loader-ring__arc ui-loader-ring__arc--accent" cx="40" cy="40" r="35" />
        </svg>
        <div class="ui-loader-medallion">
            <img src="{{ asset('images/rebant-logo.png') }}" alt="" width="34" height="34">
        </div>
    </div>
</div>

{{-- Global Confirm / Alert Popup Modal --}}
<div id="uiDialogOverlay" class="ui-dialog-overlay" role="dialog" aria-modal="true" aria-labelledby="uiDialogTitle" aria-describedby="uiDialogMessage" hidden>
    <div class="ui-dialog-card ui-dialog-card--primary" id="uiDialogCard">
        <div class="ui-dialog-head">
            <div class="ui-dialog-icon" id="uiDialogIcon" aria-hidden="true"></div>
            <button type="button" class="ui-dialog-close" id="uiDialogClose" aria-label="Tutup dialog">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
        </div>

        <div class="ui-dialog-body">
            <h3 class="ui-dialog-title" id="uiDialogTitle">Konfirmasi</h3>
            <p class="ui-dialog-message" id="uiDialogMessage"></p>
        </div>

        <div class="ui-dialog-footer" id="uiDialogFooter">
            <button type="button" class="ui-dialog-btn ui-dialog-btn--cancel" id="uiDialogCancel">Batal</button>
            <button type="button" class="ui-dialog-btn ui-dialog-btn--confirm" id="uiDialogConfirm">Ya, Lanjutkan</button>
        </div>
    </div>
</div>
