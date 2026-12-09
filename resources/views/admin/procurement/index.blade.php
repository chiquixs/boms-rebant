@extends('layouts.admin')

@section('title', 'Procurement')

@section('content')
@php
$fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
@endphp
<div class="procurement-page">

    {{-- ========================================
        PAGE HEADER
    ========================================= --}}
    <div class="procurement-page-header">

        <div>
            <h1>Procurement</h1>
            <p>
                Kelola kebutuhan restock bahan baku dan purchase order supplier.
            </p>
        </div>

    </div>


    {{-- ========================================
        SUMMARY CARDS
    ========================================= --}}
    <div class="procurement-summary">

        <div class="procurement-summary-card">

            <div class="procurement-summary-icon warning">
                <svg
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8">
                    <path d="M12 9v4" />
                    <path d="M12 17h.01" />
                    <path d="M10.3 3.8 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.8a2 2 0 0 0-3.4 0Z" />
                </svg>
            </div>

            <div>
                <span class="procurement-summary-label">
                    Perlu Restock
                </span>

                <strong class="procurement-summary-value">
                    {{ $restockMaterials->count() }}
                </strong>

                <span class="procurement-summary-caption">
                    bahan di bawah safety stock
                </span>
            </div>

        </div>


        <div class="procurement-summary-card">

            <div class="procurement-summary-icon order">
                <svg
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8">
                    <path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2Z" />
                    <path d="M9 7h6" />
                    <path d="M9 11h6" />
                </svg>
            </div>

            <div>
                <span class="procurement-summary-label">
                    PO Aktif
                </span>

                <strong class="procurement-summary-value">
                    {{ $activePoCount }}
                </strong>

                <span class="procurement-summary-caption">
                    sedang dalam proses
                </span>
            </div>

        </div>


        <div class="procurement-summary-card">

            <div class="procurement-summary-icon waiting">
                <svg
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M12 7v5l3 2" />
                </svg>
            </div>

            <div>
                <span class="procurement-summary-label">
                    Menunggu Barang
                </span>

                <strong class="procurement-summary-value">
                    {{ $waitingGoodsCount }}
                </strong>

                <span class="procurement-summary-caption">
                    purchase order
                </span>
            </div>

        </div>


        <div class="procurement-summary-card">

            <div class="procurement-summary-icon received">
                <svg
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8">
                    <path d="m5 12 4 4L19 6" />
                </svg>
            </div>

            <div>
                <span class="procurement-summary-label">
                    Diterima Bulan Ini
                </span>

                <strong class="procurement-summary-value">
                    {{ $receivedThisMonth }}
                </strong>

                <span class="procurement-summary-caption">
                    purchase order selesai
                </span>
            </div>

        </div>

    </div>


{{-- ========================================
    TABS CARD (ELEMEN SENDIRI)
======================================== --}}
<div class="procurement-tabs-card">

    <div class="procurement-tabs">

        <button type="button" class="procurement-tab active" data-tab="restock">
            Perlu Restock
            <span class="procurement-tab-count">
                {{ $restockMaterials->count() }}
            </span>
        </button>

        <button
            type="button"
            class="procurement-tab"
            data-tab="purchase-orders">
            Purchase Order
        </button>

    </div>

