<?php

declare(strict_types=1);

/**
 * Fixtures for the customer account browser specs. Included by e2e/prepare-admin.php after the identities
 * exist (`$identities`, `$makeCustomer` and `$app` come from there).
 *
 * One customer, `e2e-account@example.test`, owns something on every account page: paid orders that grant a
 * download, a code, a ticket and a service, a physical order with a return, a subscription, a domain, store
 * credit, a notification, a referral code and a support ticket. Everything is created once, so a rerun
 * against the same database does not duplicate it.
 */

use Agovena\Modules\DigitalDelivery\DigitalSecretFulfillmentService;
use Agovena\Modules\Domains\Models\DomainRegistration;
use Agovena\Modules\Provisioning\ProvisioningService;
use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Invoices\IssueCreditNote;
use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Payments\CompleteDirectPayment;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Physical\Models\ReturnRequest;
use App\Agovena\Physical\ReturnRequestService;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\SubscriptionService;
use App\Agovena\Support\CreateTicket;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerCreditEntry;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ReferralCode;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;

/** @var array<string, array{email: string, password: string, secret: ?string, name: string}> $identities */
$accountUser = User::query()->where('email', $identities['account']['email'])->firstOrFail();
$accountUser->forceFill(['email_verified_at' => now()])->save();
$account = $accountUser->ensureCustomer();

$emptyUser = User::query()->where('email', $identities['account-empty']['email'])->firstOrFail();
$emptyUser->forceFill(['email_verified_at' => now()])->save();
$emptyUser->ensureCustomer();

$modulesForAccount = $app->make(ModuleManager::class);
foreach (['digital-delivery', 'domains'] as $moduleId) {
    if (! $modulesForAccount->isInstalled($moduleId)) {
        $modulesForAccount->install($moduleId);
    }
    $modulesForAccount->enable($moduleId);
}
$app->make(SyncRegisteredPermissions::class)(force: true);

/**
 * Places a paid order for the account customer without a cart or a request, then lets the paid event run
 * so every enabled module grants what it owns (entitlement, code, ticket, service, subscription).
 *
 * @param  list<array{slug: string, quantity: int}>  $lines
 */
$placeAccountOrder = function (string $number, array $lines, bool $paid = true) use ($account, $app): Order {
    $existing = Order::query()->where('number', $number)->first();
    if ($existing !== null) {
        return $existing;
    }

    $total = 0;
    $rows = [];
    foreach ($lines as $line) {
        $product = Product::query()->where('slug', $line['slug'])->firstOrFail();
        $lineTotal = $product->price_amount * $line['quantity'];
        $total += $lineTotal;
        $rows[] = [$product, $line['quantity'], $lineTotal];
    }

    $order = Order::query()->create([
        'number' => $number,
        'status' => OrderStatus::Pending,
        'customer_id' => $account->id,
        'customer_name' => $account->name,
        'customer_email' => $account->email,
        'subtotal_amount' => $total,
        'total_amount' => $total,
        'currency' => 'EUR',
        'billing_name' => $account->name,
        'billing_line1' => 'Account Street 1',
        'billing_city' => 'Amsterdam',
        'billing_postal_code' => '1000 AA',
        'billing_country' => 'NL',
    ]);

    foreach ($rows as [$product, $quantity, $lineTotal]) {
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'label' => $product->name,
            'quantity' => $quantity,
            'unit_amount' => $product->price_amount,
            'line_total_amount' => $lineTotal,
            'currency' => 'EUR',
        ]);
    }

    Payment::query()->create([
        'order_id' => $order->id,
        'amount' => $total,
        'currency' => 'EUR',
        'method' => 'manual',
        'status' => PaymentStatus::Pending,
    ]);

    $order = $order->fresh(['items', 'payment']);
    if ($paid) {
        $app->make(CompleteDirectPayment::class)->handle($order, 'manual');
        $order = $order->fresh(['items', 'payment']);
        $app->make(IssueInvoiceFromOrder::class)->handle($order);
    }

    return $order;
};

// A code product with a pool, so the Keys and codes page shows a delivered code.
$accountKeys = Product::query()->where('slug', 'e2e-keys')->firstOrFail();
$secrets = $app->make(DigitalSecretFulfillmentService::class);
if ($secrets->availableCount((int) $accountKeys->id) < 1 && ! Order::query()->where('number', 'E2E-ACC-KEYS')->exists()) {
    $secrets->addPoolItems(
        $accountKeys,
        ['E2E-KEY-'.strtoupper(bin2hex(random_bytes(3))), 'E2E-KEY-'.strtoupper(bin2hex(random_bytes(3)))],
    );
}

