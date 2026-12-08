<?php

declare(strict_types=1);

use Agovena\Modules\Provisioning\Enums\ServiceInstanceStatus;
use Agovena\Modules\Provisioning\Http\Livewire\Admin\InstanceShow;
use Agovena\Modules\Provisioning\Models\ServiceInstance;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Provisioning\Contracts\Provisioner;
use App\Agovena\Provisioning\Contracts\ProvisionerLifecycle;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Agovena\Provisioning\ServiceInstanceInfo;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * A provider stand-in that records every lifecycle call, so the tests prove that no
 * provider call happens before the password is confirmed. It never reaches a network.
 */
final class RecordingPasswordGateProvisioner implements Provisioner, ProvisionerLifecycle
{
    /** @var list<string> */
    public array $calls = [];

    public function id(): string
    {
        return 'fixture-password-gate';
    }

    public function label(): string
    {
        return 'Fixture password gate';
    }

    public function provision(ServiceInstanceInfo $instance): void
    {
        $this->calls[] = 'provision';
    }

    public function poll(ServiceInstanceInfo $instance): ServiceInstanceInfo
    {
        return $this->syncStatus($instance);
    }

    public function activate(ServiceInstanceInfo $instance): void
    {
        $this->calls[] = 'activate';
    }

    public function suspend(ServiceInstanceInfo $instance): void
    {
        $this->calls[] = 'suspend';
    }

    public function unsuspend(ServiceInstanceInfo $instance): void
    {
        $this->calls[] = 'unsuspend';
    }

    public function terminate(ServiceInstanceInfo $instance): void
    {
        $this->calls[] = 'terminate';
    }

    public function changePlan(ServiceInstanceInfo $instance, string|array $plan): void
    {
        $this->calls[] = 'changePlan';
    }

    public function syncStatus(ServiceInstanceInfo $instance): ServiceInstanceInfo
    {
        return new ServiceInstanceInfo(
            id: $instance->id,
            label: $instance->label,
            status: 'active',
            providerKey: $this->id(),
            externalRef: 'fixture-ref-'.$instance->id,
            meta: [],
        );
    }
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $this->provider = new RecordingPasswordGateProvisioner;
    app(ProvisionerRegistry::class)->register($this->provider);
});

function passwordGateInstance(ServiceInstanceStatus $status, ?string $providerKey = 'fixture-password-gate'): ServiceInstance
{
    return ServiceInstance::query()->create([
        'number' => 'SVC-PW-'.strtoupper(bin2hex(random_bytes(3))),
        'status' => $status,
        'provider_key' => $providerKey,
        'customer_email' => 'service@example.test',
    ]);
}

/*
 * Provisioning 1.1.3 asks for the password before these lifecycle actions; terminate was
 * already protected. Released Modules before 1.1.3 run them without the prompt and are
 * skipped here; operators get the gate by updating the Module.
 */
const PROVISIONING_PASSWORD_GATE_VERSION = '1.1.3';

// Statuses are passed as values: the Module enum only autoloads once the Module is installed.
test('service actions ask for the password and leave the service and provider untouched', function (string $action, string $statusValue, ?string $providerKey): void {
    skipWhenModuleOlderThan('provisioning', PROVISIONING_PASSWORD_GATE_VERSION, 'the recent password on service lifecycle actions');
    $status = ServiceInstanceStatus::from($statusValue);
    $instance = passwordGateInstance($status, $providerKey);

    Livewire::actingAs($this->createStaff())
        ->test(InstanceShow::class, ['instance' => $instance])
        ->call($action)
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', $action)
        ->assertSee(__('admin.security.confirm_password_title'));

    expect($instance->fresh()->status)->toBe($status)
        ->and($this->provider->calls)->toBe([]);
})->with([
    'activate' => ['activate', 'provisioning', null],
    'retry provisioning' => ['retryProvisioning', 'failed', 'fixture-password-gate'],
    'suspend' => ['suspend', 'active', 'fixture-password-gate'],
    'unsuspend' => ['unsuspend', 'suspended', 'fixture-password-gate'],
]);

test('confirming the password resumes manual activation', function (): void {
    skipWhenModuleOlderThan('provisioning', PROVISIONING_PASSWORD_GATE_VERSION, 'the recent password on service lifecycle actions');
    $instance = passwordGateInstance(ServiceInstanceStatus::Provisioning, null);

    Livewire::actingAs($this->createStaff())
        ->test(InstanceShow::class, ['instance' => $instance])
        ->call('activate')
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false)
        ->assertSee(__('provisioning::admin.activated'));

    expect($instance->fresh()->status)->toBe(ServiceInstanceStatus::Active);
});

test('confirming the password resumes the provider action once', function (string $action, string $from, string $call, string $to): void {
    if ($action !== 'terminate') {
        skipWhenModuleOlderThan('provisioning', PROVISIONING_PASSWORD_GATE_VERSION, 'the recent password on service lifecycle actions');
    }
    $instance = passwordGateInstance(ServiceInstanceStatus::from($from));

    Livewire::actingAs($this->createStaff())
        ->test(InstanceShow::class, ['instance' => $instance])
        ->call($action)
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    expect($this->provider->calls)->toBe([$call])
        ->and($instance->fresh()->status)->toBe(ServiceInstanceStatus::from($to));
})->with([
    'retry provisioning' => ['retryProvisioning', 'failed', 'provision', 'active'],
    'suspend' => ['suspend', 'active', 'suspend', 'suspended'],
    'unsuspend' => ['unsuspend', 'suspended', 'unsuspend', 'active'],
    'terminate' => ['terminate', 'active', 'terminate', 'terminated'],
]);

test('view-only staff are refused before the service password prompt', function (): void {
    $instance = passwordGateInstance(ServiceInstanceStatus::Active);

    Livewire::actingAs($this->createStaff([], ['provisioning.view']))
        ->test(InstanceShow::class, ['instance' => $instance])
        ->call('suspend')
        ->assertForbidden();

    expect($this->provider->calls)->toBe([]);
});
