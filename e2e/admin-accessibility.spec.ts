import AxeBuilder from '@axe-core/playwright';
import { expect } from '@playwright/test';
import { adminTest, livewireUpdate } from './admin';

const test = adminTest('owner-a11y');

type Scheme = 'light' | 'dark';

const pages: Array<{ name: string; path: () => Promise<string> | string; ready: RegExp }> = [
    { name: 'dashboard', path: '/admin', ready: /^Dashboard$/ },
    { name: 'orders', path: '/admin/orders', ready: /^Orders$/ },
    { name: 'settings', path: '/admin/settings', ready: /^Store settings$/ },
];

/** WCAG 2.0/2.1 A and AA rules, the same bar for every page and both colour schemes. */
async function violationsOn(page: import('@playwright/test').Page): Promise<string[]> {
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
        .analyze();

    return results.violations.map(violation => `${violation.id} (${violation.impact}): ${violation.nodes.map(node => node.target.join(' ')).slice(0, 5).join(' | ')}`);
}

for (const scheme of ['light', 'dark'] as Scheme[]) {
    test.describe(`${scheme} scheme`, () => {
        test.beforeEach(async ({ page }) => {
            await page.addInitScript(value => window.localStorage.setItem('agovena.theme', value), scheme);
        });

        for (const target of pages) {
            test(`the ${target.name} page has no accessibility violations`, async ({ page }) => {
                await page.goto(target.path as string);
                await expect(page.getByRole('heading', { level: 1, name: target.ready })).toBeVisible();
                await expect(page.locator('html')).toHaveAttribute('data-theme', scheme);

                expect(await violationsOn(page)).toEqual([]);
            });
        }

        test('the product edit page has no accessibility violations', async ({ page }) => {
            await page.goto('/admin/products');
            // The list grows with every product the products spec creates, so search for the fixture first.
            await livewireUpdate(page, () => page.getByRole('searchbox').fill('E2E Desk lamp'));
            // Scope to the product table and use a fixture from e2e/prepare.php. A name pattern on the whole page
            // also matches the sidebar brand link while the settings spec has renamed the store to "Agovena E2E ...".
            await page.getByRole('region', { name: 'Products' }).getByRole('link', { name: 'Edit E2E Desk lamp', exact: true }).click();
            await expect(page).toHaveURL(/\/admin\/products\/\d+\/edit$/);
            await expect(page.locator('html')).toHaveAttribute('data-theme', scheme);
            await expect(page.getByRole('textbox', { name: 'Name *' })).toBeVisible();

            expect(await violationsOn(page)).toEqual([]);
        });
    });
}