$placeAccountOrder('E2E-ACC-DIGITAL', [['slug' => 'e2e-digital', 'quantity' => 1]]);
$physicalOrder = $placeAccountOrder('E2E-ACC-PHYSICAL', [['slug' => 'e2e-physical', 'quantity' => 2]]);
$placeAccountOrder('E2E-ACC-TICKET', [['slug' => 'e2e-ticket', 'quantity' => 1]]);
$placeAccountOrder('E2E-ACC-KEYS', [['slug' => 'e2e-keys', 'quantity' => 1]]);
$vpsOrder = $placeAccountOrder('E2E-ACC-VPS', [['slug' => 'e2e-vps', 'quantity' => 1]]);
// The subscription and the service are created from the paid order, like the Admin fixtures do.
if (! Subscription::query()->where('customer_id', $account->id)->exists()) {
    $app->make(SubscriptionService::class)->createFromPaidOrder($vpsOrder);
    $app->make(ProvisioningService::class)->createFromPaidOrder($vpsOrder);
}
// An unpaid order shows the pending states.
$placeAccountOrder('E2E-ACC-PENDING', [['slug' => 'e2e-physical', 'quantity' => 1]], paid: false);

// A nested category chain for the configuration breadcrumb: Home / Departments / Hosting / Nova VPS / Configuration.
$departments = Category::query()->updateOrCreate(
    ['slug' => 'e2e-departments'],
    ['name' => 'E2E Departments', 'is_active' => true, 'parent_id' => null],
);
$hosting = Category::query()->updateOrCreate(
    ['slug' => 'e2e-hosting'],
    ['name' => 'E2E Hosting', 'is_active' => true, 'parent_id' => $departments->id],
);
Product::query()->where('slug', 'e2e-vps')->update(['category_id' => $hosting->id]);

// A return request on the physical order.
if (! ReturnRequest::query()->where('order_id', $physicalOrder->id)->exists()) {
    $returns = $app->make(ReturnRequestService::class);
    $line = $returns->eligibleItems($physicalOrder)->first();
    if ($line !== null) {
        $returns->requestFromCustomer($physicalOrder, [['order_item_id' => (int) $line->id, 'quantity' => 1]], 'E2E fixture return', $account);
    }
}

// A domain registration (the Domains page lists what the customer owns).
if (! DomainRegistration::query()->where('domain_name', 'e2e-account.example.test')->exists()) {
    DomainRegistration::query()->create([
        'number' => 'DOM-E2EACC01',
        'order_id' => $physicalOrder->id,
        'product_id' => Product::query()->where('slug', 'e2e-physical')->value('id'),
        'customer_id' => $account->id,
        'customer_email' => $account->email,
        'customer_name' => $account->name,
        'domain_name' => 'e2e-account.example.test',
        'status' => 'active',
    ]);
}

// A credit note on the digital order's invoice, so the credit note page of the account exists.
$accountInvoice = Invoice::query()->whereHas('order', fn ($query) => $query->where('number', 'E2E-ACC-DIGITAL'))->first();
$accountStaff = User::query()->where('email', 'e2e-owner-target@example.test')->first();
if ($accountInvoice !== null && $accountStaff !== null && ! CreditNote::query()->where('invoice_id', $accountInvoice->id)->exists()) {
    $app->make(IssueCreditNote::class)->handle(
        $accountInvoice,
        $accountStaff,
        'E2E account credit note',
        [(int) $accountInvoice->items()->value('id') => 1],
    );
}

// Store credit, an address, a notification, a referral code and a support ticket.
if (! CustomerCreditEntry::query()->where('customer_id', $account->id)->exists()) {
    $app->make(CustomerCreditLedger::class)->credit($account, 2500, 'E2E fixture credit');
}
if (! CustomerAddress::query()->where('customer_id', $account->id)->exists()) {
    CustomerAddress::query()->create([
        'customer_id' => $account->id,
        'type' => 'billing',
        'name' => $account->name,
        'line1' => 'Account Street 1',
        'city' => 'Amsterdam',
        'postal_code' => '1000 AA',
        'country' => 'NL',
        'is_default' => true,
    ]);
}
if (! UserNotification::query()->where('user_id', $accountUser->id)->exists()) {
    UserNotification::query()->create([
        'user_id' => $accountUser->id,
        'key' => 'e2e.fixture',
        'title' => 'E2E fixture notification',
        'body' => 'Your fixture order has shipped.',
        'action_url' => '/account/orders',
    ]);
    UserNotification::query()->create([
        'user_id' => $accountUser->id,
        'key' => 'e2e.fixture.read',
        'title' => 'E2E read notification',
        'body' => 'An older notification that was read.',
        'read_at' => now(),
    ]);
}
if (! ReferralCode::query()->where('customer_id', $account->id)->exists()) {
    ReferralCode::query()->create([
        'customer_id' => $account->id,
        'code' => 'E2EACCOUNT',
        'is_active' => true,
        'reward_percentage' => 5,
        'window_days' => 30,
    ]);
}
if (! Ticket::query()->where('subject', 'E2E account support ticket')->exists()) {
    $app->make(CreateTicket::class)->handle($account, 'E2E account support ticket', 'Hello, a question about my account.');
}

fwrite(STDOUT, "E2E account fixtures ready.\n");
