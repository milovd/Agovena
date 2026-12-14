<?php

declare(strict_types=1);

use App\Agovena\Admin\GettingStartedChecklist;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use Illuminate\Support\Facades\File;

afterEach(function (): void {
    if (isset($this->paymentFixtureRoot)) {
        File::deleteDirectory($this->paymentFixtureRoot);
    }
});

function paymentStepDone(): bool
{
    app()->forgetScopedInstances();
    app()->forgetInstance(GettingStartedChecklist::class);

    $payment = collect(app(GettingStartedChecklist::class)->items())->firstWhere('id', 'payment');
    expect($payment)->not->toBeNull();

    return $payment->done;
}

/**
 * Installs a copy of the sample Extension fixture that is not part of the first-party set.
 *
 * @param  list<array<string, mixed>>  $settings
 */
function installFixtureExtension(string $category, array $settings, bool $enable = true): void
{
    $path = storage_path('framework/testing/payment-step-'.bin2hex(random_bytes(4)).'/sample-gateway');
    File::copyDirectory(base_path('tests/fixtures/packages/extensions/sample-gateway'), $path);
    $manifest = json_decode((string) File::get($path.'/extension.json'), true);
    $manifest['category'] = $category;
    $manifest['settings'] = $settings;
    File::put($path.'/extension.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    test()->paymentFixtureRoot = dirname($path);
    config(['agovena.packages.extra_path_prefixes' => [dirname($path)]]);
    app(PackageInstaller::class)->install(new PackageSource(
        kind: PackageKind::Extension,
        sourceType: PackageSourceType::Path,
        locator: $path,
    ));
    if ($enable) {
        app(ExtensionManager::class)->enable('sample-gateway');
    }
}

/**
 * @return list<array<string, mixed>>
 */
function fixtureRequiredSetting(): array
{
    return [[
        'key' => 'token',
        'label' => 'Token',
        'type' => 'string',
        'secret' => true,
        'required' => true,
        'default' => '',
    ]];
}

test('the payment step is open on a store without a payment Extension', function () {
    expect(paymentStepDone())->toBeFalse();
});

// Tebex stands in for the first-party Extensions beyond Mollie and Stripe: PayPal and Paddle
// register their routes with require_once, so enabling them here would leak into the request
// guard tests that run later in the same process.
test('the payment step counts a configured first-party Extension other than Mollie and Stripe', function () {
    installAndEnableExtension('tebex');
    $settings = app(ExtensionSettingsRepository::class);
    foreach (['project_id', 'secret_key', 'webhook_secret'] as $key) {
        $settings->set('tebex', $key, 'value-'.$key, secret: true);
    }

    expect(paymentStepDone())->toBeTrue();
});

test('the payment step counts a payment Extension outside the first-party set', function () {
    installFixtureExtension('payment_gateway', fixtureRequiredSetting());
    app(ExtensionSettingsRepository::class)->set('sample-gateway', 'token', 'secret-token', secret: true);

    expect(paymentStepDone())->toBeTrue();
});

test('an enabled payment Extension with a missing required setting does not count', function () {
    installFixtureExtension('payment_gateway', fixtureRequiredSetting());

    expect(paymentStepDone())->toBeFalse();
});

test('Stripe counts only once its webhook secret is set as well', function () {
    installAndEnableExtension('stripe');
    app(ExtensionSettingsRepository::class)->set('stripe', 'secret_key', 'sk_test_'.str_repeat('a', 24), secret: true);

    expect(paymentStepDone())->toBeFalse();

    app(ExtensionSettingsRepository::class)->set('stripe', 'webhook_secret', 'whsec_'.str_repeat('b', 24), secret: true);

    expect(paymentStepDone())->toBeTrue();
});

test('a disabled payment Extension does not count', function () {
    installFixtureExtension('payment_gateway', fixtureRequiredSetting());
    app(ExtensionSettingsRepository::class)->set('sample-gateway', 'token', 'secret-token', secret: true);
    app(ExtensionManager::class)->disable('sample-gateway');

    expect(paymentStepDone())->toBeFalse();
});

test('a configured Extension of another category does not count', function () {
    installFixtureExtension('other', fixtureRequiredSetting());
    app(ExtensionSettingsRepository::class)->set('sample-gateway', 'token', 'secret-token', secret: true);

    expect(paymentStepDone())->toBeFalse();
});
