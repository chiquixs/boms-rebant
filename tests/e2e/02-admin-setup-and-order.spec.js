import { expect, test } from '@playwright/test';
import {
    attachZeroNativeDialogGuard,
    ensureTinyPngFile,
    expectCustomDialogAndConfirm,
    loginAs,
    resetE2eDatabase,
    setFlatpickrDate,
} from './helpers.js';

const INDONESIAN_MONTHS = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

function todayIsoLocal() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

test.describe('Journey 2 & 3: Master Data, Dashboard Admin & Order Management', () => {
    test('Empty state Dashboard Admin saat sistem belum memiliki transaksi & peringatan stok', async ({ page }) => {
        resetE2eDatabase('empty');
        const nativeDialogs = attachZeroNativeDialogGuard(page);

        await loginAs(page, 'admin@rebant.e2e');
        await page.goto('/admin/dashboard');
        await expect(page.locator('h1')).toHaveText('Dashboard');

        await expect(page.locator('body')).toContainText('Belum ada pesanan yang sedang berjalan.');
        await expect(page.locator('body')).toContainText('Semua stok dalam kondisi aman.');
        await expect(page.locator('body')).toContainText('Belum ada rekomendasi restock atau purchase order.');
        await expect(page.locator('body')).toContainText('Belum ada aktivitas yang tercatat.');

        const currentMonthId = INDONESIAN_MONTHS[new Date().getMonth()];
        await expect(page.locator('.dashboard-header')).toContainText(currentMonthId);

        expect(nativeDialogs).toEqual([]);
    });

    test('CRUD Master Data (Kategori, Supplier, Bahan, Produk+Foto+BOM), Filter PG/SQLite & Order Campuran', async ({ page }) => {
        resetE2eDatabase('baseline');
        const nativeDialogs = attachZeroNativeDialogGuard(page);
        const pngPath = ensureTinyPngFile();

        await loginAs(page, 'admin@rebant.e2e');

        // 1. Kategori CRUD + Custom Confirm Delete
        await page.goto('/admin/categories');
        await page.click('#addCategoryButton');
        await expect(page.locator('#categoryModal')).toHaveClass(/active/);
        await page.fill('#categoryName', 'Kategori E2E Baru');
        await page.click('#saveCategoryButton');
        await expect(page.locator('#categoryTableBody')).toContainText('KATEGORI E2E BARU');

        const baruRow = page.locator('#categoryTableBody tr', { hasText: 'KATEGORI E2E BARU' });
        await baruRow.locator('.category-action.edit').click();
        await page.fill('#categoryName', 'Kategori E2E Edit');
        await page.click('#saveCategoryButton');
        await expect(page.locator('#categoryTableBody')).toContainText('KATEGORI E2E EDIT');

        await page.click('#addCategoryButton');
        await page.fill('#categoryName', 'Kategori Hapus');
        await page.click('#saveCategoryButton');
        await expect(page.locator('#categoryTableBody')).toContainText('KATEGORI HAPUS');

        const hapusRow = page.locator('#categoryTableBody tr', { hasText: 'KATEGORI HAPUS' });
        await hapusRow.locator('.category-action.delete').click();
        await expectCustomDialogAndConfirm(page, { titleContains: 'Hapus Kategori', confirm: true });
        await expect(page.locator('#categoryTableBody')).not.toContainText('KATEGORI HAPUS');

        // 2. Supplier CRUD
        await page.goto('/admin/procurement/suppliers');
        await page.click('#openSupplierModal');
        await page.fill('#supplierName', 'Supplier Akrilik E2E');
        await page.fill('#supplierEmail', 'akrilik@rebant.e2e');
        await page.fill('#supplierPhone', '081999888777');
        await page.fill('#supplierAddress', 'Surabaya');
        const matSelect = page.locator('#supplierMaterials .material-select').first();
        await matSelect.selectOption({ label: 'Akrilik Hitam E2E' });
        await page.locator('#supplierMaterials .material-price').first().fill('45000');
        await page.click('#saveSupplierButton');
        await expect(page.locator('#supplierTableBody')).toContainText('Supplier Akrilik E2E');

        // 3. Bahan Mentah CRUD + Filter
        await page.goto('/admin/materials');
        await page.click('#addMaterialButton');
        await page.fill('#materialName', 'Cat Kayu E2E');
        await page.selectOption('#materialUnit', 'lt');
        await page.selectOption('#materialType', 'NON_SHEET');
        await page.selectOption('#materialActive', '1');
        await page.fill('#currentStock', '10');
        await page.fill('#safetyStock', '5');
        await page.fill('#targetStock', '20');
        await page.click('#saveMaterialButton');
        await expect(page.locator('#materialTableBody')).toContainText('Cat Kayu E2E');

        await page.fill('#materialSearch', 'Cat Kayu E2E');
        await expect(page.locator('#materialTableBody tr:visible')).toHaveCount(1);
        await page.click('#materialSearchClear');

        // 4. Produk MTS + Upload Foto Varian + BOM Area & Fix + Pencarian Produk
        await page.goto('/admin/products');
        await page.click('.add-product-button');
        await page.fill('#productSku', 'SIG-E2E');
        await page.fill('#productName', 'Sign Minimalis E2E');
        await page.selectOption('#productCategory', { label: 'Sign Kayu' });
        await page.fill('#productPrice', '65000');
        await page.fill('#productLength', '30');
        await page.fill('#productWidth', '20');

        const firstVariant = page.locator('#variantFormsContainer .product-variant-form').first();
        await firstVariant.locator('.variant-photo-input').setInputFiles(pngPath);
        await firstVariant.locator('input[name*="[sku]"]').fill('SIG-E2E-1');
        await firstVariant.locator('input[name*="[variant_name]"]').fill('Natural');
        await firstVariant.locator('input[name*="[current_stock]"]').fill('2');
        await firstVariant.locator('input[name*="[min_stock]"]').fill('5');
        await firstVariant.locator('input[name*="[target_stock]"]').fill('15');
        await page.click('#productSaveButton');
        await expect(page.locator('.product-table tbody')).toContainText('Sign Minimalis E2E');

        // Pencarian produk (menguji kompatibilitas case-insensitive search di SQLite & PostgreSQL)
        await page.fill('.product-search input[name="search"]', 'Poster');
        await page.locator('.product-search input[name="search"]').press('Enter');
        await expect(page).toHaveURL(/search=Poster/);
        await expect(page.locator('.product-table tbody')).toContainText('Poster Kayu E2E');
        await page.click('.product-reset-filter');

        // Resep BOM untuk SIG-E2E (AREA MDF + FIX Paku)
        await page.locator('a[href*="/SIG-E2E/bom"]').click();
        await expect(page).toHaveURL(/\/admin\/products\/SIG-E2E\/bom/);
        await page.click('#addMaterialButton');
        await page.selectOption('#materialName', { label: 'MDF 6mm E2E (MDF-E2E)' });
        await page.fill('#pieceLength', '30');
        await page.fill('#pieceWidth', '20');
        await page.fill('#pieceCount', '1');
        await page.fill('#wastePercent', '0');
        await page.click('.material-save-button');
        await expect(page.locator('#bomMaterialTableBody')).toContainText('MDF 6mm E2E');

        await page.click('#addMaterialButton');
        await page.selectOption('#materialName', { label: 'Paku Frame E2E (NAIL-E2E)' });
        await page.fill('#materialQuantity', '2');
        await page.click('.material-save-button');
        await expect(page.locator('#bomMaterialTableBody')).toContainText('Paku Frame E2E');

        // 5. Cek Dashboard Admin: tanggal Indonesia, boundary stock == min/safety, konsistensi Perlu Restock
        await page.goto('/admin/procurement');
        const procurementBadgeCount = Number((await page.locator('.procurement-tab[data-tab="restock"] .procurement-tab-count').textContent()).trim());

        await page.goto('/admin/dashboard');
        const currentMonthId = INDONESIAN_MONTHS[new Date().getMonth()];
        await expect(page.locator('.dashboard-header')).toContainText(currentMonthId);

        // Nilai batas stok == minimum (MTS-EQ-1: 30 == 30) & stok == safety (GLUE-E2E: 50 == 50) tidak tampil sebagai low stock
        await expect(page.locator('main')).not.toContainText('MTS-EQ-1');
        await expect(page.locator('main')).not.toContainText('Lem Uji Batas');

        // Catat angka kartu Order Baru & Perlu Restock
        const orderBaruCard = page.locator('a', { hasText: 'Order Baru' });
        const initialOrderBaru = Number((await orderBaruCard.locator('strong').first().textContent()).trim());
        const restockCard = page.locator('a', { hasText: 'Perlu Restock' });
        const dashboardRestockCount = Number((await restockCard.locator('strong').first().textContent()).trim());
        expect(dashboardRestockCount).toBe(procurementBadgeCount);

        // 6. Journey 3: Order Campuran (MTS Ready + MTO) -> Alokasi & Auto Request Produksi -> Filter Search & Dashboard Order Baru +1
        await page.goto('/admin/orders');
        await page.click('#openAddOrderModal');
        await expect(page.locator('#addOrderModal')).toHaveClass(/active/);

        await page.fill('#orderId', 'ORD-E2E-MIX');
        await setFlatpickrDate(page, '#orderDate', todayIsoLocal());
        await page.selectOption('#orderPlatform', { label: 'Shopee' });
        await page.fill('#customerName', 'Budi Santoso E2E');

        // Baris 1: Poster Kayu E2E -> Natural (MTS-READY-1), qty 3
        const item1 = page.locator('#orderItems .order-item').nth(0);
        await item1.locator('.product-select').selectOption({ label: 'Poster Kayu E2E' });
        await item1.locator('.variant-select').selectOption({ label: 'Natural — MTS-READY-1' });
        await item1.locator('.quantity-input').fill('3');

        // Baris 2: Sign Custom MTO E2E -> Custom (MTO-SIGN-1), qty 2
        await page.click('#addProductButton');
        const item2 = page.locator('#orderItems .order-item').nth(1);
        await item2.locator('.product-select').selectOption({ label: 'Sign Custom MTO E2E' });
        await item2.locator('.variant-select').selectOption({ label: 'Custom — MTO-SIGN-1' });
        await item2.locator('.quantity-input').fill('2');

        await page.locator('#addOrderForm button[type="submit"]').click();
        await expect(page.locator('#confirmOrderModal')).toHaveClass(/active/);
        await page.click('#confirmSave');

        await expect(page).toHaveURL(/\/admin\/orders/);
        await expect(page.locator('.orders-table tbody')).toContainText('ORD-E2E-MIX');
        await expect(page.locator('.orders-table tbody tr', { hasText: 'ORD-E2E-MIX' })).toContainText('Waiting Production');

        // Pencarian order case-insensitive
        await page.fill('.search-box input[name="search"]', 'ord-e2e-mix');
        await page.locator('.search-box input[name="search"]').press('Enter');
        await expect(page.locator('.orders-table tbody')).toContainText('ORD-E2E-MIX');

        // Detail order menampilkan info alokasi & request produksi
        await page.locator('.orders-table tbody tr', { hasText: 'ORD-E2E-MIX' }).locator('a.action-button').click();
        await expect(page.locator('h1')).toContainText('ORD-E2E-MIX');
        await expect(page.locator('body')).toContainText('Waiting Production');

        // Kembali ke Dashboard Admin: Order Baru bertambah +1 & ORD-E2E-MIX di Pesanan Terbaru
        await page.goto('/admin/dashboard');
        await expect(page.locator('main')).toContainText('ORD-E2E-MIX');
        const afterOrderBaru = Number((await orderBaruCard.locator('strong').first().textContent()).trim());
        expect(afterOrderBaru).toBe(initialOrderBaru + 1);

        expect(nativeDialogs).toEqual([]);
    });
});
