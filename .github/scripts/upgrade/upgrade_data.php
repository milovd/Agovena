<?php

declare(strict_types=1);

/*
 * Data for the upgrade and restore test (.github/scripts/upgrade/upgrade-test.sh). Run from the root
 * of the store under test, so it boots that store's code:
 *
 *   php upgrade_data.php seed     customer, product with an uploaded JPEG, order, invoice with item
 *   php upgrade_data.php mutate   changes made after a backup, which the restore must undo
 *   php upgrade_data.php tokens <file>
 *                                 two API tokens of the seeded customer, one without expiry and one
 *                                 that expires in 30 days; their plain values go to <file> (mode 600)
 */

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$mode = $argv[1] ?? '';

// Laravel's exception handler renders an uncaught exception without a failing exit code here.
set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, $e::class.': '.$e->getMessage().PHP_EOL);
    exit(1);
});

if ($mode === 'seed') {
    $image = imagecreatetruecolor(1600, 1200);
    for ($y = 0; $y < 1200; $y += 40) {
        imagefilledrectangle($image, 0, $y, 1600, $y + 39, (int) imagecolorallocate($image, intdiv($y, 5) % 255, 90, 160));
    }
    ob_start();
    imagejpeg($image, null, 85);
    Storage::disk('public')->put('products/upgrade-probe.jpg', (string) ob_get_clean());

    $user = User::query()->create(['name' => 'Upgrade Customer', 'email' => 'upgrade-customer@example.test', 'password' => Str::random(48)]);
    $customer = Customer::query()->firstOrCreate(['email' => 'upgrade-customer@example.test'], ['user_id' => $user->id, 'name' => 'Upgrade Customer']);
    $product = Product::query()->create([
        'name' => 'Upgrade probe product', 'slug' => 'upgrade-probe-product', 'status' => 'active', 'price_amount' => 4321,
        'currency' => 'EUR', 'image_path' => 'products/upgrade-probe.jpg', 'description' => 'Created on the previous release.',
    ]);
    ProductImage::query()->create(['product_id' => $product->id, 'path' => 'products/upgrade-probe.jpg', 'sort' => 0]);
    $order = Order::query()->create([
        'number' => 'UPG-0001', 'status' => 'pending', 'customer_name' => 'Upgrade Customer', 'customer_email' => 'upgrade-customer@example.test',
        'customer_id' => $customer->id, 'subtotal_amount' => 4321, 'total_amount' => 4321, 'currency' => 'EUR',
    ]);
    OrderItem::query()->create([
        'order_id' => $order->id, 'product_id' => $product->id, 'label' => 'Upgrade probe product', 'quantity' => 1,
        'unit_amount' => 4321, 'line_total_amount' => 4321, 'currency' => 'EUR',
    ]);
    $invoice = Invoice::query()->create([
        'number' => 'UPG-INV-0001', 'status' => 'issued', 'order_id' => $order->id, 'customer_id' => $customer->id,
        'customer_name' => 'Upgrade Customer', 'customer_email' => 'upgrade-customer@example.test', 'issued_at' => now(),
        'subtotal_amount' => 4321, 'tax_amount' => 0, 'total_amount' => 4321, 'currency' => 'EUR',
    ]);
    DB::table('invoice_items')->insert([
        'invoice_id' => $invoice->id, 'label' => 'Upgrade probe product', 'quantity' => 1, 'unit_amount' => 4321,
        'line_total_amount' => 4321, 'currency' => 'EUR', 'kind' => 'product', 'created_at' => now(), 'updated_at' => now(),
    ]);
    echo json_encode(['customer' => $customer->id, 'product' => $product->id, 'order' => $order->id, 'invoice' => $invoice->id]), PHP_EOL;

    exit(0);
}

if ($mode === 'mutate') {
    $settings = DB::table('settings')->where('group', 'general')->where('key', 'site_name')->update(['value' => json_encode('Changed after the backup')]);
    $invoice = DB::table('invoices')->where('number', 'UPG-INV-0001')->value('id');
    $items = DB::table('invoice_items')->where('invoice_id', $invoice)->delete();
    $user = User::query()->create(['name' => 'After Backup', 'email' => 'upgrade-after-backup@example.test', 'password' => Str::random(48)]);
    // Newer releases create the customer profile together with the user.
    Customer::query()->firstOrCreate(['email' => 'upgrade-after-backup@example.test'], ['user_id' => $user->id, 'name' => 'After Backup']);
    echo json_encode(['settings_updated' => $settings, 'invoice_items_deleted' => $items, 'user_created' => $user->id]), PHP_EOL;

    exit($settings === 1 && $items >= 1 ? 0 : 1);
}

if ($mode === 'tokens') {
    $file = $argv[2] ?? '';
    if ($file === '') {
        fwrite(STDERR, "Usage: php upgrade_data.php tokens <file>\n");
        exit(2);
    }

    $user = User::query()->where('email', 'upgrade-customer@example.test')->firstOrFail();
    $open = $user->createToken('Upgrade token without expiry', ['account.read']);
    $dated = $user->createToken('Upgrade token with expiry', ['account.read'], now()->addDays(30));
    // Older releases may give tokens a default; the first one must reach the upgrade without expiry.
    DB::table('personal_access_tokens')->where('id', $open->accessToken->id)->update(['expires_at' => null]);

    touch($file);
    chmod($file, 0600);
    file_put_contents($file, json_encode([
        'open' => ['id' => $open->accessToken->id, 'token' => $open->plainTextToken],
        'dated' => [
            'id' => $dated->accessToken->id,
            'token' => $dated->plainTextToken,
            'expires_at' => DB::table('personal_access_tokens')->where('id', $dated->accessToken->id)->value('expires_at'),
        ],
    ]));
    echo json_encode(['tokens' => [$open->accessToken->id, $dated->accessToken->id]]), PHP_EOL;

    exit(0);
}

fwrite(STDERR, "Usage: php upgrade_data.php seed|mutate|tokens <file>\n");
exit(2);
