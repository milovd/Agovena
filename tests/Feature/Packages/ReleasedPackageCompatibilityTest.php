<?php

declare(strict_types=1);

use App\Agovena\Packages\PackageCompatibility;

/*
 * The optional-packages v0.0.1 releases (Modules and Extensions 1.0.0) declare "^0.0.1".
 * They keep running on later Core patch releases unless Core changed a contract they use.
 * Installing all of them on this Core and opening their Admin and account pages showed one
 * real break: the legacy Core copies of the Downloads, Digital delivery and Events Admin
 * lists need a search property that the 1.0.0 components do not have, so those pages fail.
 * Core therefore requires 1.1.0 of those three Modules, the first release that renders its
 * own Admin views; agovena:upgrade updates them. Core later removed the legacy copies of the
 * Domains and Provisioning Admin views as well, which the 1.0.0 releases of those Modules
 * still render by name, so Core requires 1.1.0 of them too.
 */

const RELEASED_V001_PACKAGES = [
    'digital-delivery', 'domains', 'downloads', 'events', 'provisioning',
    'cloudflare-domain', 'namecheap-domain',
    'mollie', 'paddle', 'paypal', 'stripe', 'tebex',
    'convoy', 'cpanel', 'directadmin', 'enhance', 'plesk', 'proxmox', 'pterodactyl', 'virtfusion', 'virtualizor',
    'postnl',
];

const V001_PACKAGES_WITH_A_BROKEN_CONTRACT = ['digital-delivery', 'domains', 'downloads', 'events', 'provisioning'];

test('a v0.0.1 package release keeps running on this Core unless it uses a broken contract', function (string $package) {
    $problem = app(PackageCompatibility::class)->problem($package, '1.0.0', '^0.0.1');

    if (in_array($package, V001_PACKAGES_WITH_A_BROKEN_CONTRACT, true)) {
        expect($problem)->toBeString()->toContain('requires version 1.1.0 or newer');
    } else {
        expect($problem)->toBeNull();
    }
})->with(RELEASED_V001_PACKAGES);

test('the first Module release with its own Admin views runs on this Core', function (string $module) {
    expect(app(PackageCompatibility::class)->problem($module, '1.1.0', '>=0.0.1 <0.1.0'))->toBeNull();
})->with(V001_PACKAGES_WITH_A_BROKEN_CONTRACT);
