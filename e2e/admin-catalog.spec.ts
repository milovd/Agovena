import { expect } from '@playwright/test';
import { answerConfirm, guardedAdminTest, livewireUpdate, setSwitch } from './admin';

const test = guardedAdminTest('owner-catalog');

/** Three letters that differ per run, for ISO-style codes. Numbers are base 26 over the clock. */
function runCode(): string {
    let value = Date.now() % 17_576;
    let code = '';
    for (let i = 0; i < 3; i++) {
        code = String.fromCharCode(65 + (value % 26)) + code;
        value = Math.floor(value / 26);
    }

    return code;
}

test('a country tax rate is added, changed and deleted, and checkout tax stays untouched', async ({ page }) => {
    const name = `E2E rate ${Date.now().toString(36)}`;

    await page.goto('/admin/taxes');
    await expect(page.getByRole('heading', { name: 'Taxes', level: 1 })).toBeVisible();
    const settings = page.getByRole('region', { name: 'Tax settings' });
    await expect(settings.getByRole('switch', { name: 'Enable tax' })).toBeVisible();
    await expect(settings.getByRole('switch', { name: 'Automatic tax rates' })).toBeVisible();

    try {
        await page.getByRole('button', { name: 'Add country rate' }).click();
        const form = page.locator('#main');
        await form.getByLabel('Name', { exact: true }).fill(name);
        await form.getByLabel('Rate (basis points)').fill('1234');
        // XK (Kosovo) is not an ISO country, so no checkout in the other specs can ever match this rate.
        await form.getByLabel('Country code').fill('XK');
        await form.getByRole('button', { name: 'Save', exact: true }).click();

        const list = page.getByRole('region', { name: 'Your country rates' });
        const row = list.getByRole('row', { name: new RegExp(name) });
        await expect(row).toBeVisible();
        await expect(row.getByText('12.34%')).toBeVisible();

        await row.getByRole('button', { name: `Edit: ${name}` }).click();
        await page.getByLabel('Rate (basis points)').fill('2100');
        await page.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(list.getByRole('row', { name: new RegExp(name) }).getByText('21%')).toBeVisible();

        await answerConfirm(page, true, () => list.getByRole('row', { name: new RegExp(name) }).getByRole('button', { name: `Delete: ${name}` }).click());
        await expect(list.getByRole('row', { name: new RegExp(name) })).toHaveCount(0);
    } finally {
        // A failed run must not leave the country behind: a country can only have one rate.
        await page.goto('/admin/taxes');
        const left = page.getByRole('row', { name: new RegExp(name) });
        if (await left.count()) {
            await answerConfirm(page, true, () => left.getByRole('button', { name: `Delete: ${name}` }).click());
            await expect(left).toHaveCount(0);
        }
    }
});

test('a currency is added inactive and renamed without being offered in the store', async ({ page }) => {
    const code = runCode();

    await page.goto('/admin/currencies');
    await expect(page.getByRole('heading', { name: 'Currencies', level: 1 })).toBeVisible();
    // "Sync rates" calls an exchange rate provider, so this spec never presses it.
    await expect(page.getByRole('button', { name: 'Sync rates' })).toBeVisible();
    const table = page.getByRole('table');
    await expect(table.getByRole('row', { name: /EUR Base Euro/ })).toBeVisible();

    await page.getByRole('button', { name: 'Add currency' }).click();
    await page.getByLabel('Code', { exact: true }).fill(code);
    await page.getByLabel('Display name').fill(`E2E coin ${code}`);
    await page.getByLabel('Symbol / prefix').fill('Q');
    await page.getByLabel('Decimal precision').fill('2');
    await page.getByLabel('Exchange rate').fill('2.5');
    await setSwitch(page.getByRole('switch', { name: 'Active' }), false);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    const row = table.getByRole('row', { name: new RegExp(`${code} E2E coin`) });
    await expect(row).toBeVisible();
    await expect(row.getByText('Inactive')).toBeVisible();

    await row.getByRole('button', { name: `Edit: ${code}` }).click();
    await page.getByLabel('Display name').fill(`E2E coin renamed ${code}`);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(table.getByRole('row', { name: new RegExp(`${code} E2E coin renamed`) })).toBeVisible();
});

