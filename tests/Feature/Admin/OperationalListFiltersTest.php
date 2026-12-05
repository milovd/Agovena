<?php

declare(strict_types=1);

use Agovena\Modules\Digital\Http\Livewire\Admin\AssetsIndex;
use Agovena\Modules\Digital\Models\DigitalAsset;
use Agovena\Modules\DigitalDelivery\Http\Livewire\Admin\SecretsIndex;
use Agovena\Modules\DigitalDelivery\Models\DigitalSecretDelivery;
use Agovena\Modules\Events\Enums\EventStatus;
use Agovena\Modules\Events\Http\Livewire\Admin\EventsIndex;
use Agovena\Modules\Events\Models\Event;
use App\Agovena\Physical\Enums\ShippingMethodType;
use App\Agovena\Physical\Http\Livewire\Admin\MethodsIndex;
use App\Agovena\Physical\Models\ShippingMethod;
use App\Livewire\Admin\PlanChanges\Index as PlanChangesIndex;
use App\Livewire\Admin\Referrals\Index as ReferralsIndex;
use App\Livewire\Admin\Webhooks\Index as WebhooksIndex;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPlanChange;
use App\Models\ReferralAttribution;
use App\Models\ReferralCode;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('webhook endpoint and delivery searches are independent and reset to their full lists', function (): void {
    $first = WebhookEndpoint::query()->create(['name' => 'Amber listener', 'url' => 'https://amber.example.test/hook', 'secret' => 'test-only', 'events' => ['order.created'], 'active' => true]);
    $second = WebhookEndpoint::query()->create(['name' => 'Blue listener', 'url' => 'https://blue.example.test/hook', 'secret' => 'test-only', 'events' => ['order.created'], 'active' => true]);
    foreach ([$first, $second] as $endpoint) {
        WebhookDelivery::query()->create(['delivery_id' => 'delivery-'.$endpoint->id, 'webhook_endpoint_id' => $endpoint->id, 'event_type' => 'order.created', 'payload' => [], 'status' => 'queued']);
    }
    $page = Livewire::actingAs($this->createStaff([], ['webhooks.view']))->test(WebhooksIndex::class)
        ->assertSee('wire:model.live.debounce.300ms="endpointSearch"', false)
        ->assertSee('wire:model.live.debounce.300ms="deliverySearch"', false)
        ->assertDontSee('wire:click="deleteEndpoint(', false);
    $page->set('endpointSearch', 'Amber')->assertSee('webhook-endpoint-'.$first->id, false)->assertDontSee('webhook-endpoint-'.$second->id, false);
    $page->set('endpointSearch', 'unfindable')->assertSee(__('common.no_matching_results'))->assertDontSee('webhook-endpoint-'.$first->id, false);
    $page->set('endpointSearch', '')->assertSee('Blue listener');
    $page->set('deliverySearch', 'delivery-'.$first->id)->assertSee('delivery-'.$first->id)->assertDontSee('delivery-'.$second->id);
    $page->set('deliverySearch', '')->assertSee('delivery-'.$second->id);
});

test('webhook viewer cannot infer hidden endpoint URL paths through search', function (): void {
    WebhookEndpoint::query()->create(['name' => 'Public label', 'url' => 'https://example.test/internal-routing-marker', 'secret' => 'test-only', 'events' => ['order.created'], 'active' => true]);
    Livewire::actingAs($this->createStaff([], ['webhooks.view']))->test(WebhooksIndex::class)
        ->set('endpointSearch', 'internal-routing-marker')
        ->assertSee(__('common.no_matching_results'))
        ->assertDontSee('Public label');
});

