import { expect } from '@playwright/test';
import { test } from './csp-guard';
import { chooseEssentialCookies } from './helpers';

test('product quantity below the minimum is clamped instead of silently blocking the form', async ({ page }) => {
    await page.goto('/');
    await chooseEssentialCookies(page);
    await page.locator('a[href*="/products/"]').first().click();
    await page.waitForURL(/\/products\//);

    const quantity = page.locator('#quantity');
    test.skip(await quantity.count() === 0, 'First product is not orderable here');

    await quantity.evaluate((input: HTMLInputElement) => {
        input.value = '-5';
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await page.evaluate(() => (document.querySelector('.store-product__form') as HTMLFormElement).requestSubmit());

    // The value is clamped to the minimum and the visitor moves on instead of the form silently refusing to submit.
    await expect.poll(() => new URL(page.url()).pathname + new URL(page.url()).search, { timeout: 10_000 })
        .toMatch(/\/cart$|\/configure\?.*quantity=1(&|$)/);
});
