<?php

declare(strict_types=1);

return [
    /*
     * Platform version for Extension/Module compatibility constraints.
     */
    'version' => '0.1.0',

    'admin' => [
        'support_links' => [
            'sponsor' => env('AGOVENA_ADMIN_SPONSOR_URL', 'https://github.com/sponsors/milovd'),
            'github' => env('AGOVENA_ADMIN_GITHUB_URL', 'https://github.com/milovd/Agovena'),
            'documentation' => env('AGOVENA_ADMIN_DOCUMENTATION_URL', 'https://github.com/milovd/Agovena#readme'),
        ],
    ],

    /*
     * Available UI locales. Add a matching lang/{code}/ directory, then list
     * the locale here so Settings → General can select it site-wide.
     *
     * @var array<string, string> code => native label
     */
    'locales' => [
        'en' => 'English',
        'nl' => 'Nederlands',
    ],

    'payments' => [
        /* Development-only instant pay for local and CI browser fixtures. */
        'allow_development_instant_pay' => env('AGOVENA_DEV_INSTANT_PAY') !== null
            ? filter_var(env('AGOVENA_DEV_INSTANT_PAY'), FILTER_VALIDATE_BOOLEAN)
            : (env('APP_ENV') === 'local' && filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN)),
        /* Payment lifecycle locks must use a shared cache backend. */
        'lock_store' => env('AGOVENA_PAYMENT_LOCK_STORE', 'database'),
        'pending_attempt_stale_seconds' => (int) env('AGOVENA_PENDING_ATTEMPT_STALE_SECONDS', 900),
        'payment_method_discovery_ttl' => (int) env('AGOVENA_PAYMENT_METHOD_DISCOVERY_TTL', 3600),
        'return_url_origins' => array_values(array_filter(array_map(
            static fn (string $origin): string => rtrim(strtolower(trim($origin)), '/'),
            explode(',', (string) env('AGOVENA_PAYMENT_RETURN_ORIGINS', env('APP_URL', 'http://localhost'))),
        ))),
    ],

    /*
     * Module/Extension package installation. Composer/VCS sources are allowlisted.
     * Isolated Composer project lives under storage/app/packages/composer.
     */
    'packages' => [
        'allowed_hosts' => [
            'github.com',
            'gitlab.com',
            'bitbucket.org',
            'codeberg.org',
        ],
        'extra_path_prefixes' => [],
        'extra_module_paths' => [],
        'extra_extension_paths' => [],
        'optional_packages_path' => env('AGOVENA_OPTIONAL_PACKAGES_PATH'),
        'composer_timeout' => 180,
        'migration_lock_seconds' => 3600,
        'zip_max_entries' => 1000,
        'zip_max_compressed_bytes' => 50 * 1024 * 1024,
        'zip_max_uncompressed_bytes' => 100 * 1024 * 1024,
        'composer_binary' => env('AGOVENA_COMPOSER_BINARY'),
        /*
         * Minimum package versions this Core release needs, keyed by Module or
         * Extension id. Raise an entry when Core removes something older versions
         * of that package still use, or when a security fix lives only in the
         * package; agovena:upgrade then updates the package, and an older installed
         * copy is not booted until it is updated.
         *
         * Domains 1.1.5: registers its providers (Core dropped the legacy fallback).
         * Events 1.1.3: security fix in the Module. Downloads 1.1.4, Digital Delivery
         * 1.1.5 and Provisioning 1.1.6: register their dashboard count, getting
         * started step, subscription services and import target with Core, which no
         * longer reads Module tables itself. Mollie 1.0.3: registers its own sandbox
         * guard (Core no longer names Mollie credentials). Mollie 1.0.4 and Stripe 1.0.3:
         * run on the provider SDK majors Core ships (mollie-api-php 4, stripe-php 24).
         * Paddle 1.0.3 and PayPal 1.0.3: their checkout scripts carry the CSP nonce.
         * Domains 1.5.0: a domain product made in the Admin keeps its required Domain
         * name option, so a domain chosen in the search reaches the cart (older
         * releases ended the checkout with an empty cart).
         */
        'minimum_versions' => [
            'digital-delivery' => '1.1.5',
            'domains' => '1.5.0',
            'downloads' => '1.1.4',
            'events' => '1.1.3',
            'mollie' => '1.0.4',
            'paddle' => '1.0.3',
            'paypal' => '1.0.3',
            'provisioning' => '1.1.6',
            'stripe' => '1.0.3',
        ],
        /*
         * GitHub monorepo distribution (option B). Core installs individual packages
         * from subdirectories into storage/app/packages/{modules|extensions}/{id}.
         * Set AGOVENA_PACKAGES_MONOREPO_URL when the real monorepo is published.
         */
        'monorepo' => [
            'repository' => env('AGOVENA_PACKAGES_MONOREPO_URL', 'https://github.com/milovd/optional-packages'),
            /*
             * The optional-packages ref official packages install from. A release sets its own tag
             * (vX.Y.Z), which Core resolves to a commit and records in the package lock; dev uses
             * the main branch, which agovena:doctor and Admin flag as a moving ref.
             */
            'default_ref' => env('AGOVENA_PACKAGES_MONOREPO_REF', 'v0.1.0'),
            'packages' => [
                'downloads' => ['kind' => 'module', 'path' => 'modules/downloads'],
                'digital-delivery' => ['kind' => 'module', 'path' => 'modules/digital-delivery'],
                'provisioning' => ['kind' => 'module', 'path' => 'modules/provisioning'],
                'events' => ['kind' => 'module', 'path' => 'modules/events'],
                'domains' => ['kind' => 'module', 'path' => 'modules/domains'],
                'cloudflare-domain' => ['kind' => 'extension', 'path' => 'extensions/domains/cloudflare-domain'],
                'namecheap-domain' => ['kind' => 'extension', 'path' => 'extensions/domains/namecheap-domain'],
                'mollie' => ['kind' => 'extension', 'path' => 'extensions/payments/mollie'],
                'stripe' => ['kind' => 'extension', 'path' => 'extensions/payments/stripe'],
                'paypal' => ['kind' => 'extension', 'path' => 'extensions/payments/paypal'],
                'paddle' => ['kind' => 'extension', 'path' => 'extensions/payments/paddle'],
                'tebex' => ['kind' => 'extension', 'path' => 'extensions/payments/tebex'],
                'pterodactyl' => ['kind' => 'extension', 'path' => 'extensions/provisioning/pterodactyl'],
                'proxmox' => ['kind' => 'extension', 'path' => 'extensions/provisioning/proxmox'],
                'cpanel' => ['kind' => 'extension', 'path' => 'extensions/provisioning/cpanel'],
                'convoy' => ['kind' => 'extension', 'path' => 'extensions/provisioning/convoy'],
                'directadmin' => ['kind' => 'extension', 'path' => 'extensions/provisioning/directadmin'],
                'enhance' => ['kind' => 'extension', 'path' => 'extensions/provisioning/enhance'],
                'plesk' => ['kind' => 'extension', 'path' => 'extensions/provisioning/plesk'],
                'virtfusion' => ['kind' => 'extension', 'path' => 'extensions/provisioning/virtfusion'],
                'virtualizor' => ['kind' => 'extension', 'path' => 'extensions/provisioning/virtualizor'],
                'postnl' => ['kind' => 'extension', 'path' => 'extensions/shipping/postnl'],
                'paymenter-importer' => ['kind' => 'extension', 'path' => 'extensions/importers/paymenter'],
                'whmcs-importer' => ['kind' => 'extension', 'path' => 'extensions/importers/whmcs'],
            ],
        ],
    ],

    'security' => [
        'privileged_two_factor' => filter_var(env('AGOVENA_PRIVILEGED_2FA', true), FILTER_VALIDATE_BOOLEAN),
        'password_timeout' => (int) env('AGOVENA_PASSWORD_TIMEOUT', 10800),
        /*
         * Comma-separated reverse proxy addresses or CIDR ranges whose X-Forwarded-* headers
         * are believed (client IP and https). A list with a trust-all value (*, ** or
         * REMOTE_ADDR) trusts no proxy at all.
         */
        'trusted_proxies' => env('TRUSTED_PROXIES'),
        // Order attempts per IP address per hour at checkout, across sessions. Raise it when many
        // customers share one address (offices, schools, mobile carriers).
        'checkout_ip_limit_per_hour' => (int) env('AGOVENA_CHECKOUT_IP_LIMIT_PER_HOUR', 60),
        'checkout_page_limit_per_minute' => (int) env('AGOVENA_CHECKOUT_PAGE_LIMIT_PER_MINUTE', 10),
        /*
         * Limits per client address across all email addresses (after TRUSTED_PROXIES; an IPv6
         * /64 counts as one address), next to the limits per email and address. They stop one
         * address from trying many accounts or sending mail to many inboxes. 0 switches one off.
         */
        'auth_ip_limits' => [
            // Failed sign-ins (storefront, Admin and the API password grant) per hour.
            'login_failures_per_hour' => (int) env('AGOVENA_LOGIN_IP_LIMIT_PER_HOUR', 100),
            'password_resets_per_hour' => (int) env('AGOVENA_PASSWORD_RESET_IP_LIMIT_PER_HOUR', 20),
            'registrations_per_hour' => (int) env('AGOVENA_REGISTER_IP_LIMIT_PER_HOUR', 10),
        ],
        /*
         * Personal API tokens get an expiry: the default term unless the creator picks one, at
         * most max_days ahead. max_days 0 allows tokens without expiry. Upgrading to v0.1.0
         * gives existing tokens without expiry the default term from the upgrade date.
         */
        'api_tokens' => [
            'default_days' => (int) env('AGOVENA_API_TOKEN_DEFAULT_DAYS', 90),
            'max_days' => (int) env('AGOVENA_API_TOKEN_MAX_DAYS', 365),
        ],
        'headers' => [
            'enabled' => filter_var(env('AGOVENA_SECURITY_HEADERS', true), FILTER_VALIDATE_BOOLEAN),
            // A full policy of your own replaces Agovena's; {nonce} in it becomes the nonce of the response.
            'csp' => env('AGOVENA_CSP'),
            /*
             * Scripts run by per-response nonce, without 'unsafe-inline'. false brings back
             * script-src 'self' 'unsafe-inline' for a custom Theme or package whose inline
             * scripts have no nonce yet. Temporary: it weakens the protection against injected scripts.
             */
            'csp_script_nonce' => filter_var(env('AGOVENA_CSP_SCRIPT_NONCE', true), FILTER_VALIDATE_BOOLEAN),
            'hsts' => filter_var(env('AGOVENA_HSTS', true), FILTER_VALIDATE_BOOLEAN),
            'hsts_max_age' => (int) env('AGOVENA_HSTS_MAX_AGE', 31536000),
            'frame' => env('AGOVENA_FRAME_OPTIONS', 'DENY'),
            'referrer' => env('AGOVENA_REFERRER_POLICY', 'strict-origin-when-cross-origin'),
        ],
    ],

    /*
     * Automatic tax rates (when store.automatic_tax_rates is on).
     * Production default: vatnode HTTP JSON (EC TEDB-sourced). catalog is for
     * automated tests / offline only and must not be treated as a live API.
     */
    'tax' => [
        'automatic_provider' => env('AGOVENA_TAX_AUTOMATIC_PROVIDER', 'vatnode'),
        'vatnode_url' => env(
            'AGOVENA_TAX_VATNODE_URL',
            'https://cdn.jsdelivr.net/gh/vatnode/eu-vat-rates-data@main/data/eu-vat-rates-data.json',
        ),
        'cache_ttl' => (int) env('AGOVENA_TAX_CACHE_TTL', 86400),
    ],

    /*
     * Mid-market FX sync (Admin → Currencies → Sync rates). Frankfurter v1 is
     * ECB-sourced; api.frankfurter.app permanently redirects here.
     */
    'currency' => [
        'frankfurter_url' => env(
            'AGOVENA_FRANKFURTER_URL',
            'https://api.frankfurter.dev/v1/latest',
        ),
    ],

    'backups' => [
        'disk' => env('AGOVENA_BACKUP_DISK', 'local'),
        'directory' => env('AGOVENA_BACKUP_DIRECTORY', 'backups'),
        'interval' => env('AGOVENA_BACKUP_INTERVAL', 'daily'),
        'retention_days' => (int) env('AGOVENA_BACKUP_RETENTION_DAYS', 30),
        'retention_count' => (int) env('AGOVENA_BACKUP_RETENTION_COUNT', 10),
        'mysql_dump_binary' => env('AGOVENA_MYSQLDUMP_BINARY', 'mysqldump'),
        'mysql_restore_binary' => env('AGOVENA_MYSQL_BINARY', 'mysql'),
        'alert_email' => env('AGOVENA_BACKUP_ALERT_EMAIL'),
    ],

    /*
     * Storefront maintenance (Admin > System > Maintenance, or `php artisan agovena:maintenance`).
     * The Admin, staff sign-in, webhooks and callbacks always stay open. Add extra request
     * path patterns (for example 'partner/feed/*') that must stay reachable while it is on.
     */
    'maintenance' => [
        'except' => [],
    ],

    /*
     * Tracked stock at or below this quantity counts as low stock (the product.low_stock webhook).
     */
    'inventory' => [
        'low_stock_threshold' => max(0, (int) env('AGOVENA_LOW_STOCK_THRESHOLD', 5)),
    ],

    'retention' => [
        'email_logs_days' => (int) env('AGOVENA_EMAIL_LOG_RETENTION', 90),
        'audit_logs_days' => (int) env('AGOVENA_AUDIT_LOG_RETENTION', 365),
        'webhook_events_days' => (int) env('AGOVENA_WEBHOOK_EVENT_RETENTION', 90),
        'outbound_webhook_deliveries_days' => (int) env('AGOVENA_OUTBOUND_WEBHOOK_RETENTION', 90),
        'consent_events_days' => (int) env('AGOVENA_CONSENT_EVENT_RETENTION', 365),
    ],
];
