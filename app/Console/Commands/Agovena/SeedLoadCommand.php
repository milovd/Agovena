<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fills a local or testing database with a large synthetic dataset for load testing.
 *
 * Every record carries a load marker (slug, number or email domain), so a rerun first removes
 * the previous load records and then writes the same dataset again: the counts never grow.
 * Records that are not load records are never touched. Rows are written with bulk inserts,
 * so model events (audit, webhooks, mail, provisioning) are intentionally not fired.
 */
#[Signature('agovena:seed-load
    {--products=1000 : Number of load products}
    {--customers=2000 : Number of load customers}
    {--orders=10000 : Number of load orders}
    {--seed=2026 : Random seed, the same seed gives the same dataset}
    {--purge : Only remove the load records}
    {--force : Confirm writing to the configured database}')]
#[Description('Seed or purge a large synthetic load-test dataset; only runs in local or testing')]
final class SeedLoadCommand extends Command
{
    public const EMAIL_DOMAIN = 'load.agovena.test';

    /** Load customers are customer-N@EMAIL_DOMAIN; nothing else on that domain is touched. */
    public const EMAIL_PREFIX = 'customer-';

    public const ORDER_PREFIX = 'LOAD-';

    public const PRODUCT_SLUG_PREFIX = 'load-product-';

    public const CATEGORY_SLUG_PREFIX = 'load-cat-';

    private const CHUNK = 250;

    /** @var list<string> */
    private const ADJECTIVES = ['Essential', 'Classic', 'Premium', 'Compact', 'Pro', 'Lite', 'Ultra', 'Smart', 'Eco', 'Urban', 'Nordic', 'Studio', 'Field', 'Daily', 'Travel'];

    /** @var list<string> */
    private const NOUNS = ['Backpack', 'Hoodie', 'Mug', 'Notebook', 'Lamp', 'Keyboard', 'Bottle', 'Jacket', 'Headphones', 'Planner', 'Server Plan', 'License', 'Course', 'Toolkit', 'Ticket'];

    /** @var list<string> */
    private const CATEGORY_NAMES = ['Apparel', 'Home', 'Office', 'Outdoor', 'Digital', 'Hosting', 'Audio', 'Travel'];

    private const CATEGORY_CHILDREN = 3;

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Refusing to seed load-test data outside a local or testing environment.');

