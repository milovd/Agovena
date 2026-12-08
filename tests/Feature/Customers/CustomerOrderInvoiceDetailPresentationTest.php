<?php

declare(strict_types=1);

use App\Enums\InvoiceItemKind;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Customer\Account\InvoiceShow;
use App\Livewire\Customer\Account\OrderShow;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCapability;
use App\Support\MoneyFormatter;
use Livewire\Livewire;

function presentationOrder(Customer $customer, array $order = [], array $item = [], ?Product $product = null): Order
{
    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'status' => OrderStatus::Paid,
        'subtotal_amount' => 899,
        'tax_amount' => 189,
        'total_amount' => 1088,
        'billing_name' => 'Ada Billing',
        'billing_line1' => 'Billing Street 1',
        'billing_city' => 'Ghent',
        'billing_postal_code' => '9000',
        'billing_country' => 'BE',
        'shipping_name' => 'Ada Shipping',
        'shipping_line1' => 'Shipping Street 9',
        'shipping_city' => 'Ghent',
        'shipping_postal_code' => '9000',
        'shipping_country' => 'BE',
        'shipping_same_as_billing' => false,
        ...$order,
    ]);

    OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_id' => ($product ?? Product::factory()->active()->create())->id,
        'label' => 'Python Starter Kit',
        'quantity' => 1,
        'unit_amount' => 899,
        'line_total_amount' => 899,
        ...$item,
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'amount' => $order->total_amount,
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
    ]);

    return $order;
}

function renderedDocument(string $html): DOMXPath
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

    return new DOMXPath($document);
}

test('the order header names the status once when order and payment agree', function (): void {
    $customer = Customer::factory()->create();
    $order = presentationOrder($customer);

    $html = Livewire::actingAs($customer->user)->test(OrderShow::class, ['order' => $order])->html();
    $lede = trim(preg_replace('/\s+/', ' ', renderedDocument($html)->query('//header//p[contains(@class, "store-account-panel__lede")]')->item(0)->textContent));

    expect($lede)->toBe(__('customer.account.order_statuses.paid'));
});

test('the order header keeps both statuses when payment differs from the order', function (): void {
    $customer = Customer::factory()->create();
    $order = presentationOrder($customer);
    $order->payment->forceFill(['status' => PaymentStatus::Refunded])->save();

    $html = Livewire::actingAs($customer->user)->test(OrderShow::class, ['order' => $order->fresh()])->html();
    $lede = trim(preg_replace('/\s+/', ' ', renderedDocument($html)->query('//header//p[contains(@class, "store-account-panel__lede")]')->item(0)->textContent));

    expect($lede)->toContain(__('customer.account.order_statuses.paid'))
        ->and($lede)->toContain(__('customer.account.payment_statuses.refunded'));
});

test('an order without anything to ship does not show a shipping address block', function (): void {
    $customer = Customer::factory()->create();
    $order = presentationOrder($customer);

    $html = Livewire::actingAs($customer->user)->test(OrderShow::class, ['order' => $order])->html();

    expect(renderedDocument($html)->query('//h2[normalize-space()="'.__('common.shipping').'"]')->length)->toBe(0)
        ->and($html)->toContain('Billing Street 1')
        ->and($html)->not->toContain('Shipping Street 9');
});

test('an order with a shippable item shows the shipping address', function (): void {
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create();
    ProductCapability::query()->create(['product_id' => $product->id, 'capability' => 'shippable']);
    $order = presentationOrder($customer, product: $product);

    $html = Livewire::actingAs($customer->user)->test(OrderShow::class, ['order' => $order])->html();

    expect(renderedDocument($html)->query('//h2[normalize-space()="'.__('common.shipping').'"]')->length)->toBe(1)
        ->and($html)->toContain('Shipping Street 9');
});

test('an order with a chosen shipping method shows the shipping address', function (): void {
    $customer = Customer::factory()->create();
    $order = presentationOrder($customer, ['shipping_method_label' => 'Standard parcel', 'shipping_amount' => 495]);

    $html = Livewire::actingAs($customer->user)->test(OrderShow::class, ['order' => $order])->html();

    expect(renderedDocument($html)->query('//h2[normalize-space()="'.__('common.shipping').'"]')->length)->toBe(1);
});

