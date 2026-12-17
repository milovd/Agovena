<?php

declare(strict_types=1);

use App\Agovena\Availability\AvailabilityMode;
use App\Agovena\Availability\InventoryService;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Customer\RegisterCustomer;
use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Agovena\Invoices\MarkInvoicePaid;
use App\Agovena\Maintenance\MaintenanceMode;
use App\Agovena\Payments\ApplyNormalizedPaymentStatus;
use App\Agovena\Support\CreateTicket;
use App\Agovena\Support\ReplyToTicket;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Events\BackupFailed;
use App\Events\InvoiceVoided;
use App\Events\PackageUpdateFound;
use App\Events\RefundRecorded;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\Refund;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;

/*
 * Every Core event is wired to the domain action that causes it: these tests run the real
 * actions and check the webhook delivery and its data.
 */

beforeEach(function (): void {
    Queue::fake();
    WebhookEndpoint::query()->create([
        'name' => 'Everything', 'url' => 'https://example.com/hook', 'secret' => 's',
        'events' => ['*'], 'include_personal_data' => true, 'active' => true,
    ]);
});

/** @return list<string> */
function webhookTypes(): array
{
    return WebhookDelivery::query()->orderBy('id')->pluck('event_type')->all();
}

/** @return array<string, mixed> */
function webhookData(string $type): array
{
    return WebhookDelivery::query()->where('event_type', $type)->latest('id')->firstOrFail()->payload['data'];
}

it('sends customer.registered when a customer signs up', function (): void {
    $user = app(RegisterCustomer::class)->handle([
        'name' => 'Webhook Buyer',
        'email' => 'webhook-buyer@example.com',
        'password' => 'Str0ng!Password',
    ]);

    expect(webhookTypes())->toBe(['customer.registered'])
        ->and(webhookData('customer.registered'))->toBe([
            'customer_id' => $user->customer?->id,
            'source' => 'storefront',
            'email_verified' => false,
            'customer_name' => 'Webhook Buyer',
            'customer_email' => 'webhook-buyer@example.com',
        ]);
});

it('sends invoice.issued and invoice.paid from the invoice actions', function (): void {
    $order = Order::factory()->create(['number' => 'ORD-WH-1', 'total_amount' => 2500]);
    Payment::factory()->create(['order_id' => $order->id, 'amount' => 2500, 'status' => PaymentStatus::Pending]);

    $invoice = app(IssueInvoiceFromOrder::class)->handle($order->fresh());
    expect(webhookTypes())->toBe(['invoice.issued'])
        ->and(webhookData('invoice.issued'))->toMatchArray([
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->number,
            'order_id' => $order->id,
            'status' => 'issued',
            'total' => 2500,
            'currency' => 'EUR',
        ]);

    app(MarkInvoicePaid::class)->handle($invoice, $order->fresh());
    app(MarkInvoicePaid::class)->handle($invoice, $order->fresh());

    expect(webhookTypes())->toBe(['invoice.issued', 'invoice.paid'])
        ->and(webhookData('invoice.paid')['status'])->toBe('paid');
});

it('sends invoice.paid too when an invoice is issued for an order that is already paid', function (): void {
    $order = Order::factory()->create(['status' => OrderStatus::Paid]);
    Payment::factory()->create(['order_id' => $order->id, 'status' => PaymentStatus::Paid, 'paid_at' => now()]);

    app(IssueInvoiceFromOrder::class)->handle($order->fresh());

    expect(webhookTypes())->toBe(['invoice.issued', 'invoice.paid']);
});

it('sends invoice.voided', function (): void {
    $order = Order::factory()->create();
    $invoice = app(IssueInvoiceFromOrder::class)->handle($order);
    $invoice->forceFill(['status' => InvoiceStatus::Void])->save();

    InvoiceVoided::dispatch($invoice);

    expect(webhookTypes())->toBe(['invoice.issued', 'invoice.voided'])
        ->and(webhookData('invoice.voided')['status'])->toBe('void');
});

it('announces an overdue invoice once, and only when it became due recently', function (): void {
    $order = Order::factory()->create();
    $recent = app(IssueInvoiceFromOrder::class)->handle($order);
    $recent->forceFill(['due_at' => now()->subDays(3)->toDateString()])->save();
    $old = app(IssueInvoiceFromOrder::class)->handle(Order::factory()->create());
    $old->forceFill(['due_at' => now()->subDays(90)->toDateString()])->save();
    $notDue = app(IssueInvoiceFromOrder::class)->handle(Order::factory()->create());
    $notDue->forceFill(['due_at' => now()->toDateString()])->save();
    $paid = app(IssueInvoiceFromOrder::class)->handle(Order::factory()->create());
    $paid->forceFill(['due_at' => now()->subDays(2)->toDateString(), 'status' => InvoiceStatus::Paid])->save();
    WebhookDelivery::query()->delete();

    $this->artisan('agovena:detect-overdue-invoices')->expectsOutputToContain('Overdue invoices announced: 1.')->assertSuccessful();
    $this->artisan('agovena:detect-overdue-invoices')->expectsOutputToContain('Overdue invoices announced: 0.')->assertSuccessful();

    expect(webhookTypes())->toBe(['invoice.overdue'])
        ->and(webhookData('invoice.overdue'))->toMatchArray([
            'invoice_id' => $recent->id,
            'days_overdue' => 3,
            'due_date' => now()->subDays(3)->toDateString(),
        ]);
});

