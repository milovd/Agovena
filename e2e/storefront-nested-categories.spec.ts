import { expect } from '@playwright/test';
import { test } from './csp-guard';
import { chooseEssentialCookies } from './helpers';

// Fixture from e2e/prepare.php: E2E Accessories is a subcategory of E2E Products.
const parentPath = '/categories/e2e-products';
const childPath = '/categories/e2e-products/e2e-accessories';

test('a subcategory lives at its full path, with the parent in the breadcrumb and the canonical tag', async ({ page }) => {
    const response = await page.goto(childPath);
    expect(response?.status()).toBe(200);
    await chooseEssentialCookies(page);

    await expect(page.getByRole('heading', { level: 1, name: 'E2E Accessories' })).toBeVisible();
    const breadcrumb = page.locator('nav.store-breadcrumbs');
    await expect(breadcrumb.getByRole('link', { name: 'E2E Products', exact: true })).toHaveAttribute('href', new RegExp(`${parentPath}$`));
    await expect(breadcrumb.locator('[aria-current="page"]')).toHaveText('E2E Accessories');
    await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', new RegExp(`${childPath}$`));
});

test('the flat v0.1.0 URL redirects permanently and a wrong parent chain is not found', async ({ page, request }) => {
    const flat = await request.get('/categories/e2e-accessories?sort=price_asc', { maxRedirects: 0 });
    expect(flat.status()).toBe(301);
    expect(flat.headers()['location']).toMatch(new RegExp(`${childPath}\\?sort=price_asc$`));

    await page.goto('/categories/e2e-accessories');
    await expect(page).toHaveURL(new RegExp(`${childPath}$`));

    const wrongChain = await request.get('/categories/not-a-parent/e2e-accessories', { maxRedirects: 0 });
    expect(wrongChain.status()).toBe(404);
});

test('the category menu links a subcategory with its full path', async ({ page }) => {
    await page.goto('/');
    await chooseEssentialCookies(page);

    const categories = page.locator('.store-cats');
    await categories.hover();
    const panel = page.locator('#store-cats-panel');
    await expect(panel).toBeVisible();
    await panel.locator('.store-cats__root', { hasText: 'E2E Products' }).hover();
    await expect(panel.getByRole('link', { name: 'E2E Accessories', exact: true })).toHaveAttribute('href', new RegExp(`${childPath}$`));
});
