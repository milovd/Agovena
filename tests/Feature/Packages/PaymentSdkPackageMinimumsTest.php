<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Composer\Semver\Comparator;

/*
 * Core ships the provider SDKs that payment Extensions call. Extension versions written for the
 * SDK majors of Core 0.0.4 misbehave on the majors Core installs now:
 *
 * - Mollie 1.0.3 and older cast mollie-api-php 4 status enums to strings, so every payment
 *   ends with an unknown outcome. Mollie 1.0.4 runs on SDK 3 and 4.
 * - Stripe 1.0.2 and older let stripe-php send its own API version (23: 2026-11-18.endive,
 *   24: 2026-12-16.endive); endive removed payment_method_types from the Checkout Session
 *   parameters the Extension sends. Stripe 1.0.3 pins 2025-03-31.basil itself.
 *
 * So the Core release that ships these SDKs must require the fixed versions in
 * agovena.packages.minimum_versions, and agovena:upgrade moves stores onto them. A minimum that
 * optional-packages main does not ship yet turns CI job tests red (RELEASING.md), so the
 * requirement applies from Core 0.1.0, the first release with these SDKs.
 */
test('the release requires the payment Extension versions that run on its SDK majors', function (string $sdk, int $major, string $extension, string $fixedIn) {
    $version = (string) config('agovena.version');
    if (Comparator::lessThan($version, '0.1.0')) {
        $this->markTestSkipped("Core {$version} on dev; the {$extension} minimum is set in the 0.1.0 release commit.");
    }

    $installed = ltrim((string) InstalledVersions::getPrettyVersion($sdk), 'v');
    if ((int) strtok($installed, '.') < $major) {
        $this->markTestSkipped("{$sdk} {$installed} predates the major that needs {$extension} {$fixedIn}.");
    }

    $minimum = config('agovena.packages.minimum_versions.'.$extension);

    expect($minimum)->toBeString()
        ->and(Comparator::greaterThanOrEqualTo((string) $minimum, $fixedIn))->toBeTrue(
            "Core {$version} ships {$sdk} {$installed}; set agovena.packages.minimum_versions.{$extension} to {$fixedIn} or newer."
        );
})->with([
    'Mollie on mollie-api-php 4' => ['mollie/mollie-api-php', 4, 'mollie', '1.0.4'],
    'Stripe on stripe-php 23 and newer' => ['stripe/stripe-php', 23, 'stripe', '1.0.3'],
]);
