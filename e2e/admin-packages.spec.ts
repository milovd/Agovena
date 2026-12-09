import { expect } from '@playwright/test';
import { adminTest, livewireUpdate } from './admin';

const test = adminTest('owner-packages');

// These specs only read and open dialogs. They never press "Test connection" or save an Extension, so no
// provider is contacted and the shared fixtures stay as they were.

test('the Modules page lists the installed store setups and expands one to its Modules', async ({ page }) => {
    await page.goto('/admin/modules');
    await expect(page.getByRole('heading', { name: 'Modules', level: 1 })).toBeVisible();
    await expect(page.getByRole('tablist', { name: 'Package sections' }).getByRole('tab', { name: 'Installed' })).toHaveAttribute('aria-selected', 'true');

    const setups = page.getByRole('region', { name: 'Installed store setups' });
    const hosting = setups.getByRole('article').filter({ hasText: 'Hosting & provisioned services' });
    await expect(hosting).toBeVisible();

    const toggle = hosting.getByRole('button', { name: /^View modules/ });
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(hosting.getByText('Provisioning', { exact: true })).toBeVisible();
    await expect(hosting.getByRole('button', { name: 'Disable' }).first()).toBeVisible();
});

test('the Modules page switches between its package sections', async ({ page }) => {
    await page.goto('/admin/modules');
    const tabs = page.getByRole('tablist', { name: 'Package sections' });

    await tabs.getByRole('tab', { name: 'Available' }).click();
    await expect(tabs.getByRole('tab', { name: 'Available' })).toHaveAttribute('aria-selected', 'true');
    await expect(page.getByRole('heading', { name: 'Modules', level: 1 })).toBeVisible();

    await tabs.getByRole('tab', { name: 'Installed' }).click();
    await expect(page.getByRole('region', { name: 'Installed store setups' })).toBeVisible();
});

test('the Extensions page lists installed Extensions and filters them by category', async ({ page }) => {
    await page.goto('/admin/extensions');
    await expect(page.getByRole('heading', { name: 'Extensions', level: 1 })).toBeVisible();

    const installed = page.getByRole('region', { name: 'Installed' });
    const card = installed.getByRole('article').filter({ has: page.getByRole('heading', { name: 'Pterodactyl' }) });
    await expect(card).toBeVisible();
    await expect(card.getByRole('button', { name: 'Settings' })).toBeVisible();

    const categories = page.getByRole('group', { name: 'Filter by category' });
    await categories.getByRole('button', { name: 'Payments' }).click();
    await expect(categories.getByRole('button', { name: 'Payments' })).toHaveAttribute('aria-pressed', 'true');
    await expect(card).toHaveCount(0);

    await categories.getByRole('button', { name: 'Provisioning' }).click();
    await expect(card).toBeVisible();

    await categories.getByRole('button', { name: 'All' }).click();
    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search extensions' }).fill('no-such-extension'));
    await expect(card).toHaveCount(0);
});

test('the Extension settings dialog opens, keeps secrets masked and closes again', async ({ page }) => {
    await page.goto('/admin/extensions');
    const card = page.getByRole('region', { name: 'Installed' }).getByRole('article').filter({ has: page.getByRole('heading', { name: 'Pterodactyl' }) });

    await card.getByRole('button', { name: 'Settings' }).click();
    const dialog = page.getByRole('dialog', { name: 'Settings: Pterodactyl' });
    await expect(dialog).toBeVisible();

    // A stored secret is never sent back to the browser: the field is a password input without a value and
    // only says that a value is saved.
    for (const label of ['Application API key', 'Client API key']) {
        const field = dialog.getByLabel(label);
        await expect(field).toHaveAttribute('type', 'password');
        await expect(field).toHaveValue('');
        await expect(field).toHaveAttribute('placeholder', '••••••••');
    }
    await expect(dialog.getByText('A secret is saved. Leave blank to keep it.')).toHaveCount(2);
    expect(await page.content()).not.toContain('e2e-fake-');

    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await expect(dialog).toBeHidden();

    // Reopening still works and the page behind the dialog is usable.
    await card.getByRole('button', { name: 'Settings' }).click();
    await expect(dialog).toBeVisible();
    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByRole('heading', { name: 'Extensions', level: 1 })).toBeVisible();
});