</div>


        {{-- ========================================
            TAB: PERLU RESTOCK
        ========================================= --}}
        <div
            class="procurement-tab-content active"
            id="restockTab">

            <div class="procurement-section-header">

                <div>
                    <h2>Rekomendasi Restock</h2>

                    <p>
                        Bahan baku yang telah mencapai atau berada di bawah safety stock.
                    </p>
                </div>

            </div>


            {{-- FILTER --}}
            <div class="procurement-toolbar">

                <div class="procurement-search">

                    <svg
                        width="17"
                        height="17"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8">
                        <circle cx="11" cy="11" r="7" />
                        <path d="m20 20-3.5-3.5" />
                    </svg>

                    <input
                        type="text"
                        id="restockSearch"
                        placeholder="Cari bahan baku..."
                        autocomplete="off">

                    {{-- Hapus teks pencarian --}}
                    <button type="button"
                        class="procurement-search-clear"
                        id="restockSearchClear"
                        aria-label="Hapus pencarian"
                        title="Hapus pencarian"
                        hidden>
                        <svg width="10" height="10" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor"
                            stroke-width="2.4" stroke-linecap="round">
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>

                </div>

                {{-- RESET FILTER (muncul saat ada filter aktif) --}}
                <button type="button"
                    class="procurement-reset"
                    id="restockReset"
                    hidden>
                    <svg width="12" height="12" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round">
                        <path d="M18 6 6 18" />
                        <path d="m6 6 12 12" />
                    </svg>
                    Reset Filter
                </button>

            </div>


            {{-- TABLE --}}
            <div class="procurement-table-wrapper">

                <table class="procurement-table">

                    <thead>
                        <tr>
                            <th>Bahan Baku</th>
                            <th>Tipe</th>
                            <th>Stok Saat Ini</th>
                            <th>Safety Stock</th>
                            <th>Target Stock</th>
                            <th>Rekomendasi</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>


                    <tbody id="restockTableBody">
                        @forelse ($restockMaterials as $material)
                        @php
                        $options = $suppliersByMaterial->get($material->id, collect());
                        @endphp

                        <tr
                            data-id="{{ $material->id }}"
                            data-name="{{ $material->name }}"
                            data-type="{{ $material->isSheet() ? 'SHEET' : 'NON-SHEET' }}"
                            data-unit="{{ $material->unit }}"
                            data-current="{{ $fmt($material->current_stock) }}"
                            data-safety="{{ $fmt($material->safety_stock) }}"
                            data-target="{{ $fmt($material->target_stock) }}"
                            data-recommendation="{{ $fmt($material->recommendation) }}"
                            data-suppliers='@json($options->values())'>
                            <td>
                                <div class="procurement-material">
                                    <strong>{{ $material->name }}</strong>
                                    <span>Satuan: {{ $material->unit }}</span>
                                </div>
                            </td>

                            <td>
                                <span class="procurement-type {{ $material->isSheet() ? 'sheet' : 'non-sheet' }}">
                                    {{ $material->isSheet() ? 'SHEET' : 'NON-SHEET' }}
                                </span>
                            </td>

                            <td class="stock-number">{{ $fmt($material->current_stock) }} {{ $material->unit }}</td>
                            <td class="stock-number">{{ $fmt($material->safety_stock) }} {{ $material->unit }}</td>
                            <td class="stock-number">{{ $fmt($material->target_stock) }} {{ $material->unit }}</td>
                            <td>
                                @if ((float) $material->recommendation > 0)
                                    <strong class="procurement-recommendation">{{ $fmt($material->recommendation) }} {{ $material->unit }}</strong>
                                    @if ((float) ($material->on_order_qty ?? 0) > 0)
                                        <span class="procurement-restock-note">
                                            Dalam PO: {{ $fmt($material->on_order_qty) }} {{ $material->unit }}
                                        </span>
                                    @endif
                                @else
                                    <strong class="procurement-recommendation is-covered">0 {{ $material->unit }}</strong>
                                    @if ((float) ($material->on_order_qty ?? 0) > 0)
                                        <span class="procurement-restock-note">
                                            Sudah dipesan: {{ $fmt($material->on_order_qty) }} {{ $material->unit }}
                                        </span>
                                    @endif
                                @endif
                            </td>

                            <td>
                                <div class="procurement-status-cell">
                                    <span class="procurement-stock-status low">
                                        <span></span>
                                        Rendah
                                    </span>

                                    @foreach ($material->active_pos ?? [] as $activePo)
                                        <a
                                            href="{{ $activePo['url'] }}"
                                            class="procurement-restock-po"
                                            title="Lihat detail {{ $activePo['po_no'] }}">
                                            <span class="procurement-po-status {{ $activePo['status_class'] }}">
                                                {{ $activePo['status_label'] }}
                                            </span>
                                            <span class="procurement-restock-po-meta">
                                                {{ $activePo['po_no'] }} · {{ $fmt($activePo['qty_remaining']) }} {{ $material->unit }}
                                            </span>
                                        </a>
                                    @endforeach
                                </div>
                            </td>

                            <td>
                                @if ((float) $material->recommendation > 0 || empty($material->active_pos))
                                    <button type="button" class="procurement-action-button review-restock-button">
                                        Buat PO
                                    </button>
                                @else
                                    @php($primaryPo = $material->active_pos[0])
                                    <a
                                        href="{{ $primaryPo['url'] }}"
                                        class="procurement-detail-button"
                                        title="Lihat purchase order yang sedang berjalan">
                                        PO Berjalan
                                    </a>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" style="text-align:center;padding:24px;">Tidak ada bahan yang perlu di-restock.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>

            </div>


            {{-- EMPTY STATE --}}
            <div
                class="procurement-empty"
                id="restockEmpty">
                <svg
                    width="32"
                    height="32"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6">
                    <circle cx="11" cy="11" r="7" />
                    <path d="m20 20-3.5-3.5" />
                </svg>

                <strong>Bahan tidak ditemukan</strong>

                <span>
                    Tidak ada bahan baku yang sesuai dengan pencarian.
                </span>
            </div>

        </div>


        {{-- ========================================
            TAB: PURCHASE ORDER
        ========================================= --}}
        <div
            class="procurement-tab-content"
            id="purchaseOrdersTab">

            <div class="procurement-section-header">

                <div>
                    <h2>Purchase Order</h2>

                    <p>
                        Daftar pemesanan bahan baku yang telah dikonfirmasi.
                    </p>
                </div>

            </div>


            {{-- FILTER --}}
            <div class="procurement-toolbar">

                <div class="procurement-search">

                    <svg
                        width="17"
                        height="17"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8">
                        <circle cx="11" cy="11" r="7" />
                        <path d="m20 20-3.5-3.5" />
                    </svg>

                    <input
                        type="text"
                        id="poSearch"
                        placeholder="Cari PO atau supplier..."
                        autocomplete="off">

                    {{-- Hapus teks pencarian --}}
                    <button type="button"
                        class="procurement-search-clear"
                        id="poSearchClear"
                        aria-label="Hapus pencarian"
                        title="Hapus pencarian"
                        hidden>
                        <svg width="10" height="10" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor"
                            stroke-width="2.4" stroke-linecap="round">
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>

                </div>


                <select
                    class="procurement-filter"
                    id="poStatusFilter">
                    <option value="all">
                        Semua Status
                    </option>

                    <option value="ordered">
                        Ordered
                    </option>

                    <option value="received">
                        Received
                    </option>
                </select>

                {{-- RESET FILTER (muncul saat ada filter aktif) --}}
                <button type="button"
                    class="procurement-reset"
                    id="poReset"
                    hidden>
                    <svg width="12" height="12" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round">
                        <path d="M18 6 6 18" />
                        <path d="m6 6 12 12" />
                    </svg>
                    Reset Filter
                </button>

            </div>


            {{-- PO TABLE --}}
            <div class="procurement-table-wrapper">

                <table class="procurement-table">

                    <thead>
                        <tr>
                            <th>No. PO</th>
                            <th>Tanggal</th>
                            <th>Supplier</th>
                            <th>Total Item</th>
                            <th>Total</th>
                            <th>Email</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>


                    <tbody id="poTableBody">
                        @forelse ($purchaseOrders as $po)
                        <tr data-search="{{ $po->po_no }} {{ $po->supplier->name ?? '' }}" data-status="{{ strtolower($po->status) }}">
                            <td><strong class="procurement-po-number">{{ $po->po_no }}</strong></td>
                            <td>{{ $po->created_at->translatedFormat('d M Y') }}</td>
                            <td>
                                <div class="procurement-supplier">
                                    <strong>{{ $po->supplier->name ?? '—' }}</strong>
                                    <span>{{ $po->supplier->email ?? '—' }}</span>
                                </div>
                            </td>
                            <td>{{ $po->items->count() }} bahan</td>
                            <td>Rp {{ number_format($po->items->sum(fn ($i) => $i->subtotal), 0, ',', '.') }}</td>
                            <td>
                                <span class="procurement-email-status {{ $po->email_sent_at ? 'sent' : '' }}">
                                    @if ($po->email_sent_at)
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="m5 12 4 4L19 6" />
                                    </svg>
                                    Terkirim
                                    @else
                                    Belum
                                    @endif
                                </span>
                            </td>
                            <td><span class="procurement-po-status {{ $po->status_class }}">{{ $po->status_label }}</span></td>
                            <td>
                                <a href="{{ route('admin.procurement.show', $po->po_no) }}" class="procurement-detail-button">Detail</a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" style="text-align:center;padding:24px;">Belum ada purchase order.</td>
                        </tr>
                        @endforelse
                    </tbody>

                </table>

            </div>


            {{-- EMPTY STATE --}}
            <div
                class="procurement-empty"
                id="poEmpty">
                <svg
                    width="32"
                    height="32"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6">
                    <path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2Z" />
                    <path d="M9 8h6" />
                </svg>

                <strong>Purchase order tidak ditemukan</strong>

                <span>
                    Tidak ada purchase order yang sesuai dengan filter.
                </span>
            </div>

            {{-- PAGINATION --}}
            <div
                class="procurement-footer"
                id="poFooter"
                hidden>
                <span id="poPaginationInfo" aria-live="polite"></span>
                <div class="procurement-pagination" id="poPagination"></div>
            </div>

        </div>

    </div>

