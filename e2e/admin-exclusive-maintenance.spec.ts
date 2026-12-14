import { expect } from '@playwright/test';
import { answerConfirm, guardedAdminTest } from './admin';

// Maintenance mode closes the storefront for everyone, so this spec runs alone, after the parallel Admin specs.
const test = guardedAdminTest('owner-maintenance');

test('maintenance mode asks first, closes the storefront with the message and opens it again', async ({ page, browser, baseURL }) => {
    const message = `Back soon (E2E ${Date.now().toString(36)})`;

    await page.goto('/admin/maintenance');
    await expect(page.getByRole('heading', { name: 'Maintenance mode', level: 1 })).toBeVisible();
    await expect(page.getByText('Storefront open', { exact: true })).toBeVisible();

    try {
        await page.getByLabel('Message for customers').fill(message);

        // Declining the question changes nothing.
        const declined = await answerConfirm(page, false, () => page.getByRole('button', { name: 'Turn on maintenance mode' }).click());
        expect(declined).toBe('Close the storefront for customers now?');
        await expect(page.getByRole('button', { name: 'Turn on maintenance mode' })).toBeVisible();

        await answerConfirm(page, true, () => page.getByRole('button', { name: 'Turn on maintenance mode' }).click());
        await expect(page.getByText('Maintenance mode is on.')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Turn off maintenance mode' })).toBeVisible();

        // A visitor gets the maintenance page with the message, while staff keep the Admin. A context made
        // from the test's browser inherits the signed-in session, so the visitor starts from an empty one.
        const visitor = await browser.newContext({ baseURL, storageState: { cookies: [], origins: [] } });
        try {
            const closed = await visitor.request.get('/');
                        expect(closed.status()).toBe(503);
            expect(await closed.text()).toContain(message);
        } finally {
            await visitor.close();
        }
        await page.goto('/admin');
        await expect(page.getByRole('heading', { name: 'Dashboard', level: 1 })).toBeVisible();
    } finally {
        await page.goto('/admin/maintenance');
        const off = page.getByRole('button', { name: 'Turn off maintenance mode' });
        if (await off.count()) {
            await off.click();
        }
        await expect(page.getByRole('button', { name: 'Turn on maintenance mode' })).toBeVisible();
    }

    const open = await page.request.get('/');
    expect(open.status()).toBe(200);
});
