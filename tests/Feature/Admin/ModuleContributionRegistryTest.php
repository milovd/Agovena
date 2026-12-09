<?php

declare(strict_types=1);

use App\Agovena\Admin\ActiveServiceCounts;
use App\Agovena\Admin\Contracts\ActiveServiceCountSource;
use App\Agovena\Admin\Contracts\GettingStartedStepSource;
use App\Agovena\Admin\DashboardMetrics;
use App\Agovena\Admin\GettingStartedChecklist;
use App\Agovena\Admin\GettingStartedItem;
use App\Agovena\Admin\GettingStartedSteps;
use App\Agovena\Modules\Compatibility\LegacyModuleContributions;
use App\Agovena\Recurring\Contracts\SubscriptionResourceSource;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Http\Livewire\Customer\SubscriptionShow as CustomerSubscriptionShow;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\SubscriptionResources;
use App\Livewire\Admin\Dashboard;
use App\Models\Customer;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function fakeActiveServiceCount(string $moduleId, ?int $count, ?string $href = null): ActiveServiceCountSource
{
    return new class($moduleId, $count, $href) implements ActiveServiceCountSource
    {
        public function __construct(
            private readonly string $moduleId,
            private readonly ?int $count,
            private readonly ?string $href,
        ) {}

        public function moduleId(): string
        {
            return $this->moduleId;
        }

        public function count(): ?int
        {
            return $this->count;
        }

        public function href(?User $user): ?string
        {
            return $this->href;
        }
    };
}

function fakeGettingStartedStep(string $moduleId, int $position, ?string $id = null, bool $applies = true): GettingStartedStepSource
{
    return new class($moduleId, $position, $id ?? $moduleId, $applies) implements GettingStartedStepSource
    {
        public function __construct(
            private readonly string $moduleId,
            private readonly int $position,
            private readonly string $id,
            private readonly bool $applies,
        ) {}

        public function moduleId(): string
        {
            return $this->moduleId;
        }

        public function position(): int
        {
            return $this->position;
        }

        public function item(): ?GettingStartedItem
        {
            return $this->applies
                ? new GettingStartedItem(id: $this->id, labelKey: 'admin.dashboard.getting_started.product', href: '/admin/'.$this->id, done: false)
                : null;
        }
    };
}

/**
 * @param  list<object>  $rows
 */
function fakeSubscriptionResources(string $moduleId, array $rows): SubscriptionResourceSource
{
    return new class($moduleId, $rows) implements SubscriptionResourceSource
    {
        /** @var list<array{int, int}> */
        public array $linked = [];

        /**
         * @param  list<object>  $rows
         */
        public function __construct(
            private readonly string $moduleId,
            private readonly array $rows,
        ) {}

        public function moduleId(): string
        {
            return $this->moduleId;
        }

        public function linkOrderItem(int $subscriptionId, int $orderItemId): void
        {
            $this->linked[] = [$subscriptionId, $orderItemId];
        }

        public function forSubscription(int $subscriptionId): Collection
        {
            return collect($this->rows);
        }
    };
}

function contributionSubscription(): array
{
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create();
    $subscription = Subscription::query()->create([
        'number' => 'SUB-CONTRIB-1',
        'customer_id' => $customer->id,
        'customer_email' => $customer->email,
        'customer_name' => $customer->name,
        'product_id' => $product->id,
        'status' => SubscriptionStatus::Active,
        'interval' => 'month',
        'interval_count' => 1,
        'price_amount' => $product->price_amount,
        'currency' => $product->currency,
        'quantity' => 1,
    ]);

    return [$customer, $subscription];
}

function insertServiceInstance(array $attributes): int
{
    return (int) DB::table('service_instances')->insertGetId(array_merge([
        'customer_email' => 'service@agovena.test',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ], $attributes));
}

/**
 * @return array{string, string}
 */
function translatedBothLocales(string $key): array
{
    return [__($key, [], 'en'), __($key, [], 'nl')];
}

function servicesMetric(): array
{
    return collect(app(DashboardMetrics::class)->build()['metrics'])->firstWhere('id', 'services');
}

