import { expect } from '@playwright/test';
import { test } from './csp-guard';
import { chooseEssentialCookies } from './helpers';

test.describe('cookie dialog', () => {
    test('takes focus on load and keeps Tab and Shift+Tab inside until a choice is made', async ({ page }) => {
        await page.goto('/');

        const dialog = page.locator('[data-cookie-banner-dialog]');
        await expect(dialog).toBeVisible();
        await expect(dialog).toBeFocused();

        const insideDialog = () => page.evaluate(
            () => document.activeElement?.closest('[data-cookie-banner-dialog]') !== null,
        );

        for (let step = 0; step < 8; step += 1) {
            await page.keyboard.press('Tab');
            expect(await insideDialog(), `Tab step ${step + 1} left the dialog`).toBe(true);
        }

        for (let step = 0; step < 8; step += 1) {
            await page.keyboard.press('Shift+Tab');
            expect(await insideDialog(), `Shift+Tab step ${step + 1} left the dialog`).toBe(true);
        }

        await chooseEssentialCookies(page);
        await expect(page.locator('[data-cookie-banner]')).toBeHidden();
    });

    test('pulls focus back into the dialog when it escapes', async ({ page }) => {
        await page.goto('/');
        await expect(page.locator('[data-cookie-banner-dialog]')).toBeFocused();

        await page.evaluate(() => {
            (document.activeElement as HTMLElement | null)?.blur();
            document.body.focus();
        });
        await page.keyboard.press('Tab');

        expect(await page.evaluate(
            () => document.activeElement?.closest('[data-cookie-banner-dialog]') !== null,
        )).toBe(true);
    });
});