            return self::FAILURE;
        }

        $connection = DB::connection();
        $target = $connection->getDriverName().':'.$connection->getDatabaseName();

        if (! $this->option('force')) {
            $this->error("This writes thousands of synthetic records to {$target}. Use a copy of your database and re-run with --force.");

            return self::FAILURE;
        }

        $products = max(0, (int) $this->option('products'));
        $customers = max(0, (int) $this->option('customers'));
        $orders = max(0, (int) $this->option('orders'));

        if (! $this->option('purge') && $orders > 0 && ($products === 0 || $customers === 0)) {
            $this->error('Orders need at least one load product and one load customer.');

            return self::FAILURE;
        }

        $started = microtime(true);
        DB::transaction(fn () => $this->purge());
        $this->line('Removed previous load records.');

        if ($this->option('purge')) {
            $this->info("Load records removed from {$target}.");

            return self::SUCCESS;
        }

        mt_srand((int) $this->option('seed'));

        DB::transaction(function () use ($products, $customers, $orders): void {
            $categoryIds = $this->seedCategories();
            $productRows = $this->seedProducts($products, $categoryIds);
            $customerRows = $this->seedCustomers($customers);
            $orderItems = $this->seedOrders($orders, $productRows, $customerRows);
            $this->seedSubscriptions($orderItems);
            $this->seedTickets($customerRows);
        });

        $this->info(sprintf(
            'Seeded %d products, %d customers and %d orders into %s in %.1f s.',
            $products,
            $customers,
            $orders,
            $target,
            microtime(true) - $started,
        ));
        $this->line('Clear the application cache (php artisan cache:clear) before measuring, so cached catalog data is rebuilt.');

        return self::SUCCESS;
    }

    private function purge(): void
    {
        $emailLike = self::EMAIL_PREFIX.'%@'.self::EMAIL_DOMAIN;
        $orderIds = DB::table('orders')->where('number', 'like', self::ORDER_PREFIX.'%')->select('id');
        $ticketIds = DB::table('tickets')->where('number', 'like', self::ORDER_PREFIX.'T-%')->select('id');
        $subscriptionIds = DB::table('subscriptions')->where('number', 'like', self::ORDER_PREFIX.'S-%')->select('id');
        $invoiceIds = DB::table('invoices')->whereIn('order_id', $orderIds)->select('id');
        $productIds = DB::table('products')->where('slug', 'like', self::PRODUCT_SLUG_PREFIX.'%')->select('id');
        $customerIds = DB::table('customers')->where('email', 'like', $emailLike)->select('id');

        DB::table('ticket_messages')->whereIn('ticket_id', $ticketIds)->delete();
        DB::table('tickets')->whereIn('id', $ticketIds)->delete();
        DB::table('subscription_renewals')->whereIn('subscription_id', $subscriptionIds)->delete();
        DB::table('subscriptions')->whereIn('id', $subscriptionIds)->delete();
        DB::table('invoice_items')->whereIn('invoice_id', $invoiceIds)->delete();
        DB::table('invoices')->whereIn('id', $invoiceIds)->delete();
        DB::table('payments')->whereIn('order_id', $orderIds)->delete();
        DB::table('order_items')->whereIn('order_id', $orderIds)->delete();
        DB::table('orders')->whereIn('id', $orderIds)->delete();
        DB::table('customer_addresses')->whereIn('customer_id', $customerIds)->delete();
        DB::table('customers')->whereIn('id', $customerIds)->delete();
        DB::table('users')->where('email', 'like', $emailLike)->delete();

        $optionIds = DB::table('product_options')->whereIn('product_id', $productIds)->select('id');
        DB::table('product_option_choices')->whereIn('product_option_id', $optionIds)->delete();
        DB::table('product_options')->whereIn('product_id', $productIds)->delete();
        DB::table('product_images')->whereIn('product_id', $productIds)->delete();
        DB::table('product_capabilities')->whereIn('product_id', $productIds)->delete();
        DB::table('products')->whereIn('id', $productIds)->delete();

        DB::table('categories')->where('slug', 'like', self::CATEGORY_SLUG_PREFIX.'%')->whereNotNull('parent_id')->delete();
        DB::table('categories')->where('slug', 'like', self::CATEGORY_SLUG_PREFIX.'%')->delete();
    }

    /** @return list<int> leaf category ids */
    private function seedCategories(): array
    {
        $now = now();
        $leaves = [];
        foreach (self::CATEGORY_NAMES as $name) {
            $parentSlug = self::CATEGORY_SLUG_PREFIX.Str::slug($name);
            $parentId = (int) DB::table('categories')->insertGetId([
                'name' => 'Load '.$name,
                'slug' => $parentSlug,
                // Raw inserts skip the model events, so the storefront path is written here.
                'path' => $parentSlug,
                'description' => 'Synthetic load-test category.',
                'is_active' => true,
                'parent_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $leaves[] = $parentId;

            for ($child = 1; $child <= self::CATEGORY_CHILDREN; $child++) {
                $leaves[] = (int) DB::table('categories')->insertGetId([
                    'name' => 'Load '.$name.' '.$child,
                    'slug' => $parentSlug.'-'.$child,
                    'path' => $parentSlug.'/'.$parentSlug.'-'.$child,
                    'description' => 'Synthetic load-test subcategory.',
                    'is_active' => true,
                    'parent_id' => $parentId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

        }

        return $leaves;
    }

    /**
     * @param  list<int>  $categoryIds
     * @return list<array{id: int, name: string, price: int, subscribable: bool}>
     */
    private function seedProducts(int $count, array $categoryIds): array
    {
        if ($count === 0) {
            return [];
        }

        $images = DB::table('product_images')
            ->whereNotIn('product_id', DB::table('products')->where('slug', 'like', self::PRODUCT_SLUG_PREFIX.'%')->select('id'))
            ->distinct()
            ->orderBy('path')
            ->pluck('path')
            ->values()
            ->all();

        $now = now();
        $rows = [];
        for ($n = 1; $n <= $count; $n++) {
            $name = self::ADJECTIVES[mt_rand(0, count(self::ADJECTIVES) - 1)].' '
                .self::NOUNS[mt_rand(0, count(self::NOUNS) - 1)].' '.$n;
            $rows[] = [
                'name' => $name,
                'slug' => self::PRODUCT_SLUG_PREFIX.$n,
                'sku' => self::ORDER_PREFIX.'SKU-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT),
                'subtitle' => 'Synthetic load-test product '.$n,
                'description' => 'A synthetic product created by agovena:seed-load to measure catalog performance.',
                'status' => mt_rand(1, 100) <= 92 ? 'active' : 'draft',
                'price_amount' => mt_rand(5, 400) * 100 - 1,
                'currency' => 'EUR',
                'image_path' => $images === [] ? null : $images[$n % count($images)],
                'category_id' => $categoryIds === [] ? null : $categoryIds[mt_rand(0, count($categoryIds) - 1)],
                'show_details' => true,
                'show_specifications' => true,
                'specifications' => json_encode([['label' => 'Load test', 'value' => (string) $n]], JSON_THROW_ON_ERROR),
                'created_at' => $now->copy()->subMinutes($count - $n),
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('products')->insert($chunk);
        }

        $created = DB::table('products')
            ->where('slug', 'like', self::PRODUCT_SLUG_PREFIX.'%')
            ->orderBy('id')
            ->get(['id', 'name', 'price_amount', 'image_path']);

        $productRows = [];
        $imageRows = [];
        $capabilityRows = [];
        $optionRows = [];
        foreach ($created as $index => $product) {
            $id = (int) $product->id;
            $subscribable = $index % 10 === 0;
            $productRows[] = ['id' => $id, 'name' => (string) $product->name, 'price' => (int) $product->price_amount, 'subscribable' => $subscribable];

            if ($images !== []) {
                $imageCount = 1 + ($index % 3);
                for ($i = 0; $i < $imageCount; $i++) {
                    $imageRows[] = ['product_id' => $id, 'path' => $images[($index + $i) % count($images)], 'sort' => $i, 'created_at' => $now, 'updated_at' => $now];
                }
            }

            if ($subscribable) {
                $capabilityRows[] = ['product_id' => $id, 'capability' => 'subscribable', 'config' => json_encode(['interval' => 'month', 'interval_count' => 1], JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now];
            } elseif ($index % 3 === 0) {
                $capabilityRows[] = ['product_id' => $id, 'capability' => 'physical', 'config' => json_encode([], JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now];
            }

            if ($index % 2 === 0) {
                $optionRows[] = ['product_id' => $id, 'key' => 'size', 'label' => 'Size', 'type' => 'select', 'is_required' => true, 'is_active' => true, 'sort' => 0, 'price_adjustment_amount' => 0, 'created_at' => $now, 'updated_at' => $now];
                $optionRows[] = ['product_id' => $id, 'key' => 'color', 'label' => 'Color', 'type' => 'radio', 'is_required' => true, 'is_active' => true, 'sort' => 1, 'price_adjustment_amount' => 0, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        foreach ([['product_images', $imageRows], ['product_capabilities', $capabilityRows], ['product_options', $optionRows]] as [$table, $tableRows]) {
            foreach (array_chunk($tableRows, self::CHUNK) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }

        $choices = ['size' => [['s', 'Small', 0], ['m', 'Medium', 0], ['l', 'Large', 200]], 'color' => [['ink', 'Ink black', 0], ['cloud', 'Cloud white', 0]]];
        $choiceRows = [];
        $options = DB::table('product_options')
            ->whereIn('product_id', DB::table('products')->where('slug', 'like', self::PRODUCT_SLUG_PREFIX.'%')->select('id'))
            ->orderBy('id')
            ->get(['id', 'key']);
        foreach ($options as $option) {
            foreach ($choices[$option->key] ?? [] as $sort => [$value, $label, $price]) {
                $choiceRows[] = ['product_option_id' => (int) $option->id, 'value' => $value, 'label' => $label, 'price_adjustment_amount' => $price, 'sort' => $sort, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($choiceRows, self::CHUNK) as $chunk) {
            DB::table('product_option_choices')->insert($chunk);
        }

        return $productRows;
    }

    /** @return list<array{id: int, name: string, email: string}> */
    private function seedCustomers(int $count): array
    {
        if ($count === 0) {
            return [];
        }

        // One unusable hash for every load user: nobody can sign in as a load customer.
        $password = Hash::make(Str::random(64));
        $now = now();
        $userRows = [];
        $customerRows = [];
        for ($n = 1; $n <= $count; $n++) {
            $email = self::EMAIL_PREFIX.$n.'@'.self::EMAIL_DOMAIN;
            $name = 'Load Customer '.$n;
            // Customer records always belong to a user account; guest checkouts have no customer row.
            $userRows[] = ['name' => $name, 'email' => $email, 'password' => $password, 'email_verified_at' => $n % 5 === 0 ? null : $now, 'created_at' => $now, 'updated_at' => $now];
            $customerRows[$email] = ['name' => $name, 'email' => $email, 'user_id' => null, 'created_at' => $now->copy()->subDays($n % 365), 'updated_at' => $now];
        }

        foreach (array_chunk($userRows, self::CHUNK) as $chunk) {
            DB::table('users')->insert($chunk);
        }

        $userIds = DB::table('users')->where('email', 'like', self::EMAIL_PREFIX.'%@'.self::EMAIL_DOMAIN)->pluck('id', 'email');
        foreach ($userIds as $email => $userId) {
            $customerRows[$email]['user_id'] = (int) $userId;
        }

        foreach (array_chunk(array_values($customerRows), self::CHUNK) as $chunk) {
            DB::table('customers')->insert($chunk);
        }

        $customers = DB::table('customers')->where('email', 'like', self::EMAIL_PREFIX.'%@'.self::EMAIL_DOMAIN)->orderBy('id')->get(['id', 'name', 'email']);

        $addressRows = [];
        foreach ($customers as $customer) {
            $addressRows[] = ['customer_id' => (int) $customer->id, 'label' => 'Home', 'name' => (string) $customer->name, 'line1' => 'Load Street '.$customer->id, 'city' => 'Brussels', 'postal_code' => '1000', 'country' => 'BE', 'is_default_billing' => true, 'is_default_shipping' => true, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($addressRows, self::CHUNK) as $chunk) {
            DB::table('customer_addresses')->insert($chunk);
        }

        return array_values($customers->map(fn (object $customer): array => ['id' => (int) $customer->id, 'name' => (string) $customer->name, 'email' => (string) $customer->email])->all());
    }

    /**
     * @param  list<array{id: int, name: string, price: int, subscribable: bool}>  $products
     * @param  list<array{id: int, name: string, email: string}>  $customers
     * @return list<array{order_id: int, order_item_id: int, customer: array{id: int, name: string, email: string}, product: array{id: int, name: string, price: int, subscribable: bool}, created_at: Carbon, paid: bool}>
     */
    private function seedOrders(int $count, array $products, array $customers): array
    {
        if ($count === 0) {
            return [];
        }

        $now = now();
        $plan = [];
        $orderRows = [];
        for ($n = 1; $n <= $count; $n++) {
            $customer = $customers[mt_rand(0, count($customers) - 1)];
            $roll = mt_rand(1, 100);
            $status = $roll <= 75 ? 'paid' : ($roll <= 90 ? 'pending' : 'cancelled');
            $createdAt = $now->copy()->subMinutes(mt_rand(0, 365 * 24 * 60));
            $lines = [];
            $lineCount = mt_rand(1, 4);
            for ($l = 0; $l < $lineCount; $l++) {
                $product = $products[mt_rand(0, count($products) - 1)];
                $quantity = mt_rand(1, 3);
                $lines[] = ['product' => $product, 'quantity' => $quantity, 'total' => $product['price'] * $quantity];
            }
            $subtotal = array_sum(array_column($lines, 'total'));
            $number = self::ORDER_PREFIX.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
            $plan[$number] = ['customer' => $customer, 'status' => $status, 'created_at' => $createdAt, 'lines' => $lines, 'total' => $subtotal];
            $orderRows[] = [
                'number' => $number,
                'status' => $status,
                'customer_id' => $customer['id'],
                'customer_name' => $customer['name'],
                'customer_email' => $customer['email'],
                'billing_name' => $customer['name'],
                'billing_line1' => 'Load Street '.$customer['id'],
                'billing_city' => 'Brussels',
                'billing_postal_code' => '1000',
                'billing_country' => 'BE',
                'shipping_name' => $customer['name'],
                'shipping_line1' => 'Load Street '.$customer['id'],
                'shipping_city' => 'Brussels',
                'shipping_postal_code' => '1000',
                'shipping_country' => 'BE',
                'shipping_same_as_billing' => true,
                'subtotal_amount' => $subtotal,
                'shipping_amount' => 0,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'credit_amount' => 0,
                'payment_fee_amount' => 0,
                'total_amount' => $subtotal,
                'currency' => 'EUR',
                'custom_properties_snapshot' => '[]',
                'due_at' => $status === 'pending' ? $createdAt->copy()->addDays(14) : null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }

        foreach (array_chunk($orderRows, self::CHUNK) as $chunk) {
            DB::table('orders')->insert($chunk);
        }
        unset($orderRows);

        $orderIds = DB::table('orders')->where('number', 'like', self::ORDER_PREFIX.'%')->pluck('id', 'number');

        $itemRows = [];
        $paymentRows = [];
        $invoiceRows = [];
        foreach ($plan as $number => $order) {
            $orderId = (int) $orderIds[$number];
            foreach ($order['lines'] as $line) {
                $itemRows[] = [
                    'order_id' => $orderId,
                    'product_id' => $line['product']['id'],
                    'label' => $line['product']['name'],
                    'quantity' => $line['quantity'],
                    'unit_amount' => $line['product']['price'],
                    'line_total_amount' => $line['total'],
                    'currency' => 'EUR',
                    'options_snapshot' => '[]',
                    'created_at' => $order['created_at'],
                    'updated_at' => $order['created_at'],
                ];
            }

            $paid = $order['status'] === 'paid';
            $paymentRows[] = [
                'order_id' => $orderId,
                'amount' => $order['total'],
                'currency' => 'EUR',
                'method' => 'manual',
                'status' => $paid ? 'paid' : ($order['status'] === 'pending' ? 'pending' : 'failed'),
                'paid_at' => $paid ? $order['created_at'] : null,
                'reference' => $number.'-PAY',
                'created_at' => $order['created_at'],
                'updated_at' => $order['created_at'],
            ];

            $invoiceRows[] = [
                'number' => 'INV-'.$number,
                'status' => $paid ? 'paid' : ($order['status'] === 'pending' ? 'issued' : 'void'),
                'order_id' => $orderId,
                'customer_id' => $order['customer']['id'],
                'customer_name' => $order['customer']['name'],
                'customer_email' => $order['customer']['email'],
                'billing_name' => $order['customer']['name'],
                'billing_line1' => 'Load Street '.$order['customer']['id'],
                'billing_city' => 'Brussels',
                'billing_postal_code' => '1000',
                'billing_country' => 'BE',
                'merchant_name' => 'Agovena Load Store',
                'issued_at' => $order['created_at']->toDateString(),
                'due_at' => $order['status'] === 'pending' ? $order['created_at']->copy()->addDays(14)->toDateString() : null,
                'subtotal_amount' => $order['total'],
                'tax_amount' => 0,
                'discount_amount' => 0,
                'credit_amount' => 0,
                'payment_fee_amount' => 0,
                'total_amount' => $order['total'],
                'currency' => 'EUR',
                'paid_at' => $paid ? $order['created_at'] : null,
                'created_at' => $order['created_at'],
                'updated_at' => $order['created_at'],
            ];
        }

        foreach ([['order_items', $itemRows], ['payments', $paymentRows], ['invoices', $invoiceRows]] as [$table, $tableRows]) {
            foreach (array_chunk($tableRows, self::CHUNK) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
        unset($paymentRows, $invoiceRows);

        $invoiceIds = DB::table('invoices')->where('number', 'like', 'INV-'.self::ORDER_PREFIX.'%')->pluck('id', 'order_id');
        $invoiceItemRows = [];
        foreach ($itemRows as $item) {
            $invoiceItemRows[] = [
                'invoice_id' => (int) $invoiceIds[$item['order_id']],
                'label' => $item['label'],
                'quantity' => $item['quantity'],
                'unit_amount' => $item['unit_amount'],
                'line_total_amount' => $item['line_total_amount'],
                'currency' => 'EUR',
                'kind' => 'product',
                'options_snapshot' => '[]',
                'created_at' => $item['created_at'],
                'updated_at' => $item['created_at'],
            ];
        }
        foreach (array_chunk($invoiceItemRows, self::CHUNK) as $chunk) {
            DB::table('invoice_items')->insert($chunk);
        }
        unset($invoiceItemRows, $itemRows);

        $subscribableIds = array_column(array_filter($products, fn (array $product): bool => $product['subscribable']), null, 'id');
        if ($subscribableIds === []) {
            return [];
        }

        $byNumber = array_flip($orderIds->map(fn ($id): int => (int) $id)->all());
        $subscriptionItems = [];
        $items = DB::table('order_items')
            ->whereIn('order_id', $orderIds->values())
            ->whereIn('product_id', array_keys($subscribableIds))
            ->orderBy('id')
            ->get(['id', 'order_id', 'product_id']);
        foreach ($items as $item) {
            $order = $plan[$byNumber[(int) $item->order_id]];
            if ($order['status'] === 'cancelled') {
                continue;
            }
            $subscriptionItems[] = [
                'order_id' => (int) $item->order_id,
                'order_item_id' => (int) $item->id,
                'customer' => $order['customer'],
                'product' => $subscribableIds[(int) $item->product_id],
                'created_at' => $order['created_at'],
                'paid' => $order['status'] === 'paid',
            ];
        }

        return $subscriptionItems;
    }

    /** @param list<array{order_id: int, order_item_id: int, customer: array{id: int, name: string, email: string}, product: array{id: int, name: string, price: int, subscribable: bool}, created_at: Carbon, paid: bool}> $items */
    private function seedSubscriptions(array $items): void
    {
        $now = now();
        $rows = [];
        foreach ($items as $n => $item) {
            $start = $item['created_at']->copy();
            while ($start->copy()->addMonth()->lessThan($now)) {
                $start->addMonth();
            }
            $status = $item['paid'] ? (($n % 12 === 0) ? 'cancelled' : 'active') : 'pending';
            $rows[] = [
                'number' => self::ORDER_PREFIX.'S-'.str_pad((string) ($n + 1), 6, '0', STR_PAD_LEFT),
                'customer_id' => $item['customer']['id'],
                'customer_email' => $item['customer']['email'],
                'customer_name' => $item['customer']['name'],
                'product_id' => $item['product']['id'],
                'order_id' => $item['order_id'],
                'order_item_id' => $item['order_item_id'],
                'status' => $status,
                'interval' => 'month',
                'interval_count' => 1,
                'price_amount' => $item['product']['price'],
                'currency' => 'EUR',
                'quantity' => 1,
                'current_period_start' => $start,
                'current_period_end' => $start->copy()->addMonth(),
                'next_billing_at' => $status === 'active' ? $start->copy()->addMonth() : null,
                'cancelled_at' => $status === 'cancelled' ? $now : null,
                'renewal_mode' => 'manual',
                'created_at' => $item['created_at'],
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('subscriptions')->insert($chunk);
        }
    }

    /** @param list<array{id: int, name: string, email: string}> $customers */
    private function seedTickets(array $customers): void
    {
        if ($customers === []) {
            return;
        }

        $now = now();
        $statuses = ['open', 'pending', 'answered', 'closed'];
        $priorities = ['low', 'normal', 'high'];
        $count = max(1, intdiv(count($customers) * 3, 4));
        $rows = [];
        for ($n = 1; $n <= $count; $n++) {
            $customer = $customers[mt_rand(0, count($customers) - 1)];
            $createdAt = $now->copy()->subMinutes(mt_rand(0, 180 * 24 * 60));
            $rows[] = [
                'number' => self::ORDER_PREFIX.'T-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT),
                'customer_id' => $customer['id'],
                'subject' => 'Load-test question '.$n,
                'status' => $statuses[mt_rand(0, 3)],
                'priority' => $priorities[mt_rand(0, 2)],
                'last_reply_at' => $createdAt,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('tickets')->insert($chunk);
        }

        $tickets = DB::table('tickets')->where('number', 'like', self::ORDER_PREFIX.'T-%')->orderBy('id')->get(['id', 'customer_id', 'created_at']);
        $messages = [];
        foreach ($tickets as $index => $ticket) {
            for ($m = 0; $m <= $index % 3; $m++) {
                $messages[] = [
                    'ticket_id' => (int) $ticket->id,
                    'author_type' => 'customer',
                    'author_id' => (int) $ticket->customer_id,
                    'body' => 'Synthetic load-test message '.($m + 1).'.',
                    'is_internal' => false,
                    'created_at' => $ticket->created_at,
                    'updated_at' => $ticket->created_at,
                ];
            }
        }
        foreach (array_chunk($messages, self::CHUNK) as $chunk) {
            DB::table('ticket_messages')->insert($chunk);
        }
    }
}
