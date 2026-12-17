import { expect, test } from './csp-guard';
import { addProductToCart, chooseEssentialCookies } from './helpers';

/**
 * Livewire's script carries Alpine. Pages whose Livewire components never talk to the server
 * load only the Alpine bundle; pages with interactive components load Livewire. Either way
 * Alpine runs exactly once and the theme's components work.
 */

type ScriptState = { livewire: boolean; alpine: boolean; fromLivewire: boolean; pending: number };
type ScriptWindow = Window & { Livewire?: unknown; Alpine?: { __fromLivewire?: boolean } };

const scriptState = (): ScriptState => {
    const scope = window as ScriptWindow;

    return {
        livewire: typeof scope.Livewire !== 'undefined',
        alpine: typeof scope.Alpine === 'object',
        fromLivewire: scope.Alpine?.__fromLivewire === true,
        // Every x-data element that Alpine has not initialised.
        pending: [...document.querySelectorAll('[x-data]')].filter(element => !('_x_dataStack' in element)).length,
    };
};

for (const path of ['/', '/categories', '/categories/e2e-products', '/no-such-page-e2e']) {
    test(`${path} runs Alpine without Livewire`, async ({ page }) => {
        const scripts: string[] = [];
        page.on('request', request => {
            if (request.resourceType() === 'script') {
                scripts.push(new URL(request.url()).pathname);
            }
        });

        await page.goto(path);
        await chooseEssentialCookies(page);

        await expect.poll(() => page.evaluate(scriptState)).toEqual<ScriptState>({ livewire: false, alpine: true, fromLivewire: false, pending: 0 });
        expect(scripts.some(script => script.includes('/livewire'))).toBe(false);

        // An Alpine component from the theme still reacts: the mobile menu or the category menu.
        const menu = page.locator('[x-data="storefrontHeader"] button[aria-expanded]').first();
        if (await menu.isVisible()) {
            await menu.click();
            await expect(menu).toHaveAttribute('aria-expanded', 'true');
        }
    });
}

test('a product page loads Livewire with its own Alpine and adds to the cart', async ({ page }) => {
    await page.goto('/products/e2e-physical');
    await chooseEssentialCookies(page);

    await expect.poll(() => page.evaluate(scriptState)).toEqual<ScriptState>({ livewire: true, alpine: true, fromLivewire: true, pending: 0 });

    await addProductToCart(page, 'e2e-physical');
    await page.goto('/cart');
    await expect(page.getByRole('link', { name: /E2E Physical/i }).first()).toBeVisible();
});

test('moving from a page without Livewire to one with it starts Livewire', async ({ page }) => {
    await page.goto('/categories/e2e-products');
    await chooseEssentialCookies(page);
    await expect.poll(() => page.evaluate(scriptState)).toMatchObject({ livewire: false, alpine: true });

    await page.locator('a[href$="/products/e2e-physical"]').first().click();

    await expect(page).toHaveURL(/\/products\/e2e-physical$/);
    await expect.poll(() => page.evaluate(scriptState)).toEqual<ScriptState>({ livewire: true, alpine: true, fromLivewire: true, pending: 0 });
});
