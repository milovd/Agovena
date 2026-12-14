import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, request as playwrightRequest } from '@playwright/test';
import { adminTest, guardedAdminTest } from './admin';

/**
 * Route crawl. `e2e/prepare-admin.php` writes every GET route of the Admin, with a concrete URL where the route
 * takes parameters. A page added to the Admin later is therefore crawled without anyone listing it here.
 *
 *  - The owner opens every route: 200, no console error, and the page stays inside the Admin.
 *  - Staff with a role that holds no permission get 403 on every route (the Admin sign in route leaves the Admin).
 *  - A visitor without a session never sees a page.
 */
interface AdminRoute {
    name: string | null;
    uri: string;
    url: string | null;
}

const routes = JSON.parse(
    readFileSync(resolve(dirname(fileURLToPath(import.meta.url)), '../storage/framework/testing/e2e-admin-routes.json'), 'utf8'),
) as AdminRoute[];

/** Routes the fixtures cannot reach, with the reason. Each one still has Pest feature tests. */
const GAPS: Record<string, string> = {
    'admin.shipping.returns.show': 'A return request is created by a customer from an order that was shipped; no fixture does that.',
    'admin.ticket-attachments.download': 'A ticket attachment is uploaded with a customer reply; no fixture holds a file.',
};

const SIGN_IN_ROUTE = 'admin.login';

const reachable = routes.filter(route => route.url !== null);

const test = guardedAdminTest('owner-crawl');
const staffTest = adminTest('staff-empty');

// One test per route, spread over the workers.
test.describe.configure({ mode: 'parallel' });

test('every Admin route has a fixture or a named gap', () => {
    const unmapped = routes.filter(route => route.url === null).map(route => route.name ?? route.uri);

    expect(unmapped.sort()).toEqual(Object.keys(GAPS).sort());
    expect(routes.length).toBeGreaterThan(70);
});

for (const route of reachable) {
    test(`owner opens ${route.uri}`, async ({ page }) => {
        const url = route.url as string;

        // Files, PDFs and exports answer through the request API. Pages are opened in the browser.
        const response = await page.request.get(url);
        expect(response.status(), `${url} answered ${response.status()}`).toBe(200);
        expect(new URL(response.url()).pathname, 'The owner stays inside the Admin').toMatch(/^\/admin(\/|$)/);

        if ((response.headers()['content-type'] ?? '').includes('text/html')) {
            const navigation = await page.goto(url);
            expect(navigation?.status()).toBe(200);
            // Print views are stand-alone documents, without the Admin layout.
            if (!route.uri.endsWith('/print')) {
                await expect(page.getByRole('main')).toBeVisible();
                await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
            }
            await page.waitForLoadState('networkidle');
        }
    });
}

// One test for all routes: nothing here needs a browser page, so it costs a few seconds instead of one test each.
staffTest('staff without permissions is refused every Admin route', async ({ page }) => {
    for (const route of reachable) {
        const response = await page.request.get(route.url as string);

        if (route.name === SIGN_IN_ROUTE) {
            expect.soft(new URL(response.url()).pathname, 'The Admin sign in route sends signed in staff on').not.toMatch(/^\/admin\/login/);
            continue;
        }

        expect.soft(response.status(), `${route.url} answered ${response.status()}`).toBe(403);
        expect.soft(await response.text(), `${route.url}: the refusal must not carry the Admin layout`).not.toContain('admin-content');
    }
});

test('a visitor without a session reaches no Admin page', async ({ baseURL }) => {
    // A context made inside a test inherits the signed in session of the test, so the visitor starts empty.
    const visitor = await playwrightRequest.newContext({ baseURL, storageState: { cookies: [], origins: [] } });
    try {
        for (const route of reachable) {
            const response = await visitor.get(route.url as string, { maxRedirects: 0 });
            const location = response.headers()['location'] ?? '';

            expect(
                [302, 301, 401, 403, 404],
                `${route.url} answered ${response.status()} to a visitor`,
            ).toContain(response.status());
            if (response.status() === 302 || response.status() === 301) {
                expect(location, `${route.url} sends a visitor to`).not.toMatch(/\/admin(\/(?!login)|$)/);
            }
        }
    } finally {
        await visitor.dispose();
    }
});
