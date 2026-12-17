import { expect } from '@playwright/test';
import { test } from './csp-guard';
import { addProductToCart, continueCheckout, fillCheckoutDetails } from './helpers';

test('physical checkout walks details delivery and payment', async ({ page }) => {
    await addProductToCart(page, 'e2e-physical');
    await page.goto('/checkout');

    await expect(page.getByText('Delivery', { exact: true }).first()).toBeVisible();
    await fillCheckoutDetails(page);
    await continueCheckout(page);

    await expect(page.getByRole('heading', { name: 'Shipping address' })).toBeVisible();
    await expect(page.getByRole('radio').first()).toBeVisible();
    await page.getByRole('radio').first().check();
    await continueCheckout(page);

    await expect(page.getByRole('heading', { name: 'Payment' })).toBeVisible();
    await expect(page.locator('.store-summary-line')).toHaveCount(1);
});
