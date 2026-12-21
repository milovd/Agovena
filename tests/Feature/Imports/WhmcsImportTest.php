<?php

declare(strict_types=1);

use Agovena\Extensions\WhmcsImporter\WhmcsDatabase;
use Agovena\Extensions\WhmcsImporter\WhmcsReader;
use Agovena\Extensions\WhmcsImporter\WhmcsSource;
use Agovena\Modules\Domains\Models\DomainRegistration;
use Agovena\Modules\Provisioning\Models\ServiceInstance;
use App\Agovena\Imports\Platform\SourceImportManager;
use App\Agovena\Imports\Sources\ImportSources;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Recurring\Models\Subscription;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerPropertyDefinition;
use App\Models\DiscountCode;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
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
use Tests\Support\SourceDatabaseFixture;

/*
 * The WHMCS importer end to end, on a SQLite database built from WHMCS's published schema
 * (tests/fixtures/imports/whmcs-8.13-documented.json). WHMCS is closed source and licensed, so
 * this is not a copy of a real installation: the importer has not been run against a real
 * WHMCS yet. The importer itself is the Extension in optional-packages; on an optional-packages
 * revision without it these tests are skipped.
 */

const WHMCS_FIXTURE = 'whmcs-8.13-documented.json';

beforeEach(function () {
    skipWhenExtensionOlderThan('whmcs-importer', '1.0.0', 'the WHMCS importer');
    skipWhenModuleOlderThan('domains', '1.4.0', 'domain imports');
    installAndEnableModules(['provisioning', 'domains']);
    installAndEnableExtension('whmcs-importer');
    Mail::fake();
    Notification::fake();
    $this->whmcsDb = sys_get_temp_dir().'/agovena-whmcs-'.getmypid().'-'.bin2hex(random_bytes(4)).'.sqlite';
});

afterEach(function () {
    if (isset($this->whmcsDb) && is_file($this->whmcsDb)) {
        unlink($this->whmcsDb);
    }
});

/**
 * Point the registered WHMCS source at a SQLite copy of the fixture.
 *
 * @param  (callable(array<string, list<array<string, mixed>>>): array<string, list<array<string, mixed>>>)|null  $change
 */
function useWhmcsFixture(string $path, ?callable $change = null): void
{
    SourceDatabaseFixture::create(WHMCS_FIXTURE, $path, $change);
    $sources = app(ImportSources::class);
    $sources->clear();
    $sources->register(new WhmcsSource(static fn (array $connection): WhmcsDatabase => WhmcsDatabase::fromPdo(new PDO('sqlite:'.$path))));
}

function whmcsConnection(): array
{
    return ['host' => '127.0.0.1', 'port' => '3306', 'database' => 'whmcs', 'username' => 'reader', 'password' => 'fixture-db-password-whmcs'];
}

