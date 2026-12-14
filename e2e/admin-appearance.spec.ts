import { expect } from '@playwright/test';
import { answerConfirm, guardedAdminTest, livewireUpdate } from './admin';

const test = guardedAdminTest('owner-appearance');

test('the Customizer saves a homepage text, shows it on the storefront and puts the default back', async ({ page }) => {
    const title = `FAQ E2E ${Date.now().toString(36)}`;

    await page.goto('/admin/appearance/customize');
    await expect(page.getByRole('heading', { name: 'Customize theme', level: 1 })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Edit: FAQ' })).toBeVisible();

    await page.getByRole('button', { name: 'Edit: FAQ' }).click();
    const field = page.getByLabel('Title', { exact: true });
    const original = await field.inputValue();

    try {
        await livewireUpdate(page, () => field.fill(title));
        await expect(page.getByText('Unsaved changes')).toBeVisible();
        await livewireUpdate(page, () => page.getByRole('button', { name: 'Save', exact: true }).click());
        await expect(page.getByText('All changes saved')).toBeVisible();

        await page.reload();
        await page.getByRole('button', { name: 'Edit: FAQ' }).click();
        await expect(page.getByLabel('Title', { exact: true })).toHaveValue(title);

        const storefront = await page.request.get('/');
        expect(await storefront.text()).toContain(title);
    } finally {
        await page.goto('/admin/appearance/customize');
        await page.getByRole('button', { name: 'Edit: FAQ' }).click();
        await livewireUpdate(page, () => page.getByLabel('Title', { exact: true }).fill(original));
        await livewireUpdate(page, () => page.getByRole('button', { name: 'Save', exact: true }).click());
    }

    await page.reload();
    await page.getByRole('button', { name: 'Edit: FAQ' }).click();
    await expect(page.getByLabel('Title', { exact: true })).toHaveValue(original);
});

test('a menu link is added to the header menu, shown in the list and removed again', async ({ page }) => {
    const label = `E2E link ${Date.now().toString(36)}`;

    // The old navigation URL leads to the header tab of the Customizer.
    await page.goto('/admin/appearance/navigation');
    await expect(page).toHaveURL(/\/admin\/appearance\/customize\?tab=header/);

    await page.getByRole('button', { name: 'Add link' }).click();
    await expect(page.getByText('Add item to Header')).toBeVisible();
    await page.getByLabel('Label', { exact: true }).fill(label);
    await page.getByLabel('Type', { exact: true }).selectOption({ label: 'Custom URL' });
    await page.getByLabel('URL', { exact: true }).fill('/e2e-menu-target');
    await page.getByRole('button', { name: 'Add link' }).last().click();

    await expect(page.getByText(label, { exact: true })).toBeVisible();
    await expect(page.getByText('Custom URL · /e2e-menu-target')).toBeVisible();

    const storefront = await page.request.get('/');
    expect(await storefront.text()).toContain('/e2e-menu-target');

    const asked = await answerConfirm(page, true, () => page.getByRole('button', { name: `Remove: ${label}` }).click());
    expect(asked).toBe('Remove this item?');
    await expect(page.getByText(label, { exact: true })).toHaveCount(0);
});

test('Themes lists the active Theme, and Pages filters by title and status', async ({ page }) => {
    await page.goto('/admin/appearance/themes');
    await expect(page.getByRole('heading', { name: 'Themes', level: 1 })).toBeVisible();
    await expect(page.getByRole('article').filter({ has: page.getByRole('heading', { name: 'Default', level: 2 }) })).toContainText('Active');

    await page.goto('/admin/appearance/pages');
    await expect(page.getByRole('heading', { name: 'Pages', level: 1 })).toBeVisible();
    const rows = page.getByRole('table').getByRole('row');
    await expect(rows.nth(1)).toBeVisible();

    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search pages by title or slug' }).fill('no-such-page-e2e'));
    await expect(page.getByText('No matching pages')).toBeVisible();
    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search pages by title or slug' }).fill(''));

    await livewireUpdate(page, () => page.getByLabel('Status', { exact: true }).selectOption({ label: 'Published' }));
    await expect(page.getByRole('row', { name: /E2E Page/ }).first()).toBeVisible();
    await expect(page.getByRole('row', { name: /E2E Page/ }).first().getByText('Published', { exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: 'New page' })).toHaveAttribute('href', /\/admin\/appearance\/pages\/create$/);
});
