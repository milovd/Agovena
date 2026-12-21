import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8000';
const serverPort = new URL(baseURL).port || '8000';
const headed = process.env.E2E_HEADED === '1';
// Hosts without Playwright's bundled browser (for example a container) point this at a Chromium binary.
const chromiumPath = process.env.E2E_CHROMIUM_PATH;

export default defineConfig({
    testDir: './e2e',
    testMatch: /.*\.spec\.ts/,
    timeout: 90_000,
    expect: { timeout: 15_000 },
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['github'], ['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL,
        headless: !headed,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
        launchOptions: chromiumPath ? { executablePath: chromiumPath } : {},
    },
    projects: [
        {
            name: 'chromium-ci',
            testMatch: /csp\.spec|livewire-on-demand\.spec|images\.spec|cart\.spec|digital-checkout\.spec|responsive\.spec|storefront-regressions\.spec|account-pages\.spec|configure-layout\.spec|layout-shift\.spec|auth-pages\.spec|storefront-nested-categories\.spec/,
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } },
        },
        {
            // Signs every Admin account in once and stores the sessions for the specs.
            name: 'admin-setup',
            testMatch: /admin\.setup\.ts/,
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } },
        },
        {
            // Admin specs share one seeded database and use their own account, so they can run in parallel.
            name: 'chromium-admin',
            testMatch: /admin-.*\.spec/,
            // Specs that close the whole store run on their own, after this project (see below).
            testIgnore: /admin-exclusive-.*\.spec/,
            dependencies: ['admin-setup'],
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } },
        },
        {
            // Specs that change something every other spec would notice, such as maintenance mode, which
            // closes the storefront for everyone. They start when the parallel Admin specs are done.
            name: 'chromium-admin-exclusive',
            testMatch: /admin-exclusive-.*\.spec/,
            dependencies: ['chromium-admin'],
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } },
        },
        {
            name: 'chromium-desktop',
            // The Admin specs need the sessions of the admin-setup project and run in chromium-admin.
            testIgnore: /admin-.*\.spec/,
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } },
        },
        {
            name: 'chromium-mobile',
            testMatch: /responsive|cart|images/,
            use: { ...devices['Pixel 7'] },
        },
    ],
    webServer: process.env.E2E_NO_SERVER
        ? undefined
        : {
              // On Linux, Laravel's serve command puts PHP CLI workers in a separate process group.
              // Playwright cannot stop that group, so the workers keep its output pipe open at teardown.
              // Run the same Laravel router directly in Playwright's process group instead.
              command: process.platform === 'win32'
                  ? `php artisan serve --host=127.0.0.1 --port=${serverPort} --no-reload`
                  : `cd public && exec php -S 127.0.0.1:${serverPort} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
              url: baseURL,
              // Browser suites share localhost and exceed the production guest checkout page limit.
              // Only the Playwright-owned server gets this override; external servers must opt in.
              env: { AGOVENA_CHECKOUT_PAGE_LIMIT_PER_MINUTE: '120' },
              reuseExistingServer: !process.env.CI,
              timeout: 120_000,
          },
});