/** Run a session through dry-run (and import when $execute) the way the queued job does. */
function runWhmcsImport(bool $execute = true, array $options = []): SourceImport
{
    $manager = app(SourceImportManager::class);
    $import = $manager->start('whmcs', null);
    $manager->saveConnection($import, whmcsConnection());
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

function rollBackWhmcsImport(SourceImport $import): SourceImport
{
    $manager = app(SourceImportManager::class);
    expect($manager->claim($import, [SourceImport::COMPLETED, SourceImport::FAILED], SourceImport::ROLLING_BACK))->toBeTrue();
    $manager->runRollback($import->refresh());

    return $import->refresh();
}

/** Row counts of the tables a WHMCS import writes to. */
function whmcsTableCounts(): array
{
    $counts = [];
    foreach (['users', 'customers', 'customer_addresses', 'categories', 'products', 'product_options', 'product_option_choices', 'product_currency_prices',
        'product_capabilities', 'orders', 'order_items', 'invoices', 'invoice_items', 'payments', 'payment_attempts', 'refunds', 'subscriptions',
        'service_instances', 'domain_registrations', 'tickets', 'ticket_messages', 'discount_codes', 'customer_credit_entries'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return $counts;
}

test('the connection test reads counts and the version and says the importer is untested', function () {
    useWhmcsFixture($this->whmcsDb);

    $check = app(ImportSources::class)->get('whmcs')->testConnection(whmcsConnection());

    expect($check->ok)->toBeTrue()
        ->and($check->sourceVersion)->toBe('WHMCS 8.13.1')
        ->and($check->counts)->toMatchArray(['category' => 2, 'product' => 7, 'customer' => 6, 'discount_code' => 6, 'order' => 7, 'invoice' => 13, 'credit_balance' => 3, 'subscription' => 6, 'service' => 8, 'domain' => 6, 'ticket' => 4])
        ->and($check->warnings)->toBe([__('whmcs-importer::messages.check.untested')]);
});

test('a database that is not WHMCS, or a WHMCS before 8.0, fails the connection test without leaking details', function () {
    useWhmcsFixture($this->whmcsDb);
    (new PDO('sqlite:'.$this->whmcsDb))->exec('DROP TABLE tblusers_clients');

    $check = app(ImportSources::class)->get('whmcs')->testConnection(whmcsConnection());
    expect($check->ok)->toBeFalse()
        ->and($check->message)->toContain('tblusers_clients')
        ->and($check->message)->not->toContain('fixture-db-password-whmcs');

    useWhmcsFixture($this->whmcsDb, function (array $rows): array {
        $rows['tblconfiguration'][0]['value'] = '7.10.2-release.1';

        return $rows;
    });
    $old = app(ImportSources::class)->get('whmcs')->testConnection(whmcsConnection());
    expect($old->ok)->toBeFalse()
        ->and($old->message)->toBe(__('whmcs-importer::messages.check.too_old', ['version' => '7.10.2']));

    useWhmcsFixture($this->whmcsDb, function (array $rows): array {
        $rows['tblconfiguration'][0]['value'] = '10.1.0-release.1';

        return $rows;
    });
    expect(app(ImportSources::class)->get('whmcs')->testConnection(whmcsConnection())->warnings)
        ->toContain(__('whmcs-importer::messages.check.newer', ['version' => '10.1.0']));
});

test('the source session is read-only', function () {
    SourceDatabaseFixture::create(WHMCS_FIXTURE, $this->whmcsDb);
    $db = WhmcsDatabase::fromPdo(new PDO('sqlite:'.$this->whmcsDb));

    expect(fn () => $db->select('DELETE FROM tblclients'))->toThrow(RuntimeException::class)
        ->and(fn () => $db->select('UPDATE tblclients SET credit = 0'))->toThrow(RuntimeException::class);
    $db->select('SELECT 1; DELETE FROM tblclients');
    expect($db->value('SELECT COUNT(*) FROM tblclients'))->toBe('6');
    $db->close();
    expect((int) (new PDO('sqlite:'.$this->whmcsDb))->query('SELECT COUNT(*) FROM tblclients')->fetchColumn())->toBe(6);
});

test('decimal amounts become exact minor units', function () {
    expect(WhmcsReader::minor('80.39'))->toBe(8039)
        ->and(WhmcsReader::minor('-0.50'))->toBe(-50)
        ->and(WhmcsReader::minor('-1.00'))->toBe(-100)
        ->and(WhmcsReader::minor('12.285'))->toBe(1229)
        ->and(WhmcsReader::minor('1234567.99'))->toBe(123456799)
        ->and(WhmcsReader::minor('5'))->toBe(500)
        ->and(WhmcsReader::minor(null))->toBe(0);
});

test('a dry-run reports what the import would do and writes nothing', function () {
    useWhmcsFixture($this->whmcsDb);
    $before = whmcsTableCounts();

    $import = runWhmcsImport(execute: false);

    expect(whmcsTableCounts())->toBe($before)
        ->and($import->preview['totals'])->toMatchArray(['found' => 68, 'imported' => 60, 'skipped' => 7, 'conflicts' => 0, 'failed' => 1])
        ->and($import->preview['errors'])->toHaveCount(1)
        ->and($import->preview['errors'][0])->toMatchArray(['entity' => 'invoice', 'label' => '2026-0012'])
        ->and(array_keys($import->preview['warnings']))->toContain(
            'setup_fee_dropped', 'password_reset_required', 'address_incomplete', 'coupon_restricted_inactive', 'coupon_recurring',
            'partial_payment_not_imported', 'draft_invoice_skipped', 'credit_currency_skipped', 'service_unmanaged', 'domain_unmanaged',
            'attachments_not_imported',
            'whmcs-importer::messages.warnings.owner_email_differs', 'whmcs-importer::messages.warnings.additional_users',
            'whmcs-importer::messages.warnings.closed_account', 'whmcs-importer::messages.warnings.cycle_not_offered',
            'whmcs-importer::messages.warnings.product_without_price', 'whmcs-importer::messages.warnings.option_quantity_price',
            'whmcs-importer::messages.warnings.coupon_fraction', 'whmcs-importer::messages.warnings.coupon_type',
            'whmcs-importer::messages.warnings.order_without_items', 'whmcs-importer::messages.warnings.order_total_differs',
            'whmcs-importer::messages.warnings.addons_not_imported', 'whmcs-importer::messages.warnings.collections',
            'whmcs-importer::messages.warnings.second_tax_level', 'whmcs-importer::messages.warnings.credit_ledger_differs',
            'whmcs-importer::messages.warnings.ticket_without_client',
        )
        ->and(array_column($import->preview['products'], 'id'))->toBe(['1-monthly', '1-annually', '2-quarterly', '3-onetime', '4-free', '5-monthly', '6'])
        ->and(DB::table('import_runs')->where('source', 'whmcs')->count())->toBe(0)
        ->and($import->hasConnection())->toBeTrue();
});

test('the import keeps history and amounts exact and starts nothing', function () {
    Queue::fake();
    useWhmcsFixture($this->whmcsDb);
    $taxId = CustomerPropertyDefinition::query()->create(['key' => 'tax_id', 'label' => 'VAT number', 'type' => 'text', 'is_active' => true]);

    $import = runWhmcsImport();

    expect($import->status)->toBe(SourceImport::COMPLETED)
        ->and($import->result['totals'])->toMatchArray(['imported' => 60, 'skipped' => 7, 'failed' => 1, 'conflicts' => 0])
        ->and($import->hasConnection())->toBeFalse();

    // Customers: the owner's bcrypt hash works when the login is the account; others reset.
    $alice = User::query()->where('email', 'alice@example.test')->firstOrFail();
    expect(Hash::check('alice-whmcs-pass', $alice->password))->toBeTrue()
        ->and($alice->email_verified_at?->toDateTimeString())->toBe('2025-02-03 10:05:00')
        ->and($alice->canAccessAdmin())->toBeFalse();
    $addresses = $alice->customer->addresses()->orderBy('id')->get();
    expect($addresses->pluck('city')->all())->toBe(['Amsterdam', 'Utrecht'])
        ->and($addresses[0]->is_default_billing)->toBeTrue()
        ->and($addresses[1]->label)->toBe('Bram Jansen')
        ->and($addresses[1]->is_default_billing)->toBeFalse()
        ->and($alice->customer->propertyValues()->where('definition_id', $taxId->id)->value('value'))->toBe('NL001234567B01');
    expect(Hash::check('carol-reseller-pass', User::query()->where('email', 'carol@example.test')->firstOrFail()->password))->toBeFalse()
        ->and(Hash::check('eve-whmcs-pass', User::query()->where('email', 'eve@example.test')->firstOrFail()->password))->toBeFalse()
        ->and(User::query()->where('email', 'reseller@example.test')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'colleague@example.test')->exists())->toBeFalse();

    // Products: one draft per billing cycle, prices per currency, options priced for the cycle.
    $monthly = Product::query()->where('name', 'Starter Hosting (Monthly)')->firstOrFail();
    $disk = $monthly->purchaseOptions()->where('key', 'disk')->firstOrFail();
    expect($monthly->status->value)->toBe('draft')
        ->and($monthly->price_amount)->toBe(500)
        ->and($monthly->currency)->toBe('EUR')
        ->and($monthly->description)->toBe("10 GB disk\nUnmetered traffic")
        ->and($monthly->currencyPrices()->where('currency', 'USD')->value('price_amount'))->toBe(600)
        ->and($monthly->capabilities()->where('capability', 'subscribable')->value('config'))->toMatchArray(['interval' => 'month', 'interval_count' => 1])
        ->and($disk->choices()->orderBy('sort')->pluck('price_adjustment_amount', 'value')->all())->toBe(['10gb' => 0, '20gb' => 300])
        ->and($monthly->purchaseOptions()->where('label', 'Daily backups')->firstOrFail()->choices()->value('price_adjustment_amount'))->toBe(150)
        ->and($monthly->purchaseOptions()->where('key', 'ips')->value('type')?->value)->toBe('number')
        ->and($monthly->purchaseOptions()->where('label', 'Internal flag')->exists())->toBeFalse();
    $annually = Product::query()->where('name', 'Starter Hosting (Annually)')->firstOrFail();
    expect($annually->price_amount)->toBe(5000)
        ->and($annually->capabilities()->where('capability', 'subscribable')->value('config'))->toMatchArray(['interval' => 'year', 'interval_count' => 1])
        ->and($annually->purchaseOptions()->where('key', 'disk')->firstOrFail()->choices()->where('value', '20gb')->value('price_adjustment_amount'))->toBe(3000);
    $ssl = Product::query()->where('name', 'SSL Certificate')->firstOrFail();
    expect($ssl->price_amount)->toBe(4995)
        ->and($ssl->capabilities()->where('capability', 'subscribable')->exists())->toBeFalse()
        ->and(Product::query()->where('name', 'VPS S')->firstOrFail()->capabilities()->where('capability', 'subscribable')->value('config'))->toMatchArray(['interval' => 'month', 'interval_count' => 3])
        ->and(Product::query()->where('name', 'Legacy Plan')->value('price_amount'))->toBe(0)
        ->and(Product::query()->where('name', 'Unpriced VPS')->exists())->toBeFalse();

    // Orders: the order number the customer saw, paid without a new payment attempt.
    $first = Order::query()->where('number', 'WH-1000000001')->firstOrFail();
    expect($first->status)->toBe(OrderStatus::Paid)
        ->and($first->items()->pluck('label')->all())->toBe(['Starter Hosting (alice-site.nl)', 'SSL Certificate (alice-site.nl)', 'alice-site.nl (Register, 1y)'])
        ->and($first->items()->first()->options_snapshot)->toBe([['label' => 'Disk space', 'value' => '20 GB'], ['label' => 'Daily backups', 'value' => 'Yes'], ['label' => 'Extra IP addresses', 'value' => '2']])
        ->and(Order::query()->where('number', 'WH-1000000002')->value('currency'))->toBe('USD')
        ->and(Order::query()->where('number', 'WH-1000000003')->value('status'))->toBe(OrderStatus::Pending)
        ->and(Payment::query()->where('order_id', Order::query()->where('number', 'WH-1000000003')->value('id'))->exists())->toBeFalse()
        ->and(Order::query()->where('number', 'WH-1000000006')->value('status'))->toBe(OrderStatus::Cancelled)
        ->and(Order::query()->where('number', 'WH-1000000004')->exists())->toBeFalse();

    // Invoices keep their number and exactly the subtotal, tax, credit and total WHMCS stored.
    $invoice = Invoice::query()->where('number', '2026-0001')->firstOrFail();
    expect($invoice->status)->toBe(InvoiceStatus::Paid)
        ->and([$invoice->subtotal_amount, $invoice->discount_amount, $invoice->tax_amount, $invoice->total_amount])->toBe([6694, 50, 1395, 8039])
        ->and($invoice->tax_rate_bps)->toBe(2100)
        ->and($invoice->order?->number)->toBe('WH-1000000001')
        ->and($invoice->paid_at?->toDateTimeString())->toBe('2026-01-10 12:00:00');
    $payment = Payment::query()->where('order_id', $invoice->order_id)->firstOrFail();
    expect($payment->amount)->toBe(8039)
        ->and(PaymentAttempt::query()->where('payment_id', $payment->id)->pluck('external_id', 'gateway_id')->all())->toBe(['stripe' => 'ch_1001']);
    $renewal = Invoice::query()->where('number', '2026-0002')->firstOrFail();
    expect([$renewal->subtotal_amount, $renewal->tax_amount, $renewal->credit_amount, $renewal->total_amount])->toBe([800, 168, 500, 468])
        ->and($renewal->order?->number)->toBe('WH-INV-2026-0002');
    $usd = Invoice::query()->where('number', '3')->firstOrFail();
    $usdPayment = Payment::query()->where('order_id', $usd->order_id)->firstOrFail();
    expect($usd->currency)->toBe('USD')
        ->and($usd->total_amount)->toBe(4200)
        ->and($usdPayment->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and((int) Refund::query()->where('payment_id', $usdPayment->id)->sum('amount'))->toBe(1000);
    $refunded = Invoice::query()->where('number', '2026-0006')->firstOrFail();
    expect(Payment::query()->where('order_id', $refunded->order_id)->value('status'))->toBe(PaymentStatus::Refunded)
        ->and(Invoice::query()->where('number', '2026-0004')->value('status'))->toBe(InvoiceStatus::Issued)
        ->and(Invoice::query()->where('number', '2026-0004')->value('total_amount'))->toBe(7079)
        ->and(Invoice::query()->where('number', '2026-0005')->value('status'))->toBe(InvoiceStatus::Void)
        ->and(Invoice::query()->where('number', '2026-0008')->value('status'))->toBe(InvoiceStatus::Void)
        ->and(Invoice::query()->where('number', '7')->exists())->toBeFalse()
        ->and(Invoice::query()->where('number', '2026-0012')->exists())->toBeFalse()
        ->and(Invoice::query()->where('number', '2026-0013')->value('total_amount'))->toBe(1150)
        ->and(Invoice::query()->where('number', '2026-0013')->value('tax_amount'))->toBe(150);

    // Subscriptions keep their period up to the next due date; no renewal is planned.
    $subscription = Subscription::query()->where('number', 'WH-SUB-1')->firstOrFail();
    expect($subscription->status->value)->toBe('active')
        ->and($subscription->price_amount)->toBe(800)
        ->and($subscription->current_period_end?->toDateString())->toBe('2027-01-10')
        ->and($subscription->current_period_start?->toDateString())->toBe('2026-12-10')
        ->and($subscription->next_billing_at)->toBeNull();
    $vps = Subscription::query()->where('number', 'WH-SUB-2')->firstOrFail();
    expect([$vps->status->value, $vps->interval->value, $vps->interval_count, $vps->currency])->toBe(['past_due', 'month', 3, 'USD']);
    $ended = Subscription::query()->where('number', 'WH-SUB-5')->firstOrFail();
    expect($ended->status->value)->toBe('cancelled')
        ->and($ended->cancelled_at?->toDateString())->toBe('2026-02-15')
        ->and(Subscription::query()->where('number', 'WH-SUB-4')->exists())->toBeFalse();

    // Services keep the account and server they had and are never handed to a provider.
    $service = ServiceInstance::query()->where('number', 'WH-SVC-1')->firstOrFail();
    expect($service->external_ref)->toBe('alicesit')
        ->and($service->provider_key)->toBeNull()
        ->and($service->status->value)->toBe('active')
        ->and($service->subscription_id)->toBe($subscription->id)
        ->and($service->meta)->toMatchArray(['source' => 'whmcs', 'source_module' => 'examplepanel', 'source_server_name' => 'web01', 'source_server_hostname' => 'web01.example.test'])
        ->and(ServiceInstance::query()->where('number', 'WH-SVC-4')->value('external_ref'))->toBeNull()
        ->and(ServiceInstance::query()->where('number', 'WH-SVC-5')->firstOrFail()->status->value)->toBe('terminated');

    // Domains keep status, dates and the registrar they had, without a registrar linked here.
    $domain = DomainRegistration::query()->where('number', 'WH-DOM-1')->firstOrFail();
    expect($domain->domain_name)->toBe('alice-site.nl')
        ->and($domain->status->value)->toBe('active')
        ->and($domain->expires_at?->toDateString())->toBe('2027-01-10')
        ->and($domain->registered_at?->toDateString())->toBe('2026-01-10')
        ->and($domain->registrar_key)->toBeNull()
        ->and($domain->provider_key)->toBeNull()
        ->and($domain->auto_renew)->toBeTrue()
        ->and($domain->customer_id)->toBe($alice->customer->id)
        ->and($domain->order?->number)->toBe('WH-1000000001')
        ->and($domain->meta)->toMatchArray(['source' => 'whmcs', 'source_registrar' => 'exampleregistrar', 'recurring_amount' => '9.99', 'currency' => 'EUR']);
    expect(DomainRegistration::query()->orderBy('id')->pluck('status', 'number')->map->value->all())->toBe([
        'WH-DOM-1' => 'active', 'WH-DOM-2' => 'transfer_pending', 'WH-DOM-3' => 'expired', 'WH-DOM-4' => 'expired', 'WH-DOM-5' => 'cancelled', 'WH-DOM-6' => 'cancelled',
    ])->and(DomainRegistration::query()->where('number', 'WH-DOM-3')->value('auto_renew'))->toBeFalsy();

    // Tickets with the first message and replies, linked to their service or domain.
    $ticket = Ticket::query()->where('number', 'WH-T-482913')->firstOrFail();
    expect($ticket->messages()->orderBy('id')->pluck('author_type')->all())->toBe(['customer', 'staff', 'customer'])
        ->and([$ticket->status->value, $ticket->priority->value, $ticket->department])->toBe(['open', 'high', 'Support'])
        ->and([$ticket->related_type, $ticket->related_id])->toBe([ServiceInstance::class, $service->id])
        ->and(Ticket::query()->where('number', 'WH-T-482914')->value('related_type'))->toBe(DomainRegistration::class)
        ->and(Ticket::query()->where('number', 'WH-T-482916')->value('status')?->value)->toBe('pending')
        ->and(Ticket::query()->where('number', 'WH-T-482915')->exists())->toBeFalse();

    // Balances in the base currency; promotions as discount codes.
    expect(DB::table('customer_credit_entries')->where('reason', 'Imported balance')->orderBy('amount')->pluck('amount')->all())->toBe([300, 1250])
        ->and(DiscountCode::query()->where('code', 'SPRING10')->first()?->only(['type', 'value', 'max_uses', 'max_uses_per_customer', 'is_active']))->toMatchArray(['type' => 'percent', 'value' => 10, 'max_uses' => 100, 'max_uses_per_customer' => 1])
        ->and(DiscountCode::query()->where('code', 'SPRING10')->value('is_active'))->toBeTruthy()
        ->and(DiscountCode::query()->where('code', 'FIVEOFF')->value('is_active'))->toBeFalsy()
        ->and(DiscountCode::query()->where('code', 'NEWBIE')->value('is_active'))->toBeFalsy()
        ->and(DiscountCode::query()->whereIn('code', ['HALFPCT', 'OVERRIDE'])->exists())->toBeFalse();

    Queue::assertNothingPushed();
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
});

test('credit WHMCS applied as a payment, not as a lower total, becomes a credit payment', function () {
    useWhmcsFixture($this->whmcsDb, function (array $rows): array {
        foreach ($rows['tblinvoices'] as &$invoice) {
            if ($invoice['id'] === 2) {
                $invoice['total'] = '9.68';
            }
        }
        foreach ($rows['tblaccounts'] as &$transaction) {
            if ($transaction['id'] === 2) {
                $transaction['amountin'] = '4.68';
            }
        }

        return $rows;
    });

    runWhmcsImport();

    $invoice = Invoice::query()->where('number', '2026-0002')->firstOrFail();
    $payment = Payment::query()->where('order_id', $invoice->order_id)->firstOrFail();
    expect([$invoice->credit_amount, $invoice->total_amount])->toBe([0, 968])
        ->and(PaymentAttempt::query()->where('payment_id', $payment->id)->orderBy('id')->pluck('amount', 'gateway_id')->all())->toBe(['paypal' => 468, 'credit' => 500]);
});

test('without the Domains Module domains are skipped and reported', function () {
    // Disabling a Module rebuilds the Extensions, so the fixture source is registered after it.
    app(ModuleManager::class)->disable('domains');
    useWhmcsFixture($this->whmcsDb);

    $import = runWhmcsImport();

    expect($import->result['entities']['domain'])->toMatchArray(['found' => 6, 'skipped' => 6])
        ->and(array_keys($import->result['warnings']))->toContain('domain_module_unavailable')
        ->and(DomainRegistration::query()->count())->toBe(0)
        ->and(Ticket::query()->where('number', 'WH-T-482914')->value('related_type'))->toBeNull();
});

test('renewals are planned from the paid period when the merchant takes them over', function () {
    useWhmcsFixture($this->whmcsDb);

    runWhmcsImport(options: ['take_over_renewals' => true]);

    $subscription = Subscription::query()->where('number', 'WH-SUB-1')->firstOrFail();
    expect($subscription->next_billing_at?->toDateString())->toBe('2027-01-10')
        ->and(Subscription::query()->where('number', 'WH-SUB-3')->value('next_billing_at'))->toBeNull();
});

test('encrypted fields, secrets and other logins are never imported, logged or audited', function () {
    useWhmcsFixture($this->whmcsDb);

    $import = runWhmcsImport();
    expect($import->status)->toBe(SourceImport::COMPLETED);

    $needles = ['SENTINEL', 'fixture-db-password-whmcs', 'k3Ys', 'sub_SENTINEL', 'cus_SENTINEL'];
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
    // Frank's account had two-factor data and stored cards at the source; none of it came along.
    $frank = User::query()->where('email', 'frank@example.test')->firstOrFail();
    expect($frank->two_factor_secret ?? null)->toBeNull()
        ->and(Hash::check('frank-whmcs-pass', $frank->password))->toBeTrue()
        ->and(DB::table('customer_addresses')->where('customer_id', $frank->customer->id)->count())->toBe(2);

    $audit = AuditLog::query()->where('action', 'like', 'import.%')->get();
    expect($audit->pluck('action')->all())->toContain('import.created', 'import.previewed', 'import.started', 'import.completed');
    foreach ($audit as $entry) {
        $encoded = json_encode(collect($entry->toArray())->except('ip')->all());
        expect($encoded)->not->toContain('fixture-db-password-whmcs')
            ->and($encoded)->not->toContain('reader')
            ->and($encoded)->not->toContain('127.0.0.1');
    }

    $log = storage_path('logs/laravel.log');
    if (is_file($log)) {
        expect((string) file_get_contents($log))->not->toContain('fixture-db-password-whmcs')
            ->and((string) file_get_contents($log))->not->toContain('SENTINEL');
    }
});

test('a repeated import only brings what is new at the source', function () {
    useWhmcsFixture($this->whmcsDb);
    runWhmcsImport();
    $before = whmcsTableCounts();

    useWhmcsFixture($this->whmcsDb, function (array $rows): array {
        $client = SourceDatabaseFixture::nextId($rows, 'tblclients');
        $rows['tblclients'][] = [...$rows['tblclients'][3], 'id' => $client, 'email' => 'gina@example.test', 'firstname' => 'Gina', 'lastname' => 'Late', 'credit' => '0.00'];
        $user = SourceDatabaseFixture::nextId($rows, 'tblusers');
        $rows['tblusers'][] = [...$rows['tblusers'][4], 'id' => $user, 'email' => 'gina@example.test', 'password' => password_hash('gina-whmcs-pass', PASSWORD_BCRYPT, ['cost' => 10])];
        $rows['tblusers_clients'][] = ['id' => SourceDatabaseFixture::nextId($rows, 'tblusers_clients'), 'auth_user_id' => $user, 'client_id' => $client, 'owner' => 1];
        $domain = SourceDatabaseFixture::nextId($rows, 'tbldomains');
        $rows['tbldomains'][] = [...$rows['tbldomains'][0], 'id' => $domain, 'userid' => $client, 'orderid' => 0, 'domain' => 'gina.example'];
        $invoice = SourceDatabaseFixture::nextId($rows, 'tblinvoices');
        $rows['tblinvoices'][] = [...$rows['tblinvoices'][8], 'id' => $invoice, 'userid' => 1, 'invoicenum' => '2026-0100'];
        $rows['tblinvoiceitems'][] = [...$rows['tblinvoiceitems'][15], 'id' => SourceDatabaseFixture::nextId($rows, 'tblinvoiceitems'), 'invoiceid' => $invoice, 'userid' => 1];
        $rows['tblaccounts'][] = [...$rows['tblaccounts'][7], 'id' => SourceDatabaseFixture::nextId($rows, 'tblaccounts'), 'invoiceid' => $invoice, 'transid' => 'ch_2026_0100'];

        return $rows;
    });
    $second = runWhmcsImport();

    expect($second->result['totals'])->toMatchArray(['imported' => 3, 'existing' => 60, 'conflicts' => 0])
        ->and(DB::table('users')->count())->toBe($before['users'] + 1)
        ->and(DB::table('domain_registrations')->count())->toBe($before['domain_registrations'] + 1)
        ->and(Hash::check('gina-whmcs-pass', User::query()->where('email', 'gina@example.test')->value('password')))->toBeTrue()
        ->and(Invoice::query()->where('number', '2026-0100')->value('status'))->toBe(InvoiceStatus::Paid);
});

test('a rollback removes everything the import created, domains included', function () {
    $baseline = whmcsTableCounts();
    useWhmcsFixture($this->whmcsDb);
    $import = runWhmcsImport();
    expect(whmcsTableCounts())->not->toBe($baseline);

    $rolledBack = rollBackWhmcsImport($import);

    expect($rolledBack->status)->toBe(SourceImport::ROLLED_BACK, (string) $rolledBack->error)
        ->and(whmcsTableCounts())->toBe($baseline)
        ->and(DB::table('import_identity_reservations')->where('source', 'whmcs')->count())->toBe(0);

    expect(runWhmcsImport()->result['totals']['imported'])->toBe(60);
});

test('a rollback refuses everything when an imported domain was linked to a registrar afterwards', function () {
    useWhmcsFixture($this->whmcsDb);
    $import = runWhmcsImport();
    $counts = whmcsTableCounts();
    $this->travel(5)->minutes();
    DomainRegistration::query()->where('number', 'WH-DOM-1')->firstOrFail()->forceFill(['registrar_key' => 'demo'])->save();

    $result = rollBackWhmcsImport($import);

    expect($result->status)->toBe(SourceImport::COMPLETED)
        ->and($result->error)->toContain('WH-DOM-1')
        ->and(whmcsTableCounts())->toBe($counts);
});

test('existing e-mail addresses, invoice numbers and domains are conflicts until the merchant resolves them', function () {
    useWhmcsFixture($this->whmcsDb);
    $existing = User::factory()->create(['email' => 'dave@example.test', 'email_verified_at' => now()]);
    $existing->ensureCustomer();
    $order = Order::factory()->create(['customer_id' => $existing->customer->id]);
    Invoice::query()->create([
        'number' => '2026-0001', 'status' => InvoiceStatus::Issued, 'order_id' => $order->id, 'customer_id' => $existing->customer->id,
        'customer_name' => 'Dave', 'customer_email' => 'dave@example.test', 'issued_at' => now(), 'subtotal_amount' => 100,
        'discount_amount' => 0, 'credit_amount' => 0, 'tax_amount' => 0, 'payment_fee_amount' => 0, 'total_amount' => 100, 'currency' => 'EUR',
    ]);
    DomainRegistration::query()->create(['number' => 'DOM-LOCAL-1', 'customer_id' => $existing->customer->id, 'domain_name' => 'alice-site.nl', 'status' => 'active']);

    $preview = runWhmcsImport(execute: false);
    expect(array_column($preview->preview['conflicts'], 'kind'))->toContain('email', 'invoice_number', 'domain_name');

    $resolved = runWhmcsImport(options: ['existing_customers' => 'link', 'invoice_prefix' => 'WH-']);
    expect($resolved->result['totals'])->toMatchArray(['linked' => 1, 'conflicts' => 1])
        ->and(Invoice::query()->where('number', 'WH-2026-0009')->value('customer_id'))->toBe($existing->customer->id)
        ->and(Customer::query()->where('email', 'dave@example.test')->count())->toBe(1);

    rollBackWhmcsImport($resolved);
    expect(User::query()->whereKey($existing->id)->exists())->toBeTrue()
        ->and(DomainRegistration::query()->where('number', 'DOM-LOCAL-1')->exists())->toBeTrue();
});

test('a source product mapped to an existing product links to it and survives the rollback', function () {
    useWhmcsFixture($this->whmcsDb);
    $existing = Product::factory()->create(['name' => 'Our starter plan']);

    $import = runWhmcsImport(options: ['product_links' => ['1-monthly' => $existing->id]]);

    expect(Product::query()->where('name', 'Starter Hosting (Monthly)')->exists())->toBeFalse()
        ->and(Subscription::query()->where('number', 'WH-SUB-1')->value('product_id'))->toBe($existing->id)
        ->and(rollBackWhmcsImport($import)->status)->toBe(SourceImport::ROLLED_BACK)
        ->and(Product::query()->whereKey($existing->id)->exists())->toBeTrue();
});

test('an unreachable database fails with a fixed message', function () {
    if (! extension_loaded('pdo_mysql')) {
        $this->markTestSkipped('pdo_mysql is not installed.');
    }

    $check = (new WhmcsSource)->testConnection(['host' => '127.0.0.1', 'port' => '1', 'database' => 'whmcs', 'username' => 'nobody', 'password' => 'unreachable-password-9']);

    expect($check->ok)->toBeFalse()
        ->and($check->message)->toBe(__('whmcs-importer::messages.errors.connect'))
        ->and($check->message)->not->toContain('127.0.0.1');
});
