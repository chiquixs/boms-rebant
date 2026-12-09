import { execSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect } from '@playwright/test';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(__dirname, '..', '..');

export function resetE2eDatabase(preset = 'baseline') {
    execSync(`php scripts/e2e-reset.php ${preset}`, {
        cwd: rootDir,
        stdio: 'pipe',
    });
}

export function ensureTinyPngFile() {
    const dir = path.join(rootDir, 'test-results');
    fs.mkdirSync(dir, { recursive: true });
    const filePath = path.join(dir, 'e2e-sample.png');
    if (!fs.existsSync(filePath)) {
        // 1x1 transparent PNG
        const pngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
        fs.writeFileSync(filePath, Buffer.from(pngBase64, 'base64'));
    }
    return filePath;
}

export async function loginAs(page, email, password = 'password123') {
    await page.goto('/login');
    await page.fill('#email', email);
    await page.fill('#password', password);
    await Promise.all([
        page.waitForURL((url) => !url.pathname.endsWith('/login')),
        page.click('button.login-button'),
    ]);
}

export function attachZeroNativeDialogGuard(page) {
    const seen = [];
    page.on('dialog', async (dialog) => {
        seen.push(`${dialog.type()}: ${dialog.message()}`);
        await dialog.dismiss();
    });
    return seen;
}

export async function setFlatpickrDate(page, selector, dateStr) {
    await page.locator(selector).evaluate((el, value) => {
        if (el._flatpickr) {
            el._flatpickr.setDate(value, true);
        } else {
            el.value = value;
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }, dateStr);
}

export async function expectCustomDialogAndConfirm(page, { titleContains, confirm = true, waitHidden = true } = {}) {
    const overlay = page.locator('#uiDialogOverlay');
    await expect(overlay).toBeVisible();
    if (titleContains) {
        await expect(page.locator('#uiDialogTitle')).toContainText(titleContains);
    }
    if (confirm) {
        await page.locator('#uiDialogConfirm').click();
    } else {
        await page.locator('#uiDialogCancel').click();
    }
    if (waitHidden) {
        await expect(overlay).toBeHidden();
    }
}