test('webhook searches reset only their own paginator', function (): void {
    foreach (range(1, 21) as $number) {
        WebhookEndpoint::query()->create(['name' => 'Endpoint '.$number, 'url' => 'https://endpoint-'.$number.'.example.test/hook', 'secret' => 'test-only', 'events' => ['order.created'], 'active' => true]);
    }
    $page = Livewire::actingAs($this->createStaff([], ['webhooks.view']))->test(WebhooksIndex::class);
    $page->set('paginators.endpointsPage', 2)->assertSee('Endpoint 1')->assertDontSee('Endpoint 21');
    $page->set('endpointSearch', 'Endpoint 21')->assertSet('paginators.endpointsPage', 1)->assertSee('Endpoint 21');
    $page->set('endpointSearch', 'absent')->assertSee('wire:click="$set(\'endpointSearch\', \'\')"', false);
});

test('referral code search is available to viewers without exposing management actions', function (): void {
    $customer = Customer::factory()->create();
    foreach (['AMBER-REF', 'BLUE-REF'] as $code) {
        ReferralCode::query()->create(['customer_id' => $customer->id, 'code' => $code, 'uses_count' => 0, 'is_active' => true]);
    }
    $page = Livewire::actingAs($this->createStaff([], ['referrals.view']))->test(ReferralsIndex::class)
        ->assertSee('wire:model.live.debounce.300ms="codeSearch"', false)
        ->assertDontSee('wire:click="editCode(', false);
    $page->set('codeSearch', 'AMBER')->assertSee('AMBER-REF')->assertDontSee('BLUE-REF');
    $page->set('codeSearch', 'unfindable')->assertSee(__('common.no_matching_results'));
    $page->set('codeSearch', '')->assertSee('BLUE-REF');
});

test('referral viewers cannot probe customer email through the code filter', function (): void {
    $customer = Customer::factory()->create(['name' => 'Visible customer', 'email' => 'private-filter-marker@example.test']);
    ReferralCode::query()->create(['customer_id' => $customer->id, 'code' => 'VISIBLE-CODE', 'uses_count' => 0, 'is_active' => true]);
    Livewire::actingAs($this->createStaff([], ['referrals.view']))->test(ReferralsIndex::class)
        ->set('codeSearch', 'private-filter-marker')
        ->assertSee(__('common.no_matching_results'))
        ->assertDontSee('VISIBLE-CODE');
});

test('referral attribution search matches order number and resets independently of codes', function (): void {
    $customer = Customer::factory()->create();
    $code = ReferralCode::query()->create(['customer_id' => $customer->id, 'code' => 'BASE-REF', 'uses_count' => 0, 'is_active' => true]);
    foreach (['ORDER-AMBER', 'ORDER-BLUE'] as $number) {
        $order = Order::factory()->create(['number' => $number]);
        ReferralAttribution::query()->create(['order_id' => $order->id, 'referral_code_id' => $code->id, 'referrer_customer_id' => $customer->id, 'code_snapshot' => $code->code, 'status' => 'review', 'reward_amount' => 0]);
    }
    $page = Livewire::actingAs($this->createStaff([], ['referrals.view']))->test(ReferralsIndex::class)
        ->assertSee('wire:model.live.debounce.300ms="attributionSearch"', false);
    $page->set('attributionSearch', 'ORDER-BLUE')->assertSee('ORDER-BLUE')->assertDontSee('ORDER-AMBER');
    $page->set('attributionSearch', 'unfindable')->assertSee(__('common.no_matching_results'))->assertSee('BASE-REF');
    $page->set('attributionSearch', '')->assertSee('ORDER-AMBER');
});

test('plan changes search both product names without filtering the create form', function (): void {
    $from = Product::factory()->active()->create(['name' => 'Amber plan']);
    $to = Product::factory()->active()->create(['name' => 'Blue plan']);
    $other = Product::factory()->active()->create(['name' => 'Cyan plan']);
    foreach ([$to, $other] as $product) {
        ProductPlanChange::query()->create(['from_product_id' => $from->id, 'to_product_id' => $product->id, 'change_type' => 'upgrade', 'timing' => 'immediate', 'is_active' => true, 'sort' => 0]);
    }
    $page = Livewire::actingAs($this->createStaff([], ['plan-changes.view']))->test(PlanChangesIndex::class)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->assertDontSee('wire:submit="save"', false);
    $page->set('search', 'Blue')->assertSee('Blue plan')->assertDontSee('Cyan plan');
    $page->set('search', 'unfindable')->assertSee(__('common.no_matching_results'));
    $page->set('search', '')->assertSee('Cyan plan');
});

