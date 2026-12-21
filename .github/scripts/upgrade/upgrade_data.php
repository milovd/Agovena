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
 *   php upgrade_data.php totp <file>
 *                                 an account with TOTP and recovery codes made by this release's own
 *                                 code; the secret and one recovery code go to <file> (mode 600)
 *   php upgrade_data.php totp-check <file>
 *                                 this release accepts that secret (code computed independently, RFC
 *                                 6238) and the recovery code; changes no rows
 *   php upgrade_data.php webhooks <file>
 *                                 an HTTPS and a Discord webhook, each with a delivered delivery; their
 *                                 ids, URLs, events and secrets go to <file> (mode 600)
 *   php upgrade_data.php webhooks-check <file>
 *                                 the webhooks kept destination, URL, events, secret and delivery, personal
 *                                 data is off, and the v0.1.0 import and webhook tables exist; changes no rows
 */

use App\Agovena\Auth\TotpTwoFactor;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        // From v0.1.0 the previous release already gave open tokens a date; the upgrade leaves this one open.
        'expiry_migration_ran' => DB::table('migrations')->where('migration', '2026_12_17_000000_give_api_tokens_without_expiry_a_date')->exists(),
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

if ($mode === 'totp' || $mode === 'totp-check') {
    $file = $argv[2] ?? '';
    if ($file === '') {
        fwrite(STDERR, "Usage: php upgrade_data.php {$mode} <file>\n");
        exit(2);
    }
    $totp = app(TotpTwoFactor::class);
    $email = 'upgrade-totp@example.test';

    if ($mode === 'totp') {
        $user = User::query()->create(['name' => 'Upgrade TOTP', 'email' => $email, 'password' => Str::random(48)]);
        Customer::query()->firstOrCreate(['email' => $email], ['user_id' => $user->id, 'name' => 'Upgrade TOTP']);
        $secret = $totp->generateSecret();
        $recovery = $totp->generateRecoveryCodes();
        $totp->enable($user, $secret, $totp->hashRecoveryCodes($recovery));

        touch($file);
        chmod($file, 0600);
        file_put_contents($file, json_encode(['secret' => $secret, 'recovery' => $recovery[3]]));
        echo json_encode(['totp_user' => $user->id, 'secret_length' => strlen($secret), 'recovery_codes' => count($recovery)]), PHP_EOL;

        exit(0);
    }

    $saved = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $user = User::query()->where('email', $email)->firstOrFail();
    $secret = (string) $user->two_factor_secret;

    // RFC 6238 (HMAC-SHA1, 30 s, 6 digits), independent of the TOTP library under test.
    $bits = '';
    foreach (str_split($saved['secret']) as $character) {
        $bits .= str_pad(decbin((int) strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $character)), 5, '0', STR_PAD_LEFT);
    }
    $key = implode('', array_map(static fn (string $byte): string => chr((int) bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    $hash = hash_hmac('sha1', pack('N2', 0, intdiv(time(), 30)), $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $code = str_pad((string) ((((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3])) % 1_000_000), 6, '0', STR_PAD_LEFT);

    $checks = [
        'secret_unchanged' => hash_equals($saved['secret'], $secret),
        'enabled' => $user->hasTwoFactorEnabled(),
        'code_accepted' => $totp->verify($secret, $code),
        'recovery_code_accepted' => $totp->consumeRecoveryCode($user->two_factor_recovery_codes, $saved['recovery']) !== null,
        'wrong_recovery_code_refused' => $totp->consumeRecoveryCode($user->two_factor_recovery_codes, 'XXXX-XXXX') === null,
    ];
    echo json_encode(['secret_length' => strlen($secret)] + $checks), PHP_EOL;

    exit(in_array(false, $checks, true) ? 1 : 0);
}

if ($mode === 'webhooks' || $mode === 'webhooks-check') {
    $file = $argv[2] ?? '';
    if ($file === '') {
        fwrite(STDERR, "Usage: php upgrade_data.php {$mode} <file>\n");
        exit(2);
    }

    if ($mode === 'webhooks') {
        // Specific events only: a "*" webhook would also get the maintenance events of the update itself.
        $endpoints = [
            'http' => ['name' => 'Upgrade HTTPS webhook', 'destination' => 'http', 'url' => 'https://hooks.example.test/agovena', 'events' => ['order.paid', 'invoice.paid']],
            'discord' => ['name' => 'Upgrade Discord webhook', 'destination' => 'discord', 'url' => 'https://discord.com/api/webhooks/1/upgrade-test', 'events' => ['order.created']],
        ];
        $saved = [];
        foreach ($endpoints as $key => $values) {
            $secret = Str::random(40);
            $endpoint = WebhookEndpoint::query()->create($values + ['secret' => $secret, 'active' => true]);
            WebhookDelivery::query()->create([
                'delivery_id' => (string) Str::uuid(), 'webhook_endpoint_id' => $endpoint->id, 'event_type' => $values['events'][0],
                'payload' => ['upgrade' => true], 'status' => 'delivered', 'attempt_count' => 1, 'response_status' => 204,
                'delivered_at' => now(),
            ]);
            $saved[$key] = ['id' => $endpoint->id, 'secret' => $secret] + $values;
        }

        touch($file);
        chmod($file, 0600);
        file_put_contents($file, json_encode($saved));
        echo json_encode(['webhooks' => array_column($saved, 'id')]), PHP_EOL;

        exit(0);
    }

    // After the upgrade (v0.1.0): the endpoints keep their destination, URL, events and secret, personal
    // data stays off (existing webhooks never sent it), and the new import tables start empty.
    $saved = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $checks = [];
    foreach ($saved as $key => $values) {
        $endpoint = WebhookEndpoint::query()->find($values['id']);
        $checks["{$key}_kept"] = $endpoint !== null
            && $endpoint->destination === $values['destination'] && $endpoint->url === $values['url']
            && $endpoint->events === $values['events'] && $endpoint->active
            && hash_equals($values['secret'], (string) $endpoint->secret);
        $checks["{$key}_personal_data_off"] = $endpoint !== null && $endpoint->getAttribute('include_personal_data') === false;
        $checks["{$key}_not_rate_limited"] = $endpoint !== null && $endpoint->getAttribute('rate_limited_until') === null;
        $checks["{$key}_delivery_kept"] = WebhookDelivery::query()->where('webhook_endpoint_id', $values['id'])->where('status', 'delivered')->count() === 1;
        // From v0.1.0 the URL is encrypted at rest; older releases have no such migration.
        if (Schema::hasTable('migrations') && DB::table('migrations')->where('migration', '2026_12_18_100000_encrypt_webhook_endpoint_urls')->exists()) {
            $raw = (string) DB::table('webhook_endpoints')->where('id', $values['id'])->value('url');
            $checks["{$key}_url_encrypted"] = $raw !== '' && ! str_contains($raw, parse_url($values['url'], PHP_URL_HOST) ?: $values['url']);
        }
    }
    $checks['webhook_event_markers_table'] = Schema::hasTable('webhook_event_markers');
    $checks['source_imports_empty'] = Schema::hasTable('source_imports') && DB::table('source_imports')->count() === 0;
    echo json_encode($checks), PHP_EOL;

    exit(in_array(false, $checks, true) ? 1 : 0);
}

fwrite(STDERR, "Usage: php upgrade_data.php seed|mutate|tokens|totp|totp-check|webhooks|webhooks-check <file>\n");
exit(2);
