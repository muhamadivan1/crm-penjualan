import { defineConfig, devices } from '@playwright/test';

/**
 * E2E menjalankan aplikasi Laravel sungguhan (php artisan serve) dengan
 * database yang di-reset + seed ulang (lihat e2e/global-setup.ts).
 * Prasyarat: `npm run build` sudah dijalankan dan .env mengarah ke MySQL.
 *
 * Tanpa unduhan browser Playwright, pakai Chrome terpasang:
 *   PW_CHROMIUM_PATH=/usr/bin/google-chrome npm run test:e2e
 */
export default defineConfig({
    testDir: './e2e',
    globalSetup: './e2e/global-setup.ts',
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: 'http://127.0.0.1:8000',
        locale: 'id-ID',
        timezoneId: 'Asia/Jakarta',
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'], launchOptions: process.env.PW_CHROMIUM_PATH ? { executablePath: process.env.PW_CHROMIUM_PATH } : {} },
        },
    ],
    webServer: {
        command: 'php artisan serve --host=127.0.0.1 --port=8000',
        url: 'http://127.0.0.1:8000/up',
        reuseExistingServer: !process.env.CI,
        timeout: 60_000,
    },
});
