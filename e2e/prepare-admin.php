<?php

declare(strict_types=1);

/**
 * Fixtures for the Admin browser specs. Included by e2e/prepare.php after the bootstrap, so the
 * application is already booted. Everything here is prefixed with `e2e-` so a rerun against the
 * same database refreshes the fixtures (and rotates the credentials) instead of duplicating them.
 *
 * The generated identities (email, password, TOTP secret) are written to
 * storage/framework/testing/e2e-identities.json, which is git-ignored. The specs read that file;
 * no credential is committed.
 */

use Agovena\Modules\Provisioning\ProvisioningService;
use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Auth\TwoFactorThrottle;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Availability\InventoryService;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Agovena\Recurring\SubscriptionService;
use App\Agovena\Support\CreateTicket;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

$app->make(SyncRegisteredPermissions::class)(force: true);
$totp = $app->make(TotpTwoFactor::class);

$identitiesPath = storage_path('framework/testing/e2e-identities.json');

/** @var array<string, array{email: string, password: string, secret: ?string, name: string}> $identities */
$identities = [];

/**
 * @param  list<string>|null  $roles  Role names to assign; null leaves the account without Admin access.
 */
$makeIdentity = function (string $key, string $name, ?array $roles, bool $twoFactor = true) use (&$identities, $totp): User {
    $email = 'e2e-'.$key.'@example.test';
    // Credentials are rotated on every run. A TOTP code is accepted once per secret and failed codes are
    // throttled per account, so a fresh secret is what lets the specs be rerun straight away.
    $password = bin2hex(random_bytes(10)).'-Aa1';
    $secret = $twoFactor ? $totp->generateSecret() : null;

    $user = User::query()->updateOrCreate(['email' => $email], [
        'name' => $name,
        'password' => Hash::make($password),
    ]);
    $user->forceFill([
        'email_verified_at' => now(),
        'two_factor_secret' => $secret,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => $secret === null ? null : now(),
    ])->save();

    if ($roles !== null) {
        $user->syncRoles($roles);
    }

    app(TwoFactorThrottle::class)->succeeded($user, '127.0.0.1');
    $identities[$key] = ['email' => $email, 'password' => $password, 'secret' => $secret, 'name' => $name];

    return $user;
};

Role::findOrCreate('owner', User::GUARD);

$makeRole = function (string $name, array $permissions): Role {
    $role = Role::findOrCreate($name, User::GUARD);
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, User::GUARD);
    }
    $role->syncPermissions($permissions);

    return $role;
};

$makeRole('e2e-customer-viewer', ['customers.view']);
$makeRole('e2e-customer-manager', ['customers.view', 'customers.manage']);
// A staff role that holds no permission at all: it may sign in, but every Admin page has to refuse it.
$makeRole('e2e-no-access', []);

// One owner per spec file: a TOTP code is accepted once per secret, so specs that log in must not share an account.
foreach (['auth', 'orders', 'billing', 'products', 'customers', 'packages', 'settings', 'pages', 'a11y', 'system', 'backups', 'catalog', 'access', 'support', 'appearance', 'documents', 'modules', 'data', 'crawl', 'maintenance'] as $key) {
    $makeIdentity('owner-'.$key, 'E2E Owner '.ucfirst($key), ['owner']);
}
$makeIdentity('owner-target', 'E2E Protected Owner', ['owner']);
$makeIdentity('staff-empty', 'E2E Staff Without Permissions', ['e2e-no-access']);
$makeIdentity('staff-viewer', 'E2E Staff Viewer', ['e2e-customer-viewer']);
$makeIdentity('staff-manager', 'E2E Staff Manager', ['e2e-customer-manager']);
$makeIdentity('member', 'E2E Member', null, twoFactor: false);

