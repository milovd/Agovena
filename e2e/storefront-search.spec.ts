import { expect } from '@playwright/test';
import { test } from './csp-guard';
import { chooseEssentialCookies } from './helpers';

test('header search shows a visible focus indicator', async ({ page }) => {
    await page.goto('/');
    await chooseEssentialCookies(page);

    const input = page.locator('#store-header-search');
    await input.focus();
    await page.keyboard.press('Shift+Tab');
    await page.keyboard.press('Tab');
    await expect(input).toBeFocused();

    const indicator = await page.locator('.store-header__search').first().evaluate((form) => {
        const style = getComputedStyle(form);

        return {
            outlineStyle: style.outlineStyle,
            outlineWidth: Number.parseFloat(style.outlineWidth),
            outlineColor: style.outlineColor,
            background: style.backgroundColor,
        };
    });

    expect(indicator.outlineStyle).not.toBe('none');
    expect(indicator.outlineWidth).toBeGreaterThanOrEqual(2);
    expect(indicator.outlineColor).not.toBe(indicator.background);
});
