import { expect } from '@playwright/test';
import { adminTest } from './admin';

const test = adminTest('owner-settings');

test('saving store settings confirms the change, keeps it after a reload and can be reverted', async ({ page }) => {
    const suffix = Date.now().toString(36);
    const changed = `Agovena E2E ${suffix}`;

    await page.goto('/admin/settings');
    await expect(page.getByRole('heading', { name: 'Store settings', level: 1 })).toBeVisible();
    const siteName = page.getByRole('textbox', { name: 'Site name' });
    const original = await siteName.inputValue();
    expect(original).not.toBe('');

    try {
        await siteName.fill(changed);
        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText('General settings saved.')).toBeVisible();

        await page.reload();
        await expect(page.getByRole('textbox', { name: 'Site name' })).toHaveValue(changed);
    } finally {
        // Global settings are shared with the storefront specs, so the original name always comes back.
        await page.goto('/admin/settings');
        await page.getByRole('textbox', { name: 'Site name' }).fill(original);
        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText('General settings saved.')).toBeVisible();
    }

    await page.reload();
    await expect(page.getByRole('textbox', { name: 'Site name' })).toHaveValue(original);
});

test('the settings groups open as tabs', async ({ page }) => {
    await page.goto('/admin/settings');
    const tabs = page.getByRole('tablist', { name: 'Settings groups' });
    await expect(tabs.getByRole('tab', { name: 'General' })).toHaveAttribute('aria-selected', 'true');

    await tabs.getByRole('tab', { name: 'Branding' }).click();
    await expect(tabs.getByRole('tab', { name: 'Branding' })).toHaveAttribute('aria-selected', 'true');
    await expect(page.getByRole('form', { name: 'Branding' })).toBeVisible();
    await expect(page.getByRole('form', { name: 'General' })).toHaveCount(0);

    await tabs.getByRole('tab', { name: 'Mail' }).click();
    await expect(page.getByRole('form', { name: 'Mail' })).toBeVisible();
});

test('Appearance, Themes lists the active Theme', async ({ page }) => {
    await page.goto('/admin/appearance/themes');
    await expect(page.getByRole('heading', { name: 'Themes', level: 1 })).toBeVisible();

    const themes = page.getByRole('region', { name: 'Themes' });
    const active = themes.getByRole('article').filter({ has: page.getByRole('heading', { name: 'Default', level: 2 }) });
    await expect(active).toBeVisible();
    await expect(active.getByText('Active', { exact: true })).toBeVisible();
    await expect(active.getByRole('link', { name: 'Customize Default' })).toHaveAttribute('href', /\/admin\/appearance\/customize$/);
});
