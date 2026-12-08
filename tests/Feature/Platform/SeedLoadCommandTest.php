<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** @return array<string, int> */
function loadSeedCounts(): array
{
    $counts = [];
    foreach (['products', 'product_images', 'product_options', 'product_option_choices', 'categories', 'users', 'customers', 'orders', 'order_items', 'payments', 'invoices', 'invoice_items', 'subscriptions', 'tickets', 'ticket_messages'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return $counts;
}

function smallLoadSeed(array $extra = []): int
{
    return test()->artisan('agovena:seed-load', ['--products' => 20, '--customers' => 12, '--orders' => 60, '--force' => true, ...$extra])->run();
}

test('the load seeder refuses to run in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('agovena:seed-load', ['--force' => true])
        ->expectsOutputToContain('Refusing to seed load-test data outside a local or testing environment.')
        ->assertExitCode(1);

    expect(Order::query()->count())->toBe(0)
        ->and(Product::query()->count())->toBe(0);
});

test('the load seeder asks for --force before it writes anything', function (): void {
    $this->artisan('agovena:seed-load')
        ->expectsOutputToContain('re-run with --force')
        ->assertExitCode(1);

    expect(Order::query()->count())->toBe(0);
});

test('the load seeder writes linked orders, invoices, payments, subscriptions and tickets', function (): void {
    expect(smallLoadSeed())->toBe(0);

    $counts = loadSeedCounts();
    expect($counts['products'])->toBe(20)
        ->and($counts['customers'])->toBe(12)
        ->and($counts['users'])->toBe(12)
        ->and($counts['orders'])->toBe(60)
        ->and($counts['payments'])->toBe(60)
        ->and($counts['invoices'])->toBe(60)
        ->and($counts['order_items'])->toBeGreaterThanOrEqual(60)
        ->and($counts['invoice_items'])->toBe($counts['order_items'])
        ->and($counts['tickets'])->toBe(9)
        ->and($counts['ticket_messages'])->toBeGreaterThanOrEqual(9)
        ->and($counts['product_option_choices'])->toBeGreaterThan(0);

    $order = Order::query()->with(['items', 'payment'])->firstOrFail();
    $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();
    expect($order->items->sum('line_total_amount'))->toBe($order->total_amount)
        ->and($order->payment?->amount)->toBe($order->total_amount)
        ->and($invoice->total_amount)->toBe($order->total_amount)
        ->and(Customer::query()->whereNull('user_id')->count())->toBe(0)
        ->and(Ticket::query()->whereNotIn('customer_id', Customer::query()->select('id'))->count())->toBe(0);
});

test('running the load seeder again replaces its own records and leaves other data alone', function (): void {
    $merchantProduct = Product::factory()->active()->create(['name' => 'Merchant product']);
    $merchant = User::factory()->create(['email' => 'owner@load.agovena.test']);

    smallLoadSeed();
    $first = loadSeedCounts();
    smallLoadSeed();

    expect(loadSeedCounts())->toBe($first)
        ->and(Product::query()->whereKey($merchantProduct->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($merchant->id)->exists())->toBeTrue();

    expect(smallLoadSeed(['--purge' => true]))->toBe(0);

    expect(Order::query()->count())->toBe(0)
        ->and(Product::query()->pluck('id')->all())->toBe([$merchantProduct->id])
        ->and(User::query()->pluck('id')->all())->toBe([$merchant->id])
        ->and(DB::table('categories')->count())->toBe(0)
        ->and(DB::table('tickets')->count())->toBe(0);
});