test('shipping methods search their name and code for view-only staff', function (): void {
    foreach (['Amber parcel' => 'amber', 'Blue parcel' => 'blue'] as $name => $code) {
        ShippingMethod::query()->create(['name' => $name, 'code' => $code, 'type' => ShippingMethodType::Flat, 'config' => ['amount' => 0], 'currency' => 'EUR', 'is_active' => true, 'sort' => 1]);
    }
    $page = Livewire::actingAs($this->createStaff([], ['shipping.view']))->test(MethodsIndex::class)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->assertDontSee('wire:click="deleteMethod(', false);
    $page->set('search', 'blue')->assertSee('Blue parcel')->assertDontSee('Amber parcel');
    $page->set('search', 'unfindable')->assertSee(__('common.no_matching_results'));
    $page->set('search', '')->assertSee('Amber parcel');
});

test('events filter by name and reset while preserving the paginated viewer list', function (): void {
    enableFirstPartyModules(['events']);
    foreach (['Amber concert', 'Blue concert'] as $name) {
        Event::query()->create(['name' => $name, 'slug' => str($name)->slug(), 'status' => EventStatus::Draft]);
    }
    $page = Livewire::actingAs($this->createStaff(permissions: ['events.view']))->test(EventsIndex::class)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->assertDontSee('wire:submit="create"', false);
    $page->set('search', 'Blue')->assertSee('Blue concert')->assertDontSee('Amber concert');
    $page->set('search', 'unfindable')->assertSee(__('common.no_matching_results'));
    $page->set('search', '')->assertSee('Amber concert');
});

test('downloads filter by filename and reset without revealing delete to viewers', function (): void {
    enableFirstPartyModules(['downloads']);
    $product = Product::factory()->create();
    foreach (['amber.pdf', 'blue.pdf'] as $filename) {
        DigitalAsset::query()->create(['product_id' => $product->id, 'label' => $filename, 'disk' => 'local', 'path' => 'digital/'.$filename, 'filename' => $filename, 'is_active' => true]);
    }
    $page = Livewire::actingAs($this->createStaff(permissions: ['digital.view']))->test(AssetsIndex::class)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->assertDontSee('wire:submit="save"', false);
    $page->set('search', 'blue.pdf')->assertSee('blue.pdf')->assertDontSee('amber.pdf');
    $page->set('search', 'unfindable')->assertSee(__('common.no_matching_results'));
    $page->set('search', '')->assertSee('amber.pdf');
});

test('digital deliveries filter by order number without searching secret values', function (): void {
    enableFirstPartyModules(['digital-delivery']);
    $product = Product::factory()->create();
    foreach (['ORDER-AMBER', 'ORDER-BLUE'] as $number) {
        $order = Order::factory()->create(['number' => $number]);
        DigitalSecretDelivery::query()->create(['order_id' => $order->id, 'product_id' => $product->id, 'customer_email' => 'test@example.test', 'source' => DigitalSecretDelivery::SOURCE_MANUAL, 'status' => DigitalSecretDelivery::STATUS_PENDING_MANUAL]);
    }
    $page = Livewire::actingAs($this->createStaff(permissions: ['digital_delivery.view']))->test(SecretsIndex::class)
        ->assertSee('wire:model.live.debounce.300ms="deliverySearch"', false)
        ->assertDontSee('wire:submit="addCodes"', false);
    $page->set('deliverySearch', 'ORDER-BLUE')->assertSee('ORDER-BLUE')->assertDontSee('ORDER-AMBER');
    $page->set('deliverySearch', 'unfindable')->assertSee(__('common.no_matching_results'));
    $page->set('deliverySearch', '')->assertSee('ORDER-AMBER');
});
