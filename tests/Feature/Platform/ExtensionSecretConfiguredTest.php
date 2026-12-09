<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Livewire\Admin\Extensions\Index as ExtensionsIndex;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function () {
    // An environment override would make every key look configured.
    putenv('AGOVENA_EXT_MOLLIE_API_KEY');
    unset($_ENV['AGOVENA_EXT_MOLLIE_API_KEY'], $_SERVER['AGOVENA_EXT_MOLLIE_API_KEY']);
});

test('an installed extension with an empty secret is not reported as configured', function () {
    installAndEnableExtension('mollie');
    $settings = app(ExtensionSettingsRepository::class);

    // Installing stores the manifest default for a secret, which is an empty string kept encrypted.
    $settings->set('mollie', 'api_key', '', secret: true);

    expect($settings->isConfigured('mollie', 'api_key'))->toBeFalse();

    $settings->set('mollie', 'api_key', 'test_configuredkey1234567890', secret: true);

    expect($settings->isConfigured('mollie', 'api_key'))->toBeTrue();

    $settings->forget('mollie', 'api_key');

    expect($settings->isConfigured('mollie', 'api_key'))->toBeFalse();
});

test('the extension settings dialog only says a secret is saved when one is stored', function () {
    $staff = $this->createStaff();
    installAndEnableExtension('mollie');
    $settings = app(ExtensionSettingsRepository::class);
    $settings->set('mollie', 'api_key', '', secret: true);

    Livewire::actingAs($staff)
        ->test(ExtensionsIndex::class)
        ->call('openSettings', 'mollie')
        ->assertSet('secretConfigured.api_key', false)
        ->assertDontSee(__('admin.extensions.secret_configured'));

    $settings->set('mollie', 'api_key', 'test_configuredkey1234567890', secret: true);

    Livewire::actingAs($staff)
        ->test(ExtensionsIndex::class)
        ->call('openSettings', 'mollie')
        ->assertSet('secretConfigured.api_key', true)
        ->assertSee(__('admin.extensions.secret_configured'))
        ->assertDontSee('test_configuredkey1234567890');
});
