<?php

declare(strict_types=1);

use App\Agovena\Invoices\IssueDebitNote;
use App\Agovena\Payments\RecordManualPayment;
use App\Agovena\Physical\Enums\ReturnRequestStatus;
use App\Agovena\Physical\Enums\ShipmentStatus;
use App\Agovena\Physical\Models\ReturnRequest;
use App\Agovena\Physical\Models\Shipment;
use App\Agovena\Recurring\Enums\SubscriptionInterval;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Models\Subscription;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Page;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPlanChange;
use App\Models\ReferralAttribution;
use App\Models\ReferralCode;
use App\Models\TaxRate;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

/**
 * One record per bound route parameter. Route model binding runs before the
 * api.permission middleware, so every path must point at a real row.
 *
 * @return array<string, int|string>
 */
function managementFixtures(User $owner): array
{
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create(['price_amount' => 1000]);
    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'subtotal_amount' => 1000,
        'total_amount' => 1000,
    ]);
    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_amount' => 1000, 'line_total_amount' => 1000]);
    Payment::factory()->create(['order_id' => $order->id, 'amount' => 1000, 'status' => PaymentStatus::Pending]);
    app(RecordManualPayment::class)->handle($order->fresh(), $owner, 'MATRIX');
    $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();
    $debitNote = app(IssueDebitNote::class)->handle($invoice, $owner, 'Matrix fee', [['label' => 'Fee', 'quantity' => 1, 'unit_amount' => 100]]);
    $image = ProductImage::query()->create(['product_id' => $product->id, 'path' => 'products/matrix.jpg', 'sort' => 1]);

    return [
        'order' => $order->id,
        'invoice' => $invoice->id,
        'debitNote' => $debitNote->id,
        'product' => $product->id,
        'image' => $image->id,
        'currency' => Currency::query()->where('code', 'EUR')->value('id') ?? Currency::factory()->create()->id,
        'taxRate' => TaxRate::query()->create(['name' => 'Matrix VAT', 'rate_bps' => 2100, 'country' => 'NL'])->id,
        'user' => $owner->id,
        'role' => Role::findOrCreate('matrix', User::GUARD)->id,
        'subscription' => Subscription::query()->create([
            'number' => 'SUB-MATRIX', 'customer_email' => $customer->email, 'status' => SubscriptionStatus::Active,
            'interval' => SubscriptionInterval::Month, 'interval_count' => 1, 'price_amount' => 1000, 'currency' => 'EUR', 'quantity' => 1,
        ])->id,
        'returnRequest' => ReturnRequest::query()->create([
            'order_id' => $order->id, 'customer_email' => $customer->email, 'status' => ReturnRequestStatus::Requested, 'requested_at' => now(),
        ])->id,
        'shipment' => Shipment::query()->create(['order_id' => $order->id, 'status' => ShipmentStatus::Pending, 'shipping_amount' => 0, 'currency' => 'EUR'])->id,
        'auditLog' => (int) AuditLog::query()->max('id'),
        'group' => 'general',
        'page' => Page::query()->create(['title' => 'Matrix', 'slug' => 'matrix', 'status' => 'draft'])->id,
        'handle' => 'header',
        'item' => MenuItem::query()->create([
            'menu_id' => Menu::query()->firstOrCreate(['handle' => 'header'], ['name' => 'Header'])->id,
            'label' => 'Matrix', 'type' => 'url', 'url' => '/matrix', 'sort' => 1,
        ])->id,
        'customer' => $customer->id,
        'planChange' => ProductPlanChange::query()->create(['from_product_id' => $product->id, 'to_product_id' => Product::factory()->create()->id, 'change_type' => 'upgrade', 'timing' => 'immediate'])->id,
        'referralCode' => ($referralCode = ReferralCode::query()->create(['customer_id' => $customer->id, 'code' => 'MATRIX1', 'is_active' => true]))->id,
        'referral' => ReferralAttribution::query()->create([
            'order_id' => Order::factory()->create()->id, 'referral_code_id' => $referralCode->id, 'referrer_customer_id' => $customer->id,
            'code_snapshot' => 'MATRIX1', 'status' => 'review', 'fraud_review_required' => true,
        ])->id,
    ];
}

