import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from '@playwright/test';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const sqlitePath = path.join(__dirname, 'database', 'e2e.sqlite');

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 120_000,
    expect: {
        timeout: 10_000,
    },
    reporter: [
        ['list'],
        ['html', { open: 'never', outputFolder: 'playwright-report' }],
        ['json', { outputFile: 'test-results/e2e-results.json' }],
    ],
    use: {
        baseURL: 'http://127.0.0.1:8010',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
        viewport: { width: 1440, height: 900 },
    },
    webServer: {
        command: 'php artisan serve --no-reload --host=127.0.0.1 --port=8010',
        url: 'http://127.0.0.1:8010/login',
        reuseExistingServer: false,
        timeout: 30_000,
        env: {
            APP_ENV: 'local',
            APP_LOCALE: 'id',
            APP_URL: 'http://127.0.0.1:8010',
            BCRYPT_ROUNDS: '4',
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: sqlitePath,
            DB_URL: '',
            CACHE_STORE: 'database',
            SESSION_DRIVER: 'file',
            MAIL_MAILER: 'array',
            QUEUE_CONNECTION: 'sync',
        },
    },
});
