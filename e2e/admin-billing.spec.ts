import { expect } from '@playwright/test';
import { adminTest, identity, livewireUpdate } from './admin';

// Credit notes need a recent password confirmation, which lives in the server session. The account is
// therefore used by this spec only, so the confirmation dialog appears for the first action every run.
const test = adminTest('owner-billing');

test('a credit note for selected lines asks to confirm and then to re-enter the password', async ({ page }) => {
    await page.goto('/admin/invoices');
    await livewireUpdate(page, () => page.getByRole('searchbox').fill('e2e-order-customer@example.test'));
    await page.getByRole('link', { name: /INV-\d{4}-\d+/ }).first().click();
    await page.getByRole('link', { name: 'Issue credit note' }).click();
    await expect(page.getByRole('heading', { name: /Credit note for INV-/, level: 1 })).toBeVisible();

    await page.getByLabel('Credit type').selectOption({ label: 'Selected lines' });
    await page.getByRole('spinbutton', { name: 'E2E Desk lamp' }).fill('1');
    await page.getByLabel('Reason').fill('Returned in the browser test');
    await page.getByRole('button', { name: 'Issue credit note' }).click();

    const confirm = page.getByRole('dialog', { name: 'Issue this credit note?' });
    await expect(confirm).toBeVisible();
    await confirm.getByRole('button', { name: 'Confirm' }).click();

    const password = page.getByRole('dialog', { name: "Confirm it's you" });
    await expect(password).toBeVisible();

    // A wrong password keeps the dialog open and issues nothing.
    await password.getByLabel('Password').fill('not-the-password');
    await password.locator('button[type=submit]').click();
    await expect(password).toBeVisible();
    await expect(page).toHaveURL(/\/invoices\/\d+\/credit$/);

    await password.getByLabel('Password').fill(identity('owner-billing').password);
    await password.locator('button[type=submit]').click();

    await expect(page).toHaveURL(/\/admin\/credit-notes\/\d+$/);
    await expect(page.getByText('Credit note issued.')).toBeVisible();
    await expect(page.locator('#main').getByText('Returned in the browser test')).toBeVisible();
    await expect(page.locator('#main').getByText('€1.00').first()).toBeVisible();

    const print = page.getByRole('link', { name: 'Print credit note' });
    const response = await page.request.get((await print.getAttribute('href')) ?? '');
    expect(response.status()).toBe(200);
});
