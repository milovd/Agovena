<?php

declare(strict_types=1);

use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerCreditEntry;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\ResetCustomerPassword;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

function apiAccountCustomer(): Customer
{
    $user = User::factory()->create(['email' => 'account-'.uniqid().'@example.com']);
    $user->forceFill(['email_verified_at' => now()])->save();

    return $user->ensureCustomer()->load('user');
}

test('management api adjusts customer credit with a reason and refuses overdrafts', function () {
    $staff = $this->createStaff([], ['customers.manage']);
    $token = $staff->createToken('Customers', ['customers.manage'])->plainTextToken;
    $customer = apiAccountCustomer();
    $path = '/api/v1/admin/customers/'.$customer->id.'/credit-adjustments';

    $this->asToken($token)->postJson($path, ['type' => 'credit', 'amount' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount', 'reason']);
    $this->asToken($token)->postJson($path, ['type' => 'credit', 'amount' => 2500, 'reason' => 'Goodwill for late delivery'])
        ->assertCreated()
        ->assertJsonPath('data.entry_type', 'credit')
        ->assertJsonPath('data.amount', 2500)
        ->assertJsonPath('data.balance_after', 2500)
        ->assertJsonPath('data.staff_user_id', $staff->id)
        ->assertJsonPath('meta.balance', 2500)
        ->assertJsonPath('meta.available', 2500);
    $this->asToken($token)->postJson($path, ['type' => 'debit', 'amount' => 9999, 'reason' => 'Correction'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
    $this->asToken($token)->postJson($path, ['type' => 'debit', 'amount' => 500, 'reason' => 'Correction'])
        ->assertCreated()
        ->assertJsonPath('meta.balance', 2000);

    expect(CustomerCreditEntry::query()->where('customer_id', $customer->id)->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'customer_credit.adjusted')->where('subject_id', $customer->id)->count())->toBe(2);
});

test('management api sends a password reset email without exposing or setting a password', function () {
    Notification::fake();
    $staff = $this->createStaff([], ['customers.manage']);
    $token = $staff->createToken('Customers', ['customers.manage'])->plainTextToken;
    $customer = apiAccountCustomer();
    $hash = $customer->user->password;

    $response = $this->asToken($token)->postJson('/api/v1/admin/customers/'.$customer->id.'/password-reset')
        ->assertOk()
        ->assertExactJson(['ok' => true]);

    Notification::assertSentTo($customer->user, ResetCustomerPassword::class);
    expect($customer->user->fresh()->password)->toBe($hash)
        ->and($response->getContent())->not->toContain('token')
        ->and(AuditLog::query()->where('action', 'customer.password_reset_sent')->where('subject_id', $customer->id)->exists())->toBeTrue();

    $this->asToken($token)->postJson('/api/v1/admin/customers/'.$customer->id.'/password-reset')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

test('management api disables customer two factor and toggles email verification as explicit actions', function () {
    $staff = $this->createStaff([], ['customers.manage']);
    $token = $staff->createToken('Customers', ['customers.manage'])->plainTextToken;
    $customer = apiAccountCustomer();
    $customer->user->forceFill(['two_factor_secret' => app(TotpTwoFactor::class)->generateSecret(), 'two_factor_confirmed_at' => now()])->save();

    $response = $this->asToken($token)->postJson('/api/v1/admin/customers/'.$customer->id.'/two-factor/disable')
        ->assertOk()
        ->assertJsonPath('data.two_factor_enabled', false);
    expect($response->getContent())->not->toContain('two_factor_secret')
        ->and($customer->user->fresh()->two_factor_secret)->toBeNull()
        ->and(AuditLog::query()->where('action', 'customer.two_factor_disabled')->where('subject_id', $customer->id)->exists())->toBeTrue();

    $this->asToken($token)->postJson('/api/v1/admin/customers/'.$customer->id.'/email-verification', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('verified');
    $this->asToken($token)->postJson('/api/v1/admin/customers/'.$customer->id.'/email-verification', ['verified' => false])
        ->assertOk()
        ->assertJsonPath('data.email_verified_at', null);
});

test('management api anonymizes a customer and keeps statutory records', function () {
    $staff = $this->createStaff([], ['customers.manage']);
    $token = $staff->createToken('Customers', ['customers.manage'])->plainTextToken;
    $customer = apiAccountCustomer();
    Order::factory()->create(['customer_id' => $customer->id]);

    $this->asToken($token)->deleteJson('/api/v1/admin/customers/'.$customer->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer');
    $this->asToken($token)->postJson('/api/v1/admin/customers/'.$customer->id.'/anonymize')
        ->assertOk()
        ->assertJsonPath('data.email', 'deleted+'.$customer->id.'@anonymized.invalid');
    $this->asToken($token)->postJson('/api/v1/admin/customers/'.$customer->id.'/password-reset')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer');

    expect(Order::query()->where('customer_id', $customer->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'customer.anonymized')->where('subject_id', $customer->id)->exists())->toBeTrue();
});

test('management api fully deletes a customer without records and never a staff account', function () {
    $staff = $this->createStaff([], ['customers.manage']);
    $token = $staff->createToken('Customers', ['customers.manage'])->plainTextToken;
    $customer = apiAccountCustomer();
    $customer->user->createToken('Customer app', ['account:read']);

    $this->asToken($token)->deleteJson('/api/v1/admin/customers/'.$customer->id)->assertOk()->assertJsonPath('ok', true);
    expect(Customer::query()->whereKey($customer->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($customer->user_id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'customer.deleted')->exists())->toBeTrue();

    $staffCustomer = $this->createStaff()->ensureCustomer();
    $this->asToken($token)->deleteJson('/api/v1/admin/customers/'.$staffCustomer->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer');
});

test('management api edits invoice contact, billing and merchant details', function () {
    $staff = $this->createStaff([], ['invoices.update']);
    $token = $staff->createToken('Invoices', ['invoices.update'])->plainTextToken;
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create(['price_amount' => 1000]);
    $order = Order::factory()->create(['customer_id' => $customer->id, 'customer_name' => $customer->name, 'customer_email' => $customer->email, 'subtotal_amount' => 1000, 'total_amount' => 1000]);
    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_amount' => 1000, 'line_total_amount' => 1000]);
    Payment::factory()->create(['order_id' => $order->id, 'amount' => 1000, 'status' => PaymentStatus::Pending]);
    app(IssueInvoiceFromOrder::class)->handle($order->fresh());
    $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();
    $total = $invoice->total_amount;

    $this->asToken($token)->patchJson('/api/v1/admin/invoices/'.$invoice->id, ['customer_email' => 'not-an-email', 'billing' => ['country' => 'NLD']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['customer_email', 'billing.country']);
    $this->asToken($token)->patchJson('/api/v1/admin/invoices/'.$invoice->id, [
        'customer_name' => 'Acme Purchasing',
        'billing' => ['company' => 'Acme BV', 'country' => 'be', 'line2' => ''],
        'merchant_name' => 'Agovena Store',
        'total_amount' => 1,
    ])
        ->assertOk()
        ->assertJsonPath('data.customer.name', 'Acme Purchasing')
        ->assertJsonPath('data.customer.email', $customer->email)
        ->assertJsonPath('data.billing.company', 'Acme BV')
        ->assertJsonPath('data.merchant.name', 'Agovena Store')
        ->assertJsonPath('data.total_amount', $total);

    $invoice->refresh();
    expect($invoice->billing_company)->toBe('Acme BV')
        ->and($invoice->billing_country)->toBe('BE')
        ->and($invoice->billing_line2)->toBeNull()
        ->and($invoice->merchant_name)->toBe('Agovena Store')
        ->and(AuditLog::query()->where('action', 'invoice.updated')->where('subject_id', $invoice->id)->exists())->toBeTrue();
});

/**
 * An account with Admin access and a given set of permissions, as a customer record.
 *
 * @param  list<string>  $permissions
 */
function apiProtectedCustomer(array $permissions): Customer
{
    $role = Role::findOrCreate('qa-fix-o1-'.uniqid(), User::GUARD);
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, User::GUARD);
    }
    $role->syncPermissions($permissions);
    $user = User::factory()->create(['email' => 'qa-fix-o1-'.uniqid().'@example.com']);
    $user->forceFill(['email_verified_at' => now()])->save();
    $user->syncRoles([$role]);

    return $user->ensureCustomer()->load('user');
}

/**
 * @return array<string, mixed>
 */
function apiCustomerData(Customer $customer): array
{
    $customer->refresh();

    return [
        'name' => $customer->name,
        'email' => $customer->email,
        'anonymized_at' => $customer->anonymized_at,
        'user_email' => $customer->user?->email,
        'entries' => CustomerCreditEntry::query()->where('customer_id', $customer->id)->count(),
        'two_factor' => (string) $customer->user?->two_factor_confirmed_at,
    ];
}

dataset('protected customer api actions', [
    'credit' => ['POST', '/credit-adjustments', ['type' => 'credit', 'amount' => 2500, 'reason' => 'Qa fix o1 goodwill']],
    'debit' => ['POST', '/credit-adjustments', ['type' => 'debit', 'amount' => 100, 'reason' => 'Qa fix o1 correction']],
    'profile update' => ['PATCH', '', ['name' => 'Qa Fix O1 Renamed', 'email' => 'qa-fix-o1-renamed@example.com']],
    'password reset' => ['POST', '/password-reset', []],
    'two factor disable' => ['POST', '/two-factor/disable', []],
    'email verification' => ['POST', '/email-verification', ['verified' => false]],
    'anonymize' => ['POST', '/anonymize', []],
    'delete' => ['DELETE', '', []],
]);

test('management api refuses account and store credit changes on an owner account for a non-owner token', function (string $method, string $suffix, array $payload) {
    $owner = $this->createStaff();
    $customer = $owner->ensureCustomer()->load('user');
    $before = apiCustomerData($customer);
    $staff = $this->createStaff([], ['customers.view', 'customers.manage']);
    $token = $staff->createToken('Customers', ['customers.manage'])->plainTextToken;

    $this->asToken($token)->json($method, '/api/v1/admin/customers/'.$customer->id.$suffix, $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer');

    expect(apiCustomerData($customer))->toBe($before);
})->with('protected customer api actions');

test('management api refuses account and store credit changes on a staff account with more permissions for a customer manager token', function (string $method, string $suffix, array $payload) {
    $customer = apiProtectedCustomer(['customers.view', 'customers.manage', 'settings.update']);
    $before = apiCustomerData($customer);
    $staff = $this->createStaff([], ['customers.view', 'customers.manage']);
    $token = $staff->createToken('Customers', ['customers.manage'])->plainTextToken;

    $this->asToken($token)->json($method, '/api/v1/admin/customers/'.$customer->id.$suffix, $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer');

    expect(apiCustomerData($customer))->toBe($before);
})->with('protected customer api actions');

test('management api lets an owner token adjust store credit on an owner and a staff account', function () {
    $owner = $this->createStaff();
    $token = $owner->createToken('Owner', ['customers.manage'])->plainTextToken;
    $staffCustomer = apiProtectedCustomer(['customers.view', 'customers.manage', 'settings.update']);

    $this->asToken($token)->postJson('/api/v1/admin/customers/'.$staffCustomer->id.'/credit-adjustments', ['type' => 'credit', 'amount' => 1200, 'reason' => 'Qa fix o1 goodwill'])
        ->assertCreated()
        ->assertJsonPath('meta.balance', 1200);
    $this->asToken($token)->postJson('/api/v1/admin/customers/'.$owner->ensureCustomer()->id.'/credit-adjustments', ['type' => 'credit', 'amount' => 300, 'reason' => 'Qa fix o1 goodwill'])
        ->assertCreated()
        ->assertJsonPath('meta.balance', 300);
});

test('management api lets a customer manager token adjust store credit and update a staff account with fewer permissions', function () {
    $customer = apiProtectedCustomer(['customers.view']);
    $staff = $this->createStaff([], ['customers.view', 'customers.manage']);
    $token = $staff->createToken('Customers', ['customers.manage'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/customers/'.$customer->id.'/credit-adjustments', ['type' => 'credit', 'amount' => 800, 'reason' => 'Qa fix o1 goodwill'])
        ->assertCreated()
        ->assertJsonPath('meta.balance', 800);
    $this->asToken($token)->patchJson('/api/v1/admin/customers/'.$customer->id, ['name' => 'Qa Fix O1 Junior'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Qa Fix O1 Junior');
});
