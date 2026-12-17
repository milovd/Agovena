import { expect, type Page } from '@playwright/test';
import { test } from './csp-guard';
import { identity, signIn } from './admin';

/**
 * Every /account page, Core and Module views alike, follows one page pattern: a breadcrumb trail that
 * starts at the Overview, then a header card with the one h1. Detail pages also offer a way back.
 *
 * The pages come from two sources so the spec does not drift: a fixed list (list pages and the pages
 * that need no record) and every link the account sidebar offers, which is where a new Module page
 * shows up first. Detail pages are reached through the links of their list page.
 */

const LIST_PAGES = [
    '/account/orders',
    '/account/invoices',
    '/account/returns',
    '/account/subscriptions',
    '/account/services',
    '/account/downloads',
    '/account/digital-secrets',
    '/account/domains',
    '/account/event-tickets',
    '/account/tickets',
    '/account/tickets/create',
    '/account/credits',
    '/account/referrals',
    '/account/notifications',
    '/account/settings/notifications',
    '/account/profile',
    '/account/addresses',
    '/account/security',
];

/** list page, then the pattern of the first record link that page shows */
const DETAIL_PAGES: Array<[string, RegExp]> = [
    ['/account/orders', /^\/account\/orders\/[^/]+$/],
    ['/account/invoices', /^\/account\/invoices\/[^/]+$/],
    ['/account/invoices', /^\/account\/credit-notes\/[^/]+$/],
    ['/account/subscriptions', /^\/account\/subscriptions\/[^/]+$/],
    ['/account/services', /^\/account\/services\/[^/]+$/],
    ['/account/domains', /^\/account\/domains\/[^/]+$/],
    ['/account/event-tickets', /^\/account\/event-tickets\/[^/]+$/],
    ['/account/tickets', /^\/account\/tickets\/(?!create$)[^/]+$/],
    ['/account/returns', /^\/account\/returns\/create\/[^/]+$/],
];

async function expectPagePattern(page: Page, path: string, detail: boolean): Promise<void> {
    const response = await page.goto(path);
    expect(response?.status(), `${path} should open`).toBe(200);

    const main = page.locator('.store-account__main');
    const trail = main.locator('nav.store-account-breadcrumbs');
    await expect(trail, `${path} has a breadcrumb`).toHaveCount(1);

    // The trail starts at the Overview and ends at the current page.
    const items = trail.locator('a, span:not([aria-hidden])');
    const count = await items.count();
    expect(count, `${path} trail length`).toBeGreaterThanOrEqual(path === '/account' ? 1 : 2);
    if (path !== '/account') {
        await expect(items.first(), `${path} trail starts at the Overview`).toHaveAttribute('href', /^(https?:\/\/[^/]+)?\/account$/);
    }
    await expect(trail.locator('[aria-current="page"]'), `${path} marks the current page`).toHaveCount(1);

    // One h1, inside the header card (the Overview keeps its welcome card).
    await expect(main.locator('h1'), `${path} has exactly one h1`).toHaveCount(1);
    const card = path === '/account'
        ? main.locator('.store-account-dashboard__welcome')
        : main.locator('header.store-support-hero');
    await expect(card, `${path} has the header card`).toHaveCount(1);
    await expect(card.locator('h1'), `${path} h1 sits in the header card`).toHaveCount(1);

    // The old plain header must not come back next to the card.
    await expect(main.locator('.store-account-panel__header'), `${path} has no second header`).toHaveCount(0);

    // Detail pages offer a way back to their parent.
    if (detail) {
        expect(count, `${path} detail trail length`).toBeGreaterThanOrEqual(3);
        await expect(main.locator('a.store-account-back'), `${path} has a back link`).toHaveCount(1);
    }

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, `${path} has no horizontal scroll`).toBeLessThanOrEqual(1);

    // A missing translation renders as its raw key ("domains::status.active"): never on a customer page.
    const text = (await main.innerText()).replace(/\s+/g, ' ');
    expect(text.match(/\b[a-z][a-z-]*::[a-z_]+\.[\w.]+/i), `${path} shows a raw translation key`).toBeNull();
}

/**
 * List pages share the entry card: the record on the left, the amount, date or action on the right, side by side
 * at every width. A value that drops under the title for longer amounts is the jump this guards against.
 */
const ENTRY_PAGES = [
    '/account/invoices',
    '/account/subscriptions',
    '/account/services',
    '/account/domains',
    '/account/downloads',
    '/account/digital-secrets',
    '/account/event-tickets',
    '/account/tickets',
    '/account/credits',
];

