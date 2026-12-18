import AxeBuilder from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';
import { test } from './csp-guard';
import { identity, totpCode } from './admin';
import { chooseEssentialCookies } from './helpers';

/**
 * The sign-in pages of the Default Theme (direction A): a split card with the form and a photo panel,
 * the same login for customers and staff. Covers signing in, registering and the two-factor code
 * pasted into the six boxes, plus the accessibility of the form column.
 */

async function openSignIn(page: Page): Promise<void> {
    await page.goto('/login');
    await chooseEssentialCookies(page);
    await expect(page.getByRole('heading', { level: 1, name: 'Welcome back' })).toBeVisible();
}

async function expectNoAxeViolations(page: Page, label: string): Promise<void> {
    const results = await new AxeBuilder({ page })
        .include('.store-auth-split')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();
    expect(results.violations.map(v => `${v.id}: ${v.nodes.map(n => n.target.join(' ')).join(', ')}`), label).toEqual([]);
}

async function pasteInto(page: Page, selector: string, text: string): Promise<void> {
    await page.locator(selector).first().focus();
    await page.locator(selector).first().evaluate((element, value) => {
        const data = new DataTransfer();
        data.setData('text', value);
        element.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
    }, text);
}

test('the sign-in page shows the photo panel and its one-line title', async ({ page }) => {
    await openSignIn(page);

    const panel = page.getByRole('complementary', { name: 'About your account' });
    await expect(panel).toBeVisible();
    await expect(panel.locator('img')).toHaveAttribute('fetchpriority', 'low');
    await expect.poll(() => panel.locator('img').evaluate((img: HTMLImageElement) => img.complete && img.naturalWidth > 0)).toBe(true);

    for (const width of [1440, 1280, 1024]) {
        await page.setViewportSize({ width, height: 900 });
        const lines = await page.locator('.store-auth-panel__title').evaluate((title) => {
            const lineHeight = parseFloat(getComputedStyle(title).lineHeight);

            return Math.round(title.getBoundingClientRect().height / lineHeight);
        });
        expect(lines, `panel title lines at ${width}`).toBe(1);
    }

    // The panel sits left of the form on desktop but after it in the DOM, so the form comes first.
    const order = await page.evaluate(() => {
        const form = document.querySelector('.store-auth');
        const aside = document.querySelector('.store-auth-panel');

        return form && aside ? form.compareDocumentPosition(aside) & Node.DOCUMENT_POSITION_FOLLOWING : 0;
    });
    expect(order).toBeTruthy();
});

test('the photo loads without moving anything on a phone and on desktop', async ({ browser }) => {
    // The panel box never depends on the image: removing the image leaves every box where it was.
    // The only shift left on these pages is the body font swap (they skip the font preload on purpose,
    // see layout-shift.spec.ts), so the page stays within the project's 0.1 budget.
    for (const viewport of [{ width: 390, height: 844 }, { width: 1440, height: 900 }]) {
        for (const path of ['/login', '/register']) {
            const context = await browser.newContext({ viewport });
            const page = await context.newPage();
            await page.addInitScript(() => {
                const shifts: number[] = [];
                (window as unknown as { __shifts: number[] }).__shifts = shifts;
                new PerformanceObserver((list) => {
                    for (const entry of list.getEntries() as unknown as { value: number; hadRecentInput: boolean }[]) {
                        if (!entry.hadRecentInput) {
                            shifts.push(entry.value);
                        }
                    }
                }).observe({ type: 'layout-shift', buffered: true });
            });
            await page.goto(path, { waitUntil: 'load' });
            await page.waitForTimeout(1_000);
            const label = `${path} at ${viewport.width}`;
            const total = await page.evaluate(() => (window as unknown as { __shifts: number[] }).__shifts.reduce((sum, value) => sum + value, 0));
            expect(total, label).toBeLessThan(0.1);

            const boxes = await page.evaluate(() => {
                const rects = () => ['.store-auth-panel', '.store-auth', '.store-auth-panel__title'].map((selector) => {
                    const rect = document.querySelector(selector)?.getBoundingClientRect();

                    return rect ? [Math.round(rect.x), Math.round(rect.y), Math.round(rect.width), Math.round(rect.height)].join(',') : '';
                });
                const before = rects();
                document.querySelector('.store-auth-panel__media')?.remove();

                return { before, after: rects() };
            });
            expect(boxes.after, label).toEqual(boxes.before);
            await context.close();
        }
    }
});

test('a customer signs in; a wrong password first shows one alert above the fields', async ({ page }) => {
    const who = identity('customer-login');
    await openSignIn(page);

    await page.getByLabel('Email').fill(who.email);
    await page.getByLabel('Password', { exact: true }).fill('not-the-password-1');
    await page.getByRole('button', { name: 'Sign in' }).click();
    const alert = page.getByRole('alert').filter({ hasText: 'These credentials do not match our records.' });
    await expect(alert).toBeVisible();
    await expect(page.getByLabel('Email')).not.toHaveAttribute('aria-invalid', 'true');

    // The eye button shows the password and says so.
    const reveal = page.getByRole('button', { name: 'Show password' });
    await reveal.click();
    await expect(page.getByLabel('Password', { exact: true })).toHaveAttribute('type', 'text');
    await expect(page.getByRole('button', { name: 'Hide password' })).toHaveAttribute('aria-pressed', 'true');

    await page.getByLabel('Password', { exact: true }).fill(who.password);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await page.waitForURL(url => url.pathname.startsWith('/account'), { waitUntil: 'commit' });
    await expect(page).toHaveURL(/\/account/);
});