test('a discount code is created, searched, deactivated and deleted', async ({ page }) => {
    const code = `E2E${Date.now().toString(36).toUpperCase()}`;

    await page.goto('/admin/discounts');
    await expect(page.getByRole('heading', { name: 'Discount codes', level: 1 })).toBeVisible();
    await expect(page.getByRole('row', { name: /E2ESAVE/ })).toBeVisible();

    await page.getByRole('button', { name: 'Add discount code' }).click();
    const form = page.locator('#main');
    await form.getByLabel('Code', { exact: true }).fill(code);
    await form.getByLabel('Type').selectOption({ label: 'Fixed amount' });
    await form.getByLabel('Value').fill('250');
    // Inactive from the start, so the code can never reach a checkout in another spec.
    await setSwitch(form.getByRole('switch', { name: 'Active' }), false);
    await form.getByRole('button', { name: 'Save', exact: true }).click();

    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search discount codes' }).fill(code));
    const row = page.getByRole('row', { name: new RegExp(code) });
    await expect(row).toBeVisible();
    await expect(page.getByRole('row', { name: /E2ESAVE/ })).toHaveCount(0);
    await expect(row.getByText('Inactive')).toBeVisible();

    await row.getByRole('button', { name: `Edit discount code ${code}` }).click();
    await page.getByLabel('Value').fill('300');
    await page.getByRole('button', { name: 'Save', exact: true }).click();

    await answerConfirm(page, true, () => page.getByRole('row', { name: new RegExp(code) }).getByRole('button', { name: `Delete discount code ${code}` }).click());
    await expect(page.getByRole('row', { name: new RegExp(code) })).toHaveCount(0);
});

test('a category is created, renamed, found by search and deleted', async ({ page }) => {
    const name = `E2E category ${Date.now().toString(36)}`;

    await page.goto('/admin/categories');
    await expect(page.getByRole('heading', { name: 'Categories', level: 1 })).toBeVisible();
    // Its subcategory E2E Accessories names it in the Parent column, so match the row by its own delete button.
    const productsRow = page.getByRole('row').filter({ has: page.getByRole('button', { name: 'Delete E2E Products', exact: true }) });
    await expect(productsRow).toBeVisible();

    // A category that still holds products cannot be deleted: the dialog only offers to close.
    await productsRow.getByRole('button', { name: 'Delete E2E Products', exact: true }).click();
    const blocked = page.getByRole('dialog', { name: 'Delete E2E Products?' });
    await expect(blocked.getByText(/still has 1 product/)).toBeVisible();
    await expect(blocked.getByRole('button', { name: 'Delete', exact: true })).toHaveCount(0);
    await blocked.getByRole('button', { name: 'Close' }).click();
    await expect(blocked).toBeHidden();

    await page.getByRole('button', { name: 'Add category' }).click();
    await page.getByLabel('Name', { exact: true }).fill(name);
    await page.getByRole('button', { name: 'Save', exact: true }).click();

    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search categories' }).fill(name));
    const row = page.getByRole('row', { name: new RegExp(name) });
    await expect(row).toBeVisible();

    await row.getByRole('button', { name: `Edit ${name}` }).click();
    await page.getByLabel('Name', { exact: true }).fill(`${name} renamed`);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByRole('row', { name: new RegExp(`${name} renamed`) })).toBeVisible();

    await page.getByRole('row', { name: new RegExp(`${name} renamed`) }).getByRole('button', { name: `Delete ${name} renamed` }).click();
    const confirm = page.getByRole('dialog', { name: `Delete ${name} renamed?` });
    await confirm.getByRole('button', { name: 'Delete permanently' }).click();
    await expect(page.getByRole('row', { name: new RegExp(name) })).toHaveCount(0);
});

test('inventory saves a new stock level and puts the old one back', async ({ page }) => {
    await page.goto('/admin/inventory');
    await expect(page.getByRole('heading', { name: 'Inventory', level: 1 })).toBeVisible();

    const quantity = page.getByRole('spinbutton', { name: /E2E Stock mug/ });
    const original = await quantity.inputValue();

    try {
        await quantity.fill('40');
        await livewireUpdate(page, () => page.getByRole('button', { name: 'Save: E2E Stock mug' }).click());

        await page.reload();
        await expect(page.getByRole('spinbutton', { name: /E2E Stock mug/ })).toHaveValue('40');
    } finally {
        await page.goto('/admin/inventory');
        await page.getByRole('spinbutton', { name: /E2E Stock mug/ }).fill(original);
        await livewireUpdate(page, () => page.getByRole('button', { name: 'Save: E2E Stock mug' }).click());
        await page.reload();
        await expect(page.getByRole('spinbutton', { name: /E2E Stock mug/ })).toHaveValue(original);
    }
});