async function expectEntryCards(page: Page, path: string): Promise<void> {
    await page.goto(path);
    const entries = page.locator('.store-account__main .store-account-entry');
    const count = await entries.count();
    expect(count, `${path} lists its records as entry cards`).toBeGreaterThan(0);
    await expect(page.locator('.store-account__main .store-order-items__row'), `${path} has no bare row list`).toHaveCount(0);

    const rights: number[] = [];
    for (let index = 0; index < count; index++) {
        const entry = entries.nth(index);
        const body = await entry.locator('.store-account-entry__body').boundingBox();
        const end = await entry.locator('.store-account-entry__end').boundingBox();
        const card = await entry.boundingBox();
        if (!body || !card) {
            continue;
        }
        if (end) {
            expect(end.x, `${path} entry ${index}: the end column sits beside the body`).toBeGreaterThanOrEqual(body.x + body.width - 1);
            expect(end.y, `${path} entry ${index}: the end column does not drop under the body`).toBeLessThan(body.y + body.height);
            rights.push(Math.round(end.x + end.width));
        }
    }
    // Every end column of one list ends at the same edge.
    expect(new Set(rights).size, `${path} end columns share one right edge`).toBeLessThanOrEqual(1);
}

async function firstRecordPath(page: Page, listPath: string, pattern: RegExp): Promise<string | null> {
    await page.goto(listPath);
    const hrefs = await page.locator('.store-account__main a[href]').evaluateAll(
        anchors => anchors.map(anchor => (anchor as HTMLAnchorElement).pathname),
    );

    return hrefs.find(href => pattern.test(href)) ?? null;
}

for (const [label, viewport] of [['desktop', { width: 1440, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`account pages follow one pattern (${label})`, () => {
        test.describe.configure({ mode: 'serial' });
        let page: Page;

        test.beforeAll(async ({ browser }) => {
            const context = await browser.newContext({ viewport });
            page = await context.newPage();
            await signIn(page, identity('account'));
        });

        test.afterAll(async () => {
            await page.context().close();
        });

        test('the overview has a breadcrumb and its welcome card', async () => {
            await expectPagePattern(page, '/account', false);
        });

        for (const path of LIST_PAGES) {
            test(`${path} has a breadcrumb and a header card`, async () => {
                await expectPagePattern(page, path, path === '/account/tickets/create');
            });
        }

        for (const [listPath, pattern] of DETAIL_PAGES) {
            test(`the record page behind ${listPath} (${pattern.source.replace(/[^a-z-]+/g, " ").trim()}) has a breadcrumb, a back link and a header card`, async () => {
                const record = await firstRecordPath(page, listPath, pattern);
                expect(record, `${listPath} lists a record to open`).not.toBeNull();
                await expectPagePattern(page, record as string, true);
            });
        }

        for (const path of ENTRY_PAGES) {
            test(`${path} uses the shared entry card with a fixed end column`, async () => {
                await expectEntryCards(page, path);
            });
        }

        test('every page the sidebar offers follows the pattern too', async () => {
            await page.goto('/account');
            const links = await page.locator('.store-account__nav a[href]').evaluateAll(
                anchors => [...new Set(anchors.map(anchor => (anchor as HTMLAnchorElement).pathname))],
            );
            expect(links.length).toBeGreaterThan(8);

            const known = new Set(['/account', ...LIST_PAGES]);
            for (const link of links.filter(link => link.startsWith('/account') && !known.has(link))) {
                await expectPagePattern(page, link, false);
            }
        });
    });
}

test.describe('empty accounts keep the pattern', () => {
    test.describe.configure({ mode: 'serial' });
    let page: Page;

    test.beforeAll(async ({ browser }) => {
        const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        page = await context.newPage();
        await signIn(page, identity('account-empty'));
    });

    test.afterAll(async () => {
        await page.context().close();
    });

    for (const path of ['/account', ...LIST_PAGES]) {
        test(`${path} shows its breadcrumb and header card without any record`, async () => {
            await expectPagePattern(page, path, path === '/account/tickets/create');
        });
    }

    test('list pages without records show an empty state instead of a bare line', async () => {
        for (const path of ['/account/orders', '/account/invoices', '/account/downloads', '/account/digital-secrets', '/account/domains', '/account/event-tickets', '/account/services', '/account/subscriptions', '/account/tickets']) {
            await page.goto(path);
            await expect(page.locator('.store-account__main .ag-empty'), `${path} has an empty state`).toHaveCount(1);
        }
    });
});

test('the product configuration breadcrumb is the full trail', async ({ page }) => {
    await page.goto('/products/e2e-vps/configure');
    const trail = page.locator('nav.store-breadcrumbs');
    await expect(trail).toHaveCount(1);
    await expect(trail.locator('a, span:not([aria-hidden])')).toHaveText([
        'Home',
        'E2E Departments',
        'E2E Hosting',
        'E2E Nova VPS',
        'Configure',
    ]);
    await expect(trail.locator('[aria-current="page"]')).toHaveText('Configure');

    // The same steps lead the product page, which only ends at the product.
    await page.goto('/products/e2e-vps');
    await expect(page.locator('nav.store-breadcrumbs').locator('a, span:not([aria-hidden])')).toHaveText([
        'Home',
        'E2E Departments',
        'E2E Hosting',
        'E2E Nova VPS',
    ]);
});