</div>



{{-- ========================================
    RESTOCK REVIEW MODAL
======================================== --}}
<div
    class="procurement-modal-overlay"
    id="restockModal">

    <div class="procurement-modal">

        {{-- MODAL HEADER --}}
        <div class="procurement-modal-header">

            <div>
                <h2>Konfirmasi Pemesanan</h2>

                <p>
                    Review kebutuhan bahan sebelum purchase order dibuat.
                </p>
            </div>


            <button
                type="button"
                class="procurement-modal-close"
                id="closeRestockModal"
                aria-label="Tutup modal">
                <svg
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>

        </div>


        {{-- MODAL BODY --}}
        <div class="procurement-modal-body">

            {{-- MATERIAL INFORMATION --}}
            <div class="procurement-modal-material">

                <div>
                    <span class="procurement-modal-label">
                        Bahan Baku
                    </span>

                    <strong id="modalMaterialName">
                        -
                    </strong>

                    <span id="modalMaterialType">
                        -
                    </span>
                </div>


                <div class="procurement-modal-stock-grid">

                    <div>
                        <span>Stok Saat Ini</span>
                        <strong id="modalCurrentStock">-</strong>
                    </div>

                    <div>
                        <span>Safety Stock</span>
                        <strong id="modalSafetyStock">-</strong>
                    </div>

                    <div>
                        <span>Target Stock</span>
                        <strong id="modalTargetStock">-</strong>
                    </div>

                </div>

            </div>


            {{-- FORM --}}
            <form id="restockForm">
                <input type="hidden" id="restockMaterialId" name="raw_material_id">

                <div class="procurement-form-group">

                    <label for="orderQuantity">
                        Jumlah Pesan
                    </label>

                    <div class="procurement-input-unit">

                        <input
                            type="number"
                            id="orderQuantity"
                            name="qty_ordered"
                            min="1"
                            required>

                        <span id="orderUnit">
                            -
                        </span>

                    </div>

                </div>


                <div class="procurement-form-group">

                    <label for="supplierSelect">
                        Supplier
                    </label>

                    <select
                        id="supplierSelect"
                        name="supplier_id"
                        required>
                        <option
                            value=""
                            data-email="">
                            Pilih supplier
                        </option>

                        <option
                            value="PT Kayu Jaya"
                            data-email="supplier@kayujaya.com">
                            PT Kayu Jaya
                        </option>

                        <option
                            value="CV MDF Malang"
                            data-email="order@mdfmalang.com">
                            CV MDF Malang
                        </option>

                        <option
                            value="PT Warna Nusantara"
                            data-email="order@warnanusantara.com">
                            PT Warna Nusantara
                        </option>
                    </select>

                </div>


                <div class="procurement-form-group">

                    <label for="supplierEmail">
                        Email Supplier
                    </label>

                    <input
                        type="email"
                        id="supplierEmail"
                        placeholder="Email supplier"
                        readonly>

                    <span class="procurement-form-hint">
                        Email akan mengikuti supplier yang dipilih.
                    </span>

                </div>


                <div class="procurement-form-group">

                    <label for="unitPrice">
                        Harga per Satuan
                    </label>

                    <div class="procurement-price-input">

                        <span>Rp</span>

                        <input
                            type="number"
                            id="unitPrice"
                            name="unit_price"
                            min="0"
                            placeholder="0"
                            required>

                    </div>

                </div>


                <div class="procurement-form-group">

                    <label for="procurementNotes">
                        Catatan
                        <span>(Opsional)</span>
                    </label>

                    <textarea
                        id="procurementNotes"
                        name="notes"
                        rows="3"
                        placeholder="Tambahkan catatan untuk supplier..."></textarea>

                </div>


                {{-- EMAIL INFORMATION --}}
                <div class="procurement-email-info">

                    <div class="procurement-email-info-icon">
                        <svg
                            width="18"
                            height="18"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8">
                            <rect
                                x="3"
                                y="5"
                                width="18"
                                height="14"
                                rx="2" />

                            <path d="m3 7 9 6 9-6" />
                        </svg>
                    </div>


                    <div>
                        <strong>
                            Purchase Order akan dikirim melalui email
                        </strong>

                        <span>
                            Setelah dikonfirmasi, sistem akan membuat PO
                            dan mengirimkannya ke email supplier.
                        </span>
                    </div>

                </div>

            </form>

        </div>


        {{-- MODAL FOOTER --}}
        <div class="procurement-modal-footer">

            <button
                type="button"
                class="procurement-button secondary"
                id="cancelRestockButton">
                Batal
            </button>


            <button
                type="submit"
                form="restockForm"
                class="procurement-button primary">
                <svg
                    width="16"
                    height="16"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8">
                    <path d="M22 2 11 13" />
                    <path d="m22 2-7 20-4-9-9-4Z" />
                </svg>

                Konfirmasi & Kirim
            </button>

        </div>

    </div>

