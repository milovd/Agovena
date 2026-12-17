import { test as unguarded } from '@playwright/test';
import { collectCspViolations, expect, test } from './csp-guard';
import { identity, signIn } from './admin';
import { addProductToCart, chooseEssentialCookies } from './helpers';

/**
 * Scripts run by nonce. Every spec runs under the guard in csp-guard.ts; this spec walks the
 * storefront, checkout and account pages once on its own, checks the header, and proves the
 * guard notices a blocked script. The Admin pages are covered by admin-crawl.spec.ts.
 */

const STOREFRONT = ['/', '/categories', '/categories/e2e-products', '/products/e2e-physical', '/cart', '/login', '/register', '/forgot-password'];
const ACCOUNT = ['/account', '/account/orders', '/account/invoices', '/account/security', '/account/profile', '/account/event-tickets'];

test('the policy allows scripts by nonce, not unsafe-inline, and the nonce changes per request', async ({ request }) => {
    const first = await request.get('/');
    const second = await request.get('/');
    const policy = first.headers()['content-security-policy'] ?? '';
    const scriptSrc = policy.split(';').map(part => part.trim()).find(part => part.startsWith('script-src ')) ?? '';

    expect(scriptSrc).toMatch(/^script-src 'self' 'nonce-[^']+'/);
    expect(scriptSrc).not.toContain("'unsafe-inline'");
    expect(scriptSrc).not.toContain("'unsafe-eval'");
    expect(policy).toContain("style-src 'self' 'unsafe-inline'");

    const nonceOf = (header: string) => header.match(/'nonce-([^']+)'/)?.[1];
    expect(nonceOf(second.headers()['content-security-policy'] ?? '')).not.toBe(nonceOf(policy));
});

test('storefront and checkout pages run without a policy violation', async ({ page }) => {
    for (const path of STOREFRONT) {
        await page.goto(path);
        await chooseEssentialCookies(page);
        // Alpine started: the CSP build needs no eval, so components still initialise.
        await expect.poll(() => page.evaluate(() => typeof (window as unknown as { Alpine?: unknown }).Alpine)).toBe('object');
    }

    await addProductToCart(page, 'e2e-physical');
    await page.goto('/checkout');
    await expect(page.getByTestId('checkout-stepper')).toBeVisible();
});

test('the category sort submits without an inline onchange handler', async ({ page }) => {
    await page.goto('/categories/e2e-products');
    await chooseEssentialCookies(page);

    await page.locator('#category-sort').selectOption('price_desc');

    await expect(page).toHaveURL(/[?&]sort=price_desc/);
});

test('account pages run without a policy violation', async ({ page }) => {
    await signIn(page, identity('account'));

    for (const path of ACCOUNT) {
        const response = await page.goto(path);
        expect(response?.status(), path).toBe(200);
    }
});

unguarded('the guard reports a script that runs without the nonce', async ({ context, page }) => {
    const violations = await collectCspViolations(context);
    await page.goto('/');

    await page.evaluate(() => {
        const script = document.createElement('script');
        script.textContent = 'window.__agInjected = true;';
        document.body.append(script);
    });

    await expect.poll(() => violations.length).toBeGreaterThan(0);
    expect(await page.evaluate(() => (window as unknown as { __agInjected?: boolean }).__agInjected)).toBeUndefined();
});
