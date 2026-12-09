<?php

declare(strict_types=1);

use Agovena\Extensions\Tebex\TebexApi;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Livewire\Admin\Extensions\Index;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;
use Tests\Support\FakeTebexApi;

uses(CreatesStaff::class);

beforeEach(function (): void {
    app(ExtensionManager::class)->discover();
    $this->tebexApi = new FakeTebexApi;
    app()->instance(TebexApi::class, $this->tebexApi);
    installAndEnableExtension('tebex');

    $settings = app(ExtensionSettingsRepository::class);
    $settings->set('tebex', 'project_id', 'real-project');
    $settings->set('tebex', 'secret_key', 'real-secret', secret: true);
    $settings->set('tebex', 'webhook_secret', 'real-webhook', secret: true);
});

// The connection check writes the typed settings for the length of a provider call, so a
// view-only role must not reach it by editing a settings field.
test('staff with only extensions.view cannot run the settings connection check', function () {
    $viewer = $this->createStaff([], ['extensions.view']);

    Livewire::actingAs($viewer)
        ->test(Index::class)
        ->set('settingsForm.project_id', 'attacker-project')
        ->assertForbidden();

    expect($this->tebexApi->pingCalls)->toBe(0)
        ->and(app(ExtensionSettingsRepository::class)->get('tebex', 'project_id'))->toBe('real-project');
});

test('the browser cannot choose which extension the settings form targets or which secrets are stored', function (string $property, mixed $value) {
    $viewer = $this->createStaff([], ['extensions.view']);

    expect(fn () => Livewire::actingAs($viewer)->test(Index::class)->set($property, $value))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    'target extension' => ['settingsExtensionId', 'tebex'],
    'connection keys' => ['settingsConnectionKeys', ['project_id']],
    'secret keys' => ['settingsSecretKeys', ['secret_key']],
    'stored secret flags' => ['secretConfigured', ['secret_key' => true]],
]);

test('staff with extensions.manage still gets the live connection check', function () {
    $manager = $this->createStaff([], ['extensions.view', 'extensions.manage']);

    Livewire::actingAs($manager)
        ->test(Index::class)
        ->call('openSettings', 'tebex')
        ->set('settingsForm.project_id', 'other-project')
        ->assertOk();

    expect($this->tebexApi->pingCalls)->toBeGreaterThan(0)
        ->and(app(ExtensionSettingsRepository::class)->get('tebex', 'project_id'))->toBe('real-project');
});
