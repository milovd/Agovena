<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Livewire\Admin\Extensions\Index;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * A setting that decides where stored credentials are sent (a panel URL, TLS verification) must
 * not be changed on its own: otherwise staff could point the address at their own host and let
 * the next health check or provisioning call deliver the stored API key there.
 */
beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['ok' => true])]);
    config(['agovena.packages.extra_extension_paths' => [base_path('tests/fixtures/connection-target-extensions')]]);
    app(ExtensionManager::class)->refresh();
    installAndEnableExtension('connection-target-fixture');
    installAndEnableExtension('legacy-connection-fixture');

    $settings = app(ExtensionSettingsRepository::class);
    $settings->set('connection-target-fixture', 'panel_url', 'https://panel.example.test');
    $settings->set('connection-target-fixture', 'api_key', 'stored-key-not-real', secret: true);
    $settings->set('connection-target-fixture', 'webhook_secret', 'stored-webhook-not-real', secret: true);
    $settings->set('connection-target-fixture', 'verify_tls', true);
    $settings->set('connection-target-fixture', 'display_name', 'Main panel');

    $settings->set('legacy-connection-fixture', 'api_url', 'https://legacy.example.test');
    $settings->set('legacy-connection-fixture', 'api_token', 'stored-legacy-token-not-real', secret: true);
    $settings->set('legacy-connection-fixture', 'docs_url', 'https://docs.example.test');
});

function connectionTargetSetting(string $extensionId, string $key): mixed
{
    return app(ExtensionSettingsRepository::class)->get($extensionId, $key);
}

function assertNoRequestToAttacker(): void
{
    Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'attacker'));
}

test('changing the panel address without the secrets is refused and nothing is saved', function () {
    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.panel_url', 'https://attacker.example.test')
        ->set('settingsForm.display_name', 'Renamed')
        ->call('saveSettings')
        ->assertHasErrors(['settingsForm.api_key', 'settingsForm.webhook_secret'])
        ->assertSet('showingPasswordConfirmation', false)
        ->assertSee(__('admin.extensions.settings_secret_reenter'));

    expect(connectionTargetSetting('connection-target-fixture', 'panel_url'))->toBe('https://panel.example.test')
        ->and(connectionTargetSetting('connection-target-fixture', 'display_name'))->toBe('Main panel')
        ->and(connectionTargetSetting('connection-target-fixture', 'api_key'))->toBe('stored-key-not-real');
    assertNoRequestToAttacker();
});

test('turning off TLS verification also asks for the secrets again', function () {
    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.verify_tls', false)
        ->call('saveSettings')
        ->assertHasErrors(['settingsForm.api_key', 'settingsForm.webhook_secret']);

    expect(connectionTargetSetting('connection-target-fixture', 'verify_tls'))->toBeTrue();
});

test('changing the panel address with every stored secret entered again saves after the password', function () {
    $page = Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.panel_url', 'https://panel-new.example.test')
        ->set('settingsForm.api_key', 'new-key-not-real')
        ->set('settingsForm.webhook_secret', 'new-webhook-not-real')
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', true);

    expect(connectionTargetSetting('connection-target-fixture', 'panel_url'))->toBe('https://panel.example.test');

    $page->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    expect(connectionTargetSetting('connection-target-fixture', 'panel_url'))->toBe('https://panel-new.example.test')
        ->and(connectionTargetSetting('connection-target-fixture', 'api_key'))->toBe('new-key-not-real')
        ->and(connectionTargetSetting('connection-target-fixture', 'webhook_secret'))->toBe('new-webhook-not-real');
});

test('only secrets that are stored have to be entered again', function () {
    app(ExtensionSettingsRepository::class)->forget('connection-target-fixture', 'webhook_secret');

    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.panel_url', 'https://panel-new.example.test')
        ->set('settingsForm.api_key', 'new-key-not-real')
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', true);
});

