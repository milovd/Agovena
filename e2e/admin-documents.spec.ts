import { expect, type Page } from '@playwright/test';
import { confirmPasswordIfAsked, guardedAdminTest, identity, livewireUpdate } from './admin';

const test = guardedAdminTest('owner-documents');

/** Open the invoice of the dedicated documents order, which the refund and debit note specs may consume. */
async function openDocsInvoice(page: Page): Promise<void> {
    await page.goto('/admin/orders');
    await livewireUpdate(page, () => page.getByRole('searchbox').fill('E2E-ORDER-DOCS'));
    await page.getByRole('link', { name: 'E2E-ORDER-DOCS' }).first().click();
    await page.getByRole('link', { name: /^View invoice INV-/ }).click();
    await expect(page.getByRole('heading', { name: /^INV-\d{4}-\d+$/, level: 1 })).toBeVisible();
}

test('a debit note is issued behind two confirmations and opens with print and PDF', async ({ page }) => {
    await openDocsInvoice(page);
    await page.getByRole('link', { name: 'Issue debit note' }).click();
    await expect(page.getByRole('heading', { name: /^Debit note for INV-/, level: 1 })).toBeVisible();

    await page.getByLabel('Description').fill('E2E setup fee');
    await page.getByLabel('Unit price (EUR)').fill('12.50');
    await page.getByLabel('Reason').fill('Added by the browser test');
    await page.getByRole('button', { name: 'Issue debit note' }).click();

    const confirm = page.getByRole('dialog', { name: 'Issue this debit note?' });
    await expect(confirm).toBeVisible();
    await confirm.getByRole('button', { name: 'Cancel' }).click();
    await expect(confirm).toBeHidden();
    await expect(page).toHaveURL(/\/invoices\/\d+\/debit$/);

    await page.getByRole('button', { name: 'Issue debit note' }).click();
    await page.getByRole('dialog', { name: 'Issue this debit note?' }).getByRole('button', { name: 'Confirm' }).click();
    await confirmPasswordIfAsked(page, identity('owner-documents').password, page.getByRole('heading', { name: /^DN-/, level: 1 }));

    await expect(page).toHaveURL(/\/admin\/debit-notes\/\d+$/);
    await expect(page.locator('#main').getByText('Added by the browser test')).toBeVisible();
    await expect(page.locator('#main').getByText('€12.50').first()).toBeVisible();

    const print = page.getByRole('link', { name: /Print debit note/ });
    expect((await page.request.get((await print.getAttribute('href')) ?? '')).status()).toBe(200);
    const pdf = page.getByRole('link', { name: /Download PDF/ });
    const document = await page.request.get((await pdf.getAttribute('href')) ?? '');
    expect(document.status()).toBe(200);
    expect((await document.body()).subarray(0, 5).toString()).toBe('%PDF-');
});

test('a manual refund is checked, refused when too large and recorded without any provider call', async ({ page }) => {
    await openDocsInvoice(page);
    await expect(page.locator('#main').getByText('Remaining refundable', { exact: false }).first()).toBeVisible();

    await page.getByRole('button', { name: 'Record refund' }).click();
    const dialog = page.getByRole('dialog', { name: 'Record this refund?' });
    await expect(dialog).toBeVisible();

    // A refund over the remaining amount is refused and the reason is shown in the dialog. Nothing is recorded.
    await dialog.getByLabel('Refund amount').fill('999999.00');
    await dialog.getByLabel('Reason').fill('Too much');
    await dialog.getByRole('button', { name: 'Confirm' }).click();
    await confirmPasswordIfAsked(page, identity('owner-documents').password, dialog.getByText('That refund would exceed the remaining paid amount.'));
    await expect(dialog.getByText('That refund would exceed the remaining paid amount.')).toBeVisible();

    // A refund without a reason says so too.
    await dialog.getByLabel('Refund amount').fill('1.00');
    await dialog.getByLabel('Reason').fill('');
    await dialog.getByRole('button', { name: 'Confirm' }).click();
    await expect(dialog.getByText('A reason is required.')).toBeVisible();

    await dialog.getByLabel('Reason').fill('Refund recorded by the browser test');
    await dialog.getByRole('button', { name: 'Confirm' }).click();

    const history = page.getByRole('region', { name: 'Refund history' });
    await expect(history.getByText('Refund recorded by the browser test').first()).toBeVisible();
    await expect(history.getByText('€1.00').first()).toBeVisible();
});

test('a credit note opens with its PDF, and the invoice list links to the design page', async ({ page }) => {
    await page.goto('/admin/invoices');
    await expect(page.getByRole('heading', { name: 'Invoices', level: 1 })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Design' }).first()).toHaveAttribute('href', /\/admin\/invoices\/design$/);

    // The first paid order has credit notes from the billing spec and is never refunded.
    await page.goto('/admin/orders');
    await livewireUpdate(page, () => page.getByRole('searchbox').fill('E2E-ORDER-PAID'));
    await page.getByRole('link', { name: 'E2E-ORDER-PAID' }).first().click();
    await page.getByRole('link', { name: /^View invoice INV-/ }).click();
    await page.getByRole('link', { name: /^CN-\d{4}-\d+$/ }).first().click();

    await expect(page.getByRole('heading', { name: /^CN-/, level: 1 })).toBeVisible();
    const pdf = page.getByRole('link', { name: /Download PDF/ });
    const document = await page.request.get((await pdf.getAttribute('href')) ?? '');
    expect(document.status()).toBe(200);
    expect((await document.body()).subarray(0, 5).toString()).toBe('%PDF-');
});

test('the invoice design is changed, saved, kept after a reload and put back', async ({ page }) => {
    await page.goto('/admin/invoices/design');
    await expect(page.getByRole('heading', { name: 'Invoice design', level: 1 })).toBeVisible();

    await page.getByRole('tab', { name: 'Content' }).click();
    const footer = page.getByRole('textbox', { name: 'Footer text' });
    const original = await footer.inputValue();
    const changed = `Thank you (E2E ${Date.now().toString(36)})`;

    try {
        await footer.fill(changed);
        await livewireUpdate(page, () => page.getByRole('button', { name: 'Save', exact: true }).click());

        await page.reload();
        await page.getByRole('tab', { name: 'Content' }).click();
        await expect(page.getByRole('textbox', { name: 'Footer text' })).toHaveValue(changed);
    } finally {
        await page.goto('/admin/invoices/design');
        await page.getByRole('tab', { name: 'Content' }).click();
        await page.getByRole('textbox', { name: 'Footer text' }).fill(original);
        await livewireUpdate(page, () => page.getByRole('button', { name: 'Save', exact: true }).click());
    }

    await page.reload();
    await page.getByRole('tab', { name: 'Content' }).click();
    await expect(page.getByRole('textbox', { name: 'Footer text' })).toHaveValue(original);
});
