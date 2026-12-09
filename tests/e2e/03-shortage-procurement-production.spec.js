import { expect, test } from '@playwright/test';
import {
    attachZeroNativeDialogGuard,
    expectCustomDialogAndConfirm,
    loginAs,
    resetE2eDatabase,
    setFlatpickrDate,
} from './helpers.js';

function todayIsoLocal() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

test.describe('Journey 4 & 5: Shortage -> Procurement -> Receive -> Sheet/Non-Sheet Production -> Order Complete', () => {
    test('Alur lengkap Shortage MTO, PO Link di Dashboard, Receive PO, Log Aktivitas, Remnant Terpisah & Order Selesai', async ({ page }) => {
        resetE2eDatabase('baseline');
        const nativeDialogs = attachZeroNativeDialogGuard(page);

        // ============================================================
        // 1. Admin membuat order MTO (Akrilik Hitam E2E stok 0 -> butuh shortage PO)
        // ============================================================
        await loginAs(page, 'admin@rebant.e2e');
        await page.goto('/admin/orders');
        await page.click('#openAddOrderModal');
        await page.fill('#orderId', 'ORD-E2E-MTO');
        await setFlatpickrDate(page, '#orderDate', todayIsoLocal());
        await page.selectOption('#orderPlatform', { label: 'TikTok Shop' });
        await page.fill('#customerName', 'Sinta MTO E2E');

        const orderRow = page.locator('#orderItems .order-item').first();
        await orderRow.locator('.product-select').selectOption({ label: 'Sign Custom MTO E2E' });
        await orderRow.locator('.variant-select').selectOption({ label: 'Custom — MTO-SIGN-1' });
        await orderRow.locator('.quantity-input').fill('2');

        await page.locator('#addOrderForm button[type="submit"]').click();
        await page.click('#confirmSave');
        await expect(page.locator('.orders-table tbody')).toContainText('ORD-E2E-MTO');

        await page.click('button.sidebar-logout');
        await expect(page).toHaveURL(/\/login$/);

        // ============================================================
        // 2. Produksi: Stock Planning (MTS-LOW-1 qty 3) + Queue Laporkan Shortage MTO
        // ============================================================
        await loginAs(page, 'produksi@rebant.e2e');

        await page.goto('/produksi/planning');
        await page.locator('#spTableBody .pv-btn').first().click();
        const mtsLowBtn = page.locator('#spTableBody .sp-vitem', { hasText: 'MTS-LOW-1' }).locator('[data-act="mts"]');
        await expect(mtsLowBtn).toBeEnabled();
        await mtsLowBtn.click();
        await expect(page.locator('#spmOverlay')).toBeVisible();
        await page.fill('#spmQty', '3');
        await page.fill('#spmNotes', 'Restock 3 pcs bertahap E2E');
        await page.click('#spmSave');
        await expect(page.locator('#spmOverlay')).toBeHidden();
        await expect(page.locator('#spTableBody .sp-vitem', { hasText: 'MTS-LOW-1' })).toContainText('Sudah direncanakan: 3');

        // Masuk Queue -> Klik Mulai Produksi MTO request -> langsung buka modal Eksekusi (#peOverlay) & Laporkan Shortage
        await page.goto('/produksi/queue');
        const mtoRow = page.locator('#pqTableBody tr', { hasText: 'MTO-SIGN-1' });
        await expect(mtoRow).toBeVisible();
        await mtoRow.locator('button.pq-action').click();
        await expect(page.locator('#peOverlay')).toBeVisible();
        await expect(page.locator('#peReportShortage')).toBeVisible();
        await expect(page.locator('#peReportShortage')).toBeEnabled();
        await page.click('#peReportShortage');
        await expect(page.locator('#peReportShortage')).toBeDisabled();
        await page.click('#peCancel');
        await expect(page.locator('#peOverlay')).toBeHidden();

        await page.click('button.sidebar-logout');
        await expect(page).toHaveURL(/\/login$/);

        // ============================================================
        // 3. Admin: Buat PO dari Shortage -> Cek Link PO Dashboard -> Receive -> Cek Log & History
        // ============================================================
        await loginAs(page, 'admin@rebant.e2e');
        await page.goto('/admin/procurement/shortage');

        const shortageRow = page.locator('#msTableBody tr', { hasText: 'Akrilik Hitam E2E' }).first();
        await expect(shortageRow).toBeVisible();
        await expect(shortageRow).toContainText('OPEN');
        await shortageRow.locator('.ms-action[data-act="po"]').click();

        await expect(page.locator('#mspOverlay')).toBeVisible();
        const poItem = page.locator('#mspItems .ms-item').first();
        await poItem.locator('.ms-qty').fill('5');
        await poItem.locator('.ms-supplier').selectOption({ label: 'Supplier Kayu E2E' });
        await page.fill('#mspNotes', 'PO Shortage Akrilik E2E');
        await page.click('#mspSave');
        await expect(page.locator('#mspConfirm')).toBeVisible();
        await page.click('#mspSave');
        await expect(page.locator('#mspOverlay')).toBeHidden();
        await expect(page.locator('#msTableBody tr', { hasText: 'Akrilik Hitam E2E' }).first()).toContainText('PO sudah dijalankan');

        // Extract created PO number from toast/row
        const poInfoText = await page.locator('#msTableBody tr', { hasText: 'Akrilik Hitam E2E' }).first().textContent();
        const poMatch = poInfoText.match(/PO-[A-Z0-9-]+/);
        expect(poMatch).not.toBeNull();
        const createdPoNo = poMatch[0];

        // Cek Dashboard Admin: nomor PO HARUS berupa tautan <a> yang dapat diklik (TC-ADB-18)
        await page.goto('/admin/dashboard');
        const poLinkOnDashboard = page.locator(`a[href*="/admin/procurement/${createdPoNo}"]`).first();
        await expect(poLinkOnDashboard).toBeVisible();
        await poLinkOnDashboard.click();
        await expect(page).toHaveURL(new RegExp(`/admin/procurement/${createdPoNo}$`));

        // Terima Barang PO -> stok ACR-E2E naik 0 -> 5 & Shortage -> RESOLVED
        await page.click('#openReceiveModal');
        await expect(page.locator('#receiveModal')).toBeVisible();
        await expect(page.locator('#receiveModal input[name="items[0][qty_received]"]')).toHaveValue('5');
        await page.locator('#receiveModal button[type="submit"]').click();
        await expect(page.locator('body')).toContainText('Diterima');

        await page.goto('/admin/procurement/shortage');
        await expect(page.locator('#msTableBody tr', { hasText: 'Akrilik Hitam E2E' }).first()).toContainText('RESOLVED');

        // Verifikasi Inventory Bahan Baku & Riwayat Pergerakan
        await page.goto('/admin/inventory');
        await page.click('.inventory-tab[data-tab="rawMaterials"]');
        const acrInvRow = page.locator('#rawMaterials tbody tr', { hasText: 'Akrilik Hitam E2E' });
        await expect(acrInvRow).toContainText('5');
        await acrInvRow.locator('a.history-button').click();
        await expect(page.locator('body')).toContainText('+5');

        // Verifikasi Log Aktivitas mencatat PO (TC-ADB-22) & pencarian tidak error (ilike/metadata)
        await page.goto('/admin/activity-logs');
        await page.fill('#activitySearch', createdPoNo);
        await page.locator('#activitySearch').press('Enter');
        await expect(page.locator('body')).toContainText(createdPoNo);

        await page.click('button.sidebar-logout');
        await expect(page).toHaveURL(/\/login$/);

        // ============================================================
        // 4. Produksi: Selesaikan MTO Order + Uji Sheet Deduction Remnant Terpisah pada MTS
        // ============================================================
        await loginAs(page, 'produksi@rebant.e2e');
        await page.goto('/produksi/queue');

        // 4a. Selesaikan MTO-SIGN-1 (qty 2)
        const mtoRowReady = page.locator('#pqTableBody tr', { hasText: 'MTO-SIGN-1' });
        await mtoRowReady.locator('button.pq-action').click();
        await expect(page.locator('#peOverlay')).toBeVisible();
        await page.fill('#peQtyProduced', '2');
        await page.click('#peFinish');
        await expect(page.locator('#peOverlay')).toBeHidden();
        await expect(page.locator('#pqTableBody tr', { hasText: 'MTO-SIGN-1' })).toContainText(/Completed/i);

        // 4b. Jalankan MTS Stock Planning (qty 3, 1+1+1) menguji sisa lembaran terpisah
        const mtsRow = page.locator('#pqTableBody tr', { hasText: 'MTS-LOW-1' });

        // Sesi 1: 1 pcs (prefill MDF 0.6) -> Simpan Progres
        await mtsRow.locator('button.pq-action').click();
        await expect(page.locator('#peOverlay')).toBeVisible();
        await page.fill('#peQtyProduced', '1');
        const mdfInput1 = page.locator('#peUsageList .pe-usage-row', { hasText: 'MDF 6mm E2E' }).locator('.pe-usage-input');
        await expect(mdfInput1).toHaveValue('0.6');
        await page.click('#peSave');
        await expect(page.locator('#peOverlay')).toBeHidden();
        await expect(mtsRow).toContainText(/In Process|IN_PROCESS/i);

        // Sesi 2: 1 pcs (0.6 > sisa 0.4 -> buka lembar ke-2 secara terpisah)
        await mtsRow.locator('button.pq-action').click();
        await page.fill('#peQtyProduced', '1');
        await page.click('#peSave');
        await expect(page.locator('#peOverlay')).toBeHidden();

        // Sesi 3: 1 pcs terakhir -> Selesaikan
        await mtsRow.locator('button.pq-action').click();
        await page.fill('#peQtyProduced', '1');
        await page.click('#peFinish');
        await expect(page.locator('#peOverlay')).toBeHidden();
        await expect(mtsRow).toContainText(/Completed/i);

        await page.click('button.sidebar-logout');
        await expect(page).toHaveURL(/\/login$/);

        // ============================================================
        // 5. Admin: Cek Sisa MDF Terpisah + Ready to Pack -> Complete Order -> Dashboard & Inventory
        // ============================================================
        await loginAs(page, 'admin@rebant.e2e');

        await page.goto('/admin/materials');
        const mdfRow = page.locator('#materialTableBody tr', { hasText: 'MDF 6mm E2E' });
        await expect(mdfRow).toContainText('+1.2 sisa aktif');

        await page.goto('/admin/orders');
        const orderTableRow = page.locator('.orders-table tbody tr', { hasText: 'ORD-E2E-MTO' });
        await expect(orderTableRow).toContainText('Ready to Pack');
        await orderTableRow.locator('button[title*="Tandai selesai"]').click();
        await expectCustomDialogAndConfirm(page, { titleContains: 'Selesaikan Order', confirm: true });
        await expect(page.locator('.orders-table tbody tr', { hasText: 'ORD-E2E-MTO' })).toContainText('Completed');

        await page.goto('/admin/dashboard');
        await expect(page.locator('main')).not.toContainText('ORD-E2E-MTO');

        expect(nativeDialogs).toEqual([]);
    });

    test('Tab Perlu Restock tetap menampilkan material di bawah safety stock sambil melacak PO berjalan (Opsi 1)', async ({ page }) => {
        resetE2eDatabase('baseline');
        const nativeDialogs = attachZeroNativeDialogGuard(page);

        await loginAs(page, 'admin@rebant.e2e');
        await page.goto('/admin/procurement');

        const mdfRestockRow = page.locator('#restockTableBody tr', { hasText: 'MDF 6mm E2E' });
        await expect(mdfRestockRow).toBeVisible();
        await expect(mdfRestockRow).toContainText('7 lembar');
        await expect(mdfRestockRow.locator('button.review-restock-button')).toBeVisible();

        // 1. Buat PO parsial (4 dari 7) dari modal Perlu Restock
        await mdfRestockRow.locator('button.review-restock-button').click();
        await expect(page.locator('#restockModal')).toHaveClass(/show/);
        await expect(page.locator('#orderQuantity')).toHaveValue('7');
        await page.fill('#orderQuantity', '4');
        await page.selectOption('#supplierSelect', { index: 1 });
        await page.fill('#procurementNotes', 'PO Parsial Restock E2E');
        await page.click('button[type="submit"][form="restockForm"]');
        await expect(page).toHaveURL(/\/admin\/procurement$/);

        // Material masih tampil dengan sisa rekomendasi 3 lembar & status PO Ordered
        await expect(mdfRestockRow).toBeVisible();
        await expect(mdfRestockRow).toContainText('3 lembar');
        await expect(mdfRestockRow).toContainText('Dalam PO: 4 lembar');
        await expect(mdfRestockRow).toContainText('Ordered');

        // 2. Tutup sisa rekomendasi (3 lembar) -> Buat PO menghilang diganti PO Berjalan
        await mdfRestockRow.locator('button.review-restock-button').click();
        await expect(page.locator('#restockModal')).toHaveClass(/show/);
        await expect(page.locator('#orderQuantity')).toHaveValue('3');
        await page.selectOption('#supplierSelect', { index: 1 });
        await page.fill('#procurementNotes', 'PO Penutup Restock E2E');
        await page.click('button[type="submit"][form="restockForm"]');
        await expect(page).toHaveURL(/\/admin\/procurement$/);

        await expect(mdfRestockRow).toBeVisible();
        await expect(mdfRestockRow).toContainText('0 lembar');
        await expect(mdfRestockRow).toContainText('Sudah dipesan: 7 lembar');
        await expect(mdfRestockRow.locator('button.review-restock-button')).toHaveCount(0);
        await expect(mdfRestockRow.locator('a.procurement-detail-button')).toContainText('PO Berjalan');

        // 3. Dashboard Admin ikut menandai sudah tertutupi PO Berjalan
        await page.goto('/admin/dashboard');
        await expect(page.locator('main')).toContainText('MDF 6mm E2E perlu restock');
        await expect(page.locator('main')).toContainText('Dalam PO 7 lembar');
        await expect(page.locator('main')).toContainText('PO Berjalan');

        // 4. Terima PO pertama (4 lembar -> stok 3 + 4 = 7 >= safety 5) -> MDF keluar dari Perlu Restock
        await page.goto('/admin/procurement');
        await mdfRestockRow.locator('a.procurement-detail-button').click();
        await expect(page).toHaveURL(/\/admin\/procurement\/PO-/);
        await page.click('#openReceiveModal');
        await expect(page.locator('#receiveModal')).toBeVisible();
        await page.locator('#receiveModal button[type="submit"]').click();
        await expect(page.locator('body')).toContainText('Diterima');

        await page.goto('/admin/procurement');
        await expect(page.locator('#restockTableBody tr', { hasText: 'MDF 6mm E2E' })).toHaveCount(0);

        expect(nativeDialogs).toEqual([]);
    });

    test('Tab Purchase Order membatasi tampilan 10 data per halaman dengan kontrol pagination dan filter', async ({ page }) => {
        resetE2eDatabase('baseline');
        const nativeDialogs = attachZeroNativeDialogGuard(page);

        await loginAs(page, 'admin@rebant.e2e');
        await page.goto('/admin/procurement');

        const csrfToken = await page.locator('input[name="_token"]').first().inputValue();
        const firstMatRow = page.locator('#restockTableBody tr').first();
        const rawMaterialId = await firstMatRow.getAttribute('data-id');
        const suppliers = JSON.parse(await firstMatRow.getAttribute('data-suppliers'));
        const supplierId = suppliers[0].supplier_id;
        expect(supplierId).toBeTruthy();

        for (let i = 1; i <= 12; i++) {
            const res = await page.request.post('/admin/procurement', {
                form: {
                    _token: csrfToken,
                    raw_material_id: rawMaterialId,
                    supplier_id: String(supplierId),
                    qty_ordered: '1',
                    unit_price: '35000',
                    notes: `PO Pagination E2E ${i}`,
                },
            });
            expect(res.ok()).toBeTruthy();
        }

        await page.goto('/admin/procurement');
        await page.click('.procurement-tab[data-tab="purchase-orders"]');
        await expect(page.locator('#purchaseOrdersTab')).toHaveClass(/active/);
        await expect(page.locator('#poTableBody tr[data-search]')).toHaveCount(12);

        const visiblePoRows = page.locator('#poTableBody tr[data-search]:visible');
        await expect(page.locator('#poFooter')).toBeVisible();
        await expect(page.locator('#poPaginationInfo')).toHaveText('Menampilkan 1–10 dari 12 purchase order');
        await expect(visiblePoRows).toHaveCount(10);
        await expect(page.locator('#poPagination button[data-page="1"]')).toHaveClass(/active/);
        await expect(page.locator('#poPagination button[aria-label="Sebelumnya"]')).toBeDisabled();
        await expect(page.locator('#poPagination button[aria-label="Berikutnya"]')).toBeEnabled();

        // Pindah ke halaman 2 -> tampil sisa 2 PO
        await page.click('#poPagination button[data-page="2"]');
        await expect(page.locator('#poPaginationInfo')).toHaveText('Menampilkan 11–12 dari 12 purchase order');
        await expect(visiblePoRows).toHaveCount(2);
        await expect(page.locator('#poPagination button[data-page="2"]')).toHaveClass(/active/);
        await expect(page.locator('#poPagination button[aria-label="Berikutnya"]')).toBeDisabled();
        await expect(page.locator('#poPagination button[aria-label="Sebelumnya"]')).toBeEnabled();

        // Pencarian tidak cocok -> footer disembunyikan, empty state muncul
        await page.fill('#poSearch', 'PO-TIDAK-ADA-XYZ');
        await expect(page.locator('#poEmpty')).toBeVisible();
        await expect(page.locator('#poFooter')).toBeHidden();

        // Reset filter -> kembali ke halaman 1 (10 data)
        await page.click('#poReset');
        await expect(page.locator('#poPaginationInfo')).toHaveText('Menampilkan 1–10 dari 12 purchase order');
        await expect(visiblePoRows).toHaveCount(10);
        await expect(page.locator('#poPagination button[data-page="1"]')).toHaveClass(/active/);

        expect(nativeDialogs).toEqual([]);
    });
});
