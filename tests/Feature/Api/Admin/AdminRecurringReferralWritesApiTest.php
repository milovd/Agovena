<?php

declare(strict_types=1);

use App\Agovena\Recurring\Enums\SubscriptionInterval;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Models\Subscription;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPlanChange;
use App\Models\ReferralAttribution;
use App\Models\ReferralCode;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

function apiSubscription(array $attributes = []): Subscription
{
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create(['price_amount' => 1999]);

    return Subscription::query()->create(array_merge([
        'number' => 'SUB-'.uniqid(), 'customer_id' => $customer->id, 'customer_email' => $customer->email, 'customer_name' => $customer->name,
        'product_id' => $product->id, 'status' => SubscriptionStatus::Active, 'interval' => SubscriptionInterval::Month, 'interval_count' => 1,
        'price_amount' => 1999, 'currency' => 'EUR', 'quantity' => 1,
        'current_period_start' => now(), 'current_period_end' => now()->addMonth(), 'next_billing_at' => now()->addMonth(),
    ], $attributes));
}

test('management api schedules, resumes and immediately cancels a subscription', function () {
    Mail::fake();
    $staff = $this->createStaff([], ['subscriptions.manage']);
    $token = $staff->createToken('Subs', ['subscriptions.manage'])->plainTextToken;
    $subscription = apiSubscription();
    $base = '/api/v1/admin/subscriptions/'.$subscription->id;

    $this->asToken($token)->postJson($base.'/resume')->assertUnprocessable()->assertJsonValidationErrors('subscription');
    $this->asToken($token)->postJson($base.'/cancel', ['at_period_end' => 'soon'])->assertUnprocessable()->assertJsonValidationErrors('at_period_end');
    $this->asToken($token)->postJson($base.'/cancel')
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.cancel_at_period_end', true);
    $this->asToken($token)->postJson($base.'/resume')->assertOk()->assertJsonPath('data.cancel_at_period_end', false);
    $this->asToken($token)->postJson($base.'/cancel', ['at_period_end' => false])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.next_billing_at', null);
    $this->asToken($token)->postJson($base.'/cancel')->assertUnprocessable()->assertJsonValidationErrors('subscription');

    expect(AuditLog::query()->where('action', 'subscription.cancelled')->where('subject_id', $subscription->id)->count())->toBe(2);
});

test('management api marks a subscription past due and creates a renewal order', function () {
    Mail::fake();
    $staff = $this->createStaff([], ['subscriptions.manage']);
    $token = $staff->createToken('Subs', ['subscriptions.manage'])->plainTextToken;
    $subscription = apiSubscription();
    $base = '/api/v1/admin/subscriptions/'.$subscription->id;

    $this->asToken($token)->postJson($base.'/renewals')
        ->assertCreated()
        ->assertJsonPath('data.total_amount', 1999)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonStructure(['data' => ['id', 'number'], 'meta' => ['subscription_id', 'charge_outcome']]);
    $this->asToken($token)->postJson($base.'/renewals')->assertUnprocessable()->assertJsonValidationErrors('subscription');
    $this->asToken($token)->postJson($base.'/past-due')->assertOk()->assertJsonPath('data.status', 'past_due');
    $this->asToken($token)->postJson($base.'/past-due')->assertUnprocessable();
});

