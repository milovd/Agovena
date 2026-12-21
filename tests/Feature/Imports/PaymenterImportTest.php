<?php

declare(strict_types=1);

use Agovena\Extensions\PaymenterImporter\PaymenterDatabase;
use Agovena\Extensions\PaymenterImporter\PaymenterReader;
use Agovena\Extensions\PaymenterImporter\PaymenterSource;
use Agovena\Modules\Provisioning\Models\ServiceInstance;
use App\Agovena\Imports\Platform\SourceImportManager;
use App\Agovena\Imports\Sources\ImportSources;
use App\Agovena\Recurring\Models\Subscription;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\DiscountCode;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use App\Models\SourceImport;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\PaymenterFixture;

/*
 * The Paymenter importer end to end, on a SQLite copy of a real Paymenter 1.6.1 database
 * (tests/fixtures/imports/paymenter-1.6.1.json). The importer itself is the Extension in
 * optional-packages; on an optional-packages revision without it these tests are skipped.
 */

beforeEach(function () {
    skipWhenExtensionOlderThan('paymenter-importer', '1.0.0', 'the Paymenter importer');
    installAndEnableModule('provisioning');
    installAndEnableExtension('paymenter-importer');
    Mail::fake();
    Notification::fake();
    $this->paymenterDb = sys_get_temp_dir().'/agovena-paymenter-'.getmypid().'-'.bin2hex(random_bytes(4)).'.sqlite';
});

afterEach(function () {
    if (isset($this->paymenterDb) && is_file($this->paymenterDb)) {
        unlink($this->paymenterDb);
    }
});

/**
 * Point the registered Paymenter source at a SQLite copy of the fixture.
 *
 * @param  (callable(array<string, list<array<string, mixed>>>): array<string, list<array<string, mixed>>>)|null  $change
 */
function usePaymenterFixture(string $path, ?callable $change = null): void
{
    PaymenterFixture::create($path, $change);
    $sources = app(ImportSources::class);
    $sources->clear();
    $sources->register(new PaymenterSource(static fn (array $connection): PaymenterDatabase => PaymenterDatabase::fromPdo(new PDO('sqlite:'.$path))));
}

function paymenterConnection(): array
{
    return ['host' => '127.0.0.1', 'port' => '3306', 'database' => 'paymenter', 'username' => 'reader', 'password' => 'fixture-db-password-77'];
}

/** Run a session through dry-run (and import when $execute) the way the queued job does. */
function runPaymenterImport(bool $execute = true, array $options = []): SourceImport
{
    $manager = app(SourceImportManager::class);
    $import = $manager->start('paymenter', null);
    $manager->saveConnection($import, paymenterConnection());
    if ($options !== []) {
        $manager->saveOptions($import, $options);
    }
    expect($manager->claim($import, [SourceImport::DRAFT], SourceImport::PREVIEWING))->toBeTrue();
    $manager->runPreview($import->refresh());
    $import->refresh();
    expect($import->status)->toBe(SourceImport::PREVIEWED, (string) $import->error);
    if (! $execute) {
        return $import;
    }
    expect($manager->claim($import, [SourceImport::PREVIEWED], SourceImport::RUNNING))->toBeTrue();
    $manager->runExecute($import->refresh());

    return $import->refresh();
}

function rollBackPaymenterImport(SourceImport $import): SourceImport
{
    $manager = app(SourceImportManager::class);
    expect($manager->claim($import, [SourceImport::COMPLETED, SourceImport::FAILED], SourceImport::ROLLING_BACK))->toBeTrue();
    $manager->runRollback($import->refresh());

    return $import->refresh();
}

