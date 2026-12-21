# Browser tests

Playwright specs that run against a seeded Agovena install. CI runs them in the `browser` job.

## Projects

| Project | Specs | Workers |
| --- | --- | --- |
| `chromium-ci` | Storefront and checkout, including `layout-shift.spec.ts` (CLS on a throttled phone, limit 0.1) | 1 |
| `admin-setup` | Signs every Admin account in once and stores the sessions | parallel |
| `chromium-admin` | `admin-*.spec.ts` (depends on `admin-setup`) | 4 in CI |
| `chromium-admin-exclusive` | `admin-exclusive-*.spec.ts`, runs after `chromium-admin` | 1 test at a time |

The Admin specs change shared state (settings, orders), so CI runs them in their own step after the storefront specs. Specs that change something every other spec would notice (maintenance mode closes the storefront for everyone) are named `admin-exclusive-*.spec.ts` and run alone, after the parallel ones.

## Running the Admin specs locally

Use an install that is not your working database, because `e2e/prepare.php` creates fixtures and rotates the E2E credentials. Playwright's own web server sets `AGOVENA_CHECKOUT_PAGE_LIMIT_PER_MINUTE=120` so sequential tests from localhost do not exhaust the normal 10-page/minute guest limit. The order-attempt limit is unchanged. With `E2E_NO_SERVER=1`, set the page limit on the external server yourself before starting it (or in that test install's `.env`).

```bash
php e2e/prepare.php                         # fixtures and credentials (run again before every rerun)
E2E_NO_SERVER=1 E2E_BASE_URL=http://127.0.0.1:8156 \
  npx playwright test --project=chromium-admin --project=chromium-admin-exclusive --workers=4
```

`npm run test:e2e:admin` runs both steps. Hosts without Playwright's bundled browser can set `E2E_CHROMIUM_PATH` to a Chromium binary.

## Content-Security-Policy guard

Scripts run by per-response nonce. Every spec imports `test` from `./csp-guard` (directly, or through `adminTest` and `guardedAdminTest`), which fails a test when any page in its browser context reports a Content-Security-Policy violation: a script without the nonce, an inline `on*` handler, or a third-party origin the page did not allow. `csp.spec.ts` (project `chromium-ci`) checks the header, walks the storefront, checkout and account pages, and proves the guard reports an injected script. New specs import `test` from `./csp-guard`, never from `@playwright/test`.

## Rules for Admin specs

- Every spec file uses its own account (`adminTest('owner-...')`). The server accepts one two-factor code per secret and throttles failures, so accounts are not shared between files. Credentials live in the git-ignored `storage/framework/testing/e2e-identities.json`, never in the repository.
- No fixed waits. Use role and label selectors, `expect` auto-waiting and `livewireUpdate()` for Livewire round trips.
- Scope locators to a region or `#main` and use exact names. Specs run in parallel and one of them renames the store, so a loose pattern such as `/E2E/` on the whole page can match the sidebar brand link.
- No provider calls: specs never press "Test connection" and never enable a payment Extension.
- Specs that change global settings put them back in a `finally` block.
- Use `guardedAdminTest` instead of `adminTest` for specs that claim a page works: the test then also fails on a console error or an uncaught page error. `adminTest` stays for tests that provoke errors on purpose.
- Livewire's `wire:confirm` opens the browser's own confirm dialog. Wrap the click in `answerConfirm(page, accept, ...)`, which registers the handler first and returns the question.
- Sensitive actions ask for the password once per session. Wrap them in `confirmPasswordIfAsked`. A spec that must never pass the password gate (backup restore) uses an account that never types its real password.
- Custom checkboxes and switches sit under their label or track. Use `setSwitch(locator, on)` instead of `check()`.
- `browser.newContext()` and `request.newContext()` inside a test inherit the signed in session. Pass `storageState: { cookies: [], origins: [] }` for a visitor.
- Do not rely on flash messages that are not part of the page markup; assert the durable result (the row, the stored value after a reload).
- `admin-accessibility.spec.ts` runs axe (WCAG 2.1 A and AA) on the dashboard, orders, settings and product edit pages in light and dark mode.

## Account pages

`account-pages.spec.ts` (project `chromium-ci`) checks that every `/account` page, Core and Module views alike, has the shared pattern: a breadcrumb from the Overview, one h1 inside the header card, a way back on record pages, no horizontal scroll at 1440 and 390 px, and an empty state for a customer without records. It also walks every link of the account sidebar, so a new Module page is covered without editing the spec. The fixtures come from `e2e/prepare-account.php` (identities `account` and `account-empty`). The same spec asserts the full breadcrumb on the product configuration page.

`configure-layout.spec.ts` (project `chromium-ci`) guards the configuration and domain search layouts: option cards beside the ink summary on desktop, the total and Continue fixed to the bottom of the screen on a phone (and the last card not hidden behind it), the quantity stepper moving the total, the validation alert, a domain search bar that starts on the breadcrumb line without a panel behind it, and the invalid name state.

## What the Admin specs cover

| Spec | Pages |
| --- | --- |
| `admin-auth`, `admin-permissions` | sign in, two-factor, 403 for customers and limited staff, protected owner accounts |
| `admin-products` | products, create, edit |
| `admin-orders`, `admin-billing` | orders, order page, invoices, invoice documents, credit notes |
| `admin-customers`, `admin-packages`, `admin-settings`, `admin-pages`, `admin-accessibility` | customers, Modules, Extensions, settings, Pages editor, axe on four pages |
| `admin-system` | webhooks, API tokens, cron statistics, failed jobs, updates |
| `admin-backups` | backups: create, restore refused behind the password gate, schedule |
| `admin-exclusive-maintenance` | maintenance mode (runs alone) |
| `admin-catalog` | taxes, currencies, discounts, categories, inventory |
| `admin-access` | roles, notification templates, email log, audit log |
| `admin-support` | tickets, subscriptions, plan changes, referrals |
| `admin-appearance` | Customizer, header menu, Themes, Pages list |
| `admin-documents` | debit notes, refunds, credit note PDF, invoice design |
| `admin-modules` | provisioning, servers, domains, downloads, digital delivery, events, check-in, shipping, customer properties |
| `admin-data` | exports |
| `admin-crawl` | every GET route of the Admin: owner 200 without console errors, staff without permissions 403, visitor never sees a page |

The crawl reads `storage/framework/testing/e2e-admin-routes.json`, which `e2e/prepare-admin.php` writes from the router. A new Admin page is crawled automatically. A route whose parameter has no fixture must be named in `GAPS` in `admin-crawl.spec.ts`, with the reason.
