import { expect } from '@playwright/test';
import { test } from './csp-guard';
import { adminTest, identity, signIn, totpCode } from './admin';
import { chooseEssentialCookies } from './helpers';

test('an owner signs in with password and two-factor code and signs out again', async ({ page }) => {
    await signIn(page, identity('owner-auth'));

    await expect(page).toHaveURL(/\/admin\/?$/);
    await expect(page.getByRole('heading', { name: 'Dashboard', level: 1 })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Account menu' })).toContainText('E2E Owner Auth');

    await page.getByRole('button', { name: 'Account menu' }).click();
    await page.getByRole('menuitem', { name: 'Sign out' }).click();
    await page.waitForURL(url => !url.pathname.startsWith('/admin'));

    await page.goto('/admin');
    await expect(page).toHaveURL(/\/login/);
    await expect(page.getByRole('button', { name: 'Sign in' })).toBeVisible();
});

test('a wrong two-factor code is refused and keeps the Admin closed', async ({ page }) => {
    const who = identity('owner-auth');
    await page.goto('/login');
    await chooseEssentialCookies(page);
    await page.getByLabel('Email').fill(who.email);
    await page.getByLabel('Password').fill(who.password);
    await page.getByRole('button', { name: 'Sign in' }).click();

    // A code from a step the server does not accept (more than one step away) is never valid.
    await page.getByLabel('Authentication code').fill(totpCode(who.secret ?? '', 5));
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page.getByText('That code is invalid.')).toBeVisible();

    await page.goto('/admin');
    await expect(page).not.toHaveURL(/\/admin\/?$/);
});

test('a visitor without a session is sent to the sign in page', async ({ page }) => {
    for (const path of ['/admin', '/admin/orders', '/admin/settings']) {
        await page.goto(path);
        await expect(page).toHaveURL(/\/login/);
    }
});

test('a customer account without Admin permissions gets 403 on protected pages', async ({ page }) => {
    await signIn(page, identity('member'));

    for (const path of ['/admin', '/admin/orders', '/admin/products', '/admin/customers', '/admin/settings', '/admin/roles']) {
        const response = await page.goto(path);
        expect(response?.status(), path).toBe(403);
    }
});

const staff = adminTest('staff-viewer');

staff('staff with one permission reaches that page and gets 403 on the others', async ({ page }) => {
    const allowed = await page.goto('/admin/customers');
    expect(allowed?.status()).toBe(200);
    await expect(page.getByRole('heading', { name: 'Customers', level: 1 })).toBeVisible();

    for (const path of ['/admin/orders', '/admin/products/create', '/admin/settings', '/admin/roles', '/admin/modules', '/admin/appearance/pages']) {
        const response = await page.goto(path);
        expect(response?.status(), path).toBe(403);
    }
});

staff('staff without the manage permission cannot reach the money and settings actions', async ({ page }) => {
    for (const path of ['/admin/invoices', '/admin/api-tokens', '/admin/backups']) {
        const response = await page.goto(path);
        expect(response?.status(), path).toBe(403);
    }
});
