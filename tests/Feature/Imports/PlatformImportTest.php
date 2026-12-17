<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionContext;
use App\Agovena\Extensions\RuntimeRegistry;
use App\Agovena\Imports\Platform\ProcessSourceImport;
use App\Agovena\Imports\Platform\SourceImportManager;
use App\Agovena\Imports\Sources\ImportSources;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Enums\InvoiceStatus;
use App\Livewire\Admin\Imports\Index as ImportsIndex;
use App\Livewire\Admin\Imports\Show as ImportsShow;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\SourceImport;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;
use Tests\Support\FakeImportSource;

uses(CreatesStaff::class);

/*
 * Core's import pipeline for other platforms (sessions, dry-run, import, rollback, Admin) with
 * an in-memory source, so it is tested without any importer Extension.
 */

function useFakeImportSource(?FakeImportSource $source = null): FakeImportSource
{
    $source ??= new FakeImportSource(FakeImportSource::shop());
    $sources = app(ImportSources::class);
    $sources->clear();
    $sources->register($source);

    return $source;
}

function confirmImportPassword(User $staff): void
{
    session(['auth.password_confirmed_at' => time(), 'auth.password_confirmed_user_id' => $staff->id]);
}

test('Extensions register import sources and lose them when Extensions are rebuilt', function () {
    $sources = app(ImportSources::class);
    $sources->clear();
    $context = (new ReflectionClass(ExtensionContext::class))->newInstanceWithoutConstructor();
    $context->importSource(new FakeImportSource);

    expect($sources->get('fake'))->toBeInstanceOf(FakeImportSource::class);

    app(RuntimeRegistry::class)->clear();
    expect($sources->all())->toBe([]);
    expect(fn () => $sources->register(new FakeImportSource(id: 'csv')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $sources->register(new FakeImportSource(id: 'Bad Id')))->toThrow(InvalidArgumentException::class);
});

test('a session imports, reports and rolls back through Core alone', function () {
    useFakeImportSource();
    $manager = app(SourceImportManager::class);
    $import = $manager->start('fake', null);
    $manager->saveConnection($import, ['host' => 'db.example.test', 'password' => 'fake-secret-41']);

    expect(DB::table('source_imports')->where('id', $import->id)->value('connection_details'))->not->toContain('fake-secret-41');

    $manager->claim($import, [SourceImport::DRAFT], SourceImport::PREVIEWING);
    $manager->runPreview($import->refresh());
    expect($import->refresh()->preview['totals'])->toMatchArray(['found' => 6, 'imported' => 6])
        ->and(Ticket::query()->where('number', 'FAKE-T-1')->exists())->toBeFalse();

    $manager->claim($import, [SourceImport::PREVIEWED], SourceImport::RUNNING);
    $manager->runExecute($import->refresh());
    $import->refresh();
    $invoice = Invoice::query()->where('number', 'F-2026-1')->firstOrFail();
    expect($import->status)->toBe(SourceImport::COMPLETED)
        ->and($import->hasConnection())->toBeFalse()
        ->and($invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->total_amount)->toBe(1000)
        ->and($invoice->tax_amount)->toBe(174);

    $manager->claim($import, [SourceImport::COMPLETED], SourceImport::ROLLING_BACK);
    $manager->runRollback($import->refresh());
    expect($import->refresh()->status)->toBe(SourceImport::ROLLED_BACK)
        ->and(Invoice::query()->where('number', 'F-2026-1')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'buyer@example.test')->exists())->toBeFalse();
});

test('an invoice number in the shape of the store series is a conflict', function () {
    $records = FakeImportSource::shop();
    $records['invoice'][0] = new SourceRecord('invoice', '1', 'INV-2026-00001', [...$records['invoice'][0]->data, 'number' => 'INV-2026-00001']);
    useFakeImportSource(new FakeImportSource($records));
    $manager = app(SourceImportManager::class);
    $import = $manager->start('fake', null);
    $manager->saveConnection($import, ['host' => 'db.example.test', 'password' => 'x']);
    $manager->claim($import, [SourceImport::DRAFT], SourceImport::PREVIEWING);
    $manager->runPreview($import->refresh());

    expect(array_column($import->refresh()->preview['conflicts'], 'kind'))->toBe(['invoice_series']);
});

test('a failing source keeps a safe message and never the connection details', function () {
    $source = useFakeImportSource(new FakeImportSource(FakeImportSource::shop(), openFailure: new PDOException('SQLSTATE[HY000] [1045] Access denied for user reader@db.example.test')));
    $manager = app(SourceImportManager::class);
    $import = $manager->start('fake', null);
    $manager->saveConnection($import, ['host' => 'db.example.test', 'password' => 'x']);
    $manager->claim($import, [SourceImport::DRAFT], SourceImport::PREVIEWING);
    $manager->runPreview($import->refresh());

    expect($import->refresh()->status)->toBe(SourceImport::DRAFT)
        ->and($import->error)->toBe(__('imports.errors.step_failed'))
        ->and($import->hasConnection())->toBeTrue();

    $source->openFailure = new RuntimeException('The source is not reachable.');
    $manager->claim($import, [SourceImport::DRAFT], SourceImport::RUNNING);
    $manager->runExecute($import->refresh());
    expect($import->refresh()->status)->toBe(SourceImport::FAILED)
        ->and($import->error)->toBe('The source is not reachable.')
        ->and($import->hasConnection())->toBeFalse();
});

