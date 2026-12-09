# Browser tests

Playwright specs that run against a seeded Agovena install. CI runs them in the `browser` job.

## Projects

| Project | Specs | Workers |
| --- | --- | --- |
| `chromium-ci` | Storefront and checkout | 1 |
| `admin-setup` | Signs every Admin account in once and stores the sessions | parallel |
| `chromium-admin` | `admin-*.spec.ts` (depends on `admin-setup`) | 4 in CI |

The Admin specs change shared state (settings, orders), so CI runs them in their own step after the storefront specs.

## Running the Admin specs locally

Use an install that is not your working database, because `e2e/prepare.php` creates fixtures and rotates the E2E credentials.

```bash
php e2e/prepare.php                         # fixtures and credentials (run again before every rerun)
E2E_NO_SERVER=1 E2E_BASE_URL=http://127.0.0.1:8156 \
  npx playwright test --project=chromium-admin --workers=4
```

`npm run test:e2e:admin` runs both steps. Hosts without Playwright's bundled browser can set `E2E_CHROMIUM_PATH` to a Chromium binary.

## Rules for Admin specs

- Every spec file uses its own account (`adminTest('owner-...')`). The server accepts one two-factor code per secret and throttles failures, so accounts are not shared between files. Credentials live in the git-ignored `storage/framework/testing/e2e-identities.json`, never in the repository.
- No fixed waits. Use role and label selectors, `expect` auto-waiting and `livewireUpdate()` for Livewire round trips.
- Scope locators to a region or `#main` and use exact names. Specs run in parallel and one of them renames the store, so a loose pattern such as `/E2E/` on the whole page can match the sidebar brand link.
- No provider calls: specs never press "Test connection" and never enable a payment Extension.
- Specs that change global settings put them back in a `finally` block.
- `admin-accessibility.spec.ts` runs axe (WCAG 2.1 A and AA) on the dashboard, orders, settings and product edit pages in light and dark mode.
