import { expect } from '@playwright/test';
import { answerConfirm, confirmPasswordIfAsked, guardedAdminTest, identity, livewireUpdate, setSwitch } from './admin';

const test = guardedAdminTest('owner-access');

test('a role is created with permissions, changed, and deleted, while the owner role cannot be deleted', async ({ page }) => {
    // Role names are lower-case slugs. The list shows them as a headline ("E2E Role Abc12"), so the rows
    // are matched case-insensitively.
    const suffix = Date.now().toString(36);
    const slug = `e2e-role-${suffix}`;
    const shown = new RegExp(`e2e role ${suffix}`, 'i');
    const password = identity('owner-access').password;

    await page.goto('/admin/roles');
    await expect(page.getByRole('heading', { name: 'Roles', level: 1 })).toBeVisible();
    const table = page.getByRole('table');
    await expect(table.getByRole('row', { name: /^Owner/ })).toBeVisible();
    await expect(table.getByRole('button', { name: /^Delete: Owner/ })).toBeDisabled();

    await page.getByRole('button', { name: 'Add role', exact: true }).first().click();
    const form = page.locator('#role-form');
    await form.getByLabel('Role name').fill(slug);
    await setSwitch(form.getByRole('checkbox', { name: 'View dashboard', exact: true }), true);
    await form.getByRole('button', { name: 'Add role', exact: true }).click();

    // Changing roles needs a recent password, which the server remembers for hours.
    const row = table.getByRole('row', { name: shown });
    await confirmPasswordIfAsked(page, password, row);
    await expect(row.getByText('1 permission')).toBeVisible();

    await row.getByRole('button', { name: new RegExp(`^Edit: e2e role ${suffix}`, 'i') }).click();
    await setSwitch(page.getByRole('checkbox', { name: 'View products', exact: true }), true);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    const changed = table.getByRole('row', { name: shown }).getByText('2 permissions');
    await confirmPasswordIfAsked(page, password, changed);
    await expect(changed).toBeVisible();

    await answerConfirm(page, true, () => table.getByRole('row', { name: shown }).getByRole('button', { name: new RegExp(`^Delete: e2e role ${suffix}`, 'i') }).click());
    await confirmPasswordIfAsked(page, password, table.getByRole('row', { name: shown }), 'hidden');
    await expect(table.getByRole('row', { name: shown })).toHaveCount(0);
});

test('a notification template is edited, kept after a reload and put back', async ({ page }) => {
    await page.goto('/admin/notifications');
    await expect(page.getByRole('heading', { name: 'Notification templates', level: 1 })).toBeVisible();
    await page.getByRole('link', { name: /^Edit Shipment sent notification template/ }).click();
    await expect(page.getByRole('heading', { name: 'Edit notification template', level: 1 })).toBeVisible();

    const subject = page.getByRole('textbox', { name: 'Subject' });
    const original = await subject.inputValue();
    const changed = `${original} (E2E ${Date.now().toString(36)})`;

    try {
        await subject.fill(changed);
        await livewireUpdate(page, () => page.getByRole('button', { name: 'Save', exact: true }).click());

        await page.reload();
        await expect(page.getByRole('textbox', { name: 'Subject' })).toHaveValue(changed);
    } finally {
        await page.goto('/admin/notifications/shipment_sent/edit');
        await page.getByRole('textbox', { name: 'Subject' }).fill(original);
        await livewireUpdate(page, () => page.getByRole('button', { name: 'Save', exact: true }).click());
    }

    await page.reload();
    await expect(page.getByRole('textbox', { name: 'Subject' })).toHaveValue(original);
});

test('the email log lists sent and failed mail without showing the failure details', async ({ page }) => {
    await page.goto('/admin/email-log');
    await expect(page.getByRole('heading', { name: 'Email log', level: 1 })).toBeVisible();

    const sent = page.getByRole('row', { name: /e2e-maillog-sent@example\.test/ });
    await expect(sent).toBeVisible();
    await expect(sent.getByText('E2E order confirmation')).toBeVisible();
    await expect(sent.getByText('Sent', { exact: true })).toBeVisible();

    const failed = page.getByRole('row', { name: /e2e-maillog-failed@example\.test/ });
    await expect(failed.getByText('Failed', { exact: true })).toBeVisible();
    // The error text of a failed delivery can hold server details, so the log never shows it.
    await expect(page.locator('#main')).not.toContainText('Connection refused');
});

test('the audit log filters its entries, opens one with its integrity check and exports CSV', async ({ page }) => {
    await page.goto('/admin/audit');
    await expect(page.getByRole('heading', { name: 'Audit log', level: 1 })).toBeVisible();
    const table = page.getByRole('table');
    await expect(table.getByRole('row').nth(1)).toBeVisible();

    // The sign in of this very account is in the log.
    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search audit log' }).fill('auth.login'));
    const login = table.getByRole('row').filter({ hasText: 'auth.login' }).first();
    await expect(login).toBeVisible();
    await login.getByRole('link', { name: 'Details: auth.login' }).click();

    await expect(page.getByRole('heading', { name: 'Integrity check', level: 2 })).toBeVisible();
    await expect(page.getByText('Hash valid')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Back to audit log' })).toBeVisible();

    await page.goto('/admin/audit');
    await livewireUpdate(page, () => page.getByLabel('Category').selectOption({ label: 'Authentication' }));
    await expect(page.getByRole('table').getByRole('row').nth(1)).toBeVisible();

    const download = await page.request.get('/admin/audit/export');
    expect(download.status()).toBe(200);
    expect(download.headers()['content-type']).toContain('text/csv');
});
