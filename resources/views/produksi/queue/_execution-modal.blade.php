{{-- =========================
    MODAL: EKSEKUSI PRODUKSI & MATERIAL USAGE
    Dibuka dari tombol "Mulai Produksi" / "Lanjutkan Progres"
    di Production Queue.
========================= --}}

<div class="pe-overlay" id="peOverlay" hidden>

    <div class="pe-modal pe-modal-wide"
        role="dialog"
        aria-modal="true"
        aria-labelledby="peTitle">


        {{-- HEADER --}}
        <div class="pe-header">

            <div class="pe-header-icon">
                <svg width="22" height="22" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.8">
                    <circle cx="12" cy="12" r="3" />
                    <path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1" />
                </svg>
            </div>

            <div class="pe-header-text">
                <h2 id="peTitle">Eksekusi Produksi &amp; Material Usage</h2>
                <p>Request No. <strong id="peRequestNo">-</strong></p>
            </div>

            <button type="button" class="pe-close" id="peClose" aria-label="Tutup">
                <svg width="18" height="18" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>

        </div>


        {{-- BODY --}}
        <div class="pe-body" id="peBody">

            {{-- Info produk --}}
            <div class="pe-product">

                <div class="pe-product-thumb" id="peThumb">
                    <svg width="22" height="22" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="1.6">
                        <rect x="3" y="4" width="18" height="16" rx="2" />
                        <circle cx="9" cy="10" r="1.5" />
                        <path d="m21 16-5-5-8 9" />
                    </svg>
                </div>

                <div class="pe-product-info">
                    <strong id="peProductName">-</strong>
                    <span id="peProductSku">-</span>
                </div>

                <div class="pe-product-badges">
                    <span class="pq-badge" id="peSource">-</span>
                    <span class="pq-badge" id="peStatus">-</span>
                </div>

            </div>


            {{-- Loading --}}
            <div id="peLoading">
                <span class="pq-skeleton pe-skel"></span>
                <span class="pq-skeleton pe-skel"></span>
                <span class="pq-skeleton pe-skel"></span>
                <span class="pq-skeleton pe-skel short"></span>
            </div>


            {{-- Error --}}
            <div class="pe-error-box" id="peLoadError" hidden>
                <strong>Data bahan baku gagal dimuat</strong>
                <p>Terjadi kendala saat mengambil resep produk dan stok bahan baku.</p>
                <button type="button" class="pe-btn pe-btn-secondary" id="peRetry">Coba lagi</button>
            </div>


            {{-- Isi --}}
            <div id="peContent" hidden>

                {{-- 1. DETAIL PRODUK (hanya baca) --}}
                <section class="pe-section">

                    <h3><span>1.</span> Detail Produk</h3>
                    <p class="pe-section-desc">
                        Informasi produk yang sedang diproduksi. Hanya untuk dilihat.
                    </p>

                    <div class="pe-detail">

                        <div class="pe-detail-image" id="peDetailImage">
                            <svg width="30" height="30" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="1.6">
                                <rect x="3" y="4" width="18" height="16" rx="2" />
                                <circle cx="9" cy="10" r="1.5" />
                                <path d="m21 16-5-5-8 9" />
                            </svg>
                        </div>

                        <div class="pe-detail-main">

                            <div class="pe-detail-grid">

                                <div class="pe-detail-field wide">
                                    <span>Nama Produk</span>
                                    <strong id="peDetailName">-</strong>
                                </div>

                                <div class="pe-detail-field">
                                    <span>Kode Produk</span>
                                    <strong id="peDetailCode">-</strong>
                                </div>

                                <div class="pe-detail-field">
                                    <span>Kategori</span>
                                    <strong id="peDetailCategory">-</strong>
                                </div>

                                <div class="pe-detail-field">
                                    <span>Metode Produksi</span>
                                    <strong id="peDetailMethod">-</strong>
                                </div>

                                <div class="pe-detail-field">
                                    <span>Dimensi (P x L)</span>
                                    <strong id="peDetailSize">-</strong>
                                </div>

                                <div class="pe-detail-field">
                                    <span>Harga</span>
                                    <strong id="peDetailPrice">-</strong>
                                </div>

                            </div>

                            <div class="pe-detail-desc">
                                <span>Deskripsi</span>
                                <p id="peDetailDesc">-</p>
                            </div>

                        </div>

                    </div>

                </section>


                {{-- 2. CEK MATERIAL --}}
                <section class="pe-section">

                    <h3><span>2.</span> Cek Material</h3>
                    <p class="pe-section-desc" id="peCheckDesc">
                        Bandingkan kebutuhan bahan dengan stok yang tersedia.
                    </p>

                    <div class="pe-table-wrap">
                        <table class="pe-table">
                            <thead>
                                <tr>
                                    <th class="pe-col-no">No.</th>
                                    <th>Bahan Baku</th>
                                    <th>Estimasi Konsumsi</th>
                                    <th>Stok Tersedia</th>
                                    <th class="pe-col-status">Status</th>
                                </tr>
                            </thead>
                            <tbody id="peCheckBody"></tbody>
                        </table>
                    </div>

                    <div class="pe-shortage" id="peShortage" hidden>

                        <div class="pe-shortage-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 3 2 20h20L12 3Z" />
                                <path d="M12 10v4" />
                                <path d="M12 17h.01" />
                            </svg>
                        </div>

                        <div class="pe-shortage-text">
                            <strong>Material Shortage Terdeteksi</strong>
                            <span id="peShortageText">-</span>
                        </div>

                        <button type="button" class="pe-btn pe-btn-danger-outline" id="peReportShortage">
                            Laporkan Shortage
                        </button>

                    </div>

                    <p class="pe-note" id="peShortageNote" hidden>
                        Laporan shortage telah tercatat dan dikirim ke Admin Procurement.
                    </p>

                </section>


                {{-- Pemakaian Aktual dan Hasil Produksi: berdampingan di layar lebar --}}
                <div class="pe-columns">

                    {{-- 3. PEMAKAIAN AKTUAL --}}
                    <section class="pe-section">

                        <h3><span>3.</span> Pemakaian Aktual</h3>
                        <p class="pe-section-desc">
                            Masukkan jumlah bahan yang benar-benar digunakan.
                        </p>

                        <div class="pe-usage-head">
                            <span>Bahan Baku</span>
                            <span>Jumlah Digunakan</span>
                        </div>

                        <div id="peUsageList"></div>

                    </section>


                    {{-- 4. HASIL PRODUKSI --}}
                    <section class="pe-section">

                        <h3><span>4.</span> Hasil Produksi</h3>
                        <p class="pe-section-desc">
                            Masukkan jumlah barang jadi yang selesai diproduksi pada sesi ini. Gunakan Simpan Progres jika produksi belum selesai.
                        </p>

                        <div class="pe-progress">

                            <div>
                                <span>Jumlah diminta</span>
                                <strong id="peStatRequested">-</strong>
                            </div>

                            <div>
                                <span>Sudah diproduksi</span>
                                <strong id="peStatProduced">-</strong>
                            </div>

                            <div class="accent">
                                <span>Sisa target</span>
                                <strong id="peStatRemaining">-</strong>
                            </div>

                        </div>

                        <label class="pe-label" for="peQtyProduced">Qty Produced (hasil sesi ini)</label>

                        <div class="pe-input-group" id="peQtyGroup">
                            <input type="number"
                                id="peQtyProduced"
                                min="0"
                                step="1"
                                inputmode="numeric"
                                placeholder="0">
                            <span>Pcs</span>
                        </div>

                        <small class="pe-field-error" id="peQtyError" hidden></small>
                        <small class="pe-hint" id="peQtyHint">-</small>

                    </section>


                </div>


                <div class="pe-form-error" id="peFormError" hidden></div>

            </div>

        </div>


        {{-- FOOTER --}}
        <div class="pe-footer">
            <button type="button" class="pe-btn pe-btn-secondary" id="peCancel">Batal</button>
            <button type="button" class="pe-btn pe-btn-outline" id="peSave">Simpan Progres</button>
            <button type="button" class="pe-btn pe-btn-primary" id="peFinish">Selesaikan Produksi</button>
        </div>

    </div>