file_put_contents(
    $identitiesPath,
    json_encode($identities, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
);

// Customers for the list, filter and pagination checks. Customer profiles follow their User.
$unusablePassword = Hash::make(bin2hex(random_bytes(16)));
$makeCustomer = function (string $email, string $name) use ($unusablePassword): Customer {
    $user = User::query()->updateOrCreate(['email' => $email], ['name' => $name, 'password' => $unusablePassword]);
    $user->forceFill(['email_verified_at' => now()])->save();

    return $user->ensureCustomer();
};

for ($i = 1; $i <= 30; $i++) {
    $label = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
    $makeCustomer('e2e-listing-'.$label.'@example.test', 'Listing Customer '.$label);
}

// Orders. Quantities are large so credit notes can be issued on every rerun.
$orderCustomer = $makeCustomer('e2e-order-customer@example.test', 'Olga Orderer');

$makeOrder = function (string $number, OrderStatus $status, bool $paid) use ($orderCustomer): Order {
    $order = Order::query()->create([
        'number' => $number,
        'status' => $status,
        'customer_id' => $orderCustomer->id,
        'customer_name' => $orderCustomer->name,
        'customer_email' => $orderCustomer->email,
        'subtotal_amount' => 5000,
        'total_amount' => 5000,
        'currency' => 'EUR',
    ]);

    OrderItem::query()->create([
        'order_id' => $order->id,
        'product_id' => Product::query()->where('slug', 'e2e-physical')->value('id'),
        'label' => 'E2E Desk lamp',
        'quantity' => 50,
        'unit_amount' => 100,
        'line_total_amount' => 5000,
        'currency' => 'EUR',
    ]);

    Payment::query()->create([
        'order_id' => $order->id,
        'amount' => 5000,
        'currency' => 'EUR',
        'method' => 'manual',
        'status' => $paid ? PaymentStatus::Paid : PaymentStatus::Pending,
        'paid_at' => $paid ? now() : null,
    ]);

    return $order;
};

// One paid order with its invoice for the invoice and credit note specs. It is never consumed.
if (! Order::query()->where('number', 'E2E-ORDER-PAID')->exists()) {
    $app->make(IssueInvoiceFromOrder::class)->handle($makeOrder('E2E-ORDER-PAID', OrderStatus::Paid, true));
}

// A paid subscription order with its subscription and service instance, for the subscription and provisioning
// pages. Created once and never consumed.
if (! Order::query()->where('number', 'E2E-ORDER-SUB')->exists()) {
    $vps = Product::query()->where('slug', 'e2e-vps')->firstOrFail();
    $subOrder = Order::query()->create([
        'number' => 'E2E-ORDER-SUB',
        'status' => OrderStatus::Paid,
        'customer_id' => $orderCustomer->id,
        'customer_name' => $orderCustomer->name,
        'customer_email' => $orderCustomer->email,
        'subtotal_amount' => 4000,
        'total_amount' => 4000,
        'currency' => 'EUR',
    ]);
    OrderItem::query()->create([
        'order_id' => $subOrder->id,
        'product_id' => $vps->id,
        'label' => 'E2E Nova VPS',
        'quantity' => 1,
        'unit_amount' => 4000,
        'line_total_amount' => 4000,
        'currency' => 'EUR',
    ]);
    Payment::query()->create([
        'order_id' => $subOrder->id,
        'amount' => 4000,
        'currency' => 'EUR',
        'method' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
    ]);
    $subOrder = $subOrder->fresh(['items', 'payment']);
    $app->make(SubscriptionService::class)->createFromPaidOrder($subOrder);
    $app->make(ProvisioningService::class)->createFromPaidOrder($subOrder);
}

// Two mail log rows for the Email log page: one sent, one that failed. Refreshed on every run.
\App\Models\EmailLog::query()->where('to', 'like', 'e2e-maillog-%')->delete();
\App\Models\EmailLog::query()->create([
    'to' => 'e2e-maillog-sent@example.test',
    'subject' => 'E2E order confirmation',
    'notification_key' => 'order_placed',
    'status' => 'sent',
    'created_at' => now(),
]);
\App\Models\EmailLog::query()->create([
    'to' => 'e2e-maillog-failed@example.test',
    'subject' => 'E2E invoice issued',
    'notification_key' => 'invoice_issued',
    'status' => 'failed',
    'error' => 'Connection refused (E2E fixture)',
    'created_at' => now(),
]);

// An open support ticket that the support spec answers. Created once.
if (! \App\Models\Ticket::query()->where('subject', 'E2E Where is my order')->exists()) {
    $app->make(CreateTicket::class)->handle($orderCustomer, 'E2E Where is my order', 'Hello, when does my order arrive?');
}

// A product with the inventory capability for the Inventory page. It stays a draft, so it never shows on the storefront.
$stockProduct = Product::query()->updateOrCreate(['slug' => 'e2e-stock-mug'], [
    'name' => 'E2E Stock mug',
    'sku' => 'E2E-STOCK-MUG',
    'description' => 'Inventory page fixture',
    'status' => ProductStatus::Draft,
    'price_amount' => 900,
    'currency' => 'EUR',
]);
$stockCapabilities = $app->make(ProductCapabilityManager::class);
$stockCapabilities->enable($stockProduct, 'physical');
$stockCapabilities->enable($stockProduct, 'inventory');
$app->make(InventoryService::class)->setQuantity($stockProduct, 25, true, false);

// A second paid order with an invoice, for the refund and debit note specs. Those consume its refundable
// amount, so the invoice and credit note specs keep the first one untouched. Never consumed completely.
if (! Order::query()->where('number', 'E2E-ORDER-DOCS')->exists()) {
    $app->make(IssueInvoiceFromOrder::class)->handle($makeOrder('E2E-ORDER-DOCS', OrderStatus::Paid, true));
}

// A draft product with a pool of codes for the Digital delivery page. It never shows on the storefront.
$keysProduct = Product::query()->updateOrCreate(['slug' => 'e2e-keys'], [
    'name' => 'E2E Keys',
    'sku' => 'E2E-KEYS',
    'description' => 'Digital delivery page fixture',
    'status' => ProductStatus::Draft,
    'price_amount' => 500,
    'currency' => 'EUR',
]);
$app->make(ProductCapabilityManager::class)->enable($keysProduct, 'digital_secret', ['source' => 'pool']);

// Pending orders the status specs consume (record payment, cancel). Topped up on every run so a rerun
// against the same database always finds fresh ones.
foreach (['E2E-PAY', 'E2E-CANCEL'] as $prefix) {
    $pending = Order::query()
        ->where('number', 'like', $prefix.'-%')
        ->where('status', OrderStatus::Pending)
        ->count();

    for ($i = $pending; $i < 6; $i++) {
        $makeOrder($prefix.'-'.now()->format('mdHis').'-'.$i, OrderStatus::Pending, false);
    }
}

// A provisioning Extension with fake secrets for the Extensions spec. It is enabled so its Settings dialog is
// reachable, but it has no provisioning Product and the specs never use "Test connection", so no provider is
// contacted. It is not a payment Extension, which keeps it out of the storefront checkout.
$extensions = $app->make(ExtensionManager::class);
if (! $extensions->isInstalled('pterodactyl')) {
    $extensions->install('pterodactyl');
}
$extensions->enable('pterodactyl');
$extensionSettings = $app->make(ExtensionSettingsRepository::class);
$extensionSettings->set('pterodactyl', 'panel_url', 'https://panel.example.test');
$extensionSettings->set('pterodactyl', 'application_api_key', 'e2e-fake-application-secret-4f9c1d', secret: true);
$extensionSettings->set('pterodactyl', 'client_api_key', 'e2e-fake-client-secret-77ab20', secret: true);

fwrite(STDOUT, "E2E admin identities and billing fixtures ready.\n");
