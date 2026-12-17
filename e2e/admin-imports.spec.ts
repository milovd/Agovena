import { expect } from '@playwright/test';
import { answerConfirm, confirmPasswordIfAsked, guardedAdminTest, identity, livewireUpdate } from './admin';

const test = guardedAdminTest('owner-imports');

// The full flow needs a Paymenter database and a queue worker. CI has neither, so it runs where
// E2E_PAYMENTER_HOST and the other E2E_PAYMENTER_* variables point at a read-only Paymenter database.
const paymenter = {
    host: process.env.E2E_PAYMENTER_HOST ?? '',
    port: process.env.E2E_PAYMENTER_PORT ?? '3306',
    database: process.env.E2E_PAYMENTER_DATABASE ?? 'paymenter',
    username: process.env.E2E_PAYMENTER_USER ?? '',
    password: process.env.E2E_PAYMENTER_PASSWORD ?? '',
};

test('the imports page lists importers or explains how to add one', async ({ page }) => {
    await page.goto('/admin');
    const navigation = page.getByRole('navigation', { name: 'Admin' });
    await navigation.getByRole('button', { name: 'System', exact: true }).click();
    await navigation.getByRole('link', { name: 'Imports', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Imports', level: 1 })).toBeVisible();

    const start = page.getByRole('heading', { name: 'Start an import', level: 2 });
    const empty = page.getByText('No importer installed');
    await expect(start.or(empty)).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Imports', level: 2 })).toBeVisible();
});

test('a Paymenter import runs from connection to rollback', async ({ page }) => {
    test.skip(paymenter.host === '', 'Set E2E_PAYMENTER_HOST and the other E2E_PAYMENTER_* variables, and run a queue worker.');
    test.setTimeout(240_000);

    await page.goto('/admin/imports');
    await page.getByRole('button', { name: 'Start: Paymenter' }).click();
    await expect(page.getByRole('heading', { name: 'Import from Paymenter', level: 1 })).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: 'Connect' }).first()).toHaveAttribute('aria-current', 'step');

    await page.getByLabel(/^Database host\b/).fill(paymenter.host);
    await page.getByLabel(/^Port\b/).fill(paymenter.port);
    await page.getByLabel(/^Database name\b/).fill(paymenter.database);
    await page.getByLabel(/^Database user\b/).fill(paymenter.username);
    await page.getByLabel(/^Database password\b/).fill(paymenter.password);
    await livewireUpdate(page, () => page.getByRole('button', { name: 'Save and test connection' }).click());

    await expect(page.getByText('Connected read-only to a Paymenter database.')).toBeVisible();
    // The password is never sent back to the browser.
    await expect(page.getByLabel(/^Database password\b/)).toHaveValue('');
    expect(await page.content()).not.toContain(paymenter.password);

    await page.getByRole('button', { name: 'Run dry-run' }).click();
    const summary = page.getByRole('heading', { name: 'What the import will do', level: 2 });
    await expect(summary).toBeVisible({ timeout: 120_000 });
    await expect(page.getByRole('heading', { name: 'Warnings', level: 3 })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Products', level: 3 })).toBeVisible();

    await answerConfirm(page, true, () => page.getByRole('button', { name: 'Start import' }).click());
    await confirmPasswordIfAsked(page, identity('owner-imports').password, page.getByText('Importing.'));
    const result = page.getByRole('heading', { name: 'What the import did', level: 2 });
    await expect(result).toBeVisible({ timeout: 180_000 });
    await expect(page.getByRole('heading', { name: 'Roll back this import' })).toBeVisible();

    await answerConfirm(page, true, () => page.getByRole('button', { name: 'Roll back import' }).click());
    await confirmPasswordIfAsked(page, identity('owner-imports').password, page.getByText('Rolling back.'));
    await expect(page.getByText(/This import was rolled back/)).toBeVisible({ timeout: 120_000 });
});