</div>


@push('scripts')

<script>
    (function() {

        'use strict';


        // ==========================================
        // LABEL BADGE (sama dengan Production Queue)
        // ==========================================

        // Sumber permintaan (production_requests.source).
        //   ORDER                           -> Pesanan Pelanggan (MTO)
        //   MTS_MIN_STOCK / MTS-MIN-STOCK   -> Pengisian Stok (MTS)
        //   RESTOCK                         -> Pengisian Stok (MTS)
        // Nilai ini konvensi aplikasi. Constraint database saat ini hanya
        // mengizinkan ORDER dan RESTOCK, jadi ketiganya dikenali.
        // Nilai lain atau kosong ditampilkan dengan aman sebagai apa adanya.
        function sourceMeta(source) {

            if (source === 'ORDER') {
                return {
                    label: 'Pesanan Pelanggan (MTO)',
                    cls: 'order',
                    group: 'ORDER'
                };
            }

            if (source === 'MTS_MIN_STOCK' || source === 'MTS-MIN-STOCK' || source === 'RESTOCK') {
                return {
                    label: 'Pengisian Stok (MTS)',
                    cls: 'mts',
                    group: 'MTS'
                };
            }

            return {
                label: source ? String(source) : 'Tidak diketahui',
                cls: 'normal',
                group: ''
            };
        }

        const STATUS_META = {
            WAITING: {
                label: 'WAITING',
                cls: 'waiting'
            },
            IN_PROCESS: {
                label: 'IN_PROCESS',
                cls: 'progress'
            },
            COMPLETED: {
                label: 'COMPLETED',
                cls: 'done'
            }
        };


        // ==========================================
        // DATA SIMULASI (MOCK)
        // Resep (BOM) + stok bahan baku. Hanya untuk tampilan.
        // Nama field mengikuti raw_materials dan product_materials.
        // Hapus saat backend siap.
        // ==========================================

        const MOCK_BOM = [{
                raw_material_id: 1,
                name: 'Kayu MDF',
                unit: 'lembar',
                qty_per_unit: 0.5,
                current_stock: 6
            },
            {
                raw_material_id: 2,
                name: 'Paku 2 inch',
                unit: 'pcs',
                qty_per_unit: 5,
                current_stock: 100
            },
            {
                raw_material_id: 3,
                name: 'Lem Kayu',
                unit: 'botol',
                qty_per_unit: 0.1,
                current_stock: 2
            },
            {
                raw_material_id: 4,
                name: 'Cat Kayu',
                unit: 'kaleng',
                qty_per_unit: 0.05,
                current_stock: 1
            }
        ];


        // ==========================================
        // LAYER API
        // Ganti isi fungsi ini sesuai endpoint backend.
        // Fungsi tampilan di bawah tidak perlu diubah.
        // ==========================================


        function mockMode() {
            return new URLSearchParams(window.location.search).get('mock');
        }

        function wait(ms) {
            return new Promise(function(resolve) {
                setTimeout(resolve, ms);
            });
        }

        const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content;

        async function fetchJson(url, options = {}) {
            const res = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    ...(options.headers || {}),
                },
                ...options,
            });

            if (!res.ok) {
                const body = await res.json().catch(() => null);
                throw new Error(body?.message || 'Request gagal (' + res.status + ')');
            }

            return res.json();
        }

        const executionApi = {

            async fetchMaterials(item) {
                return fetchJson('/produksi/queue/' + encodeURIComponent(item.request_no) + '/materials');
            },

            async save(payload) {
                return fetchJson('/produksi/queue/' + encodeURIComponent(payload.request_no) + '/execute', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
            },

            async reportShortage(payload) {
                return fetchJson('/produksi/queue/' + encodeURIComponent(payload.request_no) + '/shortage', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
            }
        };


        // ==========================================
        // STATE + ELEMEN
        // ==========================================

        const state = {
            item: null,
            materials: [],
            remaining: 0,
            planQty: 0,
            dirty: false,
            saving: false,
            reported: false,
            opener: null
        };

        const $ = function(id) {
            return document.getElementById(id);
        };

        const els = {
            overlay: $('peOverlay'),
            close: $('peClose'),
            requestNo: $('peRequestNo'),
            productName: $('peProductName'),
            productSku: $('peProductSku'),
            source: $('peSource'),
            status: $('peStatus'),
            thumb: $('peThumb'),

            loading: $('peLoading'),
            loadError: $('peLoadError'),
            retry: $('peRetry'),
            content: $('peContent'),

            detailImage: $('peDetailImage'),
            detailName: $('peDetailName'),
            detailCode: $('peDetailCode'),
            detailCategory: $('peDetailCategory'),
            detailMethod: $('peDetailMethod'),
            detailSize: $('peDetailSize'),
            detailPrice: $('peDetailPrice'),
            detailDesc: $('peDetailDesc'),

            checkDesc: $('peCheckDesc'),
            checkBody: $('peCheckBody'),
            shortage: $('peShortage'),
            shortageText: $('peShortageText'),
            reportBtn: $('peReportShortage'),
            shortageNote: $('peShortageNote'),

            usageList: $('peUsageList'),

            qty: $('peQtyProduced'),
            qtyGroup: $('peQtyGroup'),
            qtyError: $('peQtyError'),
            qtyHint: $('peQtyHint'),

            statRequested: $('peStatRequested'),
            statProduced: $('peStatProduced'),
            statRemaining: $('peStatRemaining'),

            formError: $('peFormError'),
            cancel: $('peCancel'),
            save: $('peSave'),
            finish: $('peFinish')
        };


        // ==========================================
        // HELPER
        // ==========================================

        function esc(value) {

            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            };

            return String(value).replace(/[&<>"']/g, function(c) {
                return map[c];
            });
        }

        function round3(n) {
            return Math.round(n * 1000) / 1000;
        }

        function fmt(n) {
            return Number(n).toLocaleString('id-ID', {
                maximumFractionDigits: 3
            });
        }

        function piecesNeeded(material) {
            const count = material.piece_count || 1;
            return count * state.planQty;
        }

        function isSheetMaterial(material) {
            return Boolean(material && (material.is_sheet || material.material_type === 'SHEET' || (material.usage_method === 'AREA' && material.piece_length_cm && material.piece_width_cm)));
        }

        function hasSheetDimensions(material) {
            return Boolean(material && material.piece_length_cm && material.piece_width_cm && material.sheet_length_cm && material.sheet_width_cm);
        }

        function simulateSheetAllocation(m, qtyUsed, qtyProduced, extraSheets) {
            const wholeAvailable = Math.floor(Math.max(0, Math.round((m.current_stock || 0) * 1000)) / 1000 + 0.000001);
            const extraWhole = Math.max(0, parseInt(extraSheets || 0, 10) || 0);
            const qtyMilli = Math.round(Math.max(0, qtyUsed || 0) * 1000);
            const produced = Math.max(0, parseInt(qtyProduced || 0, 10) || 0);

            const pieces = (m.remnants || [])
                .map(function(v) {
                    return Math.round(Number(v) * 1000);
                })
                .filter(function(v) {
                    return v > 0;
                })
                .sort(function(a, b) {
                    return a - b;
                });

            let sheetsForConsumption = 0;
            let usedFromExistingMilli = 0;
            const groups = [];

            if (qtyMilli > 0) {
                if (produced <= 1) {
                    sheetsForConsumption += Math.floor(qtyMilli / 1000);
                    const tail = qtyMilli % 1000;
                    if (tail > 0) groups.push({ cut: tail, count: 1 });
                } else {
                    const base = Math.floor(qtyMilli / produced);
                    const rem = qtyMilli % produced;
                    if (rem > 0) {
                        const larger = base + 1;
                        sheetsForConsumption += rem * Math.floor(larger / 1000);
                        const tailLarger = larger % 1000;
                        if (tailLarger > 0) groups.push({ cut: tailLarger, count: rem });
                    }
                    const normalCount = produced - rem;
                    if (normalCount > 0 && base > 0) {
                        sheetsForConsumption += normalCount * Math.floor(base / 1000);
                        const tailBase = base % 1000;
                        if (tailBase > 0) groups.push({ cut: tailBase, count: normalCount });
                    }
                }
            }

            const pieceFlags = pieces.map(function(v) {
                return { remaining: v, initial: true };
            });

            groups.forEach(function(g) {
                let remCount = g.count;
                const cut = g.cut;

                for (let i = 0; i < pieceFlags.length && remCount > 0; i++) {
                    const p = pieceFlags[i];
                    if (p.remaining < cut) continue;
                    const fit = Math.min(remCount, Math.floor(p.remaining / cut));
                    if (fit <= 0) continue;
                    const used = fit * cut;
                    p.remaining -= used;
                    remCount -= fit;
                    if (p.initial) usedFromExistingMilli += used;
                }

                if (remCount > 0) {
                    const perSheet = Math.floor(1000 / cut);
                    const newSheets = Math.ceil(remCount / perSheet);
                    sheetsForConsumption += newSheets;

                    const fullSheets = Math.floor(remCount / perSheet);
                    const fullLeftover = 1000 - (perSheet * cut);
                    if (fullSheets > 0 && fullLeftover > 0) {
                        for (let k = 0; k < fullSheets; k++) {
                            pieceFlags.push({ remaining: fullLeftover, initial: false });
                        }
                    }

                    const tailCount = remCount % perSheet;
                    if (tailCount > 0) {
                        const tailLeftover = 1000 - (tailCount * cut);
                        if (tailLeftover > 0) {
                            pieceFlags.push({ remaining: tailLeftover, initial: false });
                        }
                    }
                }

                pieceFlags.sort(function(a, b) {
                    return a.remaining - b.remaining;
                });
            });

            const totalSheets = sheetsForConsumption + extraWhole;
            const afterOpenedMilli = pieceFlags.reduce(function(acc, p) {
                return acc + (p.remaining > 0 ? p.remaining : 0);
            }, 0);

            return {
                sufficient: totalSheets <= wholeAvailable,
                wholeAvailable: wholeAvailable,
                sheetsForConsumption: sheetsForConsumption,
                extraSheets: extraWhole,
                totalSheetsFromWarehouse: totalSheets,
                usedFromRemnants: round3(usedFromExistingMilli / 1000),
                afterWhole: Math.max(0, wholeAvailable - totalSheets),
                afterOpened: round3(afterOpenedMilli / 1000)
            };
        }

        function theoreticalNeedOf(material) {
            return round3(material.qty_per_unit * state.planQty);
        }

        // Estimasi kebutuhan = qty_per_unit x sisa target produksi
        function needOf(material) {
            const raw = material.qty_per_unit * state.planQty;
            return material.is_discrete ? Math.ceil(raw) : round3(raw);
        }

        function isShort(material) {
            if (isSheetMaterial(material)) {
                return !simulateSheetAllocation(material, needOf(material), state.planQty, 0).sufficient;
            }

            return needOf(material) > material.current_stock;
        }

        function formatUsageHint(m, customQty, customExtra) {
            const qtyUsed = customQty !== undefined ? customQty : needOf(m);
            const extra = customExtra !== undefined ? customExtra : 0;

            if (isSheetMaterial(m)) {
                const sim = simulateSheetAllocation(m, qtyUsed, state.planQty, extra);
                const basePart = 'Rekomendasi BOM: ' + fmt(theoreticalNeedOf(m)) + ' ' + m.unit +
                    ' (' + fmt(piecesNeeded(m)) + ' potongan)';

                if (qtyUsed <= 0 && extra <= 0) {
                    return basePart + '.';
                }

                if (sim.totalSheetsFromWarehouse === 0) {
                    return basePart + ' \u00B7 Terpakai dari sisa aktif (0 ' + m.unit + ' utuh; sisa aktif jadi ' + fmt(sim.afterOpened) + ' ' + m.unit + ').';
                }

                return basePart + ' \u00B7 Total potong gudang: ' + sim.totalSheetsFromWarehouse + ' ' + m.unit + ' utuh' +
                    (extra > 0 ? ' (termasuk ' + extra + ' tambahan)' : '') +
                    ' \u00B7 sisa aktif baru: ' + fmt(sim.afterOpened) + ' ' + m.unit + '.';
            }

            if (m.is_discrete) {
                return 'Kebutuhan teoritis ' + fmt(theoreticalNeedOf(m)) + ' ' + m.unit +
                    ' \u00B7 disarankan ambil ' + fmt(needOf(m)) + ' ' + m.unit + ' utuh';
            }

            return 'Estimasi BOM (' + fmt(m.qty_per_unit) + ' \u00D7 ' + state.planQty + '): ' + fmt(needOf(m)) + ' ' + m.unit;
        }


        // ==========================================
        // RENDER
        // ==========================================

        // Placeholder bawaan di markup, dipakai saat gambar tidak ada atau gagal dimuat
        const THUMB_PLACEHOLDER = els.thumb.innerHTML;

        function renderHeader() {

            const item = state.item;

            const source = sourceMeta(item.source);
            const status = STATUS_META[item.status] || {
                label: item.status || '-',
                cls: 'normal'
            };

            els.requestNo.textContent = item.request_no;
            els.productName.textContent = item.product_name;
            els.productSku.textContent =
                'SKU: ' + item.sku + (item.variant_name ? ' \u00B7 Varian: ' + item.variant_name : '');

            els.source.textContent = source.label;
            els.source.className = 'pq-badge ' + source.cls;

            els.status.textContent = status.label;
            els.status.className = 'pq-badge ' + status.cls;

            // Gambar produk (image_url dari backend) atau placeholder
            els.thumb.innerHTML = THUMB_PLACEHOLDER;

            if (item.image_url) {

                const img = document.createElement('img');

                img.alt = item.product_name;

                img.onerror = function() {
                    els.thumb.innerHTML = THUMB_PLACEHOLDER;
                };

                img.src = item.image_url;

                els.thumb.innerHTML = '';
                els.thumb.appendChild(img);
            }
        }

        // Detail Produk: dari product_groups lewat item permintaan
        // (production_requests.product_id -> products.group_id -> product_groups.id).
        // Backend mengirim item.product_group = { name, code, description,
        // production_method, category_name, length_cm, width_cm, price, image_url }.
        // Hanya baca. Nilai kosong atau NULL ditampilkan sebagai "-".
        const DETAIL_PLACEHOLDER = els.detailImage.innerHTML;

        function isBlank(value) {
            return value === null || value === undefined || String(value).trim() === '';
        }

        function dash(value) {
            return isBlank(value) ? '-' : String(value).trim();
        }

        function methodLabel(method) {

            if (method === 'MTS') return 'Make-to-Stock (MTS)';
            if (method === 'MTO') return 'Make-to-Order (MTO)';

            return dash(method);
        }

        function sizeLabel(length, width) {

            const hasLength = !isBlank(length);
            const hasWidth = !isBlank(width);

            if (hasLength && hasWidth) return fmt(length) + ' x ' + fmt(width) + ' cm';
            if (hasLength) return 'P ' + fmt(length) + ' cm';
            if (hasWidth) return 'L ' + fmt(width) + ' cm';

            return '-';
        }

        function priceLabel(price) {
            return isBlank(price) ? '-' : 'Rp ' + fmt(price);
        }

        function renderDetailProduct() {

            const item = state.item;
            const group = item.product_group || {};

            els.detailName.textContent = dash(group.name || item.product_name);
            els.detailCode.textContent = dash(group.code);
            els.detailCategory.textContent = dash(group.category_name);
            els.detailMethod.textContent = methodLabel(group.production_method);
            els.detailSize.textContent = sizeLabel(group.length_cm, group.width_cm);
            els.detailPrice.textContent = priceLabel(group.price);
            els.detailDesc.textContent = dash(group.description);

            // Gambar produk induk (product_groups.image_path), cadangan: gambar request
            const imageUrl = group.image_url || item.image_url;

            els.detailImage.innerHTML = DETAIL_PLACEHOLDER;

            if (imageUrl) {

                const img = document.createElement('img');

                img.alt = dash(group.name || item.product_name);

                img.onerror = function() {
                    els.detailImage.innerHTML = DETAIL_PLACEHOLDER;
                };

                img.src = imageUrl;

                els.detailImage.innerHTML = '';
                els.detailImage.appendChild(img);
            }
        }

        function renderCheckTable() {

            const rows = state.materials;

            // 2. Cek material
            els.checkDesc.textContent =
                'Estimasi kebutuhan bahan untuk ' + state.planQty +
                ' pcs yang akan diproduksi pada sesi ini, dibandingkan dengan stok yang tersedia.';

            els.checkBody.innerHTML = rows.map(function(m, i) {

                const short = isShort(m);
                const theoretical = theoreticalNeedOf(m);
                const practical = needOf(m);
                const isSheet = isSheetMaterial(m);

                const sizeInfo = hasSheetDimensions(m) ?
                    '<br><small style="color:#8A8D86;">Potongan: ' + fmt(m.piece_length_cm) + '\u00D7' + fmt(m.piece_width_cm) +
                    ' cm' + (m.piece_count > 1 ? ' \u00D7' + m.piece_count : '') +
                    ' &middot; 1 lembar = ' + fmt(m.sheet_length_cm) + '\u00D7' + fmt(m.sheet_width_cm) + ' cm' +
                    '</small>' :
                    '';

                let needCell;
                let stockCell;

                if (isSheet) {
                    const sim = simulateSheetAllocation(m, practical, state.planQty, 0);
                    const sheetAction = practical <= 0 ?
                        '' :
                        (sim.totalSheetsFromWarehouse === 0 ?
                            '<div style="margin-top:4px;"><span class="pe-pill-take" style="background:#E3EFE0;color:#47683D;">Pakai sisa aktif (0 utuh)</span></div>' :
                            '<div style="margin-top:4px;"><span class="pe-pill-take">Buka ' + fmt(sim.totalSheetsFromWarehouse) + ' ' + esc(m.unit) + ' utuh</span></div>');

                    needCell =
                        '<div><strong>' + fmt(theoretical) + ' ' + esc(m.unit) + '</strong> <small style="color:#8A8D86;">(estimasi BOM)</small></div>' +
                        '<div><small>' + fmt(piecesNeeded(m)) + ' potongan</small></div>' +
                        sheetAction;

                    const remnantList = (m.remnants || []).map(fmt).join(', ');
                    stockCell = '<strong>' + fmt(m.current_stock) + ' ' + esc(m.unit) + ' utuh</strong>' +
                        ((m.opened_stock || 0) > 0 ?
                            '<br><small style="color:#6E716B;">Sisa aktif: ' + fmt(m.opened_stock) + ' ' + esc(m.unit) +
                            (remnantList ? ' (' + esc(remnantList) + ')' : '') + '</small>' :
                            '');
                } else {
                    needCell = fmt(practical) + ' ' + esc(m.unit);
                    stockCell = fmt(m.current_stock) + ' ' + esc(m.unit);
                }

                return '<tr>' +
                    '<td class="pe-col-no">' + (i + 1) + '</td>' +
                    '<td>' + esc(m.name) + sizeInfo + '</td>' +
                    '<td>' + needCell + '</td>' +
                    '<td>' + stockCell + '</td>' +
                    '<td class="pe-col-status"><span class="pe-status ' + (short ? 'low' : 'ok') + '">' +
                    (short ? 'Kurang' : 'Cukup') + '</span></td>' +
                    '</tr>';

            }).join('');

            // Shortage
            const shortList = rows.filter(isShort);

            els.shortage.hidden = shortList.length === 0;

            els.shortageText.textContent = 'Kekurangan ' + shortList.map(function(m) {
                if (isSheetMaterial(m)) {
                    const sim = simulateSheetAllocation(m, needOf(m), state.planQty, 0);
                    return m.name + ' sebanyak ' + fmt(Math.max(0, sim.totalSheetsFromWarehouse - sim.wholeAvailable)) + ' ' + m.unit + ' utuh';
                }

                return m.name + ' sebanyak ' + fmt(round3(needOf(m) - m.current_stock)) + ' ' + m.unit;
            }).join(', ') + '.';
        }

        function renderMaterials() {
            const rows = state.materials;
            // 2. Cek material
            renderCheckTable();

            // 3. Pemakaian aktual (prefill mengikuti kebutuhan rencana produksi)
            els.usageList.innerHTML = rows.map(function(m) {

                const prefill = needOf(m);
                const step = m.is_discrete ? '1' : 'any';
                const inputMode = m.is_discrete ? 'numeric' : 'decimal';
                const hintText = formatUsageHint(m, prefill, 0);
                const extraField = isSheetMaterial(m) ?
                    '<div style="margin-top:8px;">' +
                    '<small style="display:block;color:#6E716B;font-size:10px;margin-bottom:4px;">Papan Tambahan (Rusak / Ulang)</small>' +
                    '<div class="pe-input-group">' +
                    '<input type="number" class="pe-extra-input" min="0" step="1" inputmode="numeric"' +
                    ' id="peExtra' + m.raw_material_id + '"' +
                    ' data-extra-for="' + m.raw_material_id + '"' +
                    ' value="0">' +
                    '<span>' + esc(m.unit) + ' utuh</span>' +
                    '</div>' +
                    '</div>' :
                    '';

                return '<div class="pe-usage-row">' +
                    '<label for="peUsage' + m.raw_material_id + '">' + esc(m.name) + '</label>' +
                    '<div>' +
                    '<div class="pe-input-group">' +
                    '<input type="number" class="pe-usage-input" min="0" step="' + step + '" inputmode="' + inputMode + '"' +
                    ' id="peUsage' + m.raw_material_id + '"' +
                    ' data-material-id="' + m.raw_material_id + '"' +
                    ' data-discrete="' + (m.is_discrete ? '1' : '0') + '"' +
                    ' data-touched="0"' +
                    ' value="' + prefill + '">' +
                    '<span>' + esc(m.unit) + '</span>' +
                    '</div>' +
                    extraField +
                    '<small class="pe-hint" data-hint-for="' + m.raw_material_id + '">' + esc(hintText) + '</small>' +
                    '<small class="pe-field-error" data-error-for="' + m.raw_material_id + '" hidden></small>' +
                    '</div>' +
                    '</div>';

            }).join('');

            // 4. Hasil produksi
            els.qty.value = '';

            els.statRequested.textContent = state.item.qty_requested + ' pcs';
            els.statProduced.textContent = state.item.qty_produced + ' pcs';
            els.statRemaining.textContent = state.remaining + ' pcs';

            updateQtyHint();

            resetShortageButton();
        }

        // Petunjuk di bawah input Qty Produced, ikut berubah saat user mengetik
        function updateQtyHint() {

            const raw = els.qty.value.trim();
            const qty = Number(raw);

            if (raw !== '' && Number.isInteger(qty) && qty >= 0 && qty <= state.remaining) {

                els.qtyHint.textContent =
                    'Setelah disimpan, total produksi menjadi ' + (state.item.qty_produced + qty) +
                    ' dari ' + state.item.qty_requested + ' pcs.';

                return;
            }

            els.qtyHint.textContent =
                'Isi jumlah barang jadi yang selesai pada sesi ini (maksimal ' + state.remaining + ' pcs).';
        }

        function updateEstimatesFromQty() {

            const raw = els.qty.value.trim();
            const qty = Number(raw);

            state.planQty = (raw !== '' && isFinite(qty) && qty >= 0) ? Math.min(qty, state.remaining) : 0;

            renderCheckTable();

            // Update hint & prefill tiap input bahan — prefill HANYA kalau user belum pernah edit manual
            els.usageList.querySelectorAll('.pe-usage-input').forEach(function(input) {

                const material = state.materials.find(function(m) {
                    return String(m.raw_material_id) === input.dataset.materialId;
                });

                const rowEl = input.closest('.pe-usage-row');
                const extraInput = rowEl.querySelector('.pe-extra-input');
                const extraVal = extraInput ? Number(extraInput.value.trim() || 0) : 0;
                const hintEl = rowEl.querySelector('.pe-hint');

                if (input.dataset.touched !== '1') {
                    input.value = needOf(material);
                }

                const currentVal = Number(input.value.trim() || 0);
                hintEl.textContent = formatUsageHint(material, isFinite(currentVal) ? currentVal : 0, isFinite(extraVal) ? extraVal : 0);
            });
        }

        function resetShortageButton() {

            els.reportBtn.disabled = state.reported;
            els.reportBtn.textContent = state.reported ? 'Sudah dilaporkan' : 'Laporkan Shortage';

            els.shortageNote.hidden = !state.reported;
        }

        function setActionsDisabled(disabled) {

            els.save.disabled = disabled;
            els.finish.disabled = disabled;
        }

        function showLoading() {

            els.loading.hidden = false;
            els.loadError.hidden = true;
            els.content.hidden = true;

            setActionsDisabled(true);
        }

        function showError() {

            els.loading.hidden = true;
            els.loadError.hidden = false;
            els.content.hidden = true;

            setActionsDisabled(true);
        }

        function showContent() {

            els.loading.hidden = true;
            els.loadError.hidden = true;
            els.content.hidden = false;

            setActionsDisabled(false);
        }


        // ==========================================
        // BUKA / TUTUP
        // ==========================================

        async function loadMaterials() {

            showLoading();

            try {

                state.materials = await executionApi.fetchMaterials(state.item);

            } catch (error) {

                showError();

                return;
            }

            renderMaterials();
            showContent();

            if (els.qty) {
                els.qty.focus();
            }
        }

        function open(item) {

            state.item = item;
            state.remaining = Math.max(0, item.qty_requested - item.qty_produced);
            state.planQty = state.remaining;
            state.dirty = false;
            state.saving = false;
            state.reported = false;
            state.opener = document.activeElement;

            clearErrors();

            renderHeader();
            renderDetailProduct();

            els.overlay.hidden = false;

            document.body.style.overflow = 'hidden';

            els.save.textContent = 'Simpan Progres';
            els.finish.textContent = 'Selesaikan Produksi';

            loadMaterials();
        }

        async function close(force) {

            if (state.saving || state.closingConfirm) return;

            if (!force && state.dirty) {
                state.closingConfirm = true;
                const shouldClose = await window.appConfirm({
                    tone: 'warning',
                    title: 'Tutup Modal Eksekusi?',
                    message: 'Perubahan belum disimpan. Tetap tutup modal?',
                    confirmText: 'Ya, Tutup',
                    cancelText: 'Lanjutkan Edit',
                });
                state.closingConfirm = false;

                if (!shouldClose) {
                    return;
                }
            }

            els.overlay.hidden = true;

            document.body.style.overflow = '';

            if (state.opener && state.opener.focus) state.opener.focus();
        }


        // ==========================================
        // VALIDASI
        // ==========================================

        function clearErrors() {

            els.formError.hidden = true;
            els.qtyError.hidden = true;
            els.qtyGroup.classList.remove('invalid');

            els.usageList.querySelectorAll('.pe-field-error').forEach(function(el) {
                el.hidden = true;
            });

            els.usageList.querySelectorAll('.pe-input-group').forEach(function(el) {
                el.classList.remove('invalid');
            });
        }

        function setUsageError(input, message) {

            const group = input.closest('.pe-input-group');
            const error = els.usageList.querySelector('[data-error-for="' + input.dataset.materialId + '"]');

            group.classList.add('invalid');
            error.textContent = message;
            error.hidden = false;
        }

        function validate() {

            clearErrors();

            let firstInvalid = null;

            const usages = [];

            // Hasil produksi (dibaca dulu agar simulasi sheet di validasi akurat terhadap jumlah sesi ini)
            const rawQty = els.qty.value.trim();
            const qty = Number(rawQty);

            let qtyMessage = '';

            if (rawQty === '') {
                qtyMessage = 'Wajib diisi.';
            } else if (!Number.isInteger(qty) || qty < 0) {
                qtyMessage = 'Isi bilangan bulat 0 atau lebih.';
            } else if (qty > state.remaining) {
                qtyMessage = 'Melebihi sisa target (' + state.remaining + ' pcs).';
            }

            if (qtyMessage) {

                els.qtyGroup.classList.add('invalid');
                els.qtyError.textContent = qtyMessage;
                els.qtyError.hidden = false;

                firstInvalid = els.qty;
            }

            const sessionQtyForSim = (rawQty !== '' && Number.isInteger(qty) && qty >= 0) ? Math.min(qty, state.remaining) : state.planQty;

            // Pemakaian aktual
            els.usageList.querySelectorAll('.pe-usage-input').forEach(function(input) {

                const material = state.materials.find(function(m) {
                    return String(m.raw_material_id) === input.dataset.materialId;
                });

                const rowEl = input.closest('.pe-usage-row');
                const extraInput = rowEl.querySelector('.pe-extra-input');
                const rawExtra = extraInput ? extraInput.value.trim() : '0';
                const extraVal = rawExtra === '' ? 0 : Number(rawExtra);

                const raw = input.value.trim();
                const value = Number(raw);

                let message = '';

                if (raw === '') {
                    message = 'Wajib diisi.';
                } else if (!isFinite(value) || value < 0) {
                    message = 'Isi angka 0 atau lebih.';
                } else if (value > 0 && round3(value) <= 0) {
                    message = 'Jumlah pemakaian minimal 0,001 ' + material.unit + '.';
                } else if (material.is_discrete && !Number.isInteger(value)) {
                    message = 'Satuan ' + material.unit + ' harus bilangan bulat (tidak bisa pecahan).';
                } else if (extraInput && (!Number.isInteger(extraVal) || extraVal < 0)) {
                    message = 'Papan tambahan harus berupa bilangan bulat 0 atau lebih.';
                } else if (isSheetMaterial(material)) {
                    const sim = simulateSheetAllocation(material, value, sessionQtyForSim, extraVal);
                    if (!sim.sufficient) {
                        message = 'Stok utuh ' + material.name + ' tidak cukup: butuh ' + sim.totalSheetsFromWarehouse +
                            ' ' + material.unit + ' utuh, tersedia ' + sim.wholeAvailable + ' ' + material.unit + ' utuh.';
                    }
                } else if (value > material.current_stock) {
                    message = 'Melebihi stok tersedia (' + fmt(material.current_stock) + ' ' + material.unit + ').';
                }

                if (message) {

                    setUsageError(input, message);
                    if (extraInput && (!Number.isInteger(extraVal) || extraVal < 0)) {
                        extraInput.closest('.pe-input-group').classList.add('invalid');
                    }

                    if (!firstInvalid) firstInvalid = input;

                    return;
                }

                usages.push({
                    raw_material_id: material.raw_material_id,
                    qty_planned: needOf(material),
                    qty_used: value,
                    extra_sheets: extraInput ? extraVal : 0
                });
            });

            if (firstInvalid) {

                firstInvalid.focus();

                return null;
            }

            return {
                qty: qty,
                usages: usages
            };
        }


        // ==========================================
        // SIMPAN
        // ==========================================

        // mode: 'progress' -> status tetap IN_PROCESS (tombol di tabel jadi "Lanjutkan Progres")
        //       'finish'   -> status COMPLETED        (tombol di tabel jadi "Lihat Detail")
        async function handleSubmit(mode) {

            if (state.saving) return;

            const result = validate();

            if (!result) return;

            const totalProduced = state.item.qty_produced + result.qty;
            const isFinish = mode === 'finish';

            if (isFinish) {

                if (totalProduced <= 0) {

                    els.qtyGroup.classList.add('invalid');
                    els.qtyError.textContent = 'Isi hasil produksi minimal 1 pcs untuk menyelesaikan produksi.';
                    els.qtyError.hidden = false;
                    els.qty.focus();

                    return;
                }

                if (totalProduced < state.item.qty_requested) {

                    els.qtyGroup.classList.add('invalid');
                    els.qtyError.textContent =
                        'Total hasil produksi (' + totalProduced + ' pcs) kurang dari jumlah yang diminta (' +
                        state.item.qty_requested + ' pcs). Lengkapi hingga ' + state.item.qty_requested +
                        ' pcs atau gunakan Simpan Progres.';
                    els.qtyError.hidden = false;
                    els.qty.focus();

                    return;
                }

            } else if (result.qty <= 0) {

                // Setiap Simpan Progres menjadi satu sesi produksi (production_logs),
                // jadi hasil sesi minimal 1 pcs.
                els.qtyGroup.classList.add('invalid');
                els.qtyError.textContent = 'Isi hasil produksi minimal 1 pcs untuk menyimpan progres.';
                els.qtyError.hidden = false;
                els.qty.focus();

                return;
            }

            const payload = {
                request_no: state.item.request_no,
                qty_produced_this_session: result.qty,
                finish: isFinish,
                usages: result.usages
            };

            const button = isFinish ? els.finish : els.save;
            const idleLabel = button.textContent;

            state.saving = true;

            setActionsDisabled(true);
            button.textContent = 'Menyimpan...';

            try {

                await executionApi.save(payload);

            } catch (error) {

                state.saving = false;

                setActionsDisabled(false);
                button.textContent = idleLabel;

                // Input tidak dihapus agar user tidak perlu mengisi ulang
                els.formError.textContent = (error && !(error instanceof TypeError) && error.message) ?
                    error.message :
                    'Data gagal disimpan. Periksa koneksi lalu coba lagi.';
                els.formError.hidden = false;
                els.formError.scrollIntoView({
                    block: 'nearest'
                });

                return;
            }

            state.saving = false;

            document.dispatchEvent(new CustomEvent('production-execution:saved', {
                detail: {
                    requestNo: state.item.request_no,
                    qtyProduced: totalProduced,
                    status: isFinish ? 'COMPLETED' : 'IN_PROCESS',
                    mode: mode,
                    usages: result.usages.map(function(u) {
                        const m = state.materials.find(function(x) {
                            return x.raw_material_id === u.raw_material_id;
                        });
                        return {
                            name: m.name,
                            unit: m.unit,
                            qty_planned: u.qty_planned,
                            qty_used: u.qty_used
                        };
                    })
                }
            }));

            close(true);
        }


        // ==========================================
        // LAPORKAN SHORTAGE
        // ==========================================

        async function handleReportShortage() {

            if (state.reported) return;

            const items = state.materials.filter(isShort).map(function(m) {
                if (isSheetMaterial(m)) {
                    const sim = simulateSheetAllocation(m, needOf(m), state.planQty, 0);
                    return {
                        raw_material_id: m.raw_material_id,
                        qty_needed: sim.totalSheetsFromWarehouse,
                        qty_available: sim.wholeAvailable
                    };
                }

                return {
                    raw_material_id: m.raw_material_id,
                    qty_needed: needOf(m),
                    qty_available: m.current_stock
                };
            });

            els.reportBtn.disabled = true;
            els.reportBtn.textContent = 'Melaporkan...';

            try {

                await executionApi.reportShortage({
                    request_no: state.item.request_no,
                    items: items
                });

            } catch (error) {

                els.reportBtn.disabled = false;
                els.reportBtn.textContent = 'Laporkan Shortage';

                return;
            }

            state.reported = true;

            resetShortageButton();

            document.dispatchEvent(new CustomEvent('production-execution:shortage', {
                detail: {
                    requestNo: state.item.request_no,
                    items: items.map(function(it) {
                        const m = state.materials.find(function(x) {
                            return x.raw_material_id === it.raw_material_id;
                        });
                        return Object.assign({
                            name: m.name
                        }, it);
                    })
                }
            }));
        }


        // ==========================================
        // EVENT
        // ==========================================

        els.close.addEventListener('click', function() {
            close(false);
        });
        els.cancel.addEventListener('click', function() {
            close(false);
        });
        els.retry.addEventListener('click', loadMaterials);
        els.save.addEventListener('click', function() {
            handleSubmit('progress');
        });
        els.finish.addEventListener('click', function() {
            handleSubmit('finish');
        });
        els.reportBtn.addEventListener('click', handleReportShortage);

        // Klik area gelap di luar modal
        els.overlay.addEventListener('mousedown', function(event) {
            if (event.target === els.overlay) close(false);
        });

        // Tandai ada perubahan yang belum disimpan
        els.content.addEventListener('input', function(event) {
            state.dirty = true;

            if (event.target.matches('#peUsageList .pe-usage-input')) {
                event.target.dataset.touched = '1';
            }

            if (event.target.matches('#peUsageList .pe-usage-input, #peUsageList .pe-extra-input')) {
                const rowEl = event.target.closest('.pe-usage-row');
                const mainInput = rowEl.querySelector('.pe-usage-input');
                const extraInput = rowEl.querySelector('.pe-extra-input');
                const material = state.materials.find(function(m) {
                    return String(m.raw_material_id) === mainInput.dataset.materialId;
                });
                const hintEl = rowEl.querySelector('.pe-hint');

                if (material && hintEl) {
                    const val = Number(mainInput.value.trim() || 0);
                    const ext = extraInput ? Number(extraInput.value.trim() || 0) : 0;
                    hintEl.textContent = formatUsageHint(material, isFinite(val) ? val : 0, isFinite(ext) ? ext : 0);
                }
            }
        });

        els.qty.addEventListener('input', function() {
            els.qtyGroup.classList.remove('invalid');
            els.qtyError.hidden = true;
            updateQtyHint();
            updateEstimatesFromQty();
        });

        document.addEventListener('keydown', function(event) {

            if (els.overlay.hidden || document.body.classList.contains('ui-dialog-open')) return;

            if (event.key === 'Escape') {
                close(false);
                return;
            }

            // Fokus tetap berputar di dalam modal
            if (event.key === 'Tab') {

                const focusable = els.overlay.querySelectorAll(
                    'button:not([disabled]), input:not([disabled])'
                );

                const visible = Array.from(focusable).filter(function(el) {
                    return el.offsetParent !== null;
                });

                if (visible.length === 0) return;

                const first = visible[0];
                const last = visible[visible.length - 1];

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        });


        // ==========================================
        // DIPAKAI OLEH PRODUCTION QUEUE
        // ==========================================

        window.ProductionExecutionModal = {
            open: open
        };

    })();
</script>

@endpush