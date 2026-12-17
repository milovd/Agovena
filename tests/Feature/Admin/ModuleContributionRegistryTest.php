<?php

declare(strict_types=1);

use App\Agovena\Admin\ActiveServiceCounts;
use App\Agovena\Admin\Contracts\ActiveServiceCountSource;
use App\Agovena\Admin\Contracts\GettingStartedStepSource;
use App\Agovena\Admin\GettingStartedChecklist;
use App\Agovena\Admin\GettingStartedItem;
use App\Agovena\Admin\GettingStartedSteps;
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

/**
 * The registry the dashboard row no longer shows: Active services is a Module contribution
 * (a later widget), so the contract is tested on the registry itself.
 *
 * @return array{count: int, href: ?string}|null
 */
function servicesMetric(): ?array
{
    return app(ActiveServiceCounts::class)->summary(auth()->user());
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

test('a registered count source is found by its module', function () {
    $registry = new ActiveServiceCounts;
    expect($registry->hasSourceFor('hosting'))->toBeFalse();

    $registry->register(fakeActiveServiceCount('hosting', 5, '/admin/hosting'));

    expect($registry->hasSourceFor('hosting'))->toBeTrue()
        ->and($registry->summary(null))->toBe(['count' => 5, 'href' => '/admin/hosting']);
});

test('getting started steps follow their position, not the registration order', function () {
    $registry = new GettingStartedSteps;
    $registry->register(fakeGettingStartedStep('third', 300));
    $registry->register(fakeGettingStartedStep('first', 100));
    $registry->register(fakeGettingStartedStep('skipped', 150, applies: false));
    $registry->register(fakeGettingStartedStep('second', 200));

    expect(array_map(fn (GettingStartedItem $item): string => $item->id, $registry->items()))
        ->toBe(['first', 'second', 'third']);
});

test('subscription resources link and list through every source in registration order', function () {
    $registry = new SubscriptionResources;
    $hosting = fakeSubscriptionResources('hosting', [(object) ['id' => 1, 'number' => 'HOST-1', 'status' => 'active', 'product_id' => null]]);
    $vps = fakeSubscriptionResources('vps', [(object) ['id' => 2, 'number' => 'VPS-2', 'status' => 'active', 'product_id' => null]]);
    $registry->register($hosting);
    $registry->register($vps);

    $registry->linkOrderItem(5, 7);

    expect($registry->forSubscription(5)->pluck('number')->all())->toBe(['HOST-1', 'VPS-2'])
        ->and($hosting->linked)->toBe([[5, 7]])
        ->and($vps->linked)->toBe([[5, 7]])
        ->and($registry->hasSourceFor('hosting'))->toBeTrue();
});

test('without contributing modules the active service count stays unavailable and the checklist has no module steps', function () {
    $staff = $this->createStaff();
    $this->actingAs($staff);

    expect(servicesMetric())->toBeNull()->and(array_map(fn (GettingStartedItem $item): string => $item->id, app(GettingStartedChecklist::class)->items()))
        ->toBe(['product', 'payment', 'shipping', 'theme', 'mail']);
});

test('a registered contribution shows in the active service count, the getting started checklist and the customer subscription page', function () {
    $staff = $this->createStaff();
    $this->actingAs($staff);
    app(ActiveServiceCounts::class)->register(fakeActiveServiceCount('fake-hosting', 1234, '/admin/fake-hosting'));
    app(GettingStartedSteps::class)->register(fakeGettingStartedStep('fake-hosting', 150, 'fake_hosting'));
    app(SubscriptionResources::class)->register(fakeSubscriptionResources('fake-hosting', [
        (object) ['id' => 9, 'number' => 'SRV-FAKE-9', 'status' => 'active', 'product_id' => null],
    ]));

    expect(servicesMetric())->toBe(['count' => 1234, 'href' => '/admin/fake-hosting'])->and(array_map(fn (GettingStartedItem $item): string => $item->id, app(GettingStartedChecklist::class)->items()))
        ->toBe(['product', 'payment', 'shipping', 'fake_hosting', 'theme', 'mail']);

    [$customer, $subscription] = contributionSubscription();
    Livewire::actingAs($customer->user)
        ->test(CustomerSubscriptionShow::class, ['subscription' => $subscription])
        ->assertSee(__('subscriptions::customer.linked_services'))
        ->assertSee('SRV-FAKE-9');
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
    expect(servicesMetric())->toBe(['count' => 1, 'href' => route('admin.provisioning.index')]);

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
