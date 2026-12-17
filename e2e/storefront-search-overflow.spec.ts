import { expect } from '@playwright/test';
import { test } from './csp-guard';
import { chooseEssentialCookies } from './helpers';

test('a long search term without spaces does not widen the page on a phone', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const page = await context.newPage();

    await page.goto(`/?q=${'a'.repeat(300)}`);
    await chooseEssentialCookies(page);

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(0);

    await context.close();
});