test('active service counts sum the sources that have a count and link to the first source with a link', function () {
    $registry = new ActiveServiceCounts;
    expect($registry->summary(null))->toBeNull();

    $registry->register(fakeActiveServiceCount('unavailable', null, '/admin/unavailable'));
    expect($registry->summary(null))->toBeNull();

    $registry->register(fakeActiveServiceCount('hosting', 2));
    $registry->register(fakeActiveServiceCount('game-servers', 3, '/admin/game-servers'));
    $registry->register(fakeActiveServiceCount('vps', 4, '/admin/vps'));

    expect($registry->summary(null))->toBe(['count' => 9, 'href' => '/admin/game-servers']);
});

test('a fallback count only answers while its module has no source of its own', function () {
    $registry = new ActiveServiceCounts;
    $registry->registerFallback(fakeActiveServiceCount('hosting', 3, '/admin/legacy-hosting'));
    $registry->registerFallback(fakeActiveServiceCount('vps', 1));

    expect($registry->summary(null))->toBe(['count' => 4, 'href' => '/admin/legacy-hosting'])
        ->and($registry->hasSourceFor('hosting'))->toBeFalse();

    $registry->register(fakeActiveServiceCount('hosting', 5, '/admin/hosting'));

    expect($registry->summary(null))->toBe(['count' => 6, 'href' => '/admin/hosting'])
        ->and($registry->hasSourceFor('hosting'))->toBeTrue();
});

test('getting started steps follow their position, not the registration order, and fallbacks step aside per module', function () {
    $registry = new GettingStartedSteps;
    $registry->registerFallback(fakeGettingStartedStep('first', 100, 'legacy_first'));
    $registry->registerFallback(fakeGettingStartedStep('second', 200, 'legacy_second'));
    $registry->register(fakeGettingStartedStep('third', 300));
    $registry->register(fakeGettingStartedStep('first', 100));
    $registry->register(fakeGettingStartedStep('skipped', 150, applies: false));

    expect(array_map(fn (GettingStartedItem $item): string => $item->id, $registry->items()))
        ->toBe(['first', 'legacy_second', 'third']);
});

test('subscription resources link and list through every source and fallbacks step aside per module', function () {
    $registry = new SubscriptionResources;
    $legacy = fakeSubscriptionResources('hosting', [(object) ['id' => 1, 'number' => 'LEGACY-1', 'status' => 'active', 'product_id' => null]]);
    $other = fakeSubscriptionResources('vps', [(object) ['id' => 2, 'number' => 'VPS-2', 'status' => 'active', 'product_id' => null]]);
    $registry->registerFallback($legacy);
    $registry->registerFallback($other);

    $registry->linkOrderItem(5, 7);
    expect($registry->forSubscription(5)->pluck('number')->all())->toBe(['LEGACY-1', 'VPS-2'])
        ->and($legacy->linked)->toBe([[5, 7]]);

    $native = fakeSubscriptionResources('hosting', [(object) ['id' => 3, 'number' => 'HOST-3', 'status' => 'active', 'product_id' => null]]);
    $registry->register($native);
    $registry->linkOrderItem(6, 8);

    expect($registry->forSubscription(6)->pluck('number')->all())->toBe(['HOST-3', 'VPS-2'])
        ->and($native->linked)->toBe([[6, 8]])
        ->and($legacy->linked)->toBe([[5, 7]])
        ->and($other->linked)->toBe([[5, 7], [6, 8]]);
});

test('without contributing modules the dashboard tile stays unavailable and the checklist has no module steps', function () {
    $staff = $this->createStaff();
    $this->actingAs($staff);

    expect(servicesMetric())->toBe([
        'id' => 'services',
        'label' => __('admin.dashboard.stats.active_services'),
        'value' => __('common.em_dash'),
        'hint' => __('admin.dashboard.stats.services_unavailable'),
        'href' => null,
    ])->and(array_map(fn (GettingStartedItem $item): string => $item->id, app(GettingStartedChecklist::class)->items()))
        ->toBe(['product', 'payment', 'shipping', 'theme', 'mail']);
});

