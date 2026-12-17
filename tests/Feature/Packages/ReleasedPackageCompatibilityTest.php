<?php

declare(strict_types=1);

use App\Agovena\Packages\PackageCompatibility;

/*
 * The optional-packages v0.0.1 releases (Modules and Extensions 1.0.0) declare "^0.0.1".
 * They keep running on later Core patch releases unless Core changed a contract they use
 * or a security fix lives only in the Module.
 *
 * - Downloads, Digital delivery and Events 1.0.0 render legacy Core copies of their Admin
 *   lists that need a search property, so Core requires at least 1.1.0 of them.
 * - Domains and Provisioning 1.0.0 render Admin views by name that Core no longer ships.
 * - v0.0.3 raises the floor where the fix is a broken contract or a security fix inside the
 *   Module: Domains 1.1.5 (Core dropped the legacy provider fallback) and Events 1.1.3
 *   (guest-only email matching).
 * - v0.1.0 drops Core's reads of Module tables and provider credentials: Downloads 1.1.4,
 *   Digital delivery 1.1.5 and Provisioning 1.1.6 register their contributions themselves, and
 *   Mollie 1.0.3 registers its own sandbox guard. optional-packages v0.0.4 ships all four.
 * agovena:upgrade updates them. Mollie is the only Extension with a minimum.
 */

const RELEASED_V001_PACKAGES = [
    'digital-delivery', 'domains', 'downloads', 'events', 'provisioning',
    'cloudflare-domain', 'namecheap-domain',
    'mollie', 'paddle', 'paypal', 'stripe', 'tebex',
    'convoy', 'cpanel', 'directadmin', 'enhance', 'plesk', 'proxmox', 'pterodactyl', 'virtfusion', 'virtualizor',
    'postnl',
];

const PACKAGE_MINIMUM_VERSIONS = [
    'digital-delivery' => '1.1.5',
    'domains' => '1.1.5',
    'downloads' => '1.1.4',
    'events' => '1.1.3',
    'mollie' => '1.0.3',
    'provisioning' => '1.1.6',
];

test('a v0.0.1 package release keeps running on this Core unless Core requires a newer Module', function (string $package) {
    $problem = app(PackageCompatibility::class)->problem($package, '1.0.0', '^0.0.1');

    if (array_key_exists($package, PACKAGE_MINIMUM_VERSIONS)) {
        expect($problem)->toBeString()->toContain('requires version '.PACKAGE_MINIMUM_VERSIONS[$package].' or newer');
    } else {
        expect($problem)->toBeNull();
    }
})->with(RELEASED_V001_PACKAGES);

test('the minimum Module release runs on this Core and the release just below it does not', function (string $module) {
    $minimum = PACKAGE_MINIMUM_VERSIONS[$module];
    $compatibility = app(PackageCompatibility::class);

    expect($compatibility->problem($module, $minimum, '>=0.0.1 <0.1.0'))->toBeNull();

    [$major, $minor, $patch] = array_map('intval', explode('.', $minimum));
    $below = $patch > 0 ? "{$major}.{$minor}.".($patch - 1) : "{$major}.".($minor - 1).'.9';

    expect($compatibility->problem($module, $below, '>=0.0.1 <0.1.0'))
        ->toBeString()->toContain("requires version {$minimum} or newer");
})->with(array_keys(PACKAGE_MINIMUM_VERSIONS));

test('the minimum Module versions in this test match the Core configuration', function () {
    expect(config('agovena.packages.minimum_versions'))->toEqual(PACKAGE_MINIMUM_VERSIONS);
});
