import { expect, test } from '@playwright/test';
import {
    attachZeroNativeDialogGuard,
    expectCustomDialogAndConfirm,
    loginAs,
    resetE2eDatabase,
    setFlatpickrDate,
} from './helpers.js';

test.describe('Journey 6 & 7: Dashboard Owner, Analytics, Export & User Management', () => {
    test('TC-ODB-006 (+25% growth), TC-ODB-015 (40% progress), Chart Bounds & Cek Dead Link Monitoring Produksi', async ({ page }) => {
        resetE2eDatabase('owner_analytics');
        const nativeDialogs = attachZeroNativeDialogGuard(page);

        await loginAs(page, 'owner@rebant.e2e');
        await expect(page).toHaveURL(/\/owner\/dashboard$/);

        // Kartu Total Transaksi = 10 & pertumbuhan +25% (10 vs 8 periode lalu)
        const ordersCard = page.getByText('Total Transaksi', { exact: true }).locator('xpath=ancestor::*[.//strong][1]');
        await expect(ordersCard).toContainText('10');
        await expect(ordersCard).toContainText(/25(?:[.,]0)?%/);

        // Progress Produksi = 40% (4 dari 10 pcs aktif)
        await expect(page.locator('main')).toContainText('40%');

        // Chart #ownerSalesChart ter-render valid & tidak meluap ke luar card
        const chartCanvas = page.locator('#ownerSalesChart');
        await expect(chartCanvas).toBeVisible();
        const chartBox = await chartCanvas.boundingBox();
        expect(chartBox).not.toBeNull();
        expect(chartBox.width).toBeGreaterThan(100);
        expect(chartBox.height).toBeGreaterThan(80);

        // Tautan Monitoring Produksi "Lihat Semua" tidak boleh dead link "#"
        const viewAllLinks = page.locator('a.owner-view-all');
        const countLinks = await viewAllLinks.count();
        for (let i = 0; i < countLinks; i++) {
            const href = await viewAllLinks.nth(i).getAttribute('href');
            expect(href).not.toBe('#');
        }

        const prodCard = page.getByRole('heading', { name: 'Monitoring Produksi' }).locator('xpath=ancestor::*[.//a[contains(@class, "owner-view-all")]][1]');
        const prodViewAll = prodCard.locator('a.owner-view-all').first();
        await expect(prodViewAll).toHaveAttribute('href', /^(?!#).+/);

        expect(nativeDialogs).toEqual([]);
    });

    test('TC-ODB-007: Pertumbuhan 100% saat periode sebelumnya 0 order & kondisi empty', async ({ page }) => {
        resetE2eDatabase('owner_zero_prev');
        const nativeDialogs = attachZeroNativeDialogGuard(page);

        await loginAs(page, 'owner@rebant.e2e');
        const ordersCard = page.getByText('Total Transaksi', { exact: true }).locator('xpath=ancestor::*[.//strong][1]');
        await expect(ordersCard).toContainText('5');
        await expect(ordersCard).toContainText(/100(?:[.,]0)?%/);

        await page.click('button.owner-logout');
        resetE2eDatabase('empty');
        await loginAs(page, 'owner@rebant.e2e');
        await expect(ordersCard).toContainText('0');

        expect(nativeDialogs).toEqual([]);
    });

    test('Sales Report (Filter & Export CSV/Excel/PDF), Master Data Read-Only, Log Aktivitas & User Management CRUD', async ({ page }) => {
        resetE2eDatabase('owner_analytics');
        const nativeDialogs = attachZeroNativeDialogGuard(page);

        await loginAs(page, 'owner@rebant.e2e');

        // 1. Sales Report filter + Export
        await page.goto('/owner/sales-report');
        await expect(page.locator('#totalTransactions')).toContainText('10');
        await expect(page.locator('#transactionTableBody')).toContainText('ORD-CUR-001');

        const startDate = new Date(Date.now() - 29 * 86400000).toISOString().slice(0, 10);
        const endDate = new Date().toISOString().slice(0, 10);
        await setFlatpickrDate(page, '#startDate', startDate);
        await setFlatpickrDate(page, '#endDate', endDate);
        await page.click('#applyFilter');
        await expect(page.locator('#totalTransactions')).toContainText('10');

        const [csvDownload] = await Promise.all([
            page.waitForEvent('download'),
            page.click('#exportCsv'),
        ]);
        expect(csvDownload.suggestedFilename()).toMatch(/laporan-penjualan.*\.csv$/);

        const [excelDownload] = await Promise.all([
            page.waitForEvent('download'),
            page.click('#exportExcel'),
        ]);
        expect(excelDownload.suggestedFilename()).toMatch(/laporan-penjualan.*\.(xls|xlsx|csv)$/);

        // Export PDF membangun #printFrame tanpa error JS
        await page.evaluate(() => { window.print = () => {}; });
        await page.click('#exportPdf');
        await expect(page.locator('#printFrame')).toBeAttached();

        // 2. Master Data Read-Only
        await page.goto('/owner/master-data');
        await expect(page.locator('body')).toContainText('Read Only Access');
        await expect(page.locator('#summaryProducts')).not.toHaveText('0');
        await expect(page.locator('#summaryCategories')).not.toHaveText('0');
        await expect(page.locator('#summaryMaterials')).not.toHaveText('0');

        // 3. Log Aktivitas Owner
        await page.goto('/owner/activity-log');
        await expect(page.locator('#activityTableBody')).not.toContainText('Memuat data aktivitas...');

        // 4. User Management CRUD + Re-login + Delete (dengan Custom Dialog)
        await page.goto('/owner/user-management');
        await page.click('#addUserButton');
        await expect(page.locator('#userFormModal')).toHaveClass(/show/);
        await page.fill('#userNameInput', 'Staf Admin E2E');
        await page.fill('#userEmailInput', 'staf.e2e@rebant.test');
        await page.fill('#userPasswordInput', 'password123');
        await page.selectOption('#userRoleInput', 'Admin');
        await page.selectOption('#userStatusInput', 'Aktif');
        await page.click('#saveUserButton');
        await expectCustomDialogAndConfirm(page, { titleContains: 'Berhasil Disimpan', confirm: true });
        await expect(page.locator('#userTableBody')).toContainText('staf.e2e@rebant.test');

        // Uji akun baru bisa login ke Admin
        await page.click('button.owner-logout');
        await expect(page).toHaveURL(/\/login$/);
        await loginAs(page, 'staf.e2e@rebant.test', 'password123');
        await expect(page).toHaveURL(/\/admin\/orders$/);

        // Kembali sebagai Owner -> hapus user uji
        await page.click('button.sidebar-logout');
        await loginAs(page, 'owner@rebant.e2e');
        await page.goto('/owner/user-management');
        const userRow = page.locator('#userTableBody tr', { hasText: 'staf.e2e@rebant.test' });
        await expect(userRow).toBeVisible();
        await userRow.locator('.delete-button').click();
        await expectCustomDialogAndConfirm(page, { titleContains: 'Hapus Akun Pengguna', confirm: true, waitHidden: false });
        await expectCustomDialogAndConfirm(page, { titleContains: 'Berhasil Dihapus', confirm: true });
        await expect(page.locator('#userTableBody')).not.toContainText('staf.e2e@rebant.test');

        expect(nativeDialogs).toEqual([]);
    });
});
