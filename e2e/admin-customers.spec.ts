import { expect } from '@playwright/test';
import { adminTest, livewireUpdate } from './admin';

const test = adminTest('owner-customers');

test('the customer list shows the first page and pages forward and back', async ({ page }) => {
    await page.goto('/admin/customers');
    await expect(page.getByRole('heading', { name: 'Customers', level: 1 })).toBeVisible();

    const pagination = page.getByRole('navigation', { name: 'Pagination' });
    await expect(pagination.getByText(/Showing 1–20 of \d+/)).toBeVisible();
    await expect(page.getByRole('region', { name: 'Customers' }).getByRole('row')).toHaveCount(21);

    await livewireUpdate(page, () => pagination.getByRole('button', { name: 'Go to page 2' }).click());
    await expect(pagination.getByText(/Showing 21–\d+ of \d+/)).toBeVisible();
    await expect(page.getByRole('region', { name: 'Customers' }).getByRole('row').nth(1)).toBeVisible();

    await livewireUpdate(page, () => pagination.getByRole('button', { name: 'Go to page 1' }).click());
    await expect(pagination.getByText(/Showing 1–20 of \d+/)).toBeVisible();
});

test('searching narrows the customer list and a search without a match offers to clear the filter', async ({ page }) => {
    await page.goto('/admin/customers');
    const list = page.getByRole('region', { name: 'Customers' });

    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search' }).fill('e2e-listing-07@example.test'));
    await expect(list.getByRole('link', { name: 'Listing Customer 07', exact: true })).toBeVisible();
    await expect(list.getByRole('link', { name: 'Listing Customer 08', exact: true })).toHaveCount(0);
    await expect(list.getByRole('row')).toHaveCount(2);

    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search' }).fill('no-such-customer-anywhere'));
    await expect(page.getByText('No matching customers')).toBeVisible();

    await livewireUpdate(page, () => page.getByRole('button', { name: 'Clear filter' }).click());
    await expect(page.getByRole('region', { name: 'Customers' }).getByRole('link', { name: /Listing Customer/ }).first()).toBeVisible();
    await expect(page.getByRole('searchbox', { name: 'Search' })).toHaveValue('');
});

test('the status filter separates active customers from anonymized ones', async ({ page }) => {
    await page.goto('/admin/customers');

    await livewireUpdate(page, () => page.getByRole('searchbox', { name: 'Search' }).fill('e2e-listing-1'));
    await livewireUpdate(page, () => page.getByLabel('Status').selectOption({ label: 'Active' }));
    await expect(page.getByRole('region', { name: 'Customers' }).getByRole('link', { name: 'Listing Customer 10', exact: true })).toBeVisible();

    await livewireUpdate(page, () => page.getByLabel('Status').selectOption({ label: 'Anonymized' }));
    await expect(page.getByRole('region', { name: 'Customers' })).toHaveCount(0);
    await expect(page.getByRole('status').filter({ hasText: /No matching customers/ })).toBeVisible();
});
