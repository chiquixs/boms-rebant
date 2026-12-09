import { expect, test } from '@playwright/test';
import {
    attachZeroNativeDialogGuard,
    loginAs,
    resetE2eDatabase,
} from './helpers.js';

test.describe('Journey 1: Auth, RBAC, Logout & UI Global REBANT', () => {
    test.beforeEach(() => {
        resetE2eDatabase('baseline');
    });

    test('Guest dialihkan ke login, login salah & nonaktif ditolak, dan loading login tampil benar', async ({ page }) => {
        const nativeDialogs = attachZeroNativeDialogGuard(page);

        await page.goto('/admin/dashboard');
        await expect(page).toHaveURL(/\/login$/);

        // Login salah password
        await page.fill('#email', 'admin@rebant.e2e');
        await page.fill('#password', 'salah-banget');
        await page.click('button.login-button');
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.locator('body')).toContainText('Email atau password salah, atau akun tidak aktif.');

        // Pastikan overlay login bersih saat reload / Back
        await expect(page.locator('#loginLoaderOverlay')).toBeHidden();

        // Akun nonaktif tidak boleh masuk
        await page.fill('#email', 'inactive@rebant.e2e');
        await page.fill('#password', 'password123');
        await page.click('button.login-button');
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.locator('body')).toContainText('Email atau password salah, atau akun tidak aktif.');

        expect(nativeDialogs).toEqual([]);
    });

    test('Redirect role, pembatasan akses 403, loader minimalis tanpa kartu putih, dan logout semua role', async ({ page }) => {
        const nativeDialogs = attachZeroNativeDialogGuard(page);

        // 1. ADMIN login -> /admin/orders + cek loader minimalis (tidak ada #uiTopProgress & .ui-loader-card)
        await loginAs(page, 'admin@rebant.e2e');
        await expect(page).toHaveURL(/\/admin\/orders$/);
        await expect(page.locator('#uiLoaderOverlay')).toHaveCount(1);
        await expect(page.locator('#uiTopProgress')).toHaveCount(0);
        await expect(page.locator('.ui-loader-card')).toHaveCount(0);

        const resOwnerFromAdmin = await page.goto('/owner/dashboard');
        expect(resOwnerFromAdmin.status()).toBe(403);
        await expect(page.locator('body')).toContainText('Anda tidak punya akses ke halaman ini.');

        await page.goto('/admin/orders');
        await page.click('button.sidebar-logout');
        await expect(page).toHaveURL(/\/login$/);

        // 2. PRODUKSI login -> /produksi/queue + cek RBAC + logout
        await loginAs(page, 'produksi@rebant.e2e');
        await expect(page).toHaveURL(/\/produksi\/queue$/);
        const resAdminFromProd = await page.goto('/admin/dashboard');
        expect(resAdminFromProd.status()).toBe(403);
        await page.goto('/produksi/queue');
        await page.click('button.sidebar-logout');
        await expect(page).toHaveURL(/\/login$/);

        // 3. BUSINESS OWNER login -> /owner/dashboard + cek RBAC + tombol logout Owner bekerja
        await loginAs(page, 'owner@rebant.e2e');
        await expect(page).toHaveURL(/\/owner\/dashboard$/);
        const resProdFromOwner = await page.goto('/produksi/queue');
        expect(resProdFromOwner.status()).toBe(403);

        await page.goto('/owner/dashboard');
        await page.click('button.owner-logout');
        await expect(page).toHaveURL(/\/login$/);

        expect(nativeDialogs).toEqual([]);
    });
});
