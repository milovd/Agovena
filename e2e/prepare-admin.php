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

use Agovena\Modules\Events\Models\Event;
use Agovena\Modules\Provisioning\Models\ServiceInstance;
use Agovena\Modules\Provisioning\ProvisioningService;
use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Auth\TwoFactorThrottle;
use App\Agovena\Availability\InventoryService;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Imports\Platform\SourceImportManager;
use App\Agovena\Invoices\IssueCreditNote;
use App\Agovena\Invoices\IssueDebitNote;
use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Physical\Models\ReturnRequest;
use App\Agovena\Physical\ReturnRequestService;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\SubscriptionService;
use App\Agovena\Support\CreateTicket;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\DebitNote;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Page;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SourceImport;
use App\Models\Ticket;
use App\Models\TicketMessageAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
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
foreach (['auth', 'orders', 'billing', 'products', 'customers', 'packages', 'settings', 'pages', 'a11y', 'system', 'backups', 'catalog', 'access', 'support', 'appearance', 'documents', 'modules', 'data', 'crawl', 'onboarding', 'dashboard', 'maintenance', 'imports'] as $key) {
    $makeIdentity('owner-'.$key, 'E2E Owner '.ucfirst($key), ['owner']);
}
$makeIdentity('owner-target', 'E2E Protected Owner', ['owner']);
$makeIdentity('staff-empty', 'E2E Staff Without Permissions', ['e2e-no-access']);
$makeIdentity('staff-viewer', 'E2E Staff Viewer', ['e2e-customer-viewer']);
$makeIdentity('staff-manager', 'E2E Staff Manager', ['e2e-customer-manager']);
$makeIdentity('member', 'E2E Member', null, twoFactor: false);
// A customer who owns something on every account page, for the account browser specs.
$makeIdentity('account', 'E2E Account Holder', null, twoFactor: false);
// A customer with nothing yet, so the empty states of every account page render.
$makeIdentity('account-empty', 'E2E Empty Account', null, twoFactor: false);
// Customers for the sign-in page spec: one signs in with a password only, one also with a two-factor code.
$makeIdentity('customer-login', 'E2E Customer Login', null, twoFactor: false);
$makeIdentity('customer-2fa', 'E2E Customer Two Factor', null);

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
EmailLog::query()->where('to', 'like', 'e2e-maillog-%')->delete();
EmailLog::query()->create([
    'to' => 'e2e-maillog-sent@example.test',
    'subject' => 'E2E order confirmation',
    'notification_key' => 'order_placed',
    'status' => 'sent',
    'created_at' => now(),
]);
EmailLog::query()->create([
    'to' => 'e2e-maillog-failed@example.test',
    'subject' => 'E2E invoice issued',
    'notification_key' => 'invoice_issued',
    'status' => 'failed',
    'error' => 'Connection refused (E2E fixture)',
    'created_at' => now(),
]);

// An open support ticket that the support spec answers. Created once.
if (! Ticket::query()->where('subject', 'E2E Where is my order')->exists()) {
    $app->make(CreateTicket::class)->handle($orderCustomer, 'E2E Where is my order', 'Hello, when does my order arrive?');
}

// A ticket whose first message carries an image, for the attachment download route. Created once, after the
// ticket above so that one stays the first ticket the specs open.
if (! Ticket::query()->where('subject', 'E2E Photo of the damage')->exists()) {
    $photo = tempnam(sys_get_temp_dir(), 'e2e-ticket-photo');
    $canvas = imagecreatetruecolor(8, 8);
    imagepng($canvas, $photo);
    $app->make(CreateTicket::class)->handle(
        $orderCustomer,
        'E2E Photo of the damage',
        'The box arrived dented, see the photo.',
        attachments: [new UploadedFile($photo, 'e2e-damage.png', 'image/png', null, true)],
    );
    @unlink($photo);
}

