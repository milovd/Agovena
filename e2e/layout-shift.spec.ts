import { expect, type Page } from '@playwright/test';
import { test } from './csp-guard';

/**
 * Layout shift on the pages that regressed once (D2b).
 *
 * /domains measured a cumulative layout shift of 0.283 on a throttled phone: the body font arrived after
 * first paint, the long breadcrumb wrapped to one line less and everything below it, plus the centred
 * cookie dialog, moved up. The layout now preloads the font. These checks use the same throttled phone
 * profile as the quality scans and keep a wide margin: the measured value is 0.000 and the limit is 0.1
 * ("good" in Core Web Vitals). The cookie dialog is left open on purpose, because it shifts with the font too.
 *
 * Chromium only: network and CPU throttling go through the DevTools protocol.
 */

const LIMIT = 0.1;

const PAGES = [
    '/domains',
    '/products/e2e-vps/configure',
];

async function measureShift(page: Page, path: string): Promise<{ total: number; entries: unknown[] }> {
    const client = await page.context().newCDPSession(page);
    await client.send('Network.enable');
    await client.send('Network.emulateNetworkConditions', {
        offline: false,
        latency: 150,
        downloadThroughput: (1.6 * 1024 * 1024) / 8,
        uploadThroughput: (750 * 1024) / 8,
    });
    await client.send('Emulation.setCPUThrottlingRate', { rate: 4 });

    await page.addInitScript(() => {
        const shifts: { at: number; value: number }[] = [];
        (window as unknown as { __shifts: typeof shifts }).__shifts = shifts;
        new PerformanceObserver((list) => {
            for (const entry of list.getEntries() as unknown as { startTime: number; value: number; hadRecentInput: boolean }[]) {
                if (!entry.hadRecentInput) {
                    shifts.push({ at: Math.round(entry.startTime), value: entry.value });
                }
            }
        }).observe({ type: 'layout-shift', buffered: true });
    });

    await page.goto(path, { waitUntil: 'load' });
    // Late shifts (font swap, script start) land after load, so give the page time to settle.
    await page.waitForTimeout(3_000);

    const shifts = await page.evaluate(() => (window as unknown as { __shifts: { at: number; value: number }[] }).__shifts);

    return { total: shifts.reduce((sum, shift) => sum + shift.value, 0), entries: shifts };
}

// Preloading the font delays first paint and the LCP on a slow phone, so only the pages that shift
// without it ask for it (the font-preload partial pushes onto the layout's ag-font-preload stack).
// Home, cart and login do not shift: they must stay free of the preload.
const NO_PRELOAD = ['/', '/cart', '/login'];

test.describe('body font', () => {
    for (const path of PAGES) {
        test(`${path} preloads the body font before the stylesheet needs it`, async ({ page }) => {
            await page.goto(path);
            const preload = page.locator('head link[rel="preload"][as="font"][type="font/woff2"]');
            await expect(preload).toHaveCount(1);
            expect(await preload.getAttribute('href')).toContain('dm-sans-normal-latin');
            // Fonts are fetched in anonymous CORS mode, so a preload without crossorigin would be fetched twice.
            expect(await preload.getAttribute('crossorigin')).not.toBeNull();
        });
    }

    for (const path of NO_PRELOAD) {
        test(`${path} does not preload the body font`, async ({ page }) => {
            await page.goto(path);
            await expect(page.locator('head link[rel="preload"][as="font"]')).toHaveCount(0);
        });
    }
});

test.describe('layout shift on a throttled phone', () => {
    for (const path of PAGES) {
        test(`${path} stays under ${LIMIT}`, async ({ browser }) => {
            const context = await browser.newContext({
                viewport: { width: 390, height: 844 },
                deviceScaleFactor: 3,
                isMobile: true,
                hasTouch: true,
            });
            const page = await context.newPage();

            try {
                const { total, entries } = await measureShift(page, path);
                expect(total, `layout shifts on ${path}: ${JSON.stringify(entries)}`).toBeLessThan(LIMIT);
            } finally {
                await context.close();
            }
        });
    }
});