test('a worker that dies leaves the session failed and without its connection', function () {
    useFakeImportSource();
    $manager = app(SourceImportManager::class);
    $import = $manager->start('fake', null);
    $manager->saveConnection($import, ['host' => 'db.example.test', 'password' => 'x']);
    $manager->claim($import, [SourceImport::DRAFT], SourceImport::RUNNING);

    (new ProcessSourceImport($import->id, 'execute'))->failed(new RuntimeException('Timed out'));

    expect($import->refresh()->status)->toBe(SourceImport::FAILED)
        ->and($import->hasConnection())->toBeFalse();
});

test('saved connections are forgotten after a day', function () {
    useFakeImportSource();
    $manager = app(SourceImportManager::class);
    $import = $manager->start('fake', null);
    $manager->saveConnection($import, ['host' => 'db.example.test', 'password' => 'x']);
    $this->travel(SourceImportManager::CONNECTION_TTL_HOURS + 1)->hours();

    $this->artisan('agovena:forget-import-connections')->assertSuccessful();

    expect($import->refresh()->getRawOriginal('connection_details'))->toBeNull();
});

test('the imports page needs the imports permission', function () {
    useFakeImportSource();
    $staff = $this->createStaff(permissions: ['orders.view']);
    $this->actingAs($staff)->get('/admin/imports')->assertForbidden();

    $importer = $this->createStaff(permissions: ['imports.manage']);
    $this->actingAs($importer)->get('/admin/imports')->assertOk()->assertSee('Fake platform');
});

test('the imports page explains how to add a source when there is none', function () {
    app(ImportSources::class)->clear();
    $this->actingAs($this->createStaff())->get('/admin/imports')
        ->assertOk()
        ->assertSee(__('imports.sources_empty_title'));
});

test('Admin walks a session from connection to rollback', function () {
    Queue::fake();
    $source = useFakeImportSource();
    $staff = $this->createStaff();
    $this->actingAs($staff);

    $index = Livewire::test(ImportsIndex::class)->call('start', 'fake');
    $import = SourceImport::query()->latest('id')->firstOrFail();
    $index->assertRedirect(route('admin.imports.show', $import));

    $page = Livewire::test(ImportsShow::class, ['import' => $import])
        ->set('connection.host', 'db.example.test')
        ->set('connection.password', 'admin-secret-58')
        ->call('saveConnection')
        ->assertHasNoErrors()
        ->assertSet('connection.password', '')
        ->assertSee('Connected to the fake platform.')
        ->assertDontSee('admin-secret-58');
    expect(end($source->seen)['password'])->toBe('admin-secret-58');

    // A blank password keeps the saved one.
    $page->set('connection.host', 'db2.example.test')->call('saveConnection')->assertHasNoErrors();
    expect($import->refresh()->connection_details)->toBe(['host' => 'db2.example.test', 'password' => 'admin-secret-58']);

    $page->call('runPreview');
    Queue::assertPushed(ProcessSourceImport::class, fn (ProcessSourceImport $job): bool => $job->step === 'preview');
    app(SourceImportManager::class)->runPreview($import->refresh());

    $page = Livewire::test(ImportsShow::class, ['import' => $import->refresh()])
        ->assertSee('Starter')
        ->set('invoicePrefix', 'bad prefix!')
        ->call('saveMapping')
        ->assertHasErrors('invoicePrefix');

    // Starting the import asks for the password first.
    $page->call('startImport')->assertSet('showingPasswordConfirmation', true);
    Queue::assertNotPushed(ProcessSourceImport::class, fn (ProcessSourceImport $job): bool => $job->step === 'execute');
    confirmImportPassword($staff);
    $page->call('startImport');
    Queue::assertPushed(ProcessSourceImport::class, fn (ProcessSourceImport $job): bool => $job->step === 'execute');
    app(SourceImportManager::class)->runExecute($import->refresh());
    expect($import->refresh()->status)->toBe(SourceImport::COMPLETED);

    // A second click on an import that already ran changes nothing.
    Livewire::test(ImportsShow::class, ['import' => $import])->call('startImport')->assertHasErrors('import');

    Livewire::test(ImportsShow::class, ['import' => $import])
        ->assertSee(__('imports.report.rollback'))
        ->call('rollBack');
    Queue::assertPushed(ProcessSourceImport::class, fn (ProcessSourceImport $job): bool => $job->step === 'rollback');
    app(SourceImportManager::class)->runRollback($import->refresh());
    expect($import->refresh()->status)->toBe(SourceImport::ROLLED_BACK);
});