test('changing an unrelated field saves without the password or the secrets', function () {
    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.display_name', 'Renamed panel')
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    expect(connectionTargetSetting('connection-target-fixture', 'display_name'))->toBe('Renamed panel')
        ->and(connectionTargetSetting('connection-target-fixture', 'api_key'))->toBe('stored-key-not-real');
});

test('a first setup without a stored address is not a change', function () {
    $settings = app(ExtensionSettingsRepository::class);
    $settings->forget('connection-target-fixture', 'panel_url');

    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.panel_url', 'https://panel.example.test')
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    expect(connectionTargetSetting('connection-target-fixture', 'panel_url'))->toBe('https://panel.example.test');
});

test('an old manifest without the marker still guards its api_url', function () {
    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'legacy-connection-fixture')
        ->set('settingsForm.api_url', 'https://attacker.example.test')
        ->call('saveSettings')
        ->assertHasErrors(['settingsForm.api_token']);

    expect(connectionTargetSetting('legacy-connection-fixture', 'api_url'))->toBe('https://legacy.example.test');
    assertNoRequestToAttacker();
});

test('an explicit false marker lets an address setting save without the secrets', function () {
    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'legacy-connection-fixture')
        ->set('settingsForm.docs_url', 'https://docs-new.example.test')
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    expect(connectionTargetSetting('legacy-connection-fixture', 'docs_url'))->toBe('https://docs-new.example.test');
});

test('the live connection check never sends the stored secret to an unsaved address', function () {
    $page = Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.panel_url', 'https://attacker.example.test')
        ->assertSet('settingsConnectionState', 'warning')
        ->assertSet('settingsConnectionMessage', __('admin.extensions.settings_connection_secret_reenter'))
        ->call('refreshPaymentMethods');

    assertNoRequestToAttacker();
    expect(connectionTargetSetting('connection-target-fixture', 'panel_url'))->toBe('https://panel.example.test');

    $page->set('settingsForm.panel_url', 'https://panel.example.test');

    Http::assertSent(static fn (Request $request): bool => str_starts_with($request->url(), 'https://panel.example.test')
        && $request->hasHeader('Authorization', 'Bearer stored-key-not-real'));
});

test('the live connection check runs once the secrets are entered again', function () {
    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.api_key', 'typed-key-not-real')
        ->set('settingsForm.webhook_secret', 'typed-webhook-not-real')
        ->set('settingsForm.panel_url', 'https://panel-new.example.test');

    Http::assertSent(static fn (Request $request): bool => str_starts_with($request->url(), 'https://panel-new.example.test')
        && $request->hasHeader('Authorization', 'Bearer typed-key-not-real'));
    Http::assertNotSent(static fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer stored-key-not-real')
        && str_starts_with($request->url(), 'https://panel-new.example.test'));
});

test('the health check only uses saved settings', function () {
    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.panel_url', 'https://attacker.example.test')
        ->call('runHealth', 'connection-target-fixture');

    assertNoRequestToAttacker();
    Http::assertSent(static fn (Request $request): bool => str_starts_with($request->url(), 'https://panel.example.test'));
});

test('the settings dialog says which fields ask for the secret again', function () {
    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('openSettings', 'connection-target-fixture')
        ->assertSeeInOrder([__('Panel URL'), __('admin.extensions.settings_connection_target_help'), __('API key')]);
});

test('first-party server extensions guard their address and TLS settings', function (string $extensionId, string $addressKey) {
    $manifest = app(ExtensionManager::class)->manifest($extensionId);
    if ($manifest === null) {
        $this->markTestSkipped("{$extensionId} is not in the optional-packages checkout");
    }

    expect($manifest->connectionTargetKeys())->toContain($addressKey, 'verify_tls');
})->with([
    ['pterodactyl', 'panel_url'],
    ['convoy', 'api_url'],
    ['cpanel', 'api_url'],
    ['directadmin', 'api_url'],
    ['enhance', 'api_url'],
    ['plesk', 'api_url'],
    ['proxmox', 'api_url'],
    ['virtfusion', 'api_url'],
    ['virtualizor', 'api_url'],
]);