test('a registered contribution shows in the dashboard tile, the getting started checklist and the customer subscription page', function () {
    $staff = $this->createStaff();
    $this->actingAs($staff);
    app(ActiveServiceCounts::class)->register(fakeActiveServiceCount('fake-hosting', 1234, '/admin/fake-hosting'));
    app(GettingStartedSteps::class)->register(fakeGettingStartedStep('fake-hosting', 150, 'fake_hosting'));
    app(SubscriptionResources::class)->register(fakeSubscriptionResources('fake-hosting', [
        (object) ['id' => 9, 'number' => 'SRV-FAKE-9', 'status' => 'active', 'product_id' => null],
    ]));

    expect(servicesMetric())->toBe([
        'id' => 'services',
        'label' => __('admin.dashboard.stats.active_services'),
        'value' => '1,234',
        'hint' => null,
        'href' => '/admin/fake-hosting',
    ])->and(array_map(fn (GettingStartedItem $item): string => $item->id, app(GettingStartedChecklist::class)->items()))
        ->toBe(['product', 'payment', 'shipping', 'fake_hosting', 'theme', 'mail']);

    Livewire::actingAs($staff)
        ->test(Dashboard::class)
        ->assertSeeHtml('href="/admin/fake-hosting"')
        ->assertSee('1,234');

    [$customer, $subscription] = contributionSubscription();
    Livewire::actingAs($customer->user)
        ->test(CustomerSubscriptionShow::class, ['subscription' => $subscription])
        ->assertSee(__('subscriptions::customer.linked_services'))
        ->assertSee('SRV-FAKE-9');
});

test('the legacy fallbacks give released provisioning, downloads and digital delivery modules their former contributions', function () {
    enableFirstPartyModules(['digital-delivery', 'downloads', 'provisioning']);
    $staff = $this->createStaff();
    $counts = new ActiveServiceCounts;
    LegacyModuleContributions::registerActiveServiceCounts($counts);
    $steps = new GettingStartedSteps;
    LegacyModuleContributions::registerGettingStartedSteps($steps);
    $resources = new SubscriptionResources;
    LegacyModuleContributions::registerSubscriptionResources($resources);

    insertServiceInstance(['number' => 'SRV-ACTIVE', 'status' => 'active']);
    insertServiceInstance(['number' => 'SRV-PENDING', 'status' => 'pending']);
    expect($counts->summary($staff))->toBe(['count' => 1, 'href' => route('admin.provisioning.index')])
        ->and($counts->summary($this->createStaff([], ['dashboard.view'])))->toBe(['count' => 1, 'href' => null]);

    $items = $steps->items();
    expect(array_map(fn (GettingStartedItem $item): array => [$item->id, $item->labelKey, $item->descriptionKey, $item->done], $items))
        ->toBe([
            ['provisioning', 'admin.dashboard.getting_started.provisioning', 'admin.dashboard.getting_started.provisioning_description', false],
            ['downloads', 'admin.dashboard.getting_started.downloads', 'admin.dashboard.getting_started.downloads_description', false],
            ['digital_delivery', 'admin.dashboard.getting_started.digital_delivery', 'admin.dashboard.getting_started.digital_delivery_description', false],
        ]);

    [, $subscription] = contributionSubscription();
    $orderItem = OrderItem::factory()->create();
    $older = insertServiceInstance(['number' => 'SRV-OLDER', 'subscription_id' => $subscription->id]);
    $linked = insertServiceInstance(['number' => 'SRV-LINKED', 'order_item_id' => $orderItem->id]);
    $taken = insertServiceInstance(['number' => 'SRV-TAKEN', 'order_item_id' => $orderItem->id, 'subscription_id' => 999]);
    $resources->linkOrderItem((int) $subscription->id, $orderItem->id);

    expect(DB::table('service_instances')->where('id', $taken)->value('subscription_id'))->toBe(999)
        ->and($resources->forSubscription((int) $subscription->id)->map(fn (object $row): array => (array) $row)->all())
        ->toBe([
            ['id' => $linked, 'number' => 'SRV-LINKED', 'status' => 'active', 'product_id' => null],
            ['id' => $older, 'number' => 'SRV-OLDER', 'status' => 'active', 'product_id' => null],
        ]);
});

