<?php

declare(strict_types=1);

use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Http\Livewire\Admin\SubscriptionShow;
use App\Agovena\Recurring\Models\Subscription;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
});

function recentPasswordSubscription(string $number): Subscription
{
    $product = Product::factory()->active()->create(['name' => 'Recurring service']);

    return Subscription::query()->create([
        'number' => $number,
        'customer_email' => 'subscriber@example.test',
        'product_id' => $product->id,
        'status' => SubscriptionStatus::Active,
        'interval' => 'month',
        'interval_count' => 1,
        'price_amount' => 1299,
        'currency' => 'EUR',
        'quantity' => 1,
        'current_period_start' => '2026-10-01',
        'current_period_end' => '2026-11-01',
        'next_billing_at' => '2026-11-01',
    ]);
}

test('subscription staff actions ask for the password and change nothing without it', function (string $action): void {
    $subscription = recentPasswordSubscription('SUB-PW-'.strtoupper($action));
    $orders = Order::query()->count();

    Livewire::actingAs($this->createStaff())
        ->test(SubscriptionShow::class, ['subscription' => $subscription])
        ->call($action)
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', $action)
        ->assertSee(__('admin.security.confirm_password_title'));

    $fresh = $subscription->fresh();
    expect($fresh->status)->toBe(SubscriptionStatus::Active)
        ->and($fresh->cancelled_at)->toBeNull()
        ->and($fresh->renewals()->count())->toBe(0)
        ->and(Order::query()->count())->toBe($orders);
})->with(['cancelNow', 'markPastDue', 'createRenewal']);

test('confirming the password resumes cancel now', function (): void {
    $subscription = recentPasswordSubscription('SUB-PW-CANCEL');

    Livewire::actingAs($this->createStaff())
        ->test(SubscriptionShow::class, ['subscription' => $subscription])
        ->call('cancelNow')
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false)
        ->assertSee(__('subscriptions::admin.cancelled_now'));

    expect($subscription->fresh()->status)->toBe(SubscriptionStatus::Cancelled);
});

test('confirming the password resumes mark past due', function (): void {
    $subscription = recentPasswordSubscription('SUB-PW-PASTDUE');

    Livewire::actingAs($this->createStaff())
        ->test(SubscriptionShow::class, ['subscription' => $subscription])
        ->call('markPastDue')
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSee(__('subscriptions::admin.marked_past_due'));

    expect($subscription->fresh()->status)->toBe(SubscriptionStatus::PastDue);
});

test('confirming the password resumes a manual renewal without a gateway call', function (): void {
    $subscription = recentPasswordSubscription('SUB-PW-RENEW');

    Livewire::actingAs($this->createStaff())
        ->test(SubscriptionShow::class, ['subscription' => $subscription])
        ->call('createRenewal')
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    expect($subscription->fresh()->renewals()->count())->toBe(1);
});

test('a wrong password keeps the subscription untouched', function (): void {
    $subscription = recentPasswordSubscription('SUB-PW-WRONG');

    Livewire::actingAs($this->createStaff())
        ->test(SubscriptionShow::class, ['subscription' => $subscription])
        ->call('cancelNow')
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'not-the-password')
        ->call('confirmRecentPassword')
        ->assertHasErrors(['recentPassword'])
        ->assertSet('showingPasswordConfirmation', true);

    expect($subscription->fresh()->status)->toBe(SubscriptionStatus::Active);
});

test('view-only staff are refused before the password prompt', function (): void {
    $subscription = recentPasswordSubscription('SUB-PW-VIEW');

    Livewire::actingAs($this->createStaff([], ['subscriptions.view']))
        ->test(SubscriptionShow::class, ['subscription' => $subscription])
        ->call('cancelNow')
        ->assertForbidden();

    expect($subscription->fresh()->status)->toBe(SubscriptionStatus::Active);
});