test('management api upserts and deletes plan change paths like Admin', function () {
    $staff = $this->createStaff([], ['plan-changes.manage']);
    $token = $staff->createToken('Plans', ['plan-changes.manage'])->plainTextToken;
    $basic = Product::factory()->active()->create();
    $pro = Product::factory()->active()->create();

    $this->asToken($token)->postJson('/api/v1/admin/plan-changes', ['from_product_id' => $basic->id, 'to_product_id' => $basic->id, 'change_type' => 'sideways', 'timing' => 'later'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['from_product_id', 'change_type', 'timing']);
    $created = $this->asToken($token)->postJson('/api/v1/admin/plan-changes', ['from_product_id' => $basic->id, 'to_product_id' => $pro->id, 'change_type' => 'upgrade', 'timing' => 'immediate'])
        ->assertCreated()
        ->assertJsonPath('data.change_type', 'upgrade')
        ->assertJsonPath('data.is_active', true)
        ->json('data.id');
    $this->asToken($token)->postJson('/api/v1/admin/plan-changes', ['from_product_id' => $basic->id, 'to_product_id' => $pro->id, 'change_type' => 'switch', 'timing' => 'next_period', 'is_active' => false, 'sort' => 3])
        ->assertOk()
        ->assertJsonPath('data.id', $created)
        ->assertJsonPath('data.timing', 'next_period')
        ->assertJsonPath('data.sort', 3);
    expect(ProductPlanChange::query()->count())->toBe(1);

    $this->asToken($token)->deleteJson('/api/v1/admin/plan-changes/'.$created)->assertOk()->assertJsonPath('ok', true);
    expect(ProductPlanChange::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'plan_change.deleted')->exists())->toBeTrue();
});

test('management api creates, edits and disables referral codes', function () {
    $staff = $this->createStaff([], ['referrals.manage']);
    $token = $staff->createToken('Referrals', ['referrals.manage'])->plainTextToken;
    $customer = Customer::factory()->create();
    ReferralCode::query()->create(['customer_id' => Customer::factory()->create()->id, 'code' => 'TAKEN1', 'is_active' => true]);

    $this->asToken($token)->postJson('/api/v1/admin/referral-codes', ['customer_id' => $customer->id, 'code' => 'taken1'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
    $this->asToken($token)->postJson('/api/v1/admin/referral-codes', ['customer_id' => $customer->id, 'code' => 'x!'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
    $id = $this->asToken($token)->postJson('/api/v1/admin/referral-codes', ['customer_id' => $customer->id, 'code' => 'friend-10', 'max_uses' => 5, 'reward_percentage' => 10, 'window_days' => 30])
        ->assertCreated()
        ->assertJsonPath('data.code', 'FRIEND-10')
        ->assertJsonPath('data.max_uses', 5)
        ->assertJsonPath('data.window_days', 30)
        ->json('data.id');

    $this->asToken($token)->patchJson('/api/v1/admin/referral-codes/'.$id, ['max_uses' => 0])->assertUnprocessable()->assertJsonValidationErrors('max_uses');
    $this->asToken($token)->patchJson('/api/v1/admin/referral-codes/'.$id, ['max_uses' => 20])
        ->assertOk()
        ->assertJsonPath('data.max_uses', 20)
        ->assertJsonPath('data.reward_percentage', 10)
        ->assertJsonPath('data.window_days', 30);
    $this->asToken($token)->patchJson('/api/v1/admin/referral-codes/'.$id, ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.max_uses', 20);

    expect(AuditLog::query()->where('action', 'referral_code.deactivated')->where('subject_id', $id)->exists())->toBeTrue();
});

test('management api reviews referral attributions held for review only', function () {
    $staff = $this->createStaff([], ['referrals.manage']);
    $token = $staff->createToken('Referrals', ['referrals.manage'])->plainTextToken;
    $referrer = Customer::factory()->create();
    $code = ReferralCode::query()->create(['customer_id' => $referrer->id, 'code' => 'REVIEW1', 'is_active' => true]);
    $order = Order::factory()->create();
    $attribution = ReferralAttribution::query()->create([
        'referral_code_id' => $code->id, 'order_id' => $order->id, 'referrer_customer_id' => $referrer->id,
        'code_snapshot' => 'REVIEW1', 'status' => 'review', 'fraud_review_required' => true,
    ]);

    $this->asToken($token)->postJson('/api/v1/admin/referrals/'.$attribution->id.'/reject')
        ->assertOk()
        ->assertJsonPath('data.status', 'void');
    $this->asToken($token)->postJson('/api/v1/admin/referrals/'.$attribution->id.'/approve')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');
});
