import { expect, type Page } from '@playwright/test';
import { test } from './csp-guard';
import { chooseEssentialCookies } from './helpers';

/**
 * Product configuration and domain search layouts (D2).
 *
 * Configuration: option cards beside an ink summary on desktop; on phones the total and Continue sit in a
 * bar fixed to the bottom of the screen, so the main action is always in reach.
 * Domain search: one full-width column that starts on the breadcrumb line, a search bar without a panel
 * behind it, and a visible state when the name is not valid.
 */

const CONFIGURE = '/products/e2e-vps/configure';

async function noHorizontalScroll(page: Page): Promise<void> {
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
}

test.describe('product configuration', () => {
    test('desktop: option cards on the left, a sticky ink summary with the total on the right', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(CONFIGURE);
        await chooseEssentialCookies(page);

        const cards = page.locator('.store-configure__main .store-option');
        await expect(cards.first()).toBeVisible();
        const summary = page.locator('.store-configure-summary');
        await expect(summary).toBeVisible();

        const card = (await cards.first().boundingBox())!;
        const panel = (await summary.boundingBox())!;
        expect(panel.x).toBeGreaterThan(card.x + card.width);
        expect(await summary.evaluate((el) => getComputedStyle(el).position)).toBe('sticky');
        // The ink panel is dark in light mode and holds the total and the white Continue pill.
        const background = await summary.evaluate((el) => getComputedStyle(el).backgroundColor);
        expect(background).toBe('rgb(15, 23, 42)');
        await expect(summary.locator('.store-configure-summary__total-amount')).toContainText('€');
        const button = summary.getByRole('button', { name: 'Continue' });
        await expect(button).toBeVisible();
        expect(await page.locator('.store-configure-summary__bar').evaluate((el) => getComputedStyle(el).position)).not.toBe('fixed');
        await noHorizontalScroll(page);
    });

    test('phone: total and Continue stay fixed at the bottom of the screen while the page scrolls', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(CONFIGURE);
        await chooseEssentialCookies(page);

        const bar = page.locator('.store-configure-summary__bar');
        const button = bar.getByRole('button', { name: 'Continue' });
        await expect(bar).toBeVisible();
        expect(await bar.evaluate((el) => getComputedStyle(el).position)).toBe('fixed');

        const atTop = (await bar.boundingBox())!;
        expect(Math.round(atTop.y + atTop.height)).toBe(844);
        await expect(button).toBeInViewport();
        expect((await button.boundingBox())!.height).toBeGreaterThanOrEqual(44);

        await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
        const atBottom = (await bar.boundingBox())!;
        expect(Math.round(atBottom.y + atBottom.height)).toBe(844);
        await expect(button).toBeInViewport();

        // The last option card is not hidden behind the bar.
        const lastCard = (await page.locator('.store-configure__main .store-option').last().boundingBox())!;
        expect(lastCard.y + lastCard.height).toBeLessThanOrEqual(atBottom.y);
        await noHorizontalScroll(page);
    });

    test('Continue reaches the cart from the fixed bar on a phone', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(CONFIGURE);
        await chooseEssentialCookies(page);

        await page.locator('.store-option').filter({ hasText: 'Operating system' }).locator('select').selectOption('ubuntu');
        await page.locator('.store-configure-summary__bar').getByRole('button', { name: 'Continue' }).click();
        await expect(page).toHaveURL(/\/cart$/);
    });

    test('a missing required option shows the alert and marks the card', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(CONFIGURE);
        await chooseEssentialCookies(page);

        await page.getByRole('button', { name: 'Continue' }).click();
        await expect(page.getByRole('alert').filter({ hasText: 'Check the highlighted option to continue.' })).toBeVisible();
        await expect(page.locator('.store-option--invalid')).toHaveCount(1);
    });

    test('the quantity stepper updates the total', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(CONFIGURE);
        await chooseEssentialCookies(page);

        const total = page.locator('.store-configure-summary__total-amount');
        const before = (await total.textContent())!;
        await page.getByRole('button', { name: 'Increase quantity' }).click();
        await expect(total).not.toHaveText(before);
    });
});

test.describe('domain search', () => {
    test('the search starts on the breadcrumb line, spans the content width and has no panel behind it', async ({ page }) => {
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto('/domains');
            await chooseEssentialCookies(page);

            // On a phone the pill is the field itself; on desktop it is the bar around field and button.
            const bar = page.locator(width >= 768 ? '.store-domain-bar' : '.store-domain-bar__field');
            const heading = page.getByRole('heading', { level: 1 });
            await expect(bar).toBeVisible();
            const barBox = (await bar.boundingBox())!;
            const headingBox = (await heading.boundingBox())!;
            const main = (await page.locator('.store-domain-search').boundingBox())!;

            expect(Math.abs(barBox.x - headingBox.x)).toBeLessThanOrEqual(2);
            expect(barBox.width).toBeGreaterThanOrEqual(main.width - 4);

            // Nothing dark or blue sits behind the bar.
            const panels = await page.locator('.store-domain-search__form').evaluate((form) => {
                const colours: string[] = [];
                for (let node: Element | null = form; node && node !== document.body; node = node.parentElement) {
                    colours.push(getComputedStyle(node).backgroundColor);
                }
                return colours;
            });
            for (const colour of panels) {
                expect(['rgba(0, 0, 0, 0)', 'transparent']).toContain(colour);
            }
            await noHorizontalScroll(page);
        }
    });

    test('an invalid name is flagged on the bar with its message', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/domains');
        await chooseEssentialCookies(page);

        await page.getByRole('textbox', { name: 'Domain name' }).fill('northwind');
        await page.getByRole('button', { name: /Search domain/ }).click();
        await expect(page.getByRole('alert').filter({ hasText: 'valid domain name' })).toBeVisible();
        await expect(page.getByRole('textbox', { name: 'Domain name' })).toHaveAttribute('aria-invalid', 'true');
        await noHorizontalScroll(page);
    });
});