/** Row counts of the tables an import writes to. */
function importedTableCounts(): array
{
    $counts = [];
    foreach (['users', 'customers', 'customer_addresses', 'categories', 'products', 'product_options', 'product_option_choices', 'product_currency_prices',
        'orders', 'order_items', 'invoices', 'invoice_items', 'payments', 'payment_attempts', 'refunds', 'subscriptions', 'service_instances',
        'tickets', 'ticket_messages', 'discount_codes', 'customer_credit_entries'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return $counts;
}

test('the connection test reads counts and the version from a Paymenter database', function () {
    usePaymenterFixture($this->paymenterDb);

    $check = app(ImportSources::class)->get('paymenter')->testConnection(paymenterConnection());

    expect($check->ok)->toBeTrue()
        ->and($check->sourceVersion)->toContain('2026-10-08')
        ->and($check->counts)->toMatchArray(['customer' => 5, 'product' => 5, 'order' => 4, 'invoice' => 8, 'service' => 5, 'subscription' => 3, 'ticket' => 2, 'discount_code' => 3, 'credit_balance' => 2, 'category' => 3])
        ->and($check->warnings)->toBe([]);
});

test('a database that is not Paymenter fails the connection test without leaking details', function () {
    usePaymenterFixture($this->paymenterDb, function (array $rows): array {
        return $rows;
    });
    $pdo = new PDO('sqlite:'.$this->paymenterDb);
    $pdo->exec('DROP TABLE invoice_snapshots');

    $check = app(ImportSources::class)->get('paymenter')->testConnection(paymenterConnection());

    expect($check->ok)->toBeFalse()
        ->and($check->message)->toContain('invoice_snapshots')
        ->and($check->message)->not->toContain('fixture-db-password-77');
});

test('the source session is read-only', function () {
    PaymenterFixture::create($this->paymenterDb);
    $db = PaymenterDatabase::fromPdo(new PDO('sqlite:'.$this->paymenterDb));

    expect(fn () => $db->select('DELETE FROM users'))->toThrow(RuntimeException::class);
    // Only the first statement runs (and MySQL sessions refuse multiple statements outright).
    $db->select('SELECT 1; DELETE FROM users');
    expect($db->value('SELECT COUNT(*) FROM users'))->toBe('5');
    $db->close();
    expect((int) (new PDO('sqlite:'.$this->paymenterDb))->query('SELECT COUNT(*) FROM users')->fetchColumn())->toBe(5);
});

test('amounts become exact minor units', function () {
    expect(PaymenterReader::minor('11.00'))->toBe(1100)
        ->and(PaymenterReader::minor('0.02'))->toBe(2)
        ->and(PaymenterReader::minor('49.99'))->toBe(4999)
        ->and(PaymenterReader::minor('-5.5'))->toBe(-550)
        ->and(PaymenterReader::minor('1234567.995'))->toBe(123456800)
        ->and(PaymenterReader::minor(null))->toBe(0)
        ->and(PaymenterReader::minor('abc'))->toBe(0);
});

test('a dry-run reports what the import would do and writes nothing', function () {
    usePaymenterFixture($this->paymenterDb);
    $before = importedTableCounts();

    $import = runPaymenterImport(execute: false);

    expect(importedTableCounts())->toBe($before)
        ->and($import->preview['totals'])->toMatchArray(['found' => 40, 'imported' => 38, 'skipped' => 2, 'conflicts' => 0, 'failed' => 0])
        ->and(array_keys($import->preview['warnings']))->toContain(
            'setup_fee_dropped', 'unsupported_interval', 'password_reset_required', 'staff_account',
            'coupon_restricted_inactive', 'coupon_recurring', 'adjustment_notes_not_imported', 'draft_invoice_skipped',
            'credit_currency_skipped', 'service_unmanaged', 'paymenter-importer::messages.warnings.option_price_missing',
        )
        ->and(array_column($import->preview['products'], 'id'))->toBe(['1-1', '1-2', '2-3', '3-4', '4-5'])
        ->and(DB::table('import_runs')->where('source', 'paymenter')->count())->toBe(0)
        ->and($import->hasConnection())->toBeTrue();
});

test('the import keeps history exact and starts nothing', function () {
    Queue::fake();
    usePaymenterFixture($this->paymenterDb);

    $import = runPaymenterImport();

    expect($import->status)->toBe(SourceImport::COMPLETED)
        ->and($import->result['totals'])->toMatchArray(['imported' => 38, 'skipped' => 2, 'failed' => 0, 'conflicts' => 0])
        ->and($import->hasConnection())->toBeFalse()
        ->and($import->getRawOriginal('connection_details'))->toBeNull();

    // Customers: bcrypt hashes keep working, anything else needs a reset; staff stays a customer.
    $alice = User::query()->where('email', 'alice@example.test')->firstOrFail();
    expect(Hash::check('alice-password-1', $alice->password))->toBeTrue()
        ->and($alice->customer?->addresses()->first()?->city)->toBe('Gent')
        ->and(Hash::check('carol-legacy', User::query()->where('email', 'carol@example.test')->firstOrFail()->password))->toBeFalse();
    $sourceAdmin = User::query()->where('email', 'admin@example.test')->firstOrFail();
    expect($sourceAdmin->canAccessAdmin())->toBeFalse()
        ->and(Hash::check('admin-password-1', $sourceAdmin->password))->toBeFalse();

    // Products arrive as drafts, one per plan, with options and other currencies.
    $monthly = Product::query()->where('name', 'Minecraft 4 GB (Monthly)')->firstOrFail();
    expect($monthly->status->value)->toBe('draft')
        ->and($monthly->price_amount)->toBe(800)
        ->and($monthly->currencyPrices()->where('currency', 'USD')->value('price_amount'))->toBe(950)
        ->and($monthly->purchaseOptions()->where('key', 'location')->first()?->choices()->where('value', 'fra')->value('price_adjustment_amount'))->toBe(100);

    // Orders: paid without a new payment attempt, open orders stay pending without a payment.
    expect(Order::query()->where('number', 'PM-1')->value('status'))->toBe(OrderStatus::Paid)
        ->and(Payment::query()->where('order_id', Order::query()->where('number', 'PM-3')->value('id'))->exists())->toBeFalse()
        ->and(Order::query()->where('number', 'PM-3')->value('status'))->toBe(OrderStatus::Pending);

    // Invoices keep their number and exact total; tax included at 21 percent.
    $first = Invoice::query()->where('number', '1')->firstOrFail();
    expect($first->status)->toBe(InvoiceStatus::Paid)
        ->and($first->total_amount)->toBe(1100)
        ->and($first->tax_amount)->toBe(191)
        ->and($first->order?->number)->toBe('PM-1')
        ->and(Invoice::query()->where('number', '2')->firstOrFail()->order?->number)->toBe('PM-INV-2')
        ->and(Invoice::query()->where('number', '5')->value('status'))->toBe(InvoiceStatus::Void)
        ->and(Invoice::query()->where('number', '7')->exists())->toBeFalse();
    $refunded = Invoice::query()->where('number', '4')->firstOrFail();
    $payment = Payment::query()->where('order_id', $refunded->order_id)->firstOrFail();
    expect($refunded->total_amount)->toBe(5499)
        ->and($payment->amount)->toBe(5499)
        ->and(Refund::query()->where('payment_id', $payment->id)->value('amount'))->toBe(500);

    // Subscriptions: no renewal is planned unless the merchant takes renewals over.
    $subscription = Subscription::query()->where('number', 'PM-SUB-1')->firstOrFail();
    expect($subscription->status->value)->toBe('active')
        ->and($subscription->next_billing_at)->toBeNull()
        ->and($subscription->current_period_end?->toDateString())->not->toBeNull();

    // Services keep the source reference and are never handed to a provider.
    $service = ServiceInstance::query()->where('number', 'PM-SVC-1')->firstOrFail();
    expect($service->external_ref)->toBe('1')
        ->and($service->provider_key)->toBeNull()
        ->and($service->status->value)->toBe('active')
        ->and($service->subscription_id)->toBe($subscription->id)
        ->and($service->meta['source_server'] ?? null)->toBe('Pterodactyl');
    expect(ServiceInstance::query()->where('number', 'PM-SVC-2')->firstOrFail()->status->value)->toBe('suspended');

    // Tickets with customer and staff messages; balance in the base currency only.
    $ticket = Ticket::query()->where('number', 'PM-T-1')->firstOrFail();
    expect($ticket->messages()->pluck('author_type')->all())->toBe(['customer', 'staff'])
        ->and((int) DB::table('customer_credit_entries')->where('reason', 'Imported balance')->sum('amount'))->toBe(1500);

    // Restricted coupons are switched off.
    expect(DiscountCode::query()->where('code', 'WELCOME10')->value('is_active'))->toBeTruthy()
        ->and(DiscountCode::query()->where('code', 'MC5OFF')->value('is_active'))->toBeFalsy();

    Queue::assertNothingPushed();
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
});

test('renewals are planned from the paid period when the merchant takes them over', function () {
    usePaymenterFixture($this->paymenterDb);

    runPaymenterImport(options: ['take_over_renewals' => true]);

    $subscription = Subscription::query()->where('number', 'PM-SUB-1')->firstOrFail();
    expect($subscription->next_billing_at?->toDateTimeString())->toBe($subscription->current_period_end?->toDateTimeString())
        ->and(Subscription::query()->where('number', 'PM-SUB-3')->value('next_billing_at'))->toBeNull();
});

test('secrets, payment methods and staff data are never imported, logged or audited', function () {
    usePaymenterFixture($this->paymenterDb);

    $import = runPaymenterImport();
    expect($import->status)->toBe(SourceImport::COMPLETED);

    $needles = ['SECRET-', 'fixture-db-password-77', 'pm_4242'];
    foreach (DB::connection()->getSchemaBuilder()->getTableListing() as $table) {
        $table = str_contains((string) $table, '.') ? substr((string) $table, strrpos((string) $table, '.') + 1) : (string) $table;
        if (in_array($table, ['source_imports', 'migrations'], true)) {
            continue;
        }
        $columns = DB::connection()->getSchemaBuilder()->getColumnListing($table);
        foreach ($needles as $needle) {
            $query = DB::table($table)->where(function ($query) use ($columns, $needle): void {
                foreach ($columns as $column) {
                    $query->orWhere($column, 'like', '%'.$needle.'%');
                }
            });
            expect($query->exists())->toBeFalse("{$needle} found in {$table}");
        }
    }

    $audit = AuditLog::query()->where('action', 'like', 'import.%')->get();
    expect($audit->pluck('action')->all())->toContain('import.created', 'import.previewed', 'import.started', 'import.completed');
    foreach ($audit as $entry) {
        // The request IP of the actor is part of every audit entry; the source host never is.
        $encoded = json_encode(collect($entry->toArray())->except('ip')->all());
        expect($encoded)->not->toContain('fixture-db-password-77')
            ->and($encoded)->not->toContain('reader')
            ->and($encoded)->not->toContain('127.0.0.1');
    }

    $log = storage_path('logs/laravel.log');
    if (is_file($log)) {
        expect((string) file_get_contents($log))->not->toContain('fixture-db-password-77');
    }
});

test('a repeated import only brings what is new at the source', function () {
    usePaymenterFixture($this->paymenterDb);
    runPaymenterImport();
    $before = importedTableCounts();

    usePaymenterFixture($this->paymenterDb, function (array $rows): array {
        $userId = PaymenterFixture::nextId($rows, 'users');
        $rows['users'][] = ['id' => $userId, 'first_name' => 'Erin', 'last_name' => 'Late', 'email' => 'erin@example.test', 'role_id' => null, 'email_verified_at' => null, 'password' => Hash::make('erin-password-1'), 'tfa_secret' => null, 'created_at' => '2026-12-17 10:00:00', 'updated_at' => '2026-12-17 10:00:00'];
        $invoiceId = PaymenterFixture::nextId($rows, 'invoices');
        $rows['invoices'][] = ['id' => $invoiceId, 'number' => (string) $invoiceId, 'status' => 'paid', 'cancellation_reason' => null, 'due_at' => '2026-12-20', 'currency_code' => 'EUR', 'user_id' => 1, 'created_at' => '2026-12-17 10:00:00', 'updated_at' => '2026-12-17 10:00:00'];
        $rows['invoice_items'][] = ['id' => PaymenterFixture::nextId($rows, 'invoice_items'), 'invoice_id' => $invoiceId, 'price' => '11.00', 'quantity' => 1, 'description' => 'Minecraft 4 GB renewal', 'reference_type' => 'App\\Models\\Service', 'reference_id' => 1, 'created_at' => null, 'updated_at' => null];
        $rows['invoice_transactions'][] = ['id' => PaymenterFixture::nextId($rows, 'invoice_transactions'), 'invoice_id' => $invoiceId, 'gateway_id' => 1, 'amount' => '11.00', 'refunded_amount' => '0.00', 'fee' => null, 'transaction_id' => 'pi_alice_3', 'status' => 'succeeded', 'created_at' => '2026-12-17 10:05:00', 'updated_at' => null, 'is_credit_transaction' => 0];

        return $rows;
    });
    $second = runPaymenterImport();

    expect($second->result['totals'])->toMatchArray(['imported' => 2, 'existing' => 38, 'failed' => 0, 'conflicts' => 0])
        ->and(DB::table('users')->count())->toBe($before['users'] + 1)
        ->and(Invoice::query()->where('number', (string) (PaymenterFixture::nextId(PaymenterFixture::data()['rows'], 'invoices')))->value('status'))->toBe(InvoiceStatus::Paid);
});

test('a rollback removes everything the import created', function () {
    $baseline = importedTableCounts();
    usePaymenterFixture($this->paymenterDb);
    $import = runPaymenterImport();
    expect(importedTableCounts())->not->toBe($baseline);

    $rolledBack = rollBackPaymenterImport($import);

    expect($rolledBack->status)->toBe(SourceImport::ROLLED_BACK, (string) $rolledBack->error)
        ->and(importedTableCounts())->toBe($baseline)
        ->and(DB::table('import_identity_reservations')->where('source', 'paymenter')->count())->toBe(0);

    // The same source can be imported again afterwards.
    expect(runPaymenterImport()->result['totals']['imported'])->toBe(38);
});

test('a rollback refuses everything when an imported record changed afterwards', function () {
    usePaymenterFixture($this->paymenterDb);
    $import = runPaymenterImport();
    $counts = importedTableCounts();
    $this->travel(5)->minutes();
    $ticket = Ticket::query()->where('number', 'PM-T-2')->firstOrFail();
    $ticket->forceFill(['subject' => 'Changed by staff after the import'])->save();

    $result = rollBackPaymenterImport($import);

    expect($result->status)->toBe(SourceImport::COMPLETED)
        ->and($result->error)->toContain('cannot be rolled back')
        ->and(importedTableCounts())->toBe($counts);
});

test('a rollback refuses a service a provider took over after the import', function () {
    usePaymenterFixture($this->paymenterDb);
    $import = runPaymenterImport();
    $this->travel(5)->minutes();
    ServiceInstance::query()->where('number', 'PM-SVC-1')->firstOrFail()->forceFill(['provider_key' => 'pterodactyl'])->save();

    $result = rollBackPaymenterImport($import);

    expect($result->status)->toBe(SourceImport::COMPLETED)
        ->and($result->error)->toContain('PM-SVC-1')
        ->and(ServiceInstance::query()->where('number', 'PM-SVC-1')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'alice@example.test')->exists())->toBeTrue();
});

test('existing e-mail addresses and invoice numbers are conflicts until the merchant resolves them', function () {
    usePaymenterFixture($this->paymenterDb);
    $existing = User::factory()->create(['email' => 'alice@example.test', 'email_verified_at' => now()]);
    $existing->ensureCustomer();
    $order = Order::factory()->create(['customer_id' => $existing->customer->id]);
    Invoice::query()->create([
        'number' => '1', 'status' => InvoiceStatus::Issued, 'order_id' => $order->id, 'customer_id' => $existing->customer->id,
        'customer_name' => 'Alice', 'customer_email' => 'alice@example.test', 'issued_at' => now(), 'subtotal_amount' => 100,
        'discount_amount' => 0, 'credit_amount' => 0, 'tax_amount' => 0, 'payment_fee_amount' => 0, 'total_amount' => 100, 'currency' => 'EUR',
    ]);

    $preview = runPaymenterImport(execute: false);
    $kinds = array_column($preview->preview['conflicts'], 'kind');
    expect($kinds)->toContain('email', 'invoice_number');

    // Linking the verified account and prefixing the invoice numbers resolves both.
    $resolved = runPaymenterImport(options: ['existing_customers' => 'link', 'invoice_prefix' => 'PM-']);
    expect($resolved->result['totals'])->toMatchArray(['conflicts' => 0, 'failed' => 0, 'linked' => 1])
        ->and(Invoice::query()->where('number', 'PM-1')->value('customer_id'))->toBe($existing->customer->id)
        ->and(Customer::query()->where('email', 'alice@example.test')->count())->toBe(1);

    // A rollback leaves the linked account alone.
    rollBackPaymenterImport($resolved);
    expect(User::query()->whereKey($existing->id)->exists())->toBeTrue();
});

test('a source product mapped to an existing product links to it and survives the rollback', function () {
    usePaymenterFixture($this->paymenterDb);
    $existing = Product::factory()->create(['name' => 'Our Minecraft plan']);

    $import = runPaymenterImport(options: ['product_links' => ['1-1' => $existing->id]]);

    expect(Product::query()->where('name', 'Minecraft 4 GB (Monthly)')->exists())->toBeFalse()
        ->and(Subscription::query()->where('number', 'PM-SUB-1')->value('product_id'))->toBe($existing->id)
        ->and(rollBackPaymenterImport($import)->status)->toBe(SourceImport::ROLLED_BACK)
        ->and(Product::query()->whereKey($existing->id)->exists())->toBeTrue();
});

test('an unreachable database fails with a fixed message', function () {
    if (! extension_loaded('pdo_mysql')) {
        $this->markTestSkipped('pdo_mysql is not installed.');
    }
    $source = new PaymenterSource;

    $check = $source->testConnection(['host' => '127.0.0.1', 'port' => '1', 'database' => 'paymenter', 'username' => 'nobody', 'password' => 'unreachable-password-9']);

    expect($check->ok)->toBeFalse()
        ->and($check->message)->toBe(__('paymenter-importer::messages.errors.connect'))
        ->and($check->message)->not->toContain('127.0.0.1');
});
