<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;

/**
 * customers.user_id is nullable on installs upgraded from the separate customer
 * login table. A profile without a user must keep working in notifications and
 * account state checks instead of failing on a null relation.
 */
function customerWithoutUser(): Customer
{
    $customer = new Customer(['name' => 'Legacy Contact', 'email' => 'legacy.contact@example.test']);

    expect($customer->user)->toBeNull();

    return $customer;
}

it('routes mail to the own contact address when the customer has no user', function (): void {
    expect(customerWithoutUser()->routeNotificationFor('mail'))->toBe('legacy.contact@example.test');
});

it('does not treat the email of a customer without user as verified', function (): void {
    expect(customerWithoutUser()->hasVerifiedEmail())->toBeFalse();
});

it('reports no anonymization or deletion request for a customer without user', function (): void {
    $customer = customerWithoutUser();

    expect($customer->anonymized_at)->toBeNull()
        ->and($customer->deletion_requested_at)->toBeNull();
});

it('keeps using the user identity when the customer has one', function (): void {
    $user = User::factory()->create([
        'email' => 'login.identity@example.test',
        'email_verified_at' => now(),
        'deletion_requested_at' => now(),
    ]);
    $customer = $user->customer;

    expect($customer->routeNotificationFor('mail'))->toBe('login.identity@example.test')
        ->and($customer->hasVerifiedEmail())->toBeTrue()
        ->and($customer->deletion_requested_at)->not->toBeNull()
        ->and($customer->anonymized_at)->toBeNull();
});
