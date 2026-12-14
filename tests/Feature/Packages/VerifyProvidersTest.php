<?php

declare(strict_types=1);

use App\Agovena\Extensions\Compatibility\LegacyExtensionContributions;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;

test('provider verification runs health checks without creating remote resources', function () {
    $this->artisan('agovena:verify-providers')
        ->expectsOutputToContain('This only tests connectivity')
        ->assertSuccessful();
});

test('verify-providers help says the live credential refusal depends on the Extension', function () {
    Artisan::call('help', ['command_name' => 'agovena:verify-providers']);

    expect(Artisan::output())
        ->toContain('Refuse live credentials where the Extension can detect them (Mollie live_ API keys)')
        ->not->toContain('Refuse live_ credentials');
});

test('verify-providers sandbox notice does not promise a refusal when no Extension can detect live credentials', function () {
    $this->artisan('agovena:verify-providers', ['--sandbox' => true])
        ->expectsOutputToContain('Sandbox mode: no enabled Extension can detect live credentials, so this is a connection check only.')
        ->doesntExpectOutputToContain('are refused')
        ->assertSuccessful();
});

test('provider verification can target a single extension and refuse live mollie keys in sandbox mode', function () {
    installAndEnableExtension('mollie');
    app(ExtensionSettingsRepository::class)->set('mollie', 'api_key', 'live_abcdefghijklmnopqrstuvwxyz123456', secret: true);

    $this->artisan('agovena:verify-providers', ['extension' => 'mollie', '--sandbox' => true])
        ->expectsOutputToContain('Sandbox mode: live credentials are refused for Mollie.')
        ->expectsOutputToContain('Sandbox mode refuses Mollie live_')
        ->assertFailed();
});

test('sandbox mode checks the stored mollie key the gateway uses, not an environment value it ignores', function () {
    installAndEnableExtension('mollie');
    app(ExtensionSettingsRepository::class)->set('mollie', 'api_key', 'live_abcdefghijklmnopqrstuvwxyz123456', secret: true);
    putenv('AGOVENA_EXT_MOLLIE_API_KEY=test_abcdefghijklmnopqrstuvwxyz123456');

    try {
        $this->artisan('agovena:verify-providers', ['extension' => 'mollie', '--sandbox' => true])
            ->expectsOutputToContain('Sandbox mode refuses Mollie live_')
            ->assertFailed();
    } finally {
        putenv('AGOVENA_EXT_MOLLIE_API_KEY');
    }
});

test('sandbox mode lets an Extension without live credentials through to its connection check', function () {
    installAndEnableExtension('mollie');

    $this->artisan('agovena:verify-providers', ['extension' => 'mollie', '--sandbox' => true])
        ->expectsOutputToContain('Sandbox mode: live credentials are refused for Mollie.')
        ->doesntExpectOutputToContain('Sandbox mode refuses')
        ->expectsOutputToContain('NOT CONFIGURED mollie')
        ->assertFailed();
});

test('a sandbox guard the Extension registers replaces the fallback', function () {
    installAndEnableExtension('mollie');
    app(ExtensionSettingsRepository::class)->set('mollie', 'api_key', 'live_abcdefghijklmnopqrstuvwxyz123456', secret: true);
    app(ExtensionManager::class)->context('mollie')?->sandboxGuard(static fn (): string => 'Refused by the Extension guard.');

    $this->artisan('agovena:verify-providers', ['--sandbox' => true])
        ->expectsOutputToContain('Refused by the Extension guard.')
        ->doesntExpectOutputToContain('Sandbox mode refuses Mollie live_')
        ->assertFailed();
});

test('a sandbox guard that fails refuses the credentials instead of checking them', function () {
    installAndEnableExtension('mollie');
    app(ExtensionManager::class)->context('mollie')?->sandboxGuard(static fn (): ?string => throw new RuntimeException('settings unreadable'));

    $this->artisan('agovena:verify-providers', ['extension' => 'mollie', '--sandbox' => true])
        ->expectsOutputToContain('Sandbox mode could not check the Mollie credentials, so they are refused.')
        ->doesntExpectOutputToContain('settings unreadable')
        ->doesntExpectOutputToContain('NOT CONFIGURED')
        ->assertFailed();
});

test('without sandbox mode no guard runs', function () {
    installAndEnableExtension('mollie');
    app(ExtensionManager::class)->context('mollie')?->sandboxGuard(static fn (): string => 'Refused by the Extension guard.');

    $this->artisan('agovena:verify-providers', ['extension' => 'mollie'])
        ->doesntExpectOutputToContain('Refused by the Extension guard.')
        ->expectsOutputToContain('NOT CONFIGURED mollie')
        ->assertFailed();
});

test('the legacy mollie guard refuses only a stored live_ key', function () {
    $settings = app(ExtensionSettingsRepository::class);
    $guard = LegacyExtensionContributions::sandboxGuards($settings)['mollie'];

    expect($guard())->toBeNull();

    $settings->set('mollie', 'api_key', 'test_abcdefghijklmnopqrstuvwxyz123456', secret: true);
    expect($guard())->toBeNull();

    $settings->set('mollie', 'api_key', ' live_abcdefghijklmnopqrstuvwxyz123456', secret: true);
    expect($guard())->toStartWith('Sandbox mode refuses Mollie live_ API keys.')
        ->and($guard())->not->toContain('AGOVENA_EXT_MOLLIE_API_KEY');
});

test('mollie registers its own sandbox guard', function () {
    skipWhenExtensionOlderThan('mollie', '1.0.3', 'native sandbox guard');
    installAndEnableExtension('mollie');
    $settings = app(ExtensionSettingsRepository::class);
    $guard = app(ExtensionManager::class)->context('mollie')?->sandboxGuardCallback();

    expect($guard)->not->toBeNull()
        ->and($guard())->toBeNull();

    $settings->set('mollie', 'api_key', 'test_abcdefghijklmnopqrstuvwxyz123456', secret: true);
    expect($guard())->toBeNull();

    $settings->set('mollie', 'api_key', 'live_abcdefghijklmnopqrstuvwxyz123456', secret: true);
    expect($guard())->toStartWith('Sandbox mode refuses Mollie live_ API keys.');
});