test('the order lists the options the customer chose for each item', function (): void {
    $customer = Customer::factory()->create();
    $order = presentationOrder($customer, item: [
        'options_snapshot' => [
            ['key' => 'edition', 'label' => 'Edition', 'value' => 'standard', 'display' => 'Standard script'],
            ['key' => 'seats', 'label' => 'Seats', 'value' => '3'],
        ],
    ]);

    $html = Livewire::actingAs($customer->user)->test(OrderShow::class, ['order' => $order])->html();
    $options = renderedDocument($html)->query('//ul[contains(@class, "store-order-items")]//li[contains(@class, "store-order-items__row")]//*[contains(@class, "store-order-items__options")]//li');

    expect($options->length)->toBe(2)
        ->and(trim($options->item(0)->textContent))->toBe('Edition: Standard script')
        ->and(trim($options->item(1)->textContent))->toBe('Seats: 3');
});

test('an item without chosen options renders no option list', function (): void {
    $customer = Customer::factory()->create();
    $order = presentationOrder($customer);

    $html = Livewire::actingAs($customer->user)->test(OrderShow::class, ['order' => $order])->html();

    expect(renderedDocument($html)->query('//*[contains(@class, "store-order-items__options")]')->length)->toBe(0);
});

function presentationInvoice(Customer $customer): Invoice
{
    $invoice = Invoice::query()->create([
        'number' => 'INV-PRES-00001',
        'status' => InvoiceStatus::Paid,
        'order_id' => null,
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'issued_at' => now()->toDateString(),
        'subtotal_amount' => 899,
        'tax_amount' => 189,
        'tax_rate_name' => 'BE VAT',
        'tax_rate_bps' => 2100,
        'total_amount' => 1088,
        'currency' => 'EUR',
    ]);

    InvoiceItem::query()->create([
        'invoice_id' => $invoice->id,
        'kind' => InvoiceItemKind::Product,
        'label' => 'Python Starter Kit',
        'quantity' => 1,
        'unit_amount' => 899,
        'line_total_amount' => 899,
        'currency' => 'EUR',
        'options_snapshot' => [['key' => 'edition', 'label' => 'Edition', 'value' => 'standard', 'display' => 'Standard script']],
    ]);
    InvoiceItem::query()->create([
        'invoice_id' => $invoice->id,
        'kind' => InvoiceItemKind::Tax,
        'label' => 'BE VAT',
        'quantity' => 1,
        'unit_amount' => 189,
        'line_total_amount' => 189,
        'currency' => 'EUR',
    ]);

    return $invoice;
}

test('the invoice shows VAT once as the tax summary and not also as an item line', function (): void {
    $customer = Customer::factory()->create();
    $invoice = presentationInvoice($customer);

    $html = Livewire::actingAs($customer->user)->test(InvoiceShow::class, ['invoice' => $invoice])->html();
    $xpath = renderedDocument($html);
    $rows = $xpath->query('//ul[contains(@class, "store-order-items")]//li[contains(@class, "store-order-items__row")]');
    $summary = $xpath->query('//p[contains(@class, "store-order-items__total")]');

    expect($rows->length)->toBe(1)
        ->and($rows->item(0)->textContent)->toContain('Python Starter Kit')
        ->and($rows->item(0)->textContent)->not->toContain('BE VAT')
        ->and($summary->length)->toBe(2)
        ->and($summary->item(0)->textContent)->toContain(__('common.tax'))
        ->and($summary->item(0)->textContent)->toContain(MoneyFormatter::format(189, 'EUR'))
        ->and($summary->item(1)->textContent)->toContain(MoneyFormatter::format(1088, 'EUR'));
});

test('the invoice lists the options chosen for an item', function (): void {
    $customer = Customer::factory()->create();
    $invoice = presentationInvoice($customer);

    $html = Livewire::actingAs($customer->user)->test(InvoiceShow::class, ['invoice' => $invoice])->html();

    expect($html)->toContain('Edition: Standard script');
});

test('invoice and order totals stay exactly as stored', function (): void {
    $customer = Customer::factory()->create();
    $invoice = presentationInvoice($customer);

    Livewire::actingAs($customer->user)->test(InvoiceShow::class, ['invoice' => $invoice])->assertOk();

    expect($invoice->fresh()->total_amount)->toBe(1088)
        ->and($invoice->fresh()->tax_amount)->toBe(189)
        ->and((int) $invoice->items()->sum('line_total_amount'))->toBe(899 + 189);
});
