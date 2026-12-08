<?php

declare(strict_types=1);

use Agovena\Modules\Domains\Contracts\DomainRegistrar;
use Agovena\Modules\Domains\DomainRegistrarRegistry;
use Agovena\Modules\Domains\Http\Livewire\Admin\RegistrationsIndex;
use Agovena\Modules\Domains\Models\DomainRegistration;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    installAndEnableModules(['domains']);
});

function passwordGateDomain(string $status): DomainRegistration
{
    return DomainRegistration::query()->create([
        'number' => 'DOM-PW-'.strtoupper(bin2hex(random_bytes(3))),
        'domain_name' => 'password-gate-'.$status.'.example.test',
        'registrar_key' => 'fixture-password-registrar',
        'status' => $status,
    ]);
}

/**
 * A registrar stand-in: the expectations prove that nothing reaches the registrar
 * before the password is confirmed, and that the action runs exactly once after it.
 */
function passwordGateRegistrar(string $operation, int $times): void
{
    $registrar = Mockery::mock(DomainRegistrar::class);
    $registrar->shouldReceive('key')->andReturn('fixture-password-registrar');
    $registrar->shouldReceive('capabilities')->andReturn(['registration', 'renewal']);
    $registrar->shouldReceive($operation)->times($times)->andReturn([
        'provider_reference' => 'provider-password-gate',
        'expires_at' => null,
        'status' => 'active',
        'meta' => [],
    ]);
    app(DomainRegistrarRegistry::class)->register($registrar);
}

/*
 * Domains 1.1.3 asks for the password before register and renew. Released Modules before
 * 1.1.3 call the registrar without the prompt and are skipped here; operators get the
 * gate by updating the Module.
 */
const DOMAINS_PASSWORD_GATE_VERSION = '1.1.3';

test('registrar actions ask for the password and do not call the registrar without it', function (string $action, string $status): void {
    skipWhenModuleOlderThan('domains', DOMAINS_PASSWORD_GATE_VERSION, 'the recent password on registrar actions');
    passwordGateRegistrar($action, 0);
    $registration = passwordGateDomain($status);

    Livewire::actingAs($this->createStaff())
        ->test(RegistrationsIndex::class)
        ->call($action, $registration->id)
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', $action)
        ->assertSee(__('admin.security.confirm_password_title'));

    expect($registration->fresh()->status->value)->toBe($status)
        ->and($registration->fresh()->provider_reference)->toBeNull();
})->with([
    'register' => ['register', 'pending'],
    'renew' => ['renew', 'active'],
]);

test('confirming the password resumes the registrar action once', function (string $action, string $status, string $flash): void {
    skipWhenModuleOlderThan('domains', DOMAINS_PASSWORD_GATE_VERSION, 'the recent password on registrar actions');
    passwordGateRegistrar($action, 1);
    $registration = passwordGateDomain($status);

    Livewire::actingAs($this->createStaff())
        ->test(RegistrationsIndex::class)
        ->call($action, $registration->id)
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false)
        ->assertSee(__($flash));

    expect($registration->fresh()->status->value)->toBe('active')
        ->and($registration->fresh()->provider_reference)->toBe('provider-password-gate');
})->with([
    'register' => ['register', 'pending', 'domains::admin.flash.registered'],
    'renew' => ['renew', 'active', 'domains::admin.flash.renewed'],
]);

test('view-only staff are refused before the registrar password prompt', function (): void {
    passwordGateRegistrar('register', 0);
    $registration = passwordGateDomain('pending');

    Livewire::actingAs($this->createStaff(permissions: ['domains.view']))
        ->test(RegistrationsIndex::class)
        ->call('register', $registration->id)
        ->assertForbidden();
});
