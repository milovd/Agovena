<?php

declare(strict_types=1);

use Agovena\Modules\Digital\Models\DigitalAsset;
use Agovena\Modules\Events\Enums\EventStatus;
use Agovena\Modules\Events\Models\Event;
use Agovena\Modules\Events\Models\EventPerformance;
use Agovena\Modules\Events\Models\EventTicketType;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Customer\CustomerRegistrationMode;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Physical\Enums\ShippingMethodType;
use App\Agovena\Settings\SettingsRepository;
use App\Enums\ProductOptionType;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\DiscountCode;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductOption;
use App\Models\ProductOptionChoice;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

passthru('php '.escapeshellarg(__DIR__.'/../scripts/ci/bootstrap-packages.php').' e2e', $bootstrapExitCode);
if ($bootstrapExitCode !== 0) {
    exit((int) $bootstrapExitCode);
}

$modules = $app->make(ModuleManager::class);
foreach (['downloads', 'provisioning', 'events'] as $id) {
    if (! $modules->isInstalled($id)) {
        $modules->install($id);
    }
    $modules->enable($id);
}

$app->make(SyncRegisteredPermissions::class)(force: true);

$app->make(SettingsRepository::class)->set(
    'store',
    'customer_registration',
    CustomerRegistrationMode::Optional->value,
);

DiscountCode::query()->updateOrCreate(
    ['code' => 'E2ESAVE'],
    [
        'type' => 'percent',
        'value' => 10,
        'is_active' => true,
        'min_subtotal_amount' => 0,
    ],
);

$capabilities = $app->make(ProductCapabilityManager::class);

$fixtureImage = file_get_contents(public_path('vendor/agovena/logo.png'));
if ($fixtureImage === false) {
    throw new RuntimeException('E2E fixture image is missing.');
}

$galleryPaths = ['e2e/gallery-1.png', 'e2e/gallery-2.png', 'e2e/gallery-3.png'];
foreach ($galleryPaths as $path) {
    Storage::disk('public')->put($path, $fixtureImage);
}

$e2eCategory = Category::query()->updateOrCreate(
    ['slug' => 'e2e-products'],
    [
        'name' => 'E2E Products',
        'description' => 'Products used by browser regression tests.',
        'image_path' => $galleryPaths[0],
        'is_active' => true,
        'parent_id' => null,
    ],
);

// A subcategory, for the nested category URL spec: /categories/e2e-products/e2e-accessories.
Category::query()->updateOrCreate(
    ['slug' => 'e2e-accessories'],
    [
        'name' => 'E2E Accessories',
        'description' => 'A subcategory used by browser regression tests.',
        'is_active' => true,
        'parent_id' => $e2eCategory->id,
    ],
);

DB::table('shipping_methods')->updateOrInsert(
    ['code' => 'e2e-standard'],
    [
        'name' => 'Standard delivery',
        'type' => ShippingMethodType::Flat->value,
        'zone_id' => null,
        'config' => json_encode(['amount' => 495], JSON_THROW_ON_ERROR),
        'currency' => 'EUR',
        'is_active' => true,
        'sort' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ],
);

DB::table('shipping_methods')->where('code', 'demo-parcel')->update([
    'type' => ShippingMethodType::Zone->value,
    'config' => json_encode(['amount' => 499], JSON_THROW_ON_ERROR),
    'updated_at' => now(),
]);

function e2eProduct(string $slug, string $name, int $price): Product
{
    $product = Product::query()->updateOrCreate(
        ['slug' => $slug],
        [
            'name' => $name,
            'sku' => strtoupper($slug),
            'description' => $name,
            'status' => ProductStatus::Active,
            'price_amount' => $price,
            'currency' => 'EUR',
        ],
    );

    $product->forceFill(['created_at' => now()->subYears(2), 'updated_at' => now()->subYears(2)])->save();

    return $product;
}

$digital = e2eProduct('e2e-digital', 'E2E Field guide', 1200);
$capabilities->enable($digital, 'digital');
$path = 'digital/'.$digital->id.'/guide.txt';
Storage::disk('local')->put($path, 'guide');
DigitalAsset::query()->updateOrCreate(
    ['product_id' => $digital->id, 'filename' => 'guide.txt'],
    [
        'label' => 'Guide',
        'disk' => 'local',
        'path' => $path,
        'download_limit' => 3,
        'is_active' => true,
    ],
);

$physical = e2eProduct('e2e-physical', 'E2E Desk lamp', 2500);
$physical->forceFill([
    'category_id' => $e2eCategory->id,
    'image_path' => $galleryPaths[0],
])->save();
ProductImage::query()->where('product_id', $physical->id)->delete();
foreach ($galleryPaths as $sort => $path) {
    ProductImage::query()->updateOrCreate(
        ['product_id' => $physical->id, 'path' => $path],
        ['sort' => $sort],
    );
}
$capabilities->enable($physical, 'physical');
$capabilities->enable($physical, 'shippable', ['weight_grams' => 800]);

$vps = e2eProduct('e2e-vps', 'E2E Nova VPS', 4000);
$capabilities->enable($vps, 'subscribable', [
    'interval' => 'month',
    'interval_count' => 1,
    'trial_days' => 0,
]);
$capabilities->enable($vps, 'provisionable', ['provider_key' => 'manual']);
$os = ProductOption::query()->firstOrCreate(
    ['product_id' => $vps->id, 'key' => 'os'],
    [
        'label' => 'Operating system',
        'type' => ProductOptionType::Select,
        'is_required' => true,
        'is_active' => true,
        'sort' => 1,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ],
);
ProductOptionChoice::query()->firstOrCreate(
    ['product_option_id' => $os->id, 'value' => 'ubuntu'],
    [
        'label' => 'Ubuntu',
        'price_adjustment_amount' => 0,
        'sort' => 1,
        'is_active' => true,
    ],
);
ProductOption::query()->updateOrCreate(
    ['product_id' => $vps->id, 'key' => 'setup_notes'],
    [
        'label' => 'Setup notes',
        'type' => ProductOptionType::Textarea,
        'is_required' => false,
        'is_active' => true,
        'sort' => 2,
        'price_adjustment_amount' => 0,
        'constraints' => ['max_length' => 1000],
    ],
);

$ticket = e2eProduct('e2e-ticket', 'E2E Stalls ticket', 3500);
$capabilities->enable($ticket, 'event_ticket');
$event = Event::query()->firstOrCreate(
    ['slug' => 'e2e-spring-concert'],
    [
        'name' => 'E2E Spring Concert',
        'venue' => 'Stadsschouwburg',
        'status' => EventStatus::Published,
    ],
);
$performance = EventPerformance::query()->firstOrCreate(
    ['event_id' => $event->id],
    [
        'starts_at' => now()->addWeek(),
        'capacity' => 40,
        'venue' => $event->venue,
    ],
);
EventTicketType::query()->firstOrCreate(
    ['product_id' => $ticket->id],
    [
        'event_id' => $event->id,
        'performance_id' => $performance->id,
        'name' => 'Stalls',
    ],
);

// Every checkout spec places orders from this address; a rerun within the hour starts with a fresh allowance.
RateLimiter::clear('checkout-place-ip:127.0.0.1');

fwrite(STDOUT, "E2E catalog ready (digital, physical, vps, ticket).\n");

require __DIR__.'/prepare-admin.php';
