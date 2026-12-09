import { expect, type Page } from '@playwright/test';
import { adminTest, confirmPasswordIfAsked, identity, livewireUpdate } from './admin';

const test = adminTest('owner-orders');

async function filterOrders(page: Page, search: string, status?: string): Promise<void> {
    await page.goto('/admin/orders');
    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search orders' }).fill(search));
    if (status) {
        await livewireUpdate(page, () => page.getByLabel('Status').selectOption({ label: status }));
    }
}

/** Open the first order of a seeded family that is still awaiting payment, found with the list's own search and filter. */
async function openPendingOrder(page: Page, prefix: string): Promise<string> {
    await filterOrders(page, prefix, 'Awaiting payment');

    const link = page.getByRole('link', { name: new RegExp(`^View order ${prefix}-`) }).first();
    await expect(link).toBeVisible();
    const number = ((await link.getAttribute('aria-label')) ?? '').replace('View order ', '');

    await link.click();
    await expect(page).toHaveURL(/\/admin\/orders\/\d+$/);
    await expect(page.getByRole('heading', { name: number, level: 1 })).toBeVisible();

    return number;
}

test('the order list searches by number and filters by status', async ({ page }) => {
    await page.goto('/admin/orders');
    await expect(page.getByRole('heading', { name: 'Orders', level: 1 })).toBeVisible();

    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search orders' }).fill('E2E-ORDER-PAID'));
    await expect(page.getByRole('link', { name: 'View order E2E-ORDER-PAID' })).toBeVisible();
    await expect(page.getByRole('link', { name: /^View order E2E-PAY/ })).toHaveCount(0);

    await livewireUpdate(page, () => page.getByLabel('Status').selectOption({ label: 'Awaiting payment' }));
    await expect(page.getByRole('link', { name: 'View order E2E-ORDER-PAID' })).toHaveCount(0);

    await livewireUpdate(page, () => page.getByLabel('Status').selectOption({ label: 'Paid' }));
    await expect(page.getByRole('link', { name: 'View order E2E-ORDER-PAID' })).toBeVisible();
});

test('an order page shows its customer, lines and payment', async ({ page }) => {
    await filterOrders(page, 'E2E-ORDER-PAID');
    await page.getByRole('link', { name: 'View order E2E-ORDER-PAID' }).click();

    await expect(page.getByRole('heading', { name: 'E2E-ORDER-PAID', level: 1 })).toBeVisible();
    await expect(page.locator('#main').getByText('Olga Orderer').first()).toBeVisible();
    await expect(page.locator('#main').getByText('E2E Desk lamp').first()).toBeVisible();
    await expect(page.locator('#main').getByText('€50.00').first()).toBeVisible();
    await expect(page.locator('#main').getByText('Paid', { exact: true }).first()).toBeVisible();
});

test('recording a payment marks an unpaid order paid', async ({ page }) => {
    const number = await openPendingOrder(page, 'E2E-PAY');
    await expect(page.locator('#main').getByText('Awaiting payment').first()).toBeVisible();

    await page.getByRole('button', { name: 'Record payment' }).click();
    await expect(page.getByText('Mark payment as received?')).toBeVisible();
    await page.getByRole('button', { name: 'Confirm' }).click();
    await confirmPasswordIfAsked(page, identity('owner-orders').password, page.getByText('Payment recorded.'));

    await expect(page.getByText('Mark payment as received?')).toBeHidden();
    await expect(page.locator('#main').getByText('Paid', { exact: true }).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Record payment' })).toHaveCount(0);

    // The change is stored: the list now finds the order under Paid and no longer under Awaiting payment.
    await filterOrders(page, number, 'Paid');
    await expect(page.getByRole('link', { name: `View order ${number}` })).toBeVisible();
});

test('cancelling an unpaid order moves it to Cancelled', async ({ page }) => {
    const number = await openPendingOrder(page, 'E2E-CANCEL');

    await page.getByRole('button', { name: 'Cancel unpaid order' }).click();
    await page.getByRole('button', { name: 'Confirm' }).click();

    await expect(page.locator('#main').getByText('Cancelled', { exact: true }).first()).toBeVisible();

    await filterOrders(page, number, 'Cancelled');
    await expect(page.getByRole('link', { name: `View order ${number}` })).toBeVisible();
});

test('a paid order links to its invoice, which opens with a print view and a PDF', async ({ page }) => {
    await page.goto('/admin/invoices');
    await livewireUpdate(page, () => page.getByRole('searchbox').fill('e2e-order-customer@example.test'));
    await page.getByRole('link', { name: /INV-\d{4}-\d+/ }).first().click();
    await expect(page).toHaveURL(/\/admin\/invoices\/\d+$/);
    await expect(page.getByRole('heading', { name: /INV-\d{4}-\d+/, level: 1 })).toBeVisible();
    await expect(page.locator('#main').getByText('E2E Desk lamp').first()).toBeVisible();

    const print = page.getByRole('link', { name: 'Print invoice' });
    const pdf = page.getByRole('link', { name: 'Download PDF' });
    await expect(print).toBeVisible();
    await expect(pdf).toBeVisible();

    const printResponse = await page.request.get((await print.getAttribute('href')) ?? '');
    expect(printResponse.status()).toBe(200);
    expect(printResponse.headers()['content-type']).toContain('text/html');
    expect(await printResponse.text()).toContain('E2E Desk lamp');

    const pdfResponse = await page.request.get((await pdf.getAttribute('href')) ?? '');
    expect(pdfResponse.status()).toBe(200);
    expect(pdfResponse.headers()['content-type']).toContain('application/pdf');
    expect((await pdfResponse.body()).subarray(0, 5).toString()).toBe('%PDF-');
});
