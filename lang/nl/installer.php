<?php

declare(strict_types=1);

return [
    'title' => 'Agovena installeren',
    'brand_alt' => 'Agovena',
    'tagline' => 'Installatie',
    'footer' => 'Agovena-installer. Configureer je winkel één keer, beheer daarna in Admin.',
    'progress_aria' => 'Installatievoortgang',
    'progress_status' => 'Stap :current van :total',

    'steps' => [
        'welcome' => 'Aan de slag',
        'owner' => 'Account',
        'store' => 'Winkel',
        'catalog' => 'Aanbod',
        'regional' => 'Regio',
        'branding' => 'Branding',
        'theme' => 'Thema',
        'complete' => 'Klaar',
    ],

    'actions' => [
        'continue' => 'Doorgaan',
        'back' => 'Terug',
        'skip' => 'Nu overslaan',
        'install' => 'Agovena installeren',
        'installing' => 'Bezig met installeren…',
        'open_admin' => 'Admin openen',
        'view_storefront' => 'Storefront bekijken',
    ],

    'fields' => [
        'owner_name' => 'Je naam',
        'owner_email' => 'E-mail',
        'owner_password' => 'Wachtwoord',
        'owner_password_confirmation' => 'Bevestig wachtwoord',
        'site_name' => 'Winkelnaam',
        'store_url' => 'Winkel-URL',
        'locale' => 'Standaardtaal',
        'timezone' => 'Tijdzone',
        'currency' => 'Basisvaluta',
        'logo' => 'Winkellogo (optioneel)',
        'favicon' => 'Favicon (optioneel)',
        'use_logo_as_favicon' => 'Gebruik winkellogo als favicon',
        'theme' => 'Thema',
    ],

    'welcome' => [
        'eyebrow' => 'Agovena-installatie',
        'heading' => 'Je Agovena-winkel klaarzetten',
        'start_setup' => 'Setup starten',
        'step_short' => 'Start',
        'lede' => 'Start met de basis van je winkel. De rest kun je later aanpassen in Admin.',
        'overview_title' => 'Deze installatie bevat',
        'account_title' => 'Admin-toegang',
        'account_text' => 'Maak het eigenaarsaccount aan waarmee je Agovena beheert.',
        'store_title' => 'Winkelbasis',
        'store_text' => 'Kies je winkelnaam, aanbod en regionale standaardinstellingen.',
        'appearance_title' => 'Storefront',
        'appearance_text' => 'Voeg optionele branding toe en bevestig het startthema.',
        'blocked_title' => 'Een paar dingen vragen aandacht',
        'blocked_text' => 'Los de vereiste punten hieronder op en vernieuw daarna deze pagina.',
        'warnings_label' => 'Optionele controle',
        'warnings_summary' => '{1} Eén optionele waarschuwing|[2,*] :count optionele waarschuwingen',
        'technical_details' => 'Technische details',
        'copy_command' => 'Kopiëren',
        'copied_command' => 'Gekopieerd',
    ],

    'owner' => [
        'heading' => 'Maak het eigenaarsaccount',
        'lede' => 'Deze medewerker krijgt de owner-rol met volledige Admin-rechten.',
    ],

    'store' => [
        'heading' => 'Winkelidentiteit',
        'lede' => 'Alleen wat nodig is om je winkel te benoemen. Je kunt later meer verfijnen in Admin.',
        'url_help' => 'Ingesteld via APP_URL in je omgeving. Pas dat daar aan als dit adres onjuist is.',
    ],

    'catalog' => [
        'heading' => 'Wat ga je verkopen?',
        'lede' => 'Kies één of meer catalogi. Elke keuze schakelt de bijbehorende Modules in. Je kunt dit later wijzigen.',
        'not_locked' => 'Dit vergrendelt geen winkeltype. Sla over als je Modules zelf wilt inschakelen.',
        'choose' => 'Catalogi',
    ],

    'regional' => [
        'heading' => 'Regionale instellingen',
        'lede' => 'Kies de taal, tijdzone en basisvaluta voor je winkel.',
        'locale_help' => 'Talen komen uit de Agovena-localecatalogus. Je kunt later wisselen in Instellingen.',
    ],

    'branding' => [
        'heading' => 'Winkelbranding',
        'lede' => 'Optioneel. Voeg nu je winkellogo toe, of sla over en configureer branding later in Admin.',
        'product_vs_store' => 'Het Agovena-merk hierboven is de productidentiteit. Upload hier het logo van je winkel.',
        'logo_hint' => 'PNG, JPG, WebP of GIF tot 2 MB.',
        'favicon_hint' => 'Optioneel apart favicon-bestand.',
        'uploading' => 'Uploaden…',
    ],

    'theme' => [
        'heading' => 'Storefront-thema',
        'lede' => 'Bevestig het thema voor je storefront. Je kunt het na installatie aanpassen.',
        'selected' => 'Geselecteerd',
        'customize_later' => 'Je kunt later thema’s installeren en wisselen. Uiterlijk kun je na de setup in Admin aanpassen.',
    ],

    'complete' => [
        'eyebrow' => 'Installatie voltooid',
        'heading' => 'Je Agovena-winkel is klaar',
        'lede' => ':store is geïnstalleerd. Log in op Admin om catalogus, bestellingen en instellingen te beheren.',
        'summary_store' => 'Winkel',
        'summary_locale' => 'Taal',
        'summary_currency' => 'Valuta',
        'summary_theme' => 'Thema',
    ],

    'setup_link' => [
        'title' => 'Setup-link nodig',
        'eyebrow' => 'Agovena-installatie',
        'command_label' => 'Maak een nieuwe link op de server, in de Agovena-map:',
        'note' => 'Een setup-link werkt 24 uur en in één browser. Een nieuwe link vervangt de vorige.',
        'missing' => [
            'heading' => 'Open je setup-link',
            'lede' => 'Deze winkel wordt vanaf de server ingesteld. Open de setup-link die de installer op het einde toonde.',
        ],
        'invalid' => [
            'heading' => 'Deze setup-link werkt niet',
            'lede' => 'Controleer of je de volledige link uit de installer hebt geopend.',
        ],
        'expired' => [
            'heading' => 'Deze setup-link is verlopen',
            'lede' => 'Een setup-link werkt na 24 uur niet meer.',
        ],
        'claimed' => [
            'heading' => 'Deze setup-link is al in gebruik',
            'lede' => 'Hij is in een andere browser geopend. Ga daar verder, of maak een nieuwe link: dan sluit de setup in de andere browser.',
        ],
        'throttled' => [
            'heading' => 'Te veel pogingen',
            'lede' => 'Wacht 15 minuten voor je een andere setup-link probeert.',
        ],
    ],

    'errors' => [
        'requirements' => 'Los de mislukte vereiste controles op voordat je verdergaat.',
        'unexpected' => 'De installatie kon niet worden voltooid. Controleer het applicatielogboek en probeer opnieuw.',
        'branding_upload' => 'Het logo of de favicon kon niet worden opgeslagen. Controleer of de opslagmap schrijfbaar is en probeer opnieuw.',
    ],

    'checks' => [
        'php_version' => 'PHP-versie (≥ 8.3)',
        'ext_openssl' => 'OpenSSL-extensie',
        'ext_pdo' => 'PDO-extensie',
        'ext_mbstring' => 'Mbstring-extensie',
        'ext_tokenizer' => 'Tokenizer-extensie',
        'ext_xml' => 'XML-extensie',
        'ext_ctype' => 'Ctype-extensie',
        'ext_json' => 'JSON-extensie',
        'ext_fileinfo' => 'Fileinfo-extensie',
        'ext_intl' => 'Intl-extensie',
        'ext_zip' => 'Zip-extensie',
        'ext_bcmath' => 'BCMath-extensie',
        'ext_xmlwriter' => 'XMLWriter-extensie',
        'app_key' => 'APP_KEY ingesteld',
        'storage_writable' => 'Storage-pad schrijfbaar',
        'bootstrap_cache_writable' => 'Bootstrap-cache schrijfbaar',
        'database' => 'Databaseverbinding',
        'migrations' => 'Applicatieschema is actueel',
        'storage_link_ok' => 'Openbare opslagkoppeling',
        'storage_link' => 'Geüploade afbeeldingen worden mogelijk niet getoond',
        'storage_link_message' => 'Winkellogo’s en andere openbare afbeeldingen verschijnen mogelijk niet totdat openbare bestanden op deze server beschikbaar zijn.',
        'storage_link_technical' => 'Kon de public/storage-koppeling naar storage/app/public niet maken.',
        'themes' => 'Thema-beschikbaarheid',
        'extensions_table' => 'Extensietabel',
        'tax_rates_table' => 'Btw-tarieventabel',
        'production_debug' => 'Productie-debug uitgeschakeld',
        'queue_connection' => 'Wachtrijverbinding',
        'mail_default' => 'E-mailtransport',
        'backup_clients' => 'Back-upclients voor MariaDB/MySQL',
        'scheduler' => 'Scheduler-heartbeat',
        'https' => 'HTTPS in productie',
        'install_restore' => 'Installatielock komt overeen met opslagmarker',
        'unreadable_product_config' => 'Producten met onleesbare capability-config',
        'failed_jobs' => 'Mislukte jobs',
        'queue_outbox_fallback' => 'Fallbackschijf voor de queue-outbox',
        'theme_views' => 'Actief thema bevat alle storefront-views',
        'logs_writable' => 'Logmap schrijfbaar',
        'frontend_assets' => 'Vooraf gebouwde frontend-assets',
        'private_disk' => 'Privé-opslag wordt niet publiek geserveerd',
        'storage_persistent' => 'Opslagpad lijkt persistent',
        'package_integrity' => 'Package-bestanden komen overeen met hun package-lock',
        'package_ref' => 'Packages komen van een release-tag',
    ],
];
