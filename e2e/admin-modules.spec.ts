import { expect } from '@playwright/test';
import { answerConfirm, guardedAdminTest, livewireUpdate, setSwitch } from './admin';

// The Admin pages of the Modules that the CI job installs (Downloads, Provisioning, Events) and the ones the
// install presets bring (Domains, Digital delivery, Shipping). No spec here contacts a provider.
const test = guardedAdminTest('owner-modules');

test('provisioning lists service instances, opens one and saves its tracking details', async ({ page }) => {
    await page.goto('/admin/provisioning');
    await expect(page.getByRole('heading', { name: 'Provisioning', level: 1 })).toBeVisible();
    await livewireUpdate(page, () => page.getByLabel('Filter by status').selectOption({ label: 'All statuses' }));
    await page.getByRole('link', { name: /^Details SVC-/ }).first().click();

    await expect(page.getByRole('heading', { name: 'Provider tracking', level: 2 })).toBeVisible();
    await expect(page.locator('#main').getByText('E2E Nova VPS').first()).toBeVisible();

    const reference = `e2e-ref-${Date.now().toString(36)}`;
    await page.getByLabel('External reference').fill(reference);
    await livewireUpdate(page, () => page.getByRole('button', { name: 'Save tracking' }).click());

    await page.reload();
    await expect(page.getByLabel('External reference')).toHaveValue(reference);
});

test('a provisioning server is saved with its secrets masked, inactive and never contacted', async ({ page }) => {
    const name = `E2E panel ${Date.now().toString(36)}`;

    await page.goto('/admin/provisioning/servers');
    await expect(page.getByRole('heading', { name: 'Servers', level: 1 })).toBeVisible();
    await page.getByRole('button', { name: 'Add server' }).first().click();

    const form = page.locator('#main');
    await form.getByLabel('Name', { exact: true }).fill(name);
    await form.getByLabel('Panel URL').fill('https://panel.e2e.example.test');
    await form.getByLabel('Application API key').fill('e2e-fake-server-secret-91ac');
    await form.getByLabel('Pterodactyl user id').fill('1');
    await setSwitch(form.locator('#server-active'), false);
    // "Test connection" would call the panel, so this spec never presses it.
    await form.getByRole('button', { name: 'Save', exact: true }).click();

    const row = page.getByRole('row', { name: new RegExp(name) });
    await expect(row).toBeVisible();
    await expect(page.locator('#main')).not.toContainText('e2e-fake-server-secret-91ac');

    await page.reload();
    await expect(page.locator('#main')).not.toContainText('e2e-fake-server-secret-91ac');
});

test('domains opens its registration list with the status filter', async ({ page }) => {
    await page.goto('/admin/domains');
    await expect(page.getByRole('heading', { name: 'Domain', level: 1 })).toBeVisible();
    await livewireUpdate(page, () => page.getByLabel('Filter by status').selectOption({ label: 'Expired' }));
    await expect(page.getByLabel('Filter by status').locator('option:checked')).toHaveText('Expired');
    await expect(page.locator('#main')).toContainText('No domain registrations match this status.');
});

test('a download is uploaded for a product, listed and deleted', async ({ page }) => {
    const label = `E2E file ${Date.now().toString(36)}`;

    await page.goto('/admin/digital/assets');
    await expect(page.getByRole('heading', { name: 'Downloads', level: 1 })).toBeVisible();
    await expect(page.getByRole('row', { name: /guide\.txt/ })).toBeVisible();

    await page.getByRole('button', { name: 'Add asset' }).click();
    const form = page.locator('#digital-add-form');
    await form.getByLabel('Product').selectOption({ label: 'E2E Field guide' });
    await form.getByLabel('Label').fill(label);
    await form.getByLabel('File').setInputFiles({ name: 'e2e-upload.txt', mimeType: 'text/plain', buffer: Buffer.from('uploaded by the browser test') });
    await form.getByRole('button', { name: 'Save asset' }).click();

    const row = page.getByRole('row', { name: new RegExp(label) });
    await expect(row).toBeVisible();
    await expect(row.getByText('e2e-upload.txt')).toBeVisible();

    await answerConfirm(page, true, () => row.getByRole('button', { name: 'Delete e2e-upload.txt' }).click());
    await expect(page.getByRole('row', { name: new RegExp(label) })).toHaveCount(0);
});

