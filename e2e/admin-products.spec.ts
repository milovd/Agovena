import { expect } from '@playwright/test';
import { adminTest } from './admin';
import { pngUpload } from './fixtures';
import { assertImageNotBroken, chooseEssentialCookies } from './helpers';

const test = adminTest('owner-products');

test('a product is created, edited with an image and shown on the storefront', async ({ page }) => {
    const suffix = Date.now().toString(36);
    const name = `E2E Lantern ${suffix}`;
    const editedName = `E2E Lantern Deluxe ${suffix}`;

    await page.goto('/admin/products/create');
    await page.getByRole('textbox', { name: 'Name *' }).fill(name);
    await page.getByLabel('Status').selectOption('active');
    await page.getByRole('tab', { name: 'Pricing' }).click();
    await page.getByLabel('Price').fill('18.50');
    await page.getByRole('button', { name: 'Create product' }).click();

    await expect(page).toHaveURL(/\/admin\/products\/\d+\/edit$/);
    await expect(page.getByText('Product created.')).toBeVisible();
    const slug = await page.getByLabel('Slug').inputValue();
    expect(slug).toContain('e2e-lantern');

    await page.getByRole('textbox', { name: 'Name *' }).fill(editedName);
    await page.getByLabel('Short description').first().fill('Edited through the browser test.');
    await page.getByRole('button', { name: /^Save( Saving…)?$/ }).click();
    await expect(page.getByText('Product updated.')).toBeVisible();

    // Photos are stored as soon as they are chosen, so the Media tab has no separate save.
    await page.getByRole('tab', { name: 'Media' }).click();
    await page.locator('input[type=file]').setInputFiles(pngUpload('lantern.png'));
    await expect(page.getByText('Photos uploaded.')).toBeVisible();
    await expect(page.locator('#main img[src*="/storage/products/"]').first()).toBeVisible();

    await page.goto(`/products/${slug}`);
    await chooseEssentialCookies(page);
    await expect(page.getByRole('heading', { name: editedName, level: 1 })).toBeVisible();
    await expect(page.getByText('€18.50').first()).toBeVisible();
    const image = page.locator('.store-product img[src*="/storage/products/"], main img[src*="/storage/products/"]');
    await expect(image.first()).toBeVisible();
    await assertImageNotBroken(image);
});

test('a draft product stays off the storefront until it is activated', async ({ page }) => {
    const suffix = Date.now().toString(36);
    const name = `E2E Draft ${suffix}`;

    await page.goto('/admin/products/create');
    await page.getByRole('textbox', { name: 'Name *' }).fill(name);
    await page.getByRole('tab', { name: 'Pricing' }).click();
    await page.getByLabel('Price').fill('5');
    await page.getByRole('button', { name: 'Create product' }).click();
    await expect(page).toHaveURL(/\/admin\/products\/\d+\/edit$/);
    const slug = await page.getByLabel('Slug').inputValue();

    const hidden = await page.goto(`/products/${slug}`);
    expect(hidden?.status()).toBe(404);
});