// A paid order with one open return request, for the return detail page. Created once and never consumed.
if (! Order::query()->where('number', 'E2E-ORDER-RETURN')->exists()) {
    $returnOrder = $makeOrder('E2E-ORDER-RETURN', OrderStatus::Paid, true);
    $app->make(ReturnRequestService::class)->requestFromCustomer(
        $returnOrder,
        [['order_item_id' => (int) $returnOrder->items()->value('id'), 'quantity' => 1]],
        'E2E fixture return: wrong colour',
    );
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

// One credit note and one debit note that exist from the start, so the crawl spec and the document pages have
// something to open before any other spec has issued one.
$docsInvoice = Invoice::query()->whereHas('order', fn ($q) => $q->where('number', 'E2E-ORDER-DOCS'))->first();
$fixtureStaff = User::query()->where('email', 'e2e-owner-target@example.test')->firstOrFail();
if ($docsInvoice !== null && ! CreditNote::query()->where('invoice_id', $docsInvoice->id)->exists()) {
    $app->make(IssueCreditNote::class)->handle(
        $docsInvoice,
        $fixtureStaff,
        'E2E fixture credit note',
        [(int) $docsInvoice->items()->value('id') => 1],
    );
}
if ($docsInvoice !== null && ! DebitNote::query()->where('invoice_id', $docsInvoice->id)->exists()) {
    $app->make(IssueDebitNote::class)->handle(
        $docsInvoice,
        $fixtureStaff,
        'E2E fixture debit note',
        [['label' => 'E2E fixture fee', 'quantity' => 1, 'unit_amount' => 500]],
    );
}

// A published page for the Pages list and the route crawl, so they do not depend on the page spec having run.
Page::query()->updateOrCreate(['slug' => 'e2e-fixture-page'], [
    'title' => 'E2E Page fixture',
    'body' => '<p>Fixture page for the Admin browser specs.</p>',
    'body_format' => 'html',
    'status' => 'published',
]);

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

// An import session that never got a connection, so the route crawl opens the import page. It names the
// Paymenter source, which is only installed when optional-packages has the importer; without it the page says
// the source is unavailable.
SourceImport::query()->firstOrCreate(
    ['source' => 'paymenter', 'status' => SourceImport::DRAFT, 'created_by' => null],
    ['options' => SourceImportManager::defaultOptions()],
);

// Every GET route of the Admin, with a concrete URL for the ones that take parameters. The route crawl spec reads
// this file, so a page added later is crawled without anyone listing it. A route whose parameter has no fixture is
// written with a null URL, and the spec then asks for it to be named in its list of known gaps.
$firstKey = static fn (string $model, ?callable $scope = null): ?string => (function () use ($model, $scope): ?string {
    if (! class_exists($model)) {
        return null;
    }
    $query = $model::query()->orderBy('id');
    if ($scope !== null) {
        $scope($query);
    }
    $record = $query->first();

    return $record === null ? null : (string) $record->getRouteKey();
})();

$parameterValues = [
    'page' => $firstKey(Page::class),
    'id' => 'default',
    'auditLog' => $firstKey(AuditLog::class),
    'creditNote' => $firstKey(CreditNote::class),
    'customer' => (string) $orderCustomer->getRouteKey(),
    'debitNote' => $firstKey(DebitNote::class),
    'event' => $firstKey(Event::class),
    'invoice' => $firstKey(Invoice::class),
    'key' => 'order_placed',
    'order' => $firstKey(Order::class, fn ($q) => $q->where('number', 'E2E-ORDER-PAID')),
    'product' => $firstKey(Product::class, fn ($q) => $q->where('slug', 'e2e-physical')),
    'instance' => $firstKey(ServiceInstance::class),
    'group' => 'general',
    'subscription' => $firstKey(Subscription::class),
    'ticket' => $firstKey(Ticket::class),
    'kind' => 'module',
    'returnRequest' => $firstKey(ReturnRequest::class),
    'attachment' => $firstKey(TicketMessageAttachment::class),
    'import' => $firstKey(SourceImport::class, fn ($q) => $q->where('source', 'paymenter')->whereNull('created_by')),
];
// The artwork route takes the kind and the id of a package.
$artworkIds = ['module' => 'downloads'];

$routes = [];
foreach ($app->make('router')->getRoutes()->getRoutes() as $route) {
    $uri = $route->uri();
    if (! in_array('GET', $route->methods(), true) || ! ($uri === 'admin' || str_starts_with($uri, 'admin/'))) {
        continue;
    }

    $url = '/'.$uri;
    $resolved = true;
    foreach ($route->parameterNames() as $name) {
        $value = $name === 'id' && str_contains($uri, 'packages/artwork')
            ? $artworkIds['module']
            : ($parameterValues[$name] ?? null);
        if ($value === null) {
            $resolved = false;
            break;
        }
        $url = str_replace('{'.$name.'}', rawurlencode($value), $url);
    }

    $routes[] = ['name' => $route->getName(), 'uri' => $uri, 'url' => $resolved ? $url : null];
}
usort($routes, static fn (array $a, array $b): int => strcmp($a['uri'], $b['uri']));
file_put_contents(
    storage_path('framework/testing/e2e-admin-routes.json'),
    json_encode($routes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
);

require __DIR__.'/prepare-account.php';

fwrite(STDOUT, "E2E admin identities and billing fixtures ready.\n");