it('sends payment.failed once when the provider reports a failed attempt', function (): void {
    $order = Order::factory()->create(['number' => 'ORD-FAIL-1']);
    $payment = Payment::factory()->create(['order_id' => $order->id, 'amount' => 1999, 'status' => PaymentStatus::Pending]);
    $attempt = PaymentAttempt::query()->create([
        'payment_id' => $payment->id, 'order_id' => $order->id, 'gateway_id' => 'fake-webhook',
        'status' => PaymentAttemptStatus::Processing, 'external_id' => 'ext-fail-1',
        'amount' => 1999, 'currency' => 'EUR', 'initiated_at' => now(),
    ]);

    app(ApplyNormalizedPaymentStatus::class)->handle($attempt, PaymentStatus::Failed);
    app(ApplyNormalizedPaymentStatus::class)->handle($attempt->fresh(), PaymentStatus::Failed);

    expect(webhookTypes())->toBe(['payment.failed'])
        ->and(webhookData('payment.failed'))->toBe([
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'order_number' => 'ORD-FAIL-1',
            'amount' => 1999,
            'currency' => 'EUR',
            'gateway' => 'fake-webhook',
        ]);
});

it('does not send payment.failed for a cancelled or expired attempt', function (PaymentStatus $status): void {
    $order = Order::factory()->create();
    $payment = Payment::factory()->create(['order_id' => $order->id, 'status' => PaymentStatus::Pending]);
    $attempt = PaymentAttempt::query()->create([
        'payment_id' => $payment->id, 'order_id' => $order->id, 'gateway_id' => 'fake-webhook',
        'status' => PaymentAttemptStatus::Processing, 'external_id' => 'ext-'.$status->value,
        'amount' => $payment->amount, 'currency' => 'EUR', 'initiated_at' => now(),
    ]);

    app(ApplyNormalizedPaymentStatus::class)->handle($attempt, $status);

    expect(webhookTypes())->toBe([]);
})->with([PaymentStatus::Cancelled, PaymentStatus::Expired]);

it('sends order.refunded only when the payment is fully refunded', function (): void {
    $order = Order::factory()->create(['number' => 'ORD-REF-1', 'total_amount' => 3000, 'status' => OrderStatus::Paid]);
    $payment = Payment::factory()->create(['order_id' => $order->id, 'amount' => 3000, 'status' => PaymentStatus::PartiallyRefunded]);
    $first = Refund::query()->create(['payment_id' => $payment->id, 'order_id' => $order->id, 'amount' => 1000, 'currency' => 'EUR', 'status' => RefundStatus::Completed]);

    RefundRecorded::dispatch($first);
    expect(webhookTypes())->toBe(['refund.recorded']);

    $second = Refund::query()->create(['payment_id' => $payment->id, 'order_id' => $order->id, 'amount' => 2000, 'currency' => 'EUR', 'status' => RefundStatus::Completed]);
    $payment->forceFill(['status' => PaymentStatus::Refunded])->save();
    RefundRecorded::dispatch($second);

    expect(webhookTypes())->toBe(['refund.recorded', 'refund.recorded', 'order.refunded'])
        ->and(webhookData('order.refunded'))->toMatchArray([
            'order_id' => $order->id,
            'order_number' => 'ORD-REF-1',
            'refunded_total' => 3000,
            'total' => 3000,
        ])
        ->and(webhookData('refund.recorded')['order_number'])->toBe('ORD-REF-1');
});

it('sends ticket events without the message text', function (): void {
    $customer = Customer::factory()->create(['name' => 'Ticket Person']);
    $ticket = app(CreateTicket::class)->handle($customer, 'Server down', 'Secret message body with details.');

    app(ReplyToTicket::class)->byCustomer($ticket->fresh(), $customer, 'Another private message.');
    $ticket->fresh()->update(['status' => TicketStatus::Pending]);
    $ticket->fresh()->update(['status' => TicketStatus::Closed]);
    $ticket->fresh()->update(['status' => TicketStatus::Closed]);

    expect(webhookTypes())->toBe(['ticket.created', 'ticket.customer_replied', 'ticket.closed'])
        ->and(webhookData('ticket.created'))->toMatchArray([
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->number,
            'status' => 'open',
            'priority' => 'normal',
            'subject' => 'Server down',
            'customer_name' => 'Ticket Person',
        ])
        ->and(json_encode(WebhookDelivery::query()->pluck('payload')))->not->toContain('message body')
        ->and(json_encode(WebhookDelivery::query()->pluck('payload')))->not->toContain('private message');
});