</div>

@endsection



@push('scripts')

<script>
    document.addEventListener('DOMContentLoaded', function() {

        /*
        |--------------------------------------------------------------------------
        | Tabs
        |--------------------------------------------------------------------------
        */

        const tabButtons =
            document.querySelectorAll('.procurement-tab');

        const tabContents =
            document.querySelectorAll('.procurement-tab-content');

        // data-tab  =>  id panel
        const tabPanels = {
            'restock': 'restockTab',
            'purchase-orders': 'purchaseOrdersTab'
        };

        function activateTab(target) {

            if (!tabPanels[target]) {
                target = 'restock';
            }

            tabButtons.forEach(function(item) {
                item.classList.toggle('active', item.dataset.tab === target);
            });

            tabContents.forEach(function(content) {
                content.classList.toggle('active', content.id === tabPanels[target]);
            });

        }

        tabButtons.forEach(function(button) {

            button.addEventListener('click', function() {

                const target = button.dataset.tab;

                activateTab(target);

                // Ingat tab aktif di URL (#purchase-orders), tanpa memuat ulang halaman
                history.replaceState(
                    null,
                    '',
                    target === 'restock'
                        ? location.pathname + location.search
                        : '#' + target
                );

            });

        });

        // Buka tab sesuai URL saat halaman dimuat
        activateTab(location.hash.replace('#', ''));



        /*
        |--------------------------------------------------------------------------
        | Restock Search
        |--------------------------------------------------------------------------
        */

        const restockSearch =
            document.getElementById('restockSearch');

        const restockRows =
            document.querySelectorAll(
                '#restockTableBody tr'
            );

        const restockEmpty =
            document.getElementById('restockEmpty');


        function filterRestock() {

            const keyword =
                restockSearch.value
                .toLowerCase()
                .trim();

            let visibleRows = 0;


            restockRows.forEach(function(row) {

                const materialName =
                    row.dataset.name
                    .toLowerCase();

                const show =
                    materialName.includes(keyword);


                row.style.display =
                    show ? '' : 'none';


                if (show) {
                    visibleRows++;
                }

            });


            restockEmpty.style.display =
                visibleRows === 0 ?
                'flex' :
                'none';

        }


        restockSearch.addEventListener(
            'input',
            filterRestock
        );



        /*
        |--------------------------------------------------------------------------
        | Purchase Order Filter & Pagination (10 per halaman)
        |--------------------------------------------------------------------------
        */

        const PO_PER_PAGE = 10;
        let poCurrentPage = 1;

        const poSearch =
            document.getElementById('poSearch');

        const poStatusFilter =
            document.getElementById('poStatusFilter');

        const poRows = Array.from(
            document.querySelectorAll('#poTableBody tr[data-search]')
        );

        const poEmpty =
            document.getElementById('poEmpty');

        const poFooter =
            document.getElementById('poFooter');

        const poPaginationInfo =
            document.getElementById('poPaginationInfo');

        const poPagination =
            document.getElementById('poPagination');


        function buildPoPaginationPages(currentPage, totalPages) {
            if (totalPages <= 7) {
                return Array.from({ length: totalPages }, function(_, i) {
                    return i + 1;
                });
            }

            const pages = [1];
            const start = Math.max(2, currentPage - 1);
            const end = Math.min(totalPages - 1, currentPage + 1);

            if (start > 2) {
                pages.push('...');
            }

            for (let p = start; p <= end; p++) {
                pages.push(p);
            }

            if (end < totalPages - 1) {
                pages.push('...');
            }

            pages.push(totalPages);

            return pages;
        }


        function renderPoPagination(totalFiltered, totalPages, startIndex, shownCount) {
            if (!poFooter || !poPaginationInfo || !poPagination) {
                return;
            }

            if (totalFiltered === 0 || shownCount <= 0) {
                poFooter.hidden = true;
                poPaginationInfo.textContent = '';
                poPagination.innerHTML = '';
                return;
            }

            poFooter.hidden = false;
            poPaginationInfo.textContent =
                'Menampilkan ' +
                (startIndex + 1) +
                '–' +
                (startIndex + shownCount) +
                ' dari ' +
                totalFiltered +
                ' purchase order';

            if (totalPages <= 1) {
                poPagination.innerHTML = '';
                return;
            }

            let html =
                '<button type="button" data-page="' +
                (poCurrentPage - 1) +
                '"' +
                (poCurrentPage === 1 ? ' disabled' : '') +
                ' aria-label="Sebelumnya">&lsaquo;</button>';

            buildPoPaginationPages(poCurrentPage, totalPages).forEach(function(item) {
                if (item === '...') {
                    html += '<span class="gap">&hellip;</span>';
                    return;
                }

                html +=
                    '<button type="button" data-page="' +
                    item +
                    '" class="' +
                    (item === poCurrentPage ? 'active' : '') +
                    '">' +
                    item +
                    '</button>';
            });

            html +=
                '<button type="button" data-page="' +
                (poCurrentPage + 1) +
                '"' +
                (poCurrentPage === totalPages ? ' disabled' : '') +
                ' aria-label="Berikutnya">&rsaquo;</button>';

            poPagination.innerHTML = html;
        }


        function filterPurchaseOrders(resetPage) {
            if (resetPage) {
                poCurrentPage = 1;
            }

            if (poRows.length === 0) {
                poEmpty.style.display = 'none';
                renderPoPagination(0, 1, 0, 0);
                return;
            }

            const keyword =
                poSearch.value
                .toLowerCase()
                .trim();

            const status =
                poStatusFilter.value;

            const matchedRows = [];

            poRows.forEach(function(row) {

                const searchText =
                    (row.dataset.search || '')
                    .toLowerCase();

                const rowStatus =
                    row.dataset.status || '';

                const searchMatch =
                    searchText.includes(keyword);

                const statusMatch =
                    status === 'all' ||
                    status === rowStatus;

                if (searchMatch && statusMatch) {
                    matchedRows.push(row);
                } else {
                    row.style.display = 'none';
                }

            });

            const totalPages = Math.max(
                1,
                Math.ceil(matchedRows.length / PO_PER_PAGE)
            );

            poCurrentPage = Math.min(Math.max(1, poCurrentPage), totalPages);

            const start = (poCurrentPage - 1) * PO_PER_PAGE;
            const end = start + PO_PER_PAGE;
            let shownCount = 0;

            matchedRows.forEach(function(row, idx) {
                const inPage = idx >= start && idx < end;
                row.style.display = inPage ? '' : 'none';
                if (inPage) {
                    shownCount++;
                }
            });

            poEmpty.style.display =
                matchedRows.length === 0 ?
                'flex' :
                'none';

            renderPoPagination(matchedRows.length, totalPages, start, shownCount);
        }


        poSearch.addEventListener(
            'input',
            function() {
                filterPurchaseOrders(true);
            }
        );


        poStatusFilter.addEventListener(
            'change',
            function() {
                filterPurchaseOrders(true);
            }
        );


        if (poPagination) {
            poPagination.addEventListener('click', function(event) {
                const button = event.target.closest('button[data-page]');
                if (!button || button.disabled) {
                    return;
                }

                const targetPage = Number(button.dataset.page);
                if (!Number.isFinite(targetPage) || targetPage === poCurrentPage) {
                    return;
                }

                poCurrentPage = targetPage;
                filterPurchaseOrders(false);
            });
        }



        /*
        |--------------------------------------------------------------------------
        | Restock Modal
        |--------------------------------------------------------------------------
        */

        const restockModal =
            document.getElementById('restockModal');

        const reviewButtons =
            document.querySelectorAll(
                '.review-restock-button'
            );

        const closeRestockModal =
            document.getElementById(
                'closeRestockModal'
            );

        const cancelRestockButton =
            document.getElementById(
                'cancelRestockButton'
            );


        const modalMaterialName =
            document.getElementById(
                'modalMaterialName'
            );

        const modalMaterialType =
            document.getElementById(
                'modalMaterialType'
            );

        const modalCurrentStock =
            document.getElementById(
                'modalCurrentStock'
            );

        const modalSafetyStock =
            document.getElementById(
                'modalSafetyStock'
            );

        const modalTargetStock =
            document.getElementById(
                'modalTargetStock'
            );

        const orderQuantity =
            document.getElementById(
                'orderQuantity'
            );

        const orderUnit =
            document.getElementById(
                'orderUnit'
            );


        function openRestockModal(row) {

            const name =
                row.dataset.name;

            const type =
                row.dataset.type;

            const unit =
                row.dataset.unit;

            const current =
                row.dataset.current;

            const safety =
                row.dataset.safety;

            const target =
                row.dataset.target;

            const recommendation =
                row.dataset.recommendation;


            modalMaterialName.textContent =
                name;

            modalMaterialType.textContent =
                type;

            modalCurrentStock.textContent =
                current + ' ' + unit;

            modalSafetyStock.textContent =
                safety + ' ' + unit;

            modalTargetStock.textContent =
                target + ' ' + unit;

            orderQuantity.value =
                recommendation;

            orderUnit.textContent =
                unit;


            restockModal.classList.add('show');

            document.body.classList.add(
                'modal-open'
            );

            const options = JSON.parse(row.dataset.suppliers || '[]');
            modalMaterialName.textContent = row.dataset.name;
            modalMaterialType.textContent = row.dataset.type;
            modalCurrentStock.textContent = row.dataset.current + ' ' + row.dataset.unit;
            modalSafetyStock.textContent = row.dataset.safety + ' ' + row.dataset.unit;
            modalTargetStock.textContent = row.dataset.target + ' ' + row.dataset.unit;

            orderQuantity.value = row.dataset.recommendation;
            orderUnit.textContent = row.dataset.unit;

            // Set hidden input untuk raw_material_id
            document.getElementById('restockMaterialId').value = row.dataset.id;

            // Isi ulang dropdown supplier sesuai bahan yang dipilih
            supplierSelect.innerHTML = '<option value="">Pilih supplier</option>' +
                options.map(o => `<option value="${o.supplier_id}" data-email="${o.supplier_email || ''}" data-price="${o.unit_price}">${o.supplier_name}</option>`).join('');

            supplierEmail.value = '';
            unitPrice.value = '';

            restockModal.classList.add('show');
            document.body.classList.add('modal-open');

        }


        function closeModal() {

            restockModal.classList.remove('show');

            document.body.classList.remove(
                'modal-open'
            );

        }


        reviewButtons.forEach(function(button) {

            button.addEventListener(
                'click',
                function() {

                    const row =
                        button.closest('tr');

                    openRestockModal(row);

                }
            );

        });


        closeRestockModal.addEventListener(
            'click',
            closeModal
        );


        cancelRestockButton.addEventListener(
            'click',
            closeModal
        );


        restockModal.addEventListener(
            'click',
            function(event) {

                if (event.target === restockModal) {
                    closeModal();
                }

            }
        );



        /*
        |--------------------------------------------------------------------------
        | Supplier Email
        |--------------------------------------------------------------------------
        */

        const supplierSelect =
            document.getElementById(
                'supplierSelect'
            );

        const supplierEmail =
            document.getElementById(
                'supplierEmail'
            );


        supplierSelect.addEventListener('change', function() {
            const selected = supplierSelect.options[supplierSelect.selectedIndex];
            supplierEmail.value = selected.dataset.email || '';
            unitPrice.value = selected.dataset.price || '';
        });



        /*
        |--------------------------------------------------------------------------
        | Dummy Submit
        |--------------------------------------------------------------------------
        |
        | Frontend only.
        | Nanti backend akan:
        | 1. Membuat Purchase Order
        | 2. Menyimpan PO
        | 3. Memanggil Email API
        | 4. Mengirim PO ke supplier
        |
        */

        const restockForm =
            document.getElementById(
                'restockForm'
            );


        restockForm.addEventListener(
            'submit',
            function(event) {

                const restockForm = document.getElementById('restockForm');
                restockForm.action = "{{ route('admin.procurement.store') }}";
                restockForm.method = 'POST';
                restockForm.insertAdjacentHTML('afterbegin', '@csrf');

            }
        );



        /*
        |--------------------------------------------------------------------------
        | Initial State
        |--------------------------------------------------------------------------
        */

        filterRestock();
        filterPurchaseOrders();

    });
