<?php

declare(strict_types=1);

use Agovena\Modules\Provisioning\Http\Livewire\Admin\Servers;
use App\Agovena\Extensions\ExtensionSettingDefinition;
use App\Agovena\Payments\HealthResult;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Provisioning\Contracts\ConfiguresProvisioningServers;
use App\Agovena\Provisioning\Contracts\Provisioner;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Models\ProvisioningServer;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * A server provider stand-in that records the settings a connection test receives, so the
 * tests prove a stored secret never travels to an address the operator has not saved.
 */
final class RecordingSecretReentryProvisioner implements ConfiguresProvisioningServers, Provisioner
{
    /** @var list<array<string, mixed>> */
    public array $tested = [];

    public function id(): string
    {
        return 'fixture-secret-reentry';
    }

    public function label(): string
    {
        return 'Fixture secret re-entry';
    }

    public function serverSettings(): array
    {
        return [
            new ExtensionSettingDefinition('api_url', 'API URL', required: true),
            new ExtensionSettingDefinition('api_token', 'API token', secret: true, required: true),
            new ExtensionSettingDefinition('verify_tls', 'Verify TLS', type: 'boolean', default: true),
        ];
    }

    public function testServer(array $settings): HealthResult
    {
        $this->tested[] = $settings;

        return HealthResult::ok();
    }
}

/*
 * Provisioning 1.1.5 asks for every stored secret again (and the password) when the address a
 * server's credentials are sent to changes. Released Modules keep the stored secret and are
 * skipped; operators get the guard by updating the Module.
 */
const PROVISIONING_SECRET_REENTRY_VERSION = '1.1.5';

beforeEach(function (): void {
    Http::preventStrayRequests();
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    skipWhenModuleOlderThan('provisioning', PROVISIONING_SECRET_REENTRY_VERSION, 'secret re-entry on a changed server address');
    $this->provider = new RecordingSecretReentryProvisioner;
    app(ProvisionerRegistry::class)->register($this->provider);
    $this->server = ProvisioningServer::query()->create([
        'name' => 'Primary panel',
        'provider_key' => 'fixture-secret-reentry',
        'settings' => ['api_url' => 'https://panel.example.test', 'api_token' => 'stored-token-not-real', 'verify_tls' => true],
        'is_active' => true,
    ]);
});

test('changing the server address without the secret is refused and nothing is saved', function (): void {
    Livewire::actingAs($this->createStaff())
        ->test(Servers::class)
        ->call('edit', $this->server->id)
        ->set('settings.api_url', 'https://attacker.example.test')
        ->call('save')
        ->assertHasErrors(['settings.api_token'])
        ->assertSee(__('provisioning::admin.server_secret_reenter'));

    expect($this->server->fresh()->settings)
        ->toMatchArray(['api_url' => 'https://panel.example.test', 'api_token' => 'stored-token-not-real']);
});

test('turning off TLS verification also asks for the secret again', function (): void {
    Livewire::actingAs($this->createStaff())
        ->test(Servers::class)
        ->call('edit', $this->server->id)
        ->set('settings.verify_tls', false)
        ->call('save')
        ->assertHasErrors(['settings.api_token']);

    expect($this->server->fresh()->settings['verify_tls'])->toBeTrue();
});

test('changing the server address with the secret entered again saves after the password', function (): void {
    $page = Livewire::actingAs($this->createStaff())
        ->test(Servers::class)
        ->call('edit', $this->server->id)
        ->set('settings.api_url', 'https://panel-new.example.test')
        ->set('settings.api_token', 'new-token-not-real')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', true);

    expect($this->server->fresh()->settings['api_url'])->toBe('https://panel.example.test');

    $page->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    expect($this->server->fresh()->settings)
        ->toMatchArray(['api_url' => 'https://panel-new.example.test', 'api_token' => 'new-token-not-real']);
});

test('changing only the name keeps the stored secret without asking for it', function (): void {
    Livewire::actingAs($this->createStaff())
        ->test(Servers::class)
        ->call('edit', $this->server->id)
        ->set('name', 'Renamed panel')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    $server = $this->server->fresh();
    expect($server->name)->toBe('Renamed panel')
        ->and($server->settings)->toMatchArray(['api_url' => 'https://panel.example.test', 'api_token' => 'stored-token-not-real']);
});

test('a connection test never sends the stored secret to an unsaved address', function (): void {
    $page = Livewire::actingAs($this->createStaff())
        ->test(Servers::class)
        ->call('edit', $this->server->id)
        ->set('settings.api_url', 'https://attacker.example.test')
        ->call('testConnection')
        ->assertHasErrors(['settings.api_token']);

    expect($this->provider->tested)->toBe([]);

    $page->set('settings.api_url', 'https://panel.example.test')
        ->call('testConnection')
        ->assertHasNoErrors();

    expect($this->provider->tested)->toHaveCount(1)
        ->and($this->provider->tested[0]['api_token'] ?? null)->toBe('stored-token-not-real');
});
