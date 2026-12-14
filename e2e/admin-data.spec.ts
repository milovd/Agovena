import { readFile } from 'node:fs/promises';
import { expect } from '@playwright/test';
import { guardedAdminTest, livewireUpdate } from './admin';

const test = guardedAdminTest('owner-data');

test('exports download customers as CSV without credential columns', async ({ page }) => {
    await page.goto('/admin/exports');
    await expect(page.getByRole('heading', { name: 'Exports', level: 1 })).toBeVisible();

    await livewireUpdate(page, () => page.getByLabel('Data', { exact: true }).selectOption({ label: 'Customers' }));
    await page.getByLabel('Format').selectOption({ label: 'CSV (Excel, UTF-8)' });
    // The export lists the columns it will contain before anything is downloaded.
    await expect(page.locator('#main')).toContainText('email');

    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', { name: 'Download export' }).click(),
    ]);
    expect(download.suggestedFilename()).toMatch(/^agovena-customers-\d{4}-\d{2}-\d{2}\.csv$/);

    const header = (await readFile(await download.path(), 'utf8')).replace(/^\uFEFF/, '').split(/\r?\n/)[0];
    expect(header).toContain('email');
    expect(header).not.toMatch(/password|secret|token|two_factor/i);
});

test('exports download orders as JSON and respect the date range', async ({ page }) => {
    await page.goto('/admin/exports');
    await livewireUpdate(page, () => page.getByLabel('Data', { exact: true }).selectOption({ label: 'Orders' }));
    await page.getByLabel('Format').selectOption({ label: 'JSON' });

    const [all] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', { name: 'Download export' }).click(),
    ]);
    expect(all.suggestedFilename()).toMatch(/^agovena-orders-.*\.json$/);
    const everything = JSON.parse(await readFile(await all.path(), 'utf8')) as unknown;
    const rows = Array.isArray(everything) ? everything : ((everything as { data?: unknown[] }).data ?? []);
    expect(rows.length).toBeGreaterThan(0);

    // A range in the far past matches no order.
    await page.getByLabel('Created from').fill('2001-01-01');
    await page.getByLabel('Created up to and including').fill('2001-01-02');
    const [empty] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', { name: 'Download export' }).click(),
    ]);
    const none = JSON.parse(await readFile(await empty.path(), 'utf8')) as unknown;
    const noneRows = Array.isArray(none) ? none : ((none as { data?: unknown[] }).data ?? []);
    expect(noneRows).toHaveLength(0);
});
