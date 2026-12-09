<?php

declare(strict_types=1);

/**
 * Fixtures for the Admin browser specs. Included by e2e/prepare.php after the bootstrap, so the
 * application is already booted. Everything here is idempotent and prefixed with `e2e-` so a
 * rerun against the same database refreshes the fixtures instead of duplicating them.
 *
 * The generated identities (email, password, TOTP secret) are written to
 * storage/framework/testing/e2e-identities.json, which is git-ignored. The specs read that file;
 * no credential is committed.
 */

use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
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
$previous = is_file($identitiesPath)
    ? (json_decode((string) file_get_contents($identitiesPath), true, 512, JSON_THROW_ON_ERROR) ?: [])
    : [];

/** @var array<string, array{email: string, password: string, secret: ?string, name: string}> $identities */
$identities = [];

/**
 * @param  list<string>|null  $roles  Role names to assign; null leaves the account without Admin access.
 */
$makeIdentity = function (string $key, string $name, ?array $roles, bool $twoFactor = true) use (&$identities, $previous, $totp): User {
    $email = 'e2e-'.$key.'@example.test';
    $password = $previous[$key]['password'] ?? bin2hex(random_bytes(10)).'-Aa1';
    $secret = $twoFactor ? ($previous[$key]['secret'] ?? $totp->generateSecret()) : null;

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

// One owner per spec file: a TOTP code is accepted once per secret, so specs that log in must not share an account.
foreach (['auth', 'orders', 'billing', 'products', 'customers', 'packages', 'settings', 'pages', 'a11y'] as $key) {
    $makeIdentity('owner-'.$key, 'E2E Owner '.ucfirst($key), ['owner']);
}
$makeIdentity('owner-target', 'E2E Protected Owner', ['owner']);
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

fwrite(STDOUT, "E2E admin identities and billing fixtures ready.\n");
