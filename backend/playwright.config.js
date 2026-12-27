import { defineConfig } from '@playwright/test';

const port = Number(process.env.E2E_PORT || 8123);
const domain = 'demo.fadespace.test';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    timeout: 60_000,
    expect: {
        timeout: 10_000,
    },
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: `http://${domain}:${port}`,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        viewport: { width: 360, height: 800 },
        isMobile: true,
        hasTouch: true,
        launchOptions: {
            args: [`--host-resolver-rules=MAP ${domain} 127.0.0.1`],
        },
    },
    projects: [
        {
            name: 'chromium',
        },
    ],
    webServer: {
        command: 'node scripts/e2e-server.mjs',
        url: `http://127.0.0.1:${port}/up`,
        reuseExistingServer: !process.env.CI,
        timeout: 120_000,
    },
});