</script>

<script>
    (function () {

        // Menambah tombol × dan Reset Filter tanpa mengubah fungsi filter yang ada.
        // Filter lama tetap berjalan: script ini hanya mengosongkan kolom lalu
        // memicu event 'input' / 'change' agar daftar diperbarui seperti biasa.
        function bindTools(cfg) {

            var input = document.getElementById(cfg.input);
            var clear = document.getElementById(cfg.clear);
            var reset = document.getElementById(cfg.reset);
            var select = cfg.select ? document.getElementById(cfg.select) : null;

            if (!input || !clear || !reset) return;

            function fire(el, type) {
                el.dispatchEvent(new Event(type, { bubbles: true }));
            }

            function sync() {

                var hasText = input.value.trim() !== '';
                var hasSelect = !!select && select.value !== cfg.selectDefault;

                clear.hidden = !hasText;
                reset.hidden = !(hasText || hasSelect);
            }

            input.addEventListener('input', sync);

            if (select) select.addEventListener('change', sync);

            // × : hanya mengosongkan pencarian, status filter tetap
            clear.addEventListener('click', function () {

                input.value = '';
                fire(input, 'input');

                input.focus();
            });

            // Reset Filter : pencarian dan status kembali ke awal
            reset.addEventListener('click', function () {

                input.value = '';
                fire(input, 'input');

                if (select) {
                    select.value = cfg.selectDefault;
                    fire(select, 'change');
                }

                input.focus();
            });

            sync();
        }

        bindTools({
            input: 'restockSearch',
            clear: 'restockSearchClear',
            reset: 'restockReset'
        });

        bindTools({
            input: 'poSearch',
            clear: 'poSearchClear',
            reset: 'poReset',
            select: 'poStatusFilter',
            selectDefault: 'all'
        });

    })();
</script>

@endpush