import { expect } from '@playwright/test';
import { answerConfirm, guardedAdminTest, livewireUpdate, setSwitch } from './admin';

const test = guardedAdminTest('owner-support');

test('a support ticket is answered: assigned, replied to with an internal note and a public reply, and listed as answered', async ({ page }) => {
    await page.goto('/admin/tickets');
    await expect(page.getByRole('heading', { name: 'Support tickets', level: 1 })).toBeVisible();
    await page.getByRole('link', { name: 'View: E2E Where is my order' }).first().click();

    await expect(page.getByRole('heading', { name: 'E2E Where is my order', level: 1 })).toBeVisible();
    const conversation = page.getByRole('region', { name: 'Conversation' });
    await expect(conversation.getByText('Hello, when does my order arrive?')).toBeVisible();

    const suffix = Date.now().toString(36);
    const note = `Internal note from the E2E run ${suffix}`;
    const reply = `Your order ships tomorrow (E2E ${suffix}).`;

    await livewireUpdate(page, () => page.getByRole('button', { name: 'Assign to me' }).click());

    // An internal note is saved with the ticket and marked as internal.
    await page.getByRole('textbox', { name: 'Reply', exact: true }).fill(note);
    await setSwitch(page.getByRole('checkbox', { name: 'Save as internal note' }), true);
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(conversation.getByText(note)).toBeVisible();

    await page.getByRole('textbox', { name: 'Reply', exact: true }).fill(reply);
    await expect(page.getByRole('checkbox', { name: 'Save as internal note' })).not.toBeChecked();
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(conversation.getByText(reply)).toBeVisible();

    await page.reload();
    await expect(page.getByRole('region', { name: 'Conversation' }).getByText(reply)).toBeVisible();
    await expect(page.getByRole('region', { name: 'Conversation' }).getByText(note)).toBeVisible();

    // The list shows who has the ticket and that it was answered.
    await page.goto('/admin/tickets');
    const row = page.getByRole('row', { name: /E2E Where is my order/ });
    await expect(row.getByText('E2E Owner Support')).toBeVisible();
    await expect(row.getByText('Answered', { exact: true })).toBeVisible();
});

test('a subscription page shows its billing details and cancels at period end and resumes', async ({ page }) => {
    await page.goto('/admin/subscriptions');
    await expect(page.getByRole('heading', { name: 'Subscriptions', level: 1 })).toBeVisible();
    await livewireUpdate(page, () => page.getByLabel('Filter by status').selectOption({ label: 'Active' }));
    await page.getByRole('link', { name: /^View: SUB-/ }).first().click();

    await expect(page.getByRole('heading', { name: 'Details', level: 2 })).toBeVisible();
    const details = page.locator('#main');
    await expect(details.getByText('E2E Nova VPS').first()).toBeVisible();
    await expect(details.getByText('Active', { exact: true }).first()).toBeVisible();

    // Cancelling at the end of the period keeps the service running, and can be taken back.
    const asked = await answerConfirm(page, true, () => page.getByRole('button', { name: 'Cancel at period end' }).click());
    expect(asked).toBe('Cancel this subscription at period end?');
    await expect(page.getByRole('button', { name: 'Undo cancellation' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Cancel immediately' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Undo cancellation' }).click();
    await expect(page.getByRole('button', { name: 'Cancel at period end' })).toBeVisible();
});

test('plan changes lists the form and saves an inactive plan change', async ({ page }) => {
    await page.goto('/admin/plan-changes');
    await expect(page.getByRole('heading', { name: 'Plan changes', level: 1 })).toBeVisible();

    await page.getByLabel('Current product').selectOption({ label: 'E2E Desk lamp' });
    await page.getByLabel('Target product').selectOption({ label: 'E2E Field guide' });
    await page.getByLabel('Change type').selectOption({ label: 'Switch' });
    await page.getByLabel('Timing').selectOption({ label: 'Next period' });
    const active = page.getByRole('switch', { name: 'Active' });
    if (await active.isChecked()) {
        await active.locator('xpath=ancestor::label[1]').click();
    }
    await expect(active).not.toBeChecked();
    await livewireUpdate(page, () => page.getByRole('button', { name: 'Save', exact: true }).click());

    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search plan changes' }).fill('E2E Desk lamp'));
    await expect(page.getByRole('row', { name: /E2E Desk lamp.*E2E Field guide/ }).first()).toBeVisible();
});

test('a referral code is created for a customer, deactivated and activated', async ({ page }) => {
    const code = `E2EREF${Date.now().toString(36).toUpperCase()}`;

    await page.goto('/admin/referrals');
    await expect(page.getByRole('heading', { name: 'Referrals', level: 1 })).toBeVisible();
    await page.getByRole('button', { name: 'Add code' }).click();

    const form = page.locator('#referral-code-form');
    await form.getByRole('combobox', { name: 'Customer' }).fill('Olga');
    await form.getByRole('option', { name: /Olga Orderer/ }).click();
    await form.getByLabel('Code', { exact: true }).fill(code);
    await form.getByRole('button', { name: 'Save', exact: true }).click();

    const codes = page.getByRole('region', { name: 'Referral codes' });
    const row = codes.getByRole('row', { name: new RegExp(code) });
    await expect(row).toBeVisible();
    await expect(row.getByText('Active', { exact: true })).toBeVisible();

    await row.getByRole('button', { name: `Disable: ${code}` }).click();
    await expect(codes.getByRole('row', { name: new RegExp(code) }).getByText('Disabled', { exact: true })).toBeVisible();
    await codes.getByRole('row', { name: new RegExp(code) }).getByRole('button', { name: `Activate: ${code}` }).click();
    await expect(codes.getByRole('row', { name: new RegExp(code) }).getByText('Active', { exact: true })).toBeVisible();
    await codes.getByRole('row', { name: new RegExp(code) }).getByRole('button', { name: `Disable: ${code}` }).click();
    await expect(codes.getByRole('row', { name: new RegExp(code) }).getByText('Disabled', { exact: true })).toBeVisible();
});
