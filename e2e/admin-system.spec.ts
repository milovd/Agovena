import { expect } from '@playwright/test';
import { answerConfirm, confirmPasswordIfAsked, guardedAdminTest, identity, livewireUpdate, setSwitch } from './admin';

const test = guardedAdminTest('owner-system');

test('an outbound webhook is added, switched off and on, and deleted without its secret showing', async ({ page }) => {
    const name = `E2E hook ${Date.now().toString(36)}`;
    const secret = `whsec-e2e-${Date.now().toString(36)}-never-shown`;

    await page.goto('/admin/webhooks');
    await expect(page.getByRole('heading', { name: 'Outbound webhooks', level: 1 })).toBeVisible();
    await page.getByRole('button', { name: 'Add webhook' }).click();

    const form = page.getByRole('form', { name: 'Add webhook' });
    await form.getByLabel('Name', { exact: true }).fill(name);

    // A Discord webhook needs a Discord webhook URL and explains where to find it.
    await form.getByLabel('Destination').selectOption('discord');
    await expect(form.getByText('In Discord: Server settings, Integrations, Webhooks')).toBeVisible();
    await form.getByLabel('HTTPS endpoint').fill('https://[2606:4700:4700::1111]/api/webhooks/1/abc');
    await form.getByRole('button', { name: 'Save' }).click();
    await expect(form.getByText('Use a Discord webhook URL')).toBeVisible();
    await expect(page.getByRole('row', { name: new RegExp(name) })).toHaveCount(0);
    await form.getByLabel('Destination').selectOption('http');

    // Plain HTTP and private addresses are refused before anything is saved. The endpoint is a public
    // address literal (no DNS lookup, no request is ever sent) and only listens for refunds, which no other spec records.
    await form.getByLabel('HTTPS endpoint').fill('http://127.0.0.1/hook');
    await form.getByLabel('Signing secret').fill(secret);
    // A new webhook starts with the order events only. Clear that group and keep refunds alone.
    const orders = form.getByRole('group', { name: 'Orders', exact: true });
    await expect(orders.getByRole('checkbox', { name: 'New order', exact: true })).toBeChecked();
    await expect(form.getByRole('checkbox', { name: 'Payment failed', exact: true })).not.toBeChecked();
    await orders.getByRole('button', { name: 'Clear Orders events' }).click();
    await expect(orders.getByRole('checkbox', { name: 'Order paid', exact: true })).not.toBeChecked();
    await setSwitch(form.getByRole('checkbox', { name: 'Refund completed', exact: true }), true);
    await expect(form.getByRole('switch', { name: 'Include customer details' })).not.toBeChecked();
    await form.getByRole('button', { name: 'Save' }).click();
    await expect(form.getByRole('alert').first()).toBeVisible();
    await expect(page.getByRole('row', { name: new RegExp(name) })).toHaveCount(0);

    await form.getByLabel('HTTPS endpoint').fill('https://[2606:4700:4700::1111]/agovena-e2e');
    await form.getByRole('button', { name: 'Save' }).click();

    const endpoints = page.getByRole('region', { name: 'Endpoints' });
    const row = endpoints.getByRole('row', { name: new RegExp(name) });
    await expect(row).toBeVisible();
    await expect(row.getByText('[2606:4700:4700::1111]', { exact: true })).toBeVisible();
    await expect(row.getByText('1 event', { exact: true })).toBeVisible();
    await expect(row.getByText('No deliveries yet')).toBeVisible();
    await expect(row.getByText('Active', { exact: true })).toBeVisible();

    // The list never shows the path of the URL or the secret.
    await expect(page.locator('#main')).not.toContainText(secret);
    await expect(page.locator('#main')).not.toContainText('agovena-e2e');

    await row.getByRole('button', { name: `Disable: ${name}` }).click();
    await expect(row.getByText('Disabled', { exact: true })).toBeVisible();
    await row.getByRole('button', { name: `Enable: ${name}` }).click();
    await expect(row.getByText('Active', { exact: true })).toBeVisible();

    const question = await answerConfirm(page, true, () => row.getByRole('button', { name: `Delete: ${name}` }).click());
    expect(question).toContain('Delete');
    await expect(endpoints.getByRole('row', { name: new RegExp(name) })).toHaveCount(0);
});

