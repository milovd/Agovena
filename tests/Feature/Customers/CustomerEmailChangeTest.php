<?php

declare(strict_types=1);

use App\Livewire\Customer\Account\Profile;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Notifications\EmailAddressChanged;
use App\Notifications\VerifyCustomerEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

function emailChangeCustomer(): Customer
{
    $customer = Customer::factory()->create(['name' => 'Email Owner', 'email' => 'owner-old@example.com']);
    $customer->user?->forceFill(['name' => 'Email Owner', 'email' => 'owner-old@example.com', 'email_verified_at' => now()])->save();

    return $customer->fresh() ?? $customer;
}

test('changing the account email requires the current password', function () {
    Notification::fake();
    $customer = emailChangeCustomer();

    $component = Livewire::actingAs($customer->user)
        ->test(Profile::class)
        ->set('email', 'attacker@example.com')
        ->call('saveProfile')
        ->assertHasErrors(['email_password' => 'required']);

    expect($component->errors()->first('email_password'))->toBe(__('customer.profile.email_password_required'));

    expect($customer->user?->fresh()?->email)->toBe('owner-old@example.com');
    Notification::assertNothingSent();
});

test('a wrong current password does not change the account email', function () {
    Notification::fake();
    $customer = emailChangeCustomer();

    Livewire::actingAs($customer->user)
        ->test(Profile::class)
        ->set('email', 'attacker@example.com')
        ->set('email_password', 'not-the-password')
        ->call('saveProfile')
        ->assertHasErrors('email_password');

    expect($customer->user?->fresh()?->email)->toBe('owner-old@example.com')
        ->and($customer->fresh()?->email)->toBe('owner-old@example.com');
    Notification::assertNothingSent();
});

test('guessing the current password for an email change is throttled per user', function () {
    Notification::fake();
    $customer = emailChangeCustomer();
    $component = Livewire::actingAs($customer->user)->test(Profile::class)->set('email', 'attacker@example.com');

    foreach (range(1, 5) as $attempt) {
        $component->set('email_password', 'wrong-'.$attempt)->call('saveProfile')->assertHasErrors('email_password');
    }

    $component->set('email_password', 'password')->call('saveProfile')->assertHasErrors('email_password');

    expect($component->errors()->first('email_password'))->toStartWith(Str::before((string) __('admin.security.password_throttled'), ':seconds'))
        ->and($customer->user?->fresh()?->email)->toBe('owner-old@example.com');
});

test('a name change alone does not ask for the password', function () {
    Notification::fake();
    $customer = emailChangeCustomer();

    Livewire::actingAs($customer->user)
        ->test(Profile::class)
        ->set('name', 'Renamed Owner')
        ->call('saveProfile')
        ->assertHasNoErrors();

    expect($customer->user?->fresh()?->name)->toBe('Renamed Owner');
    Notification::assertNothingSent();
});

test('a confirmed email change notifies the old address, verifies the new one and is audited', function () {
    Notification::fake();
    $customer = emailChangeCustomer();

    Livewire::actingAs($customer->user)
        ->test(Profile::class)
        ->set('email', 'owner-new@example.com')
        ->set('email_password', 'password')
        ->call('saveProfile')
        ->assertHasNoErrors()
        ->assertSet('email_password', '');

    $user = $customer->user?->fresh();
    expect($user?->email)->toBe('owner-new@example.com')
        ->and($user?->email_verified_at)->toBeNull();

    Notification::assertSentOnDemand(
        EmailAddressChanged::class,
        fn (EmailAddressChanged $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'owner-old@example.com',
    );
    Notification::assertSentTo($user, VerifyCustomerEmail::class);

    $log = AuditLog::query()->where('action', 'customer.email_changed')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log?->actor_type)->toBe('customer')
        ->and($log?->subject_id)->toBe($customer->id)
        ->and(json_encode($log?->toArray()))->not->toContain('"password"');
});

test('the old address notice masks the new address and tells the owner what to do', function (string $locale, string $notYou) {
    app()->setLocale($locale);
    $notification = new EmailAddressChanged('owner-new@example.com', now());
    $mail = $notification->toMail(new AnonymousNotifiable);
    $rendered = (string) $mail->render();

    expect($mail->subject)->toBe(__('notifications.email_changed.subject'))
        ->and($rendered)->not->toContain('owner-new@example.com')
        ->and($rendered)->toContain('o***@example.com')
        ->and($rendered)->toContain($notYou);
})->with([
    'English' => ['en', 'contact the store'],
    'Dutch' => ['nl', 'contact op met de winkel'],
]);

test('the old address notice is queued', function () {
    expect(new EmailAddressChanged('a@example.com', now()))->toBeInstanceOf(ShouldQueue::class);
});

test('the profile form has an accessible current password field for email changes', function () {
    $customer = emailChangeCustomer();

    $html = Livewire::actingAs($customer->user)->test(Profile::class)->html();

    expect($html)->toContain('id="profile-email-password"')
        ->and($html)->toContain('for="profile-email-password"')
        ->and($html)->toContain('wire:model="email_password"')
        ->and($html)->toMatch('/id="profile-email-password"[^>]*autocomplete="current-password"/')
        ->and($html)->toContain(e(__('customer.profile.email_password_hint')));
});
