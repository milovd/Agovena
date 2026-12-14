import { expect } from '@playwright/test';
import { answerConfirm, guardedAdminTest } from './admin';

// This account never types its real password into the confirmation dialog. The server remembers a
// correct password for hours, and a remembered password would let the restore below run for real.
const test = guardedAdminTest('owner-backups');

test('a database backup is created, listed as encrypted, and refused for restore without the right password', async ({ page }) => {
    await page.goto('/admin/backups');
    await expect(page.getByRole('heading', { name: 'Database backups', level: 1 })).toBeVisible();

    const files = page.getByRole('region', { name: 'Backup artifacts' });
    await page.getByRole('button', { name: 'Create backup now' }).click();
    await expect(page.getByText('Encrypted database backup created.')).toBeVisible();

    const rows = files.getByRole('row').filter({ has: page.getByText('Encrypted', { exact: true }) });
    await expect(rows.first()).toBeVisible();

    const restore = rows.first().getByRole('button', { name: /^Restore backup / });

    // Answering "cancel" to the first question leaves everything alone.
    const asked = await answerConfirm(page, false, () => restore.click());
    expect(asked).toContain('Restore this backup over the current database');
    await expect(page.getByRole('dialog', { name: "Confirm it's you" })).toHaveCount(0);

    // Accepting it still stops at the password gate. A wrong password keeps the dialog open and restores nothing.
    await answerConfirm(page, true, () => restore.click());
    const gate = page.getByRole('dialog', { name: "Confirm it's you" });
    await expect(gate).toBeVisible();
    await gate.getByLabel('Password').fill('this-is-not-the-password');
    await gate.locator('button[type=submit]').click();
    await expect(gate.getByText('That password is incorrect.')).toBeVisible();
    await expect(page.getByText('Database backup restored.')).toHaveCount(0);

    await gate.getByRole('button', { name: 'Cancel' }).click();
    await expect(gate).toBeHidden();
    await expect(page.getByText('Database backup restored.')).toHaveCount(0);
});

test('the backup schedule is saved, kept after a reload and put back', async ({ page }) => {
    await page.goto('/admin/backups');
    const interval = page.getByLabel('Backup interval');
    const original = await interval.inputValue();

    try {
        await interval.selectOption({ label: 'Weekly on Sunday at 02:30' });
        await page.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(page.getByText('Backup schedule saved.')).toBeVisible();

        await page.reload();
        await expect(page.getByLabel('Backup interval').locator('option:checked')).toHaveText('Weekly on Sunday at 02:30');
    } finally {
        await page.goto('/admin/backups');
        await page.getByLabel('Backup interval').selectOption(original);
        await page.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(page.getByText('Backup schedule saved.')).toBeVisible();
    }
});
