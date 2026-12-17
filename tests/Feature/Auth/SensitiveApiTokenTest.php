<?php

declare(strict_types=1);

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Api\AdminApiAbilities;
use App\Agovena\Api\ApiTokenAbilities;
use App\Enums\PaymentStatus;
use App\Livewire\Admin\System\ApiTokens;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Notifications\SensitiveApiTokenIssued;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

function sensitiveTokenXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    try {
        $document->loadHTML($html, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }

    return new DOMXPath($document);
}

function sensitivePendingOrder(): Order
{
    $customer = Customer::factory()->create();
    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'subtotal_amount' => 2500,
        'total_amount' => 2500,
    ]);
    Payment::factory()->create(['order_id' => $order->id, 'amount' => 2500, 'status' => PaymentStatus::Pending]);

    return $order;
}

test('sensitive abilities are registered permissions and full access counts as sensitive', function () {
    $permissions = array_keys(app(AdminRegistrar::class)->permissions());

    expect($permissions)->toContain(...AdminApiAbilities::SENSITIVE)
        ->and(AdminApiAbilities::includesSensitive([ApiTokenAbilities::ALL]))->toBeTrue()
        ->and(AdminApiAbilities::includesSensitive(['orders.view', 'payments.refund']))->toBeTrue()
        ->and(AdminApiAbilities::includesSensitive(['orders.view', 'products.update', 'account.read']))->toBeFalse();

    // Reading is never sensitive on its own.
    foreach (AdminApiAbilities::SENSITIVE as $ability) {
        expect($ability)->not->toEndWith('.view');
    }
});

