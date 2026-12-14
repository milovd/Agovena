import { expect } from '@playwright/test';
import { guardedAdminTest } from './admin';

// The Getting started checklist on the dashboard: the whole row is one link to the specific place.
// Nothing here changes data, so the checklist keeps its state for the other specs.
const test = guardedAdminTest('owner-onboarding');

async function openChecklist(page: import('@playwright/test').Page) {
    await page.goto('/admin');
    const toggle = page.locator('.ag-checklist__toggle');
    await expect(toggle).toBeVisible();
    if ((await toggle.getAttribute('aria-expanded')) !== 'true') {
        await toggle.click();
    }
    await expect(page.locator('.ag-checklist__item').first()).toBeVisible();
}

test('clicking anywhere on the payment row opens the payment Extensions', async ({ page }) => {
    await openChecklist(page);

    // A real mouse click on the description, which is plain text outside the link: the stretched link covers
    // the row, so the click still follows it (Locator.click would refuse because the link intercepts it).
    const row = page.locator('.ag-checklist__item').filter({ has: page.getByRole('link', { name: /payment/i }) });
    const box = await row.locator('.ag-checklist__description').boundingBox();
    expect(box).not.toBeNull();
    await page.mouse.click(box!.x + box!.width / 2, box!.y + box!.height / 2);

    await expect(page).toHaveURL(/\/admin\/extensions\?.*category=payment_gateway/);
    await expect(page.getByRole('heading', { name: 'Extensions', level: 1 })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Payments' })).toHaveAttribute('aria-pressed', 'true');
});

test('a row is reached and followed with the keyboard and the link is named by the step', async ({ page }) => {
    await openChecklist(page);

    const mail = page.locator('#getting-started-items').getByRole('link', { name: /from-address/i });
    await expect(mail).toHaveCount(1);
    await mail.focus();
    await expect(mail).toBeFocused();
    await page.keyboard.press('Enter');

    await expect(page).toHaveURL(/\/admin\/settings\?tab=mail.*#setting-from_address$/);
    await expect(page.locator('#setting-from_address')).toBeVisible();
});

test('a finished step stays a link back to its setting', async ({ page }) => {
    await openChecklist(page);

    const items = page.locator('.ag-checklist__item--done');
    const done = await items.count();
    test.skip(done === 0, 'no step is finished on this install');

    const link = items.first().getByRole('link');
    await expect(link).toHaveAttribute('href', /\/admin\//);
    await expect(link).toContainText('Done');
    await link.click();
    await expect(page).not.toHaveURL(/\/admin\/?$/);
});
