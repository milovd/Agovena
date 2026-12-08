<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionSettingsRepository;

test('provider verification runs health checks without creating remote resources', function () {
    $this->artisan('agovena:verify-providers')
        ->expectsOutputToContain('This only tests connectivity')
        ->assertSuccessful();
});

test('verify-providers help describes the live key refusal as Mollie only', function () {
    Artisan::call('help', ['command_name' => 'agovena:verify-providers']);

    expect(Artisan::output())
        ->toContain('Refuse Mollie live_ API keys')
        ->not->toContain('Refuse live_ credentials');
});

test('verify-providers sandbox notice names Mollie as the only refused live key', function () {
    $this->artisan('agovena:verify-providers', ['--sandbox' => true])
        ->expectsOutputToContain('Sandbox mode: Mollie live_ API keys are refused.')
        ->assertSuccessful();
});

test('provider verification can target a single extension and refuse live mollie keys in sandbox mode', function () {
    installAndEnableExtension('mollie');
    app(ExtensionSettingsRepository::class)->set('mollie', 'api_key', 'live_abcdefghijklmnopqrstuvwxyz123456', secret: true);

    $this->artisan('agovena:verify-providers', ['extension' => 'mollie', '--sandbox' => true])
        ->expectsOutputToContain('Sandbox mode refuses Mollie live_')
        ->assertFailed();
});