test('an API token is created behind a password check, shows its secret once and is revoked', async ({ page }) => {
    const name = `E2E token ${Date.now().toString(36)}`;

    await page.goto('/admin/api-tokens');
    await expect(page.getByRole('heading', { name: 'API tokens', level: 1 })).toBeVisible();
    await page.getByRole('button', { name: 'Add token' }).click();

    await page.getByLabel('Name', { exact: true }).fill(name);
    // Every new token expires: the form starts at the default term of 90 days.
    const expiry = new Date(Date.now() + 90 * 86_400_000).toISOString().slice(0, 10);
    await expect(page.locator('#token-expires-at')).toHaveValue(expiry);
    // The access grid syncs to the server with a Livewire update. Create the token only after it has landed.
    const readOrders = page.getByRole('region', { name: 'Commerce' }).getByRole('checkbox', { name: 'Read access to Orders' });
    await livewireUpdate(page, () => readOrders.click());
    await expect(readOrders).toHaveAttribute('aria-checked', 'true');

    const secret = page.locator('#main pre code');
    await page.getByRole('button', { name: 'Create token' }).click();
    await confirmPasswordIfAsked(page, identity('owner-system').password, secret);

    // The plain secret is shown once, right after creating the token.
    // New tokens carry the agv_ prefix, so secret scanners recognise a leaked one.
    await expect(secret).toHaveText(/^\d+\|agv_[A-Za-z0-9]{40}/);
    const token = (await secret.textContent()) ?? '';

    const tokens = page.getByRole('region', { name: 'Active tokens' });
    const row = tokens.getByRole('row', { name: new RegExp(name) });
    await expect(row).toBeVisible();
    await expect(row).toContainText(expiry);
    await expect(row).not.toContainText(token);

    await page.reload();
    await expect(page.locator('#main pre code')).toHaveCount(0);
    await expect(page.locator('#main')).not.toContainText(token);

    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search API tokens' }).fill(name));
    await row.getByRole('button', { name: 'Actions' }).click();
    const question = await answerConfirm(page, true, () => page.getByRole('menuitem', { name: /Revoke/ }).click());
    expect(question).toMatch(/revoke/i);
    await expect(page.getByRole('row', { name: new RegExp(name) })).toHaveCount(0);
});

test('cron statistics shows the scheduler state, the activity range and the crontab line', async ({ page }) => {
    await page.goto('/admin/cron-statistics');
    await expect(page.getByRole('heading', { name: 'Cron statistics', level: 1 })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Scheduled tasks', level: 2 })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Crontab setup', level: 2 })).toBeVisible();

    const range = page.getByLabel('Chart range');
    await livewireUpdate(page, () => range.selectOption({ label: 'Last 30 days' }));
    await expect(range.locator('option:checked')).toHaveText('Last 30 days');
    await expect(page.getByRole('heading', { name: 'Cron activity', level: 2 })).toBeVisible();
});

test('failed jobs shows its empty state and the updates page reports version, database and queue', async ({ page }) => {
    await page.goto('/admin/failed-jobs');
    await expect(page.getByRole('heading', { name: 'Failed jobs', level: 1 })).toBeVisible();
    await expect(page.getByText('No failed jobs')).toBeVisible();

    await page.goto('/admin/updates');
    await expect(page.getByRole('heading', { name: 'Updates', level: 1 })).toBeVisible();
    const operations = page.getByRole('region', { name: 'Operations' });
    await expect(operations.getByText('Agovena version')).toBeVisible();
    await expect(operations.getByText('Database', { exact: true })).toBeVisible();
    await expect(operations.getByText('Up to date')).toBeVisible();
    await expect(operations.getByText('Failed jobs')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Provider connections' })).toBeVisible();
});