it('sends low and out of stock when tracked stock crosses the threshold', function (): void {
    config(['agovena.inventory.low_stock_threshold' => 5]);
    $product = Product::factory()->active()->create(['name' => 'Hoodie', 'sku' => 'HOOD-1']);
    app(ProductCapabilityManager::class)->enable($product, 'physical');
    app(ProductCapabilityManager::class)->enable($product, 'inventory', ['mode' => AvailabilityMode::Finite->value]);
    $inventory = app(InventoryService::class);

    $inventory->setQuantity($product, 8);
    $inventory->setQuantity($product, 6);
    $inventory->setQuantity($product, 4);
    $inventory->setQuantity($product, 3);
    $inventory->setQuantity($product, 0);
    $inventory->setQuantity($product, 2);
    $inventory->setQuantity($product, 9);
    $inventory->decrement($product, 5);

    expect(webhookTypes())->toBe(['product.low_stock', 'product.out_of_stock', 'product.low_stock'])
        ->and(webhookData('product.out_of_stock'))->toBe([
            'product_id' => $product->id,
            'product_name' => 'Hoodie',
            'sku' => 'HOOD-1',
            'quantity' => 0,
            'threshold' => 5,
        ]);
});

it('does not send stock events for untracked stock', function (): void {
    $product = Product::factory()->active()->create();
    app(InventoryService::class)->setQuantity($product, 10, trackStock: false);
    app(InventoryService::class)->setQuantity($product, 0, trackStock: false);

    expect(webhookTypes())->toBe([]);
});

it('sends maintenance events when the storefront closes and opens, not on a message update', function (): void {
    $maintenance = app(MaintenanceMode::class);

    $maintenance->enable('Back soon', now()->addHour());
    $maintenance->enable('Back very soon', now()->addHour());
    $maintenance->disable();
    $maintenance->disable();

    expect(webhookTypes())->toBe(['maintenance.enabled', 'maintenance.disabled'])
        ->and(webhookData('maintenance.enabled'))->toHaveKey('ends_at');
});

it('dispatches BackupFailed with the error code when agovena:backup fails', function (): void {
    // Only the event is checked here: the default connection points at a missing file, so
    // nothing may read the database. The next tests cover the webhook the event becomes.
    Event::fake([BackupFailed::class]);
    $originalDefault = config('database.default');
    $originalSqliteDatabase = config('database.connections.sqlite.database');

    try {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => storage_path('framework/w1-missing-backup-source.sqlite'),
        ]);

        expect(Artisan::call('agovena:backup'))->toBe(1);
    } finally {
        config(['database.default' => $originalDefault, 'database.connections.sqlite.database' => $originalSqliteDatabase]);
    }

    Event::assertDispatched(BackupFailed::class, fn (BackupFailed $event): bool => $event->errorCode === 'source_missing');
});

it('does not let an unreachable database turn backup.failed into an exception', function (): void {
    DB::connection()->beforeExecuting(function (string $query): void {
        if (str_contains($query, 'webhook_endpoints')) {
            throw new RuntimeException('database unreachable');
        }
    });

    Exceptions::fake();

    BackupFailed::dispatch('source_missing');

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'database unreachable');
    expect(WebhookDelivery::query()->count())->toBe(0);
});

it('sends backup.failed with only the error code', function (): void {
    BackupFailed::dispatch('disk_unavailable');

    expect(webhookTypes())->toBe(['backup.failed'])
        ->and(webhookData('backup.failed'))->toBe(['error_code' => 'disk_unavailable']);
});

it('announces a package update once per version', function (): void {
    PackageUpdateFound::dispatch('provisioning', 'module', '1.1.6', '1.2.0');
    PackageUpdateFound::dispatch('provisioning', 'module', '1.1.6', '1.2.0');
    PackageUpdateFound::dispatch('provisioning', 'module', '1.1.6', '1.3.0');

    expect(webhookTypes())->toBe(['package.update_available', 'package.update_available'])
        ->and(webhookData('package.update_available'))->toBe([
            'package_id' => 'provisioning',
            'package_kind' => 'module',
            'installed_version' => '1.1.6',
            'available_version' => '1.3.0',
        ]);
});

it('creates deliveries in the caller transaction, so a rollback sends nothing', function (): void {
    try {
        DB::transaction(function (): void {
            BackupFailed::dispatch('inside_transaction');

            throw new RuntimeException('roll back');
        });
    } catch (RuntimeException) {
    }

    expect(webhookTypes())->toBe([]);
});