test('digital delivery adds codes to a pool and never shows the codes themselves', async ({ page }) => {
    const secret = `E2E-SECRET-${Date.now().toString(36).toUpperCase()}`;

    await page.goto('/admin/digital-delivery/secrets');
    await expect(page.getByRole('heading', { name: 'Digital delivery', level: 1 })).toBeVisible();
    await page.getByRole('button', { name: 'Add codes to a pool' }).click();

    const form = page.locator('#digital-secret-form');
    await form.getByLabel('Product').selectOption({ label: 'E2E Keys' });
    await form.getByLabel('Label').fill('E2E batch');
    await form.getByLabel('Codes').fill(secret);
    await form.getByRole('button', { name: 'Add to pool' }).click();

    const pools = page.getByRole('region', { name: 'Pools per product' });
    await expect(pools.getByText('E2E Keys')).toBeVisible();
    await expect(page.locator('#main')).not.toContainText(secret);
});

test('events creates an event, opens it and refuses an unknown ticket at check-in', async ({ page }) => {
    const name = `E2E festival ${Date.now().toString(36)}`;

    await page.goto('/admin/events');
    await expect(page.getByRole('heading', { name: 'Events', level: 1 })).toBeVisible();
    await page.getByRole('textbox', { name: 'Name', exact: true }).fill(name);
    await page.getByRole('textbox', { name: 'Venue' }).fill('Browser Hall');
    await page.getByRole('button', { name: 'Create event', exact: true }).click();

    // Creating an event opens it.
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Performances', level: 2 })).toBeVisible();
    await expect(page.getByText('No performances yet.')).toBeVisible();

    await page.getByLabel('Starts').first().fill('2031-06-01T20:00');
    await page.getByLabel('Capacity').fill('25');
    await page.getByRole('button', { name: 'Add performance' }).click();
    await expect(page.getByRole('row', { name: /2031-06-01 20:00/ })).toBeVisible();

    await page.goto('/admin/events');
    await expect(page.getByRole('row', { name: new RegExp(name) })).toBeVisible();

    await page.goto('/admin/events/check-in');
    await expect(page.getByRole('heading', { name: 'Ticket check-in', level: 1 })).toBeVisible();
    await page.getByLabel('Ticket code').fill('E2E-NO-SUCH-TICKET');
    await page.getByRole('button', { name: 'Check in' }).click();
    await expect(page.getByText('That ticket was not found.')).toBeVisible();
});

test('shipping opens methods, zones and returns, and a zone is added', async ({ page }) => {
    const zone = `E2E zone ${Date.now().toString(36)}`;

    await page.goto('/admin/shipping/methods');
    await expect(page.getByRole('heading', { name: 'Shipping methods', level: 1 })).toBeVisible();
    await expect(page.getByRole('row', { name: /Standard delivery/ })).toBeVisible();

    await page.goto('/admin/shipping/returns');
    await expect(page.getByRole('heading', { name: 'Returns', level: 1 })).toBeVisible();
    await expect(page.getByLabel('Filter by status')).toBeVisible();

    await page.goto('/admin/shipping/zones');
    await expect(page.getByRole('heading', { name: 'Shipping zones', level: 1 })).toBeVisible();
    await page.getByRole('button', { name: 'Add zone' }).click();
    const zoneForm = page.locator('#shipping-zone-form');
    await zoneForm.getByLabel('Name', { exact: true }).fill(zone);
    await zoneForm.getByLabel(/Countries/).fill('NL');
    await zoneForm.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByRole('row', { name: new RegExp(zone) })).toBeVisible();
});

test('a customer property is added and removed', async ({ page }) => {
    const label = `E2E property ${Date.now().toString(36)}`;

    await page.goto('/admin/customers/properties');
    await expect(page.getByRole('heading', { name: 'Customer properties', level: 1 })).toBeVisible();
    await page.getByRole('button', { name: 'Add property' }).click();
    await page.locator('#property-label').fill(label);
    await page.locator('#property-key').fill(`e2e_${Date.now().toString(36)}`);
    await page.getByRole('button', { name: 'Add property' }).last().click();

    const row = page.getByRole('row', { name: new RegExp(label) });
    await expect(row).toBeVisible();
    await answerConfirm(page, true, () => row.getByRole('button', { name: `Delete: ${label}` }).click());
    await expect(page.getByRole('row', { name: new RegExp(label) })).toHaveCount(0);
});
