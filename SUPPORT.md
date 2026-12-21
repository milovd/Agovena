# Support matrix (v0.1.0)

Statuses:

- **VALIDATED** - exercised in this project's CI or an explicit release rehearsal
- **PRODUCTION-READY** - first-party Extension marked `production_ready: true` for its documented scope
- **EXPECTED COMPATIBLE** - should work from dependency/runtime similarity; not separately proven
- **UNVERIFIED** - not proven; do not assume production readiness

## Supported operating systems

A system is supported when the install matrix (`.github/workflows/install-matrix.yml`, see `RELEASING.md`) is green for it: `scripts/install/install.sh` (non-interactively twice, and once per system in a terminal through the setup link and the web installer up to `/admin`) and every command of the manual guide `scripts/install/installation.md`, each with Nginx and with Apache, on x86_64. After each installation the matrix checks HTTP 200 on the storefront and `/admin/login`, `agovena:doctor` without a failure, a job processed by the running queue worker, the scheduler timer, that `.env` and Composer files are not served, the file ownership, and that no password reaches the install log, the process list or the arguments of any command the installer or the guide starts. The installer refuses every system that is not in this table.

| System | PHP | MariaDB | How the matrix runs it | Status |
|--------|-----|---------|------------------------|--------|
| Ubuntu 24.04 | 8.3 (Ubuntu) | 10.11 (Ubuntu) | runner VM and systemd container | VALIDATED |
| Ubuntu 22.04 | 8.3 (PPA `ondrej/php`) | 11.4 (MariaDB repository) | systemd container | VALIDATED |
| Debian 13 | 8.4 (Debian) | 11.8 (Debian) | systemd container | VALIDATED |
| Debian 12 | 8.3 (packages.sury.org) | 10.11 (Debian) | systemd container | VALIDATED |
| Rocky Linux 9 | 8.3 (AppStream module `php:8.3`) | 10.11 (AppStream module `mariadb:10.11`) | systemd container and QEMU VM with SELinux enforcing | VALIDATED |
| AlmaLinux 9 | 8.3 (AppStream module `php:8.3`) | 10.11 (AppStream module `mariadb:10.11`) | systemd container and QEMU VM with SELinux enforcing | VALIDATED |
| Ubuntu 26.04, Rocky Linux 10, AlmaLinux 10, RHEL, CentOS Stream, Fedora | | | not in the matrix | UNVERIFIED (installer refuses) |
| arm64 | | | not in the matrix | UNVERIFIED |

What the matrix does not prove: a real Let's Encrypt certificate (needs a public DNS name; the HTTPS step is not run), a reboot of the installed server, and updates of an installed store (the `upgrade` job of CI covers the update path). Containers run without SELinux, which is why Rocky Linux and AlmaLinux also run in a VM.

## Application runtime

| Item | Status |
|------|--------|
| PHP 8.3 (CI Pest) | VALIDATED |
| PHP 8.4 (CI Pest) | VALIDATED |
| MariaDB 11.4 (CI Feature / Upgrade / Concurrency) | VALIDATED |
| SQLite (local/dev + default CI) | VALIDATED for non-production |
| Nginx and Apache with PHP-FPM (install matrix, `deploy/`) | VALIDATED |
| Queue worker + scheduler heartbeat (native CI, install matrix) | VALIDATED |
| Redis (cache/queue/locks) | EXPECTED COMPATIBLE (recommended multi-node; not mandatory single VPS) |
| Docker Compose prod stack | UNVERIFIED |

## Release packaging

| Item | Status |
|------|--------|
| `scripts/build-release.sh` tarball with `vendor/` + `public/build` | VALIDATED |
| Extracted-artifact install smoke | VALIDATED |
| Artifact SQLite backup/restore smoke | VALIDATED for release smoke only |
| optional-packages monorepo install path (CI checkout) | VALIDATED |

## Payment / shipping / domain / provisioning providers

| Provider | Status |
|----------|--------|
| Account balance (Core ledger) | VALIDATED (CI) |
| Development instant-pay (non-production config) | VALIDATED for CI/tests only; not auto-offered on storefront |
| Mollie, Stripe, PayPal, Paddle, Tebex Extensions | PRODUCTION-READY |
| PostNL Extension | PRODUCTION-READY |
| Cloudflare Domains, Namecheap Domains Extensions | PRODUCTION-READY |
| Pterodactyl, Proxmox VE Extensions | PRODUCTION-READY |
| cPanel, DirectAdmin, Plesk, Enhance Extensions | PRODUCTION-READY |
| VirtFusion, Virtualizor, Convoy Extensions | PRODUCTION-READY |

Every Extension is covered by automated tests against its documented provider API in CI. Supported and unsupported operations are listed in each package README and on [agovena.com](https://agovena.com/docs/providers). Run one test transaction on your own provider account before accepting customer orders.

Connection-only check (no charges): `php artisan agovena:verify-providers mollie --sandbox`

## Remote data (optional Admin features)

| Source | Status |
|--------|--------|
| Frankfurter FX sync | EXPECTED COMPATIBLE (live HTTP; needs outbound network) |
| vatnode EU VAT JSON (automatic tax) | EXPECTED COMPATIBLE (live HTTP via jsDelivr; needs outbound network) |

Attribution and license notes: [ATTRIBUTION.md](ATTRIBUTION.md).

## Known limitations

- Docker optional/unverified
- Native installation is proven on x86_64 for the systems in the table above only; no arm64 and no Ubuntu 26.04 or RHEL 10 family yet
- Minimal dunning; no reserved seating; no OAuth/Admin API
- Third-party Modules/Extensions are trusted code - only install code you trust (see `SECURITY.md`)
- Automatic tax covers EU standard VAT rates only (not reduced rates, not US sales tax)
- One built-in invoice template; more templates are planned after v0.0.1
- Platform imports exist for Paymenter (tested against a real Paymenter 1.6.1) and WHMCS (built from WHMCS's published schema and API documentation, not yet tested against a real WHMCS installation); no WooCommerce or Shopify importer yet. Imported services and domains are not managed by a provider or registrar Extension yet
- No VPN, proxy, Tor or IP reputation detection yet
- No bulk CSV/JSON/XML exports yet; only the audit log and per-customer data export
- No Admin maintenance toggle yet; use `php artisan down --secret=<token>`

See also https://agovena.com/docs/known-limitations