/** @param array<string, int|string> $fixtures */
function managementPath(string $template, array $fixtures): string
{
    return '/api/v1/admin'.preg_replace_callback('/\{(\w+)\}/', static fn (array $match): string => (string) $fixtures[$match[1]], $template);
}

dataset('management routes', [
    ['POST', '/orders', 'orders.create'],
    ['PATCH', '/orders/{order}', 'orders.update'],
    ['POST', '/orders/{order}/customer', 'orders.update'],
    ['POST', '/orders/{order}/refunds', 'payments.refund'],
    ['POST', '/orders/{order}/invoice', 'invoices.manage'],
    ['POST', '/orders/{order}/invoice/reissue', 'invoices.manage'],
    ['POST', '/orders/{order}/invoices', 'invoices.manage'],
    ['DELETE', '/orders/{order}/invoices/{invoice}', 'invoices.manage'],
    ['POST', '/invoices/{invoice}/credit-notes', 'invoices.credit'],
    ['POST', '/invoices/{invoice}/debit-notes', 'invoices.debit'],
    ['GET', '/debit-notes', 'invoices.view'],
    ['GET', '/debit-notes/{debitNote}', 'invoices.view'],
    ['GET', '/debit-notes/{debitNote}/pdf', 'invoices.view'],
    ['PATCH', '/products/{product}/prices', 'products.update'],
    ['POST', '/products/{product}/images', 'products.update'],
    ['PATCH', '/products/{product}/images/{image}', 'products.update'],
    ['DELETE', '/products/{product}/images/{image}', 'products.update'],
    ['GET', '/settings/groups', 'settings.view'],
    ['GET', '/settings/groups/{group}', 'settings.view'],
    ['PATCH', '/settings/groups/{group}', 'settings.update'],
    ['GET', '/currencies', 'currencies.view'],
    ['GET', '/currencies/{currency}', 'currencies.view'],
    ['POST', '/currencies', 'currencies.create'],
    ['PATCH', '/currencies/{currency}', 'currencies.update'],
    ['GET', '/tax-rates', 'taxes.view'],
    ['GET', '/tax-rates/{taxRate}', 'taxes.view'],
    ['POST', '/tax-rates', 'taxes.manage'],
    ['PATCH', '/tax-rates/{taxRate}', 'taxes.manage'],
    ['DELETE', '/tax-rates/{taxRate}', 'taxes.manage'],
    ['GET', '/users', 'users.view'],
    ['GET', '/users/{user}', 'users.view'],
    ['POST', '/users', 'users.create'],
    ['PATCH', '/users/{user}', 'users.update'],
    ['GET', '/roles', 'roles.view'],
    ['GET', '/roles/{role}', 'roles.view'],
    ['POST', '/roles', 'roles.create'],
    ['PATCH', '/roles/{role}', 'roles.update'],
    ['DELETE', '/roles/{role}', 'roles.delete'],
    ['GET', '/subscriptions', 'subscriptions.view'],
    ['GET', '/subscriptions/{subscription}', 'subscriptions.view'],
    ['GET', '/returns', 'returns.view'],
    ['GET', '/returns/{returnRequest}', 'returns.view'],
    ['GET', '/shipments', 'shipping.view'],
    ['GET', '/shipments/{shipment}', 'shipping.view'],
    ['GET', '/plan-changes', 'plan-changes.view'],
    ['GET', '/audit-logs', 'audit.view'],
    ['GET', '/audit-logs/{auditLog}', 'audit.view'],
    ['GET', '/referrals', 'referrals.view'],
    ['GET', '/referral-codes', 'referrals.view'],
    // Content and configuration
    ['GET', '/pages', 'pages.view'],
    ['GET', '/pages/{page}', 'pages.view'],
    ['POST', '/pages', 'pages.manage'],
    ['PATCH', '/pages/{page}', 'pages.manage'],
    ['DELETE', '/pages/{page}', 'pages.manage'],
    ['GET', '/menus', 'navigation.view'],
    ['GET', '/menus/{handle}', 'navigation.view'],
    ['POST', '/menus/{handle}/items', 'navigation.manage'],
    ['POST', '/menus/{handle}/items/reorder', 'navigation.manage'],
    ['PATCH', '/menus/{handle}/items/{item}', 'navigation.manage'],
    ['DELETE', '/menus/{handle}/items/{item}', 'navigation.manage'],
    ['GET', '/products/{product}/capabilities', 'products.view'],
    ['PATCH', '/products/{product}/capabilities', 'products.update'],
    ['POST', '/currencies/sync-rates', 'currencies.update'],
    ['POST', '/currencies/{currency}/base', 'settings.update'],
    // Commerce writes
    ['PATCH', '/returns/{returnRequest}', 'returns.manage'],
    ['POST', '/returns/{returnRequest}/approve', 'returns.manage'],
    ['POST', '/returns/{returnRequest}/reject', 'returns.manage'],
    ['POST', '/returns/{returnRequest}/receive', 'returns.manage'],
    ['POST', '/returns/{returnRequest}/restock', 'returns.manage'],
    ['POST', '/returns/{returnRequest}/complete', 'returns.manage'],
    ['POST', '/shipments/{shipment}/process', 'shipping.manage'],
    ['POST', '/shipments/{shipment}/ship', 'shipping.manage'],
    ['POST', '/shipments/{shipment}/deliver', 'shipping.manage'],
    ['POST', '/shipments/{shipment}/cancel', 'shipping.manage'],
    ['PATCH', '/shipments/{shipment}/tracking', 'shipping.manage'],
    ['POST', '/shipments/{shipment}/carrier-shipment', 'shipping.manage'],
    ['POST', '/shipments/{shipment}/sync-tracking', 'shipping.manage'],
    ['POST', '/subscriptions/{subscription}/cancel', 'subscriptions.manage'],
    ['POST', '/subscriptions/{subscription}/resume', 'subscriptions.manage'],
    ['POST', '/subscriptions/{subscription}/past-due', 'subscriptions.manage'],
    ['POST', '/subscriptions/{subscription}/renewals', 'subscriptions.manage'],
    ['POST', '/plan-changes', 'plan-changes.manage'],
    ['DELETE', '/plan-changes/{planChange}', 'plan-changes.manage'],
    ['POST', '/referral-codes', 'referrals.manage'],
    ['PATCH', '/referral-codes/{referralCode}', 'referrals.manage'],
    ['POST', '/referrals/{referral}/approve', 'referrals.manage'],
    ['POST', '/referrals/{referral}/reject', 'referrals.manage'],
    ['POST', '/customers/{customer}/credit-adjustments', 'customers.manage'],
    ['POST', '/customers/{customer}/password-reset', 'customers.manage'],
    ['POST', '/customers/{customer}/two-factor/disable', 'customers.manage'],
    ['POST', '/customers/{customer}/email-verification', 'customers.manage'],
    ['POST', '/customers/{customer}/anonymize', 'customers.manage'],
    ['DELETE', '/customers/{customer}', 'customers.manage'],
    ['PATCH', '/invoices/{invoice}', 'invoices.update'],
]);

test('a management route is refused when the token lacks the ability', function (string $method, string $template, string $permission) {
    $owner = $this->createStaff();
    $path = managementPath($template, managementFixtures($owner));
    $token = $owner->createToken('Unrelated', ['customers.view'])->plainTextToken;

    $this->asToken($token)->json($method, $path)
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_scope')
        ->assertJsonPath('errors.required_ability.0', $permission);
})->with('management routes');

test('a management route is refused when the staff user lacks the permission', function (string $method, string $template, string $permission) {
    $owner = $this->createStaff();
    $path = managementPath($template, managementFixtures($owner));
    $limited = $this->createStaff([], ['customers.view']);
    $token = $limited->createToken('Wildcard', ['*'])->plainTextToken;

    $this->asToken($token)->json($method, $path)
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_permission')
        ->assertJsonPath('errors.required_permission.0', $permission);
})->with('management routes');