test('a visitor registers with the grouped contact details', async ({ page }) => {
    await page.goto('/register');
    await chooseEssentialCookies(page);
    await expect(page.getByRole('heading', { level: 1, name: 'Create your account' })).toBeVisible();

    const email = `e2e-register-${Date.now()}@example.test`;
    await page.getByLabel('Name', { exact: true }).fill('E2E Registered Customer');
    await page.getByLabel('Email', { exact: true }).fill(email);
    await page.getByLabel('Password', { exact: true }).fill('Agovena-Test-2026!');
    await page.getByLabel('Confirm password', { exact: true }).fill('Agovena-Test-2026?');
    await expect(page.locator('.store-auth__match')).toHaveText('The passwords do not match.');
    await page.getByLabel('Confirm password', { exact: true }).fill('Agovena-Test-2026!');
    await expect(page.locator('.store-auth__match')).toHaveText('Passwords match');
    await expect(page.locator('[data-rule="length"]')).toHaveAttribute('data-met', 'true');

    // Required store fields, whatever this store asks for.
    const contact = page.locator('.store-auth__section');
    if (await contact.count()) {
        const sample: Record<string, string> = { tel: '+32470123456', email: 'contact@example.test', number: '1', date: '2026-01-01' };
        for (const field of await contact.locator('input[required]:not([type="checkbox"]), textarea[required]').all()) {
            await field.fill(sample[(await field.getAttribute('type')) ?? ''] ?? 'E2E 1');
        }
        for (const select of await contact.locator('select[required]').all()) {
            await select.selectOption({ index: 1 });
        }
        for (const box of await contact.locator('input[type="checkbox"][required]').all()) {
            await box.check();
        }
    }

    await page.getByRole('button', { name: 'Create account' }).click();
    await page.waitForURL(url => url.pathname.startsWith('/account'), { waitUntil: 'commit' });
    await expect(page).toHaveURL(/\/account/);
});

test('two-factor: a wrong code marks the boxes, a pasted code fills all six and signs in on its own', async ({ page }) => {
    const who = identity('customer-2fa');
    await openSignIn(page);
    await page.getByLabel('Email').fill(who.email);
    await page.getByLabel('Password', { exact: true }).fill(who.password);
    await page.getByRole('button', { name: 'Sign in' }).click();

    const group = page.getByRole('group', { name: 'Authentication code' });
    await expect(group).toBeVisible();
    const boxes = group.getByRole('textbox');
    await expect(boxes).toHaveCount(6);
    await expect(boxes.first()).toHaveAttribute('autocomplete', 'one-time-code');
    await expect(boxes.first()).toHaveAttribute('inputmode', 'numeric');
    await expect(page.getByRole('button', { name: 'Use a recovery code instead' })).toBeVisible();
    await expectNoAxeViolations(page, 'two-factor light');
    await page.evaluate(() => localStorage.setItem('agovena.theme', 'dark'));
    await page.reload();
    await expect(boxes).toHaveCount(6);
    await expectNoAxeViolations(page, 'two-factor dark');

    // Typing advances box by box; Backspace in an empty box goes back.
    await boxes.first().click();
    await page.keyboard.type('12');
    await expect(boxes.nth(2)).toBeFocused();
    await page.keyboard.press('Backspace');
    await expect(boxes.nth(1)).toBeFocused();
    await expect(boxes.nth(1)).toHaveValue('');

    // A code from a step the server never accepts: refused, every box marked, focus back on the first.
    const wrong = totpCode(who.secret ?? '', 5);
    await page.keyboard.type(wrong.slice(1));
    await expect(page.getByRole('alert').filter({ hasText: 'That code is invalid.' })).toBeVisible();
    await expect(boxes.first()).toBeFocused();
    await expect(boxes.nth(3)).toHaveAttribute('aria-invalid', 'true');

    // Pasting "123 456" in any box fills all six and sends the form without a click.
    const code = totpCode(who.secret ?? '');
    await pasteInto(page, '[data-otp-digit]:nth-child(4)', `${code.slice(0, 3)} ${code.slice(3)}`);
    await page.waitForURL(url => !url.pathname.startsWith('/login'), { waitUntil: 'commit', timeout: 15_000 });
    await expect(page).toHaveURL(/\/account/);
});

test('axe finds nothing in the sign-in, register and password forms, light and dark', async ({ page }) => {
    for (const theme of ['light', 'dark']) {
        await page.addInitScript((mode) => localStorage.setItem('agovena.theme', mode), theme);
        for (const path of ['/login', '/register', '/forgot-password', '/reset-password/e2e-token?email=e2e%40example.test']) {
            await page.goto(path);
            await chooseEssentialCookies(page);
            await expectNoAxeViolations(page, `${theme} ${path}`);
        }
    }
});
