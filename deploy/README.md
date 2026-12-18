# Native self-hosting

Agovena is a normal Laravel application. **Docker is optional.** Production does not require containers, Node, or Redis.

## Layout

```
/var/www/agovena application
/var/www/agovena/public web document root
MariaDB production database
php-fpm PHP 8.3 or 8.4
queue worker systemd unit in this directory
scheduler systemd timer in this directory, or the cronjob in `cron` (`schedule:run`)
```

`scripts/install/install.sh` sets all of this up on Ubuntu 22.04 and 24.04, Debian 12 and 13,
Rocky Linux 9 and AlmaLinux 9, and `scripts/install/installation.md` (agovena.com/docs/installation)
gives the same steps by hand. Both write the same configuration as the templates in this
directory, filled in for the server.

The code belongs to root. PHP-FPM, the queue worker and the scheduler run as the `agovena`
system user (stores installed before v0.1.0 often use `www-data`), which may write only:

- `storage/`
- `bootstrap/cache/`

Installed Modules and Extensions are materialized under `storage/app/packages/`. Keep
that directory persistent together with the database. Losing the package trees while
keeping the package rows leaves the application unable to load or update those packages.

Do not `chmod 777`. The web server must not own `vendor/`, `app/`, or `.env` as world-writable.

Public merchant media: `php artisan storage:link` (`public/storage` → `storage/app/public`).
Private files stay on the `local` disk (`storage/app/private`) and are never served at `/storage`.

PHP `upload_max_filesize` / `post_max_size` and Nginx `client_max_body_size` / Apache `LimitRequestBody` should agree (templates use 20M).

## Install (source checkout)

1. Install PHP-FPM, Nginx or Apache, MariaDB, Composer 2.
2. Place Agovena under `/var/www/agovena`.
3. Create a MariaDB database and user.
4. `cp .env.example .env` and set `APP_URL`, database, and `APP_KEY` (`php artisan key:generate`).
5. `composer install --no-dev --optimize-autoloader`
6. If this tree has no `public/build` (source checkout, not a release), run `npm ci && npm run build` once. **Releases should ship prebuilt assets** (see `scripts/build-release.sh`).
7. Make `storage` and `bootstrap/cache` writable by the FPM/queue user.
8. Run `php artisan migrate --force` and `php artisan agovena:setup-link` before the web server serves the site, so `/install` only opens with that one-time link. Then point Nginx/Apache at `public/` (see `nginx.conf` / `apache.conf`). Use `nginx-https.conf` for TLS. Match FPM with `php-fpm-pool.conf`.
9. Open the setup link, or run `php artisan agovena:install` instead.
10. Enable `deploy/systemd/agovena-queue.service`.
11. Enable `deploy/systemd/agovena-scheduler.timer` (or install `deploy/cron`) for `schedule:run`.
12. Terminate TLS at Nginx/Apache. Set `APP_URL=https://…`. When another reverse proxy or load balancer sits in front of Agovena, set `TRUSTED_PROXIES` in `.env` to its address or range (comma-separated). Without it, every visitor shares the proxy address, so the per-IP limits (login, registration, password reset, checkout) apply shop-wide and `https` is not detected. Never use `*`: a list with `*` trusts no proxy at all.

## Release artifacts

`scripts/build-release.sh` produces a tarball that includes `vendor/` (no-dev) and `public/build`. Merchants extracting a release should not need Node/npm merely to start Agovena.

The browser installer is **application setup** (owner, store, modules, theme). It is not a Linux provisioning panel.

## Upgrade

```
php artisan down
# replace application files; keep .env, storage/, and the database
composer install --no-dev --optimize-autoloader # source trees / if vendor changed
php artisan agovena:upgrade
php artisan up
systemctl restart agovena-queue.service
```

`agovena:upgrade` also updates installed Modules and Extensions that have a newer version or that the new Core can no longer run, and exits non-zero naming any enabled package that still cannot run (it stays enabled but is not loaded until updated). Use `--without-package-updates` to update packages separately from Admin → Modules / Extensions.

Do not `migrate:fresh`. Do not auto-migrate on HTTP requests.

Backup MariaDB + `storage/app/packages` + `storage/app/private` + `storage/app/public` + `.env` before upgrading.
If `agovena:upgrade` fails mid-way, MariaDB DDL may already be partially applied - restore from backup, fix the cause, then retry. There is no universal web “rollback” button.

Admin → Updates shows the current application version and whether schema migrations are pending. Operators still deploy release files themselves; Agovena does not self-modify application source over HTTP.

Installation and upgrade steps are on [agovena.com](https://agovena.com/docs/installation). See also [SUPPORT.md](../SUPPORT.md), and [ATTRIBUTION.md](../ATTRIBUTION.md) for remote FX/VAT data sources.

## Storefront maintenance mode

Admin → System → Maintenance mode (permission `maintenance.manage`, recent password required) closes the storefront for customers without `php artisan down`. While it is on:

- Storefront pages, cart and checkout, customer account pages and the public storefront API (`/api/*`) answer HTTP 503 with a `Retry-After` header (seconds until the optional expected end time, otherwise 600), `Cache-Control: no-store` and `X-Robots-Tag: noindex`. HTML requests get the Theme page `errors.maintenance` with the merchant message; API requests get a JSON error with code `maintenance`.
- Always reachable: `/admin/*`, staff sign-in, two-factor, password reset and logout, OAuth callbacks, `/webhooks/*` and any route whose name contains `webhook` or `callback` (including package routes), payment return and order confirmation pages, `/up`, `robots.txt`, the Livewire endpoint for Admin components, and static files. Add extra path patterns in `config/agovena.php` → `maintenance.except`.
- Signed-in staff with Admin access browse the storefront normally and see a notice bar.
- It does not end automatically at the expected end time.

The state is stored in the `settings` table (group `maintenance`), so it survives `cache:clear`, and storefront requests read it from one cache entry (also when it was never set). If it cannot be read (for example the database is down) the storefront is treated as open. The recovery route works without the Admin:

```
php artisan agovena:maintenance status
php artisan agovena:maintenance on --message="Back after the stock count" --until="2026-10-08 18:00"
php artisan agovena:maintenance off
```

`on` keeps the previous message and end time unless `--message` or `--until` is given. Every change is written to the audit log (`maintenance.enabled`, `maintenance.updated`, `maintenance.disabled`), and the command drops the cached copy before and after it runs.

Use `php artisan down` only for deploys that must stop every request, including the Admin and payment webhooks.

## Queue and Redis

Baseline: `QUEUE_CONNECTION=database` and `CACHE_STORE=database` (or `file` sessions). Payment lifecycle locks use `AGOVENA_PAYMENT_LOCK_STORE=database` by default and require the migrated `cache_locks` table. Redis is recommended for multi-node cache/queue/locks, not mandatory for a single VPS.

## Backup

Preserve: MariaDB dump, `storage/app/private`, `storage/app/public`, and `.env`.

`php artisan agovena:doctor` warns when storage looks ephemeral (`/tmp`) and when the private disk is configured to be publicly served.

## Docker

`docker-compose.prod.yml` remains an optional convenience stack. It does not auto-migrate.

Behind a TLS reverse proxy, set `TRUSTED_PROXIES` to the address the proxy reaches the `web` container from (often the Docker network gateway or its range). The `app` service passes the variable through from the deployment environment; when it is unset there, the value in `.env` applies.