test('the legacy fallbacks skip modules that are not enabled, except the subscription service list', function () {
    $counts = new ActiveServiceCounts;
    LegacyModuleContributions::registerActiveServiceCounts($counts);
    $steps = new GettingStartedSteps;
    LegacyModuleContributions::registerGettingStartedSteps($steps);
    $resources = new SubscriptionResources;
    LegacyModuleContributions::registerSubscriptionResources($resources);

    expect($counts->summary(null))->toBeNull()
        ->and($steps->items())->toBe([])
        ->and($resources->forSubscription(1)->all())->toBe([]);
});

test('provisioning registers its dashboard count, getting started step and subscription services natively', function () {
    skipWhenModuleOlderThan('provisioning', '1.1.5', 'native Core contribution registration');
    enableFirstPartyModules(['provisioning']);
    $staff = $this->createStaff();
    $this->actingAs($staff);

    expect(app(ActiveServiceCounts::class)->hasSourceFor('provisioning'))->toBeTrue()
        ->and(app(GettingStartedSteps::class)->hasSourceFor('provisioning'))->toBeTrue()
        ->and(app(SubscriptionResources::class)->hasSourceFor('provisioning'))->toBeTrue();

    insertServiceInstance(['number' => 'SRV-ACTIVE', 'status' => 'active']);
    insertServiceInstance(['number' => 'SRV-FAILED', 'status' => 'failed']);
    expect(servicesMetric())->toBe([
        'id' => 'services',
        'label' => __('admin.dashboard.stats.active_services'),
        'value' => '1',
        'hint' => null,
        'href' => route('admin.provisioning.index'),
    ]);

    $step = collect(app(GettingStartedChecklist::class)->items())->firstWhere('id', 'provisioning');
    expect($step)->toBeInstanceOf(GettingStartedItem::class)
        ->and($step->href)->toBe(route('admin.provisioning.servers'))
        ->and($step->done)->toBeFalse()
        ->and(translatedBothLocales($step->labelKey))->toBe(translatedBothLocales('admin.dashboard.getting_started.provisioning'))
        ->and(translatedBothLocales((string) $step->descriptionKey))->toBe(translatedBothLocales('admin.dashboard.getting_started.provisioning_description'));

    [$customer, $subscription] = contributionSubscription();
    $orderItem = OrderItem::factory()->create();
    insertServiceInstance(['number' => 'SRV-SUBSCRIBED', 'order_item_id' => $orderItem->id]);
    app(SubscriptionResources::class)->linkOrderItem((int) $subscription->id, $orderItem->id);

    expect(app(SubscriptionResources::class)->forSubscription((int) $subscription->id)->pluck('number')->all())->toBe(['SRV-SUBSCRIBED']);
    Livewire::actingAs($customer->user)
        ->test(CustomerSubscriptionShow::class, ['subscription' => $subscription])
        ->assertSee('SRV-SUBSCRIBED');
});

test('downloads and digital delivery register their getting started steps natively in the first-party order', function () {
    skipWhenModuleOlderThan('provisioning', '1.1.5', 'native Core contribution registration');
    skipWhenModuleOlderThan('downloads', '1.1.4', 'native Core contribution registration');
    skipWhenModuleOlderThan('digital-delivery', '1.1.5', 'native Core contribution registration');
    enableFirstPartyModules(['digital-delivery', 'downloads', 'provisioning']);
    $this->actingAs($this->createStaff());

    $steps = app(GettingStartedSteps::class);
    expect($steps->hasSourceFor('downloads'))->toBeTrue()
        ->and($steps->hasSourceFor('digital-delivery'))->toBeTrue();

    $items = collect(app(GettingStartedChecklist::class)->items())->keyBy('id');
    expect($items->keys()->all())->toBe(['product', 'payment', 'shipping', 'provisioning', 'downloads', 'digital_delivery', 'theme', 'mail'])
        ->and($items['downloads']->href)->toBe(route('admin.digital.assets'))
        ->and($items['digital_delivery']->href)->toBe(route('admin.digital-delivery.secrets'));

    foreach (['downloads' => 'downloads', 'digital_delivery' => 'digital_delivery'] as $id => $coreKey) {
        expect(translatedBothLocales($items[$id]->labelKey))
            ->toBe(translatedBothLocales("admin.dashboard.getting_started.{$coreKey}"))
            ->and(translatedBothLocales((string) $items[$id]->descriptionKey))
            ->toBe(translatedBothLocales("admin.dashboard.getting_started.{$coreKey}_description"));
    }
});
