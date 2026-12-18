<?php

declare(strict_types=1);

return [
    'title' => 'Install Agovena',
    'brand_alt' => 'Agovena',
    'tagline' => 'Installer',
    'footer' => 'Agovena installer. Configure your store once, then manage it in Admin.',
    'progress_aria' => 'Installation progress',
    'progress_status' => 'Step :current of :total',

    'steps' => [
        'welcome' => 'Getting started',
        'owner' => 'Account',
        'store' => 'Store',
        'catalog' => 'Selling',
        'regional' => 'Locale',
        'branding' => 'Branding',
        'theme' => 'Theme',
        'complete' => 'Ready',
    ],

    'actions' => [
        'continue' => 'Continue',
        'back' => 'Back',
        'skip' => 'Skip for now',
        'install' => 'Install Agovena',
        'installing' => 'Installing…',
        'open_admin' => 'Open Admin',
        'view_storefront' => 'View storefront',
    ],

    'fields' => [
        'owner_name' => 'Your name',
        'owner_email' => 'Email',
        'owner_password' => 'Password',
        'owner_password_confirmation' => 'Confirm password',
        'site_name' => 'Store name',
        'store_url' => 'Store URL',
        'locale' => 'Default language',
        'timezone' => 'Timezone',
        'currency' => 'Base currency',
        'logo' => 'Store logo (optional)',
        'favicon' => 'Favicon (optional)',
        'use_logo_as_favicon' => 'Use store logo as favicon',
        'theme' => 'Theme',
    ],

    'welcome' => [
        'eyebrow' => 'Agovena installer',
        'heading' => 'Set up your Agovena store',
        'start_setup' => 'Start setup',
        'step_short' => 'Start',
        'lede' => 'Start with the essentials for your store. You can refine everything else later in Admin.',
        'overview_title' => 'This setup covers',
        'account_title' => 'Admin access',
        'account_text' => 'Create the owner account that will manage Agovena.',
        'store_title' => 'Store foundation',
        'store_text' => 'Choose your store name, selling capabilities, and regional defaults.',
        'appearance_title' => 'Storefront',
        'appearance_text' => 'Add optional branding and confirm the starting theme.',
        'blocked_title' => 'A few things need attention',
        'blocked_text' => 'Fix the required items below, then refresh this page to continue.',
        'warnings_label' => 'Optional check',
        'warnings_summary' => '{1} One optional warning|[2,*] :count optional warnings',
        'technical_details' => 'Technical details',
        'copy_command' => 'Copy',
        'copied_command' => 'Copied',
    ],

    'owner' => [
        'heading' => 'Create the owner account',
        'lede' => 'This staff user receives the owner role with full Admin permissions.',
    ],

    'store' => [
        'heading' => 'Store identity',
        'lede' => 'Only what is needed to name your store. You can refine settings later in Admin.',
        'url_help' => 'Configured via APP_URL in your environment. Change it there if this address is wrong.',
    ],

    'catalog' => [
        'heading' => 'What will you sell?',
        'lede' => 'Select one or more catalogs. Each choice enables the matching Modules. You can change this later.',
        'not_locked' => 'This does not lock a store type. Skip if you want to enable Modules yourself.',
        'choose' => 'Catalogs',
    ],

    'regional' => [
        'heading' => 'Regional settings',
        'lede' => 'Choose the language, timezone, and base currency for your store.',
        'locale_help' => 'Languages come from the Agovena locale catalog. You can switch later in Settings.',
    ],

    'branding' => [
        'heading' => 'Store branding',
        'lede' => 'Optional. Add your store logo now, or skip and configure branding later in Admin.',
        'product_vs_store' => 'The Agovena mark above is the product identity. Upload your merchant store logo here.',
        'logo_hint' => 'PNG, JPG, WebP or GIF up to 2 MB.',
        'favicon_hint' => 'Optional separate favicon image.',
        'uploading' => 'Uploading…',
    ],

    'theme' => [
        'heading' => 'Storefront Theme',
        'lede' => 'Confirm the Theme for your storefront. You can customize it after installation.',
        'selected' => 'Selected',
        'customize_later' => 'You can install and change Themes later. Appearance can be customized in Admin after setup.',
    ],

    'complete' => [
        'eyebrow' => 'Installation complete',
        'heading' => 'Your Agovena store is ready',
        'lede' => ':store is installed. Sign in to Admin to manage catalog, orders, and settings.',
        'summary_store' => 'Store',
        'summary_locale' => 'Language',
        'summary_currency' => 'Currency',
        'summary_theme' => 'Theme',
    ],

    'setup_link' => [
        'title' => 'Setup link needed',
        'eyebrow' => 'Agovena installer',
        'command_label' => 'Create a new link on the server, in the Agovena folder:',
        'note' => 'A setup link works for 24 hours and in one browser. A new link replaces the previous one.',
        'missing' => [
            'heading' => 'Open your setup link',
            'lede' => 'This store is being set up from the server. Open the setup link the installer showed at the end.',
        ],
        'invalid' => [
            'heading' => 'This setup link does not work',
            'lede' => 'Check that you opened the whole link from the installer.',
        ],
        'expired' => [
            'heading' => 'This setup link has expired',
            'lede' => 'Setup links stop working after 24 hours.',
        ],
        'claimed' => [
            'heading' => 'This setup link is already in use',
            'lede' => 'It was opened in another browser. Continue there, or create a new link: that closes the setup in the other browser.',
        ],
        'throttled' => [
            'heading' => 'Too many attempts',
            'lede' => 'Wait 15 minutes before you try another setup link.',
        ],
    ],

    'errors' => [
        'requirements' => 'Fix the failed required checks before continuing.',
        'unexpected' => 'The installation could not be completed. Check the application log and try again.',
        'branding_upload' => 'The logo or favicon could not be saved. Check that the storage folder is writable and try again.',
    ],

    'checks' => [
        'php_version' => 'PHP version (≥ 8.3)',
        'ext_openssl' => 'OpenSSL extension',
        'ext_pdo' => 'PDO extension',
        'ext_mbstring' => 'Mbstring extension',
        'ext_tokenizer' => 'Tokenizer extension',
        'ext_xml' => 'XML extension',
        'ext_ctype' => 'Ctype extension',
        'ext_json' => 'JSON extension',
        'ext_fileinfo' => 'Fileinfo extension',
        'ext_intl' => 'Intl extension',
        'ext_zip' => 'Zip extension',
        'ext_bcmath' => 'BCMath extension',
        'ext_xmlwriter' => 'XMLWriter extension',
        'app_key' => 'APP_KEY set',
        'storage_writable' => 'Storage path writable',
        'bootstrap_cache_writable' => 'Bootstrap cache writable',
        'database' => 'Database connection',
        'migrations' => 'Application schema is current',
        'storage_link_ok' => 'Public storage link',
        'storage_link' => 'Uploaded images may not display',
        'storage_link_message' => 'Store logos and other public images may not appear until public file access is available on this server.',
        'storage_link_technical' => 'Could not create the public/storage link to storage/app/public.',
        'themes' => 'Theme availability',
        'extensions_table' => 'Extensions table',
        'tax_rates_table' => 'Tax rates table',
        'production_debug' => 'Production debug disabled',
        'queue_connection' => 'Queue connection',
        'mail_default' => 'Mail transport',
        'backup_clients' => 'MariaDB/MySQL backup clients',
        'scheduler' => 'Scheduler heartbeat',
        'https' => 'HTTPS in production',
        'install_restore' => 'Install lock matches storage marker',
        'unreadable_product_config' => 'Products with unreadable capability config',
        'failed_jobs' => 'Failed jobs',
        'queue_outbox_fallback' => 'Queue outbox fallback disk',
        'theme_views' => 'Active Theme ships every storefront view',
        'logs_writable' => 'Log directory writable',
        'frontend_assets' => 'Prebuilt frontend assets',
        'private_disk' => 'Private storage is not publicly served',
        'storage_persistent' => 'Storage path looks persistent',
        'package_integrity' => 'Package files match their package lock',
        'package_ref' => 'Packages come from a release tag',
    ],
];
