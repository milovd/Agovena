<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Customer\Auth\ForgotPassword;
use App\Livewire\Customer\Auth\Register;
use App\Livewire\Customer\Auth\VerifyEmail;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\ResetCustomerPassword;
use App\Notifications\VerifyCustomerEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    Notification::fake();
});

test('forgot password answers the same for known and unknown addresses', function () {
    $known = Customer::factory()->create();

    $forKnown = Livewire::test(ForgotPassword::class)
        ->set('email', $known->email)
        ->call('sendResetLink')
        ->assertHasNoErrors();
    $forUnknown = Livewire::test(ForgotPassword::class)
        ->set('email', 'nobody-'.bin2hex(random_bytes(3)).'@example.com')
        ->call('sendResetLink')
        ->assertHasNoErrors();

    expect($forUnknown->get('status'))->toBe($forKnown->get('status'))
        ->and($forKnown->get('status'))->toBe(__('customer.auth.reset_link_sent_generic'));
    Notification::assertSentTo($known->user, ResetCustomerPassword::class);
});

test('forgot password is throttled per IP across addresses', function () {
    foreach (range(1, 5) as $attempt) {
        Livewire::test(ForgotPassword::class)
            ->set('email', "someone{$attempt}@example.com")
            ->call('sendResetLink')
            ->assertHasNoErrors();
    }

    Livewire::test(ForgotPassword::class)
        ->set('email', 'someone6@example.com')
        ->call('sendResetLink')
        ->assertHasErrors('email');
});

test('resending the verification email is throttled per account', function () {
    // The message carries the remaining seconds: with a running clock the render and the expected
    // text below can fall on either side of a second boundary (600 vs 599), so the clock stands still.
    $this->freezeSecond();
    $user = User::factory()->unverified()->create();

    foreach (range(1, 3) as $attempt) {
        Livewire::actingAs($user)->test(VerifyEmail::class)->call('resend')->assertHasNoErrors();
    }
    $seconds = RateLimiter::availableIn('verify-email-resend:'.$user->id);
    expect($seconds)->toBe(600);

    Livewire::actingAs($user)->test(VerifyEmail::class)
        ->call('resend')
        ->assertHasErrors('email')
        ->assertSee(__('customer.auth.throttle', ['seconds' => $seconds]))
        ->assertSeeHtml('role="alert"');

    Notification::assertSentToTimes($user, VerifyCustomerEmail::class, 3);
});

function throttledRegistration(string $email): Testable
{
    return Livewire::test(Register::class)
        ->set('name', 'Buyer')
        ->set('email', $email)
        ->set('password', 'Correct-Horse-Battery-1')
        ->set('password_confirmation', 'Correct-Horse-Battery-1')
        ->set('propertyValues.phone', '+31 20 123 4567')
        ->set('propertyValues.country', 'NL')
        ->set('propertyValues.address', 'Customer Street 1')
        ->set('propertyValues.city', 'Amsterdam')
        ->set('propertyValues.state', 'Noord-Holland')
        ->set('propertyValues.zip', '1000 AA')
        ->call('register');
}

test('registration is throttled per IP', function () {
    app(SettingsRepository::class)->set('store', 'customer_registration', 'optional');

    foreach (range(1, 10) as $attempt) {
        throttledRegistration("buyer{$attempt}@example.com")->assertHasNoErrors();
        auth()->logout();
    }

    throttledRegistration('buyer11@example.com')->assertHasErrors('email');

    expect(User::query()->where('email', 'buyer11@example.com')->exists())->toBeFalse();
});