test('the access picker marks resources with sensitive write access', function () {
    $staff = $this->createStaff();

    $xpath = sensitiveTokenXPath(Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')->html());
    $marker = static fn (string $resource): int => $xpath->query('//li[@data-resource="'.$resource.'"]//span[contains(@class, "ag-access-sensitive")]')->length;

    expect($marker('payments'))->toBe(1)
        ->and($marker('roles'))->toBe(1)
        ->and($marker('settings'))->toBe(1)
        ->and($marker('customers'))->toBe(1)
        ->and($marker('products'))->toBe(0)
        ->and($marker('customer:orders'))->toBe(0)
        ->and($xpath->query('//li[@data-resource="payments"]//span[contains(@class, "ag-access-sensitive")]/@title')->item(0)?->nodeValue)->toBe(__('admin.api_tokens.sensitive_title'))
        ->and($xpath->query('//p[contains(@class, "ag-access-note__text")]')->item(0)?->textContent)->toContain(__('admin.api_tokens.sensitive_note'));
});

test('choosing sensitive access prefills a 30 day expiry and non sensitive access keeps the general default', function () {
    $staff = $this->createStaff();

    $component = Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')
        ->call('toggleResource', 'products', 'write')
        ->assertSet('tokenExpiresAt', now()->addDays(90)->format('Y-m-d'));

    $component->call('toggleResource', 'payments', 'write')
        ->assertSet('tokenExpiresAt', now()->addDays(30)->format('Y-m-d'));
    expect(sensitiveTokenXPath($component->html())->query('//input[@id="token-expires-at" and @required and @max]')->length)->toBe(1);

    Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')
        ->set('selectedAbilities', ['*'])
        ->assertSet('tokenExpiresAt', now()->addDays(30)->format('Y-m-d'));
});

test('a sensitive token cannot be saved without an expiry or beyond one year', function () {
    Notification::fake();
    $staff = $this->createStaff();
    session(['auth.password_confirmed_at' => time(), 'auth.password_confirmed_user_id' => $staff->id]);

    $component = Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')
        ->set('tokenName', 'Refund bot')
        ->call('toggleResource', 'payments', 'write')
        ->set('tokenExpiresAt', '')
        ->call('saveToken')
        ->assertHasErrors(['tokenExpiresAt' => __('admin.api_tokens.expiry_required_sensitive')]);

    $component->set('tokenExpiresAt', now()->addDays(400)->format('Y-m-d'))
        ->call('saveToken')
        ->assertHasErrors(['tokenExpiresAt' => __('admin.api_tokens.expiry_max_sensitive')]);

    expect($staff->tokens()->where('name', 'Refund bot')->exists())->toBeFalse();
    Notification::assertNothingSent();

    // A non sensitive token saves with the general default term.
    Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')
        ->set('tokenName', 'Catalog reader')
        ->call('toggleResource', 'products', 'read')
        ->call('saveToken')
        ->assertHasNoErrors();
    expect($staff->tokens()->where('name', 'Catalog reader')->firstOrFail()->expires_at?->format('Y-m-d'))->toBe(now()->addDays(90)->format('Y-m-d'));
    Notification::assertNothingSent();
});

test('creating a sensitive token asks for the password and emails the owner', function () {
    Notification::fake();
    $staff = $this->createStaff();

    $component = Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')
        ->set('tokenName', 'Refund bot')
        ->call('toggleResource', 'payments', 'write')
        ->call('saveToken')
        ->assertSet('showingPasswordConfirmation', true);
    expect($staff->tokens()->where('name', 'Refund bot')->exists())->toBeFalse();

    $component->set('recentPassword', 'password')->call('confirmRecentPassword')->assertHasNoErrors();

    $token = $staff->tokens()->where('name', 'Refund bot')->firstOrFail();
    expect($token->expires_at?->format('Y-m-d'))->toBe(now()->addDays(30)->format('Y-m-d'))
        ->and(AuditLog::query()->where('action', 'api_token.created')->latest('id')->first()?->properties['sensitive'] ?? null)->toBeTrue();

    Notification::assertSentTo($staff, SensitiveApiTokenIssued::class, function (SensitiveApiTokenIssued $notification) use ($staff): bool {
        $mail = $notification->toMail($staff);

        return $notification->tokenName === 'Refund bot'
            && in_array('payments.refund', $notification->sensitiveAbilities, true)
            && ! in_array('payments.view', $notification->sensitiveAbilities, true)
            && str_contains($mail->subject, 'Refund bot');
    });
});

test('a token that gains sensitive access on edit notifies the owner once', function () {
    Notification::fake();
    $staff = $this->createStaff();
    $token = $staff->createToken('Orders', ['orders.view'])->accessToken;
    session(['auth.password_confirmed_at' => time(), 'auth.password_confirmed_user_id' => $staff->id]);

    Livewire::actingAs($staff)->test(ApiTokens::class)->call('edit', $token->id)
        ->call('toggleResource', 'orders', 'write')
        ->call('saveToken')
        ->assertHasNoErrors();
    Notification::assertSentToTimes($staff, SensitiveApiTokenIssued::class, 1);
    expect($token->fresh()->expires_at)->not->toBeNull();

    Livewire::actingAs($staff)->test(ApiTokens::class)->call('edit', $token->id)
        ->set('tokenName', 'Orders renamed')
        ->call('saveToken')
        ->assertHasNoErrors();
    Notification::assertSentToTimes($staff, SensitiveApiTokenIssued::class, 1);
});

test('sensitive management api writes are audited with the token, actor and ip', function () {
    $staff = $this->createStaff([], ['payments.record', 'orders.view']);
    $order = sensitivePendingOrder();
    $token = $staff->createToken('Bank sync', ['payments.record', 'orders.view'], now()->addDays(30));

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->asToken($token->plainTextToken)
        ->postJson('/api/v1/admin/orders/'.$order->id.'/payments', ['reference' => 'BANK-1'])
        ->assertOk();

    $log = AuditLog::query()->where('action', 'api.sensitive_request')->latest('id')->firstOrFail();
    expect($log->actor_id)->toBe($staff->id)
        ->and($log->actor_type)->toBe('staff')
        ->and($log->ip)->toBe('203.0.113.7')
        ->and($log->outcome)->toBe('success')
        ->and($log->status_code)->toBe(200)
        ->and($log->category)->toBe('security')
        ->and($log->properties['abilities'])->toBe(['payments.record'])
        ->and($log->properties['user_id'])->toBe($staff->id)
        ->and($log->properties['via'])->toBe(['type' => 'personal_access_token', 'id' => $token->accessToken->id, 'name' => 'Bank sync']);

    // Reads and non sensitive writes are not part of this trail.
    $count = AuditLog::query()->where('action', 'api.sensitive_request')->count();
    $this->asToken($token->plainTextToken)->getJson('/api/v1/admin/orders')->assertOk();
    expect(AuditLog::query()->where('action', 'api.sensitive_request')->count())->toBe($count);
});

test('denied sensitive api writes are audited as denied', function () {
    $staff = $this->createStaff([], ['payments.record', 'orders.view']);
    $order = sensitivePendingOrder();
    $token = $staff->createToken('Reader', ['orders.view'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/payments')->assertForbidden();

    $log = AuditLog::query()->where('action', 'api.sensitive_request')->latest('id')->firstOrFail();
    expect($log->outcome)->toBe('denied')
        ->and($log->status_code)->toBe(403)
        ->and($log->properties['via']['name'])->toBe('Reader');
});

test('the password grant does not issue sensitive tokens to staff', function () {
    $staff = $this->createStaff();

    $this->postJson('/api/v1/auth/tokens', ['email' => $staff->email, 'password' => 'password', 'name' => 'Script'])
        ->assertForbidden()
        ->assertJsonPath('code', 'sensitive_abilities_require_admin');
    $this->postJson('/api/v1/auth/tokens', ['email' => $staff->email, 'password' => 'password', 'name' => 'Script', 'abilities' => ['payments.refund']])
        ->assertForbidden();
    expect($staff->tokens()->count())->toBe(0);

    $this->postJson('/api/v1/auth/tokens', [
        'email' => $staff->email,
        'password' => 'password',
        'name' => 'Reader',
        'abilities' => ['products.view'],
        'two_factor_code' => (new Google2FA)->getCurrentOtp((string) $staff->two_factor_secret),
    ])->assertCreated();

    // Customers hold no sensitive permission, so their full access token is unchanged.
    $customer = Customer::factory()->create();
    $this->postJson('/api/v1/auth/tokens', ['email' => $customer->email, 'password' => 'password', 'name' => 'App'])
        ->assertCreated();
});
