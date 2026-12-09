<?php

declare(strict_types=1);

use App\Agovena\Api\ApiTokenAbilities;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Notifications\EmailAddressChanged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

/*
 * The customer API cannot change the sign-in email (PATCH /api/v1/me only takes a name),
 * so it cannot be used to skip the password asked by the storefront profile form.
 */
test('the customer account API does not change the sign-in email', function () {
    Notification::fake();
    $customer = Customer::factory()->create(['email' => 'api-owner@example.com']);
    $customer->user?->forceFill(['email' => 'api-owner@example.com'])->save();
    $token = $customer->user?->createToken('Headless', [ApiTokenAbilities::ACCOUNT_UPDATE, ApiTokenAbilities::ACCOUNT_READ])->plainTextToken;

    $this->asToken($token)->patchJson('/api/v1/me', ['name' => 'Api Owner', 'email' => 'api-attacker@example.com'])
        ->assertOk()
        ->assertJsonPath('data.email', 'api-owner@example.com');

    expect($customer->user?->fresh()?->email)->toBe('api-owner@example.com');
    Notification::assertNothingSent();
});

test('a staff email change through the management API notifies the old address and is audited', function () {
    Notification::fake();
    $staff = $this->createStaff([], ['customers.view', 'customers.manage']);
    $token = $staff->createToken('CRM', ['customers.view', 'customers.manage'])->plainTextToken;
    $customer = Customer::factory()->create(['email' => 'api-managed-old@example.com']);
    $customer->user?->forceFill(['email' => 'api-managed-old@example.com'])->save();

    $this->asToken($token)->patchJson('/api/v1/admin/customers/'.$customer->id, ['email' => 'api-managed-new@example.com'])
        ->assertOk()
        ->assertJsonPath('data.email', 'api-managed-new@example.com');

    Notification::assertSentOnDemand(
        EmailAddressChanged::class,
        fn (EmailAddressChanged $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'api-managed-old@example.com',
    );
    $log = AuditLog::query()->where('action', 'customer.email_changed')->latest('id')->first();
    expect($log?->actor_type)->toBe('staff')
        ->and($log?->actor_id)->toBe($staff->id);
});
