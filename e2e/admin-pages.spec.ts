import { expect } from '@playwright/test';
import { adminTest } from './admin';
import { pngUpload } from './fixtures';
import { chooseEssentialCookies } from './helpers';

const test = adminTest('owner-pages');

test('an image is inserted into a page through the alt text dialog and shows on the published page', async ({ page }) => {
    const suffix = Date.now().toString(36);
    const title = `E2E Page ${suffix}`;
    const slug = `e2e-page-${suffix}`;
    const alt = `A red square for ${suffix}`;

    await page.goto('/admin/appearance/pages/create');
    await expect(page.getByRole('heading', { name: 'New page', level: 1 })).toBeVisible();
    await page.getByLabel('Title', { exact: true }).fill(title);
    await page.locator('#page-slug').fill(slug);
    await page.getByLabel('Visibility').selectOption('published');

    const editor = page.locator('#page-editor [contenteditable=true]');
    await editor.click();
    await page.keyboard.type('Text above the picture.');

    await page.locator('#page-image').setInputFiles(pngUpload('square.png'));
    const dialog = page.getByRole('dialog', { name: 'Insert image' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByText('Image ready to insert')).toBeVisible();

    // The description is required: inserting without one keeps the dialog open and says why.
    await dialog.getByRole('button', { name: 'Insert image' }).click();
    await expect(dialog.getByText('Describe the image before inserting it.')).toBeVisible();
    await expect(dialog).toBeVisible();

    await dialog.getByLabel('Alt text').fill(alt);
    await dialog.getByRole('button', { name: 'Insert image' }).click();
    await expect(dialog).toBeHidden();
    await expect(editor.locator(`img[alt="${alt}"]`)).toBeVisible();

    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page).toHaveURL(/\/admin\/appearance\/pages$/);
    await expect(page.getByText('Page saved.')).toBeVisible();

    await page.goto(`/${slug}`);
    await chooseEssentialCookies(page);
    await expect(page.getByRole('heading', { name: title, level: 1 })).toBeVisible();
    const image = page.getByRole('img', { name: alt });
    await expect(image).toBeVisible();
    await expect(image).toHaveAttribute('src', /\/storage\/pages\//);
    expect(await image.evaluate((element: HTMLImageElement) => element.complete && element.naturalWidth > 0)).toBe(true);
});

test('cancelling the image dialog leaves the page body untouched', async ({ page }) => {
    await page.goto('/admin/appearance/pages/create');
    const editor = page.locator('#page-editor [contenteditable=true]');
    await editor.click();
    await page.keyboard.type('Only text.');

    await page.locator('#page-image').setInputFiles(pngUpload('square.png'));
    const dialog = page.getByRole('dialog', { name: 'Insert image' });
    await expect(dialog).toBeVisible();
    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await expect(dialog).toBeHidden();

    await expect(editor.locator('img')).toHaveCount(0);
    await expect(editor).toContainText('Only text.');
});
