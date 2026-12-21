<?php

declare(strict_types=1);

use App\Agovena\Packages\PackageCompatibility;

/*
 * Package releases written for Core 0.0.x declare "^0.0.1" (optional-packages v0.0.1) or
 * ">=0.0.1 <0.1.0" (v0.0.2 to v0.0.4). Core 0.1.0 is a minor release, so it runs none of them:
 * agovena:upgrade moves every installed package to optional-packages v0.1.0, whose manifests
 * declare ">=0.0.1 <0.2.0" (">=0.0.4 <0.2.0" for the importers).
 *
 * On top of that range Core keeps a floor where a release broke a contract or carries a fix that
 * only lives in the package:
 *
 * - Domains 1.1.5 (Core dropped the legacy provider fallback) and Events 1.1.3 (guest-only email
 *   matching), since v0.0.3.
 * - Downloads 1.1.4, Digital delivery 1.1.5 and Provisioning 1.1.6 register their contributions
 *   themselves, and Mollie 1.0.3 its own sandbox guard; Core no longer reads Module tables or
 *   provider credentials.
 * - Mollie 1.0.4 and Stripe 1.0.3 run on the provider SDK majors Core 0.1.0 ships
 *   (PaymentSdkPackageMinimumsTest), Paddle 1.0.3 and PayPal 1.0.3 put the CSP nonce on their
 *   checkout scripts.
 * - Domains 1.5.0 keeps the required Domain name option on domain products made in the Admin,
 *   so a domain chosen in the search reaches the cart (DomainProductCheckoutOptionTest).
 */

const RELEASED_V001_PACKAGES = [
    'digital-delivery', 'domains', 'downloads', 'events', 'provisioning',
    'cloudflare-domain', 'namecheap-domain',
    'mollie', 'paddle', 'paypal', 'stripe', 'tebex',
    'convoy', 'cpanel', 'directadmin', 'enhance', 'plesk', 'proxmox', 'pterodactyl', 'virtfusion', 'virtualizor',
    'postnl',
];

/** The range every optional-packages v0.1.0 Module and Extension (except the importers) declares. */
const PACKAGES_V010_RANGE = '>=0.0.1 <0.2.0';

const PACKAGE_MINIMUM_VERSIONS = [
    'digital-delivery' => '1.1.5',
    'domains' => '1.5.0',
    'downloads' => '1.1.4',
    'events' => '1.1.3',
    'mollie' => '1.0.4',
    'paddle' => '1.0.3',
    'paypal' => '1.0.3',
    'provisioning' => '1.1.6',
    'stripe' => '1.0.3',
];

test('a package release written for Core 0.0.x does not run on this minor release', function (string $package, string $constraint) {
    $problem = app(PackageCompatibility::class)->problem($package, '9.9.9', $constraint);

    expect($problem)->toBeString()->toContain($constraint);
})->with(RELEASED_V001_PACKAGES)->with(['^0.0.1', '>=0.0.1 <0.1.0']);

test('a package with the optional-packages v0.1.0 range runs unless Core requires a newer release', function (string $package) {
    $problem = app(PackageCompatibility::class)->problem($package, '1.0.0', PACKAGES_V010_RANGE);

    if (array_key_exists($package, PACKAGE_MINIMUM_VERSIONS)) {
        expect($problem)->toBeString()->toContain('requires version '.PACKAGE_MINIMUM_VERSIONS[$package].' or newer');
    } else {
        expect($problem)->toBeNull();
    }
})->with(RELEASED_V001_PACKAGES);

test('the minimum package release runs on this Core and the release just below it does not', function (string $package) {
    $minimum = PACKAGE_MINIMUM_VERSIONS[$package];
    $compatibility = app(PackageCompatibility::class);

    expect($compatibility->problem($package, $minimum, PACKAGES_V010_RANGE))->toBeNull();

    [$major, $minor, $patch] = array_map('intval', explode('.', $minimum));
    $below = $patch > 0 ? "{$major}.{$minor}.".($patch - 1) : "{$major}.".($minor - 1).'.9';

    expect($compatibility->problem($package, $below, PACKAGES_V010_RANGE))
        ->toBeString()->toContain("requires version {$minimum} or newer");
})->with(array_keys(PACKAGE_MINIMUM_VERSIONS));

test('the minimum Module versions in this test match the Core configuration', function () {
    expect(config('agovena.packages.minimum_versions'))->toEqual(PACKAGE_MINIMUM_VERSIONS);
});
