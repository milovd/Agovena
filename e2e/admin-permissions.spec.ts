import { expect, type Page } from '@playwright/test';
import { adminTest, identity, signIn } from './admin';

/**
 * Permission boundary: a staff member who holds customers.manage but is not an owner must not be
 * able to change an owner account (profile, password, two-factor, contact details or store credit),
 * neither through the page nor by calling the Livewire actions directly. Ordinary customers stay editable.
 */
const test = adminTest('staff-manager');

async function openCustomer(page: Page, email: string, name: string): Promise<void> {
    await page.goto('/admin/customers');
    await page.getByRole('searchbox', { name: 'Search' }).fill(email);
    await page.getByRole('link', { name }).first().click();
    await expect(page).toHaveURL(/\/admin\/customers\/\d+$/);
    await expect(page.getByRole('heading', { name, level: 1 }).first()).toBeVisible();
}

/** Run Livewire actions of the customer page the way a forged request would, bypassing the hidden controls. */
async function forgeOnCustomerPage(page: Page, state: Record<string, unknown>, action: string): Promise<void> {
    await page.evaluate(async ({ state, action }) => {
        const livewire = (window as unknown as { Livewire: { all: () => Array<{ name: string; $wire: Record<string, unknown> }> } }).Livewire;
        const component = livewire.all().find(candidate => candidate.name === 'admin.customers.show');
        if (!component) {
            throw new Error('Customer page component not found.');
        }
        for (const [key, value] of Object.entries(state)) {
            component.$wire[key] = value;
        }
        try {
            await (component.$wire[action] as () => Promise<unknown>)();
        } catch {
            // A refused action may reject; the persisted account is what the test checks.
        }
    }, { state, action });
}

test('staff with customers.manage sees the owner account as protected', async ({ page }) => {
    const owner = identity('owner-target');
    await openCustomer(page, owner.email, owner.name);

    await expect(page.getByText('Only staff with at least the same Admin permissions can change this account.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Save profile' })).toHaveCount(0);
    await expect(page.getByRole('textbox', { name: 'Email' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Change password' })).toHaveCount(0);
});

test('a forged profile change on an owner account is refused', async ({ page }) => {
    const owner = identity('owner-target');
    await openCustomer(page, owner.email, owner.name);

    await forgeOnCustomerPage(page, { name: 'Hijacked Owner', email: 'e2e-hijack@example.test' }, 'saveProfile');

    await openCustomer(page, owner.email, owner.name);
    await expect(page.getByRole('heading', { name: owner.name, level: 1 }).first()).toBeVisible();
    await expect(page.getByText(owner.email).first()).toBeVisible();
    await expect(page.getByText('e2e-hijack@example.test')).toHaveCount(0);
});

test('forged password change and two-factor removal on an owner account are refused', async ({ page, browser, baseURL }) => {
    const owner = identity('owner-target');
    await openCustomer(page, owner.email, owner.name);

    await forgeOnCustomerPage(
        page,
        { password: 'Forged-Passw0rd-2026!', password_confirmation: 'Forged-Passw0rd-2026!' },
        'changePassword',
    );
    await forgeOnCustomerPage(page, {}, 'disableTwoFactor');

    // The owner still signs in with the original password and still has to pass the two-factor challenge.
    const context = await browser.newContext({ baseURL, storageState: { cookies: [], origins: [] } });
    try {
        const ownerPage = await context.newPage();
        await signIn(ownerPage, owner);
        await expect(ownerPage).toHaveURL(/\/admin/);
        await expect(ownerPage.getByRole('heading', { name: 'Dashboard', level: 1 })).toBeVisible();
    } finally {
        await context.close();
    }
});

test('staff with customers.manage sees owner contact details and store credit as read-only', async ({ page }) => {
    const owner = identity('owner-target');
    await openCustomer(page, owner.email, owner.name);

    await expect(page.getByText('Only staff with at least the same Admin permissions can change these contact details.')).toBeVisible();
    await expect(page.getByText('Only staff with at least the same Admin permissions can adjust the store credit of this account.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Adjust credit' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Save contact details' })).toHaveCount(0);
    await expect(page.locator('#propertyValues-phone')).toBeDisabled();
});

test('forged contact details and store credit changes on an owner account are refused', async ({ page }) => {
    const owner = identity('owner-target');
    await openCustomer(page, owner.email, owner.name);
    const phoneBefore = await page.locator('#propertyValues-phone').inputValue();
    const creditBefore = await page.locator('.customer-workspace__balance').innerText();

    await forgeOnCustomerPage(
        page,
        { propertyValues: { phone: '+31 20 000 0000', company_name: 'Hijacked BV', country: 'NL', address: 'Forged Street 1', city: 'Forgeville', state: 'Forged', zip: '1000 AA' } },
        'saveProperties',
    );
    await forgeOnCustomerPage(page, { entry_type: 'credit', amount: 500000, reason: 'Forged goodwill' }, 'adjustCredit');

    await openCustomer(page, owner.email, owner.name);
    await expect(page.locator('#propertyValues-phone')).toHaveValue(phoneBefore);
    await expect(page.locator('.customer-workspace__balance')).toHaveText(creditBefore);
    await expect(page.getByText('Forged goodwill')).toHaveCount(0);
});

test('contact details and store credit stay editable for an ordinary customer', async ({ page }) => {
    await openCustomer(page, 'e2e-listing-01@example.test', 'Listing Customer 01');

    await expect(page.getByRole('button', { name: 'Save contact details' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Adjust credit' })).toBeVisible();
    await expect(page.getByText('Only staff with at least the same Admin permissions can adjust the store credit of this account.')).toHaveCount(0);
    await expect(page.getByText('Only staff with at least the same Admin permissions can change these contact details.')).toHaveCount(0);
});