test('a product mapping only accepts products of the source and existing products', function () {
    useFakeImportSource();
    $staff = $this->createStaff();
    $this->actingAs($staff);
    $manager = app(SourceImportManager::class);
    $import = $manager->start('fake', $staff);
    $manager->saveConnection($import, ['host' => 'db.example.test', 'password' => 'x']);
    $manager->claim($import, [SourceImport::DRAFT], SourceImport::PREVIEWING);
    $manager->runPreview($import->refresh());
    $product = Product::factory()->create();
    Queue::fake();

    Livewire::test(ImportsShow::class, ['import' => $import->refresh()])
        ->set('productLinks', ['1' => (string) $product->id, '999' => (string) $product->id])
        ->call('saveMapping')
        ->assertHasNoErrors();

    expect($import->refresh()->option('product_links'))->toBe(['1' => $product->id]);

    Livewire::test(ImportsShow::class, ['import' => $import->refresh()])
        ->set('productLinks', ['1' => '999999'])
        ->call('saveMapping')
        ->assertHasErrors('productLinks.1');
});

/** Run a fake source through dry-run and import the way the queued job does. */
function runFakeImport(array $records): SourceImport
{
    useFakeImportSource(new FakeImportSource($records));
    $manager = app(SourceImportManager::class);
    $import = $manager->start('fake', null);
    $manager->saveConnection($import, ['host' => 'db.example.test', 'password' => 'x']);
    $manager->claim($import, [SourceImport::DRAFT], SourceImport::PREVIEWING);
    $manager->runPreview($import->refresh());
    $manager->claim($import->refresh(), [SourceImport::PREVIEWED], SourceImport::RUNNING);
    $manager->runExecute($import->refresh());

    return $import->refresh();
}

test('invoices keep the tax and credit the source stored, and a total that does not add up is refused', function () {
    $records = FakeImportSource::shop();
    $base = $records['invoice'][0]->data;
    $records['invoice'] = [
        // 10.00 + 2.10 tax charged on top, 5.00 balance applied: 7.10 left.
        new SourceRecord('invoice', '1', 'F-1', [...$base, 'number' => 'F-1', 'prices_include_tax' => false, 'tax_amount' => 210, 'tax_rate_bps' => 2100, 'credit_amount' => 500, 'expected_total' => 710, 'transactions' => [['amount' => 710, 'status' => 'succeeded']]]),
        new SourceRecord('invoice', '2', 'F-2', [...$base, 'number' => 'F-2', 'order' => null, 'order_number' => 'FAKE-INV-2', 'prices_include_tax' => false, 'tax_amount' => 210, 'expected_total' => 1500]),
    ];

    $import = runFakeImport($records);

    $invoice = Invoice::query()->where('number', 'F-1')->firstOrFail();
    expect($invoice->subtotal_amount)->toBe(1000)
        ->and($invoice->tax_amount)->toBe(210)
        ->and($invoice->credit_amount)->toBe(500)
        ->and($invoice->total_amount)->toBe(710)
        ->and($invoice->items()->where('kind', 'credit')->value('line_total_amount'))->toBe(500)
        ->and(Invoice::query()->where('number', 'F-2')->exists())->toBeFalse()
        ->and($import->result['errors'][0]['message'] ?? '')->toContain('does not add up');
});

test('domains are skipped and reported when no Module imports them', function () {
    $records = FakeImportSource::shop();
    $records['domain'] = [new SourceRecord('domain', '1', 'example.test', ['number' => 'FAKE-DOM-1', 'customer' => '1', 'domain' => 'example.test', 'status' => 'active'])];
    $records['ticket'][0] = new SourceRecord('ticket', '1', 'FAKE-T-1', [...$records['ticket'][0]->data, 'domain' => '1']);

    $import = runFakeImport($records);

    expect($import->result['entities']['domain'])->toMatchArray(['found' => 1, 'skipped' => 1])
        ->and(array_keys($import->result['warnings']))->toContain('domain_module_unavailable')
        ->and(Ticket::query()->where('number', 'FAKE-T-1')->value('related_type'))->toBeNull();
});

test('a customer brings more address book entries from the source', function () {
    $records = FakeImportSource::shop();
    $records['customer'][0] = new SourceRecord('customer', '1', 'buyer@example.test', [
        ...$records['customer'][0]->data,
        'address' => ['line1' => 'Main 1', 'city' => 'Gent', 'postal_code' => '9000', 'country' => 'BE'],
        'addresses' => [
            ['label' => 'Billing department', 'name' => 'Ann Buyer', 'line1' => 'Side 2', 'city' => 'Antwerpen', 'postal_code' => '2000', 'country' => 'BE'],
            ['label' => 'Incomplete', 'line1' => 'Nowhere 3'],
        ],
    ]);

    $import = runFakeImport($records);

    $addresses = User::query()->where('email', 'buyer@example.test')->firstOrFail()->customer->addresses()->orderBy('id')->get();
    expect($addresses)->toHaveCount(2)
        ->and($addresses[0]->city)->toBe('Gent')
        ->and($addresses[0]->is_default_billing)->toBeTrue()
        ->and($addresses[1]->label)->toBe('Billing department')
        ->and($addresses[1]->name)->toBe('Ann Buyer')
        ->and($addresses[1]->is_default_billing)->toBeFalse()
        ->and(array_keys($import->result['warnings']))->toContain('address_incomplete');
});
