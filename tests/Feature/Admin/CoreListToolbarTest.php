<?php

declare(strict_types=1);

use App\Enums\CustomerPropertyType;
use App\Livewire\Admin\Customers\Properties;
use App\Livewire\Admin\Discounts\Index as DiscountsIndex;
use App\Livewire\Admin\Roles\Index;
use App\Livewire\Admin\System\ApiTokens;
use App\Models\CustomerPropertyDefinition;
use App\Models\DiscountCode;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('discount toolbar searches codes and filters status without confusing empty results with no data', function (): void {
    foreach ([['SPRING15', true], ['WINTER20', false]] as [$code, $active]) {
        DiscountCode::query()->create([
            'code' => $code, 'type' => 'percent', 'value' => 15,
            'currency' => null, 'min_subtotal_amount' => 0, 'is_active' => $active,
        ]);
    }

    Livewire::actingAs($this->createStaff([], ['discounts.view']))->test(DiscountsIndex::class)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->assertSee('wire:model.live="status"', false)
        ->set('search', 'spring')
        ->assertSee('SPRING15')->assertDontSee('WINTER20')
        ->set('status', 'inactive')
        ->assertDontSee('SPRING15')
        ->assertSee(__('admin.discounts.empty_filtered'))
        ->set('search', '')
        ->assertSee('WINTER20')->assertDontSee('SPRING15');
});

test('customer properties search label and key while keeping the editor separate', function (): void {
    foreach ([['qa_vat_reference', 'QA VAT reference'], ['qa_custom_note', 'QA custom note']] as [$key, $label]) {
        CustomerPropertyDefinition::query()->create([
            'key' => $key, 'label' => $label, 'type' => CustomerPropertyType::Text,
            'constraints' => [], 'options' => [], 'sort' => 1, 'is_active' => true,
        ]);
    }

    Livewire::actingAs($this->createStaff())->test(Properties::class)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->set('search', 'qa_vat_reference')
        ->assertSee('QA VAT reference')->assertDontSee('QA custom note')
        ->set('search', 'nothing-matches')
        ->assertSee(__('admin.customer_properties.empty_filtered'))
        ->call('create')
        ->assertDontSee('property-search', false);
});

test('roles search names without exposing write actions to viewers', function (): void {
    $viewer = $this->createStaff([], ['roles.view']);
    Role::findOrCreate('qa_support', User::GUARD);
    Role::findOrCreate('qa_billing', User::GUARD);

    Livewire::actingAs($viewer)->test(Index::class)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->set('search', 'qa_support')
        ->assertSee('qa_support')->assertDontSee('qa_billing')
        ->assertDontSee('wire:click="create"', false)
        ->set('search', 'nothing-matches')
        ->assertSee(__('admin.roles.empty_filtered'));
});

test('notification catalog search matches event keys and labels without changing management rights', function (): void {
    Livewire::actingAs($this->createStaff([], ['notifications.view']))
        ->test(App\Livewire\Admin\Notifications\Index::class)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->set('search', 'order_placed')
        ->assertSee('wire:key="notification-template-order_placed"', false)
        ->assertDontSee('wire:key="notification-template-payment_recorded"', false)
        ->assertDontSee('wire:click="confirmRemove(', false)
        ->set('search', 'zz-nonexistent-event')
        ->assertSee(__('common.no_matching_filter'));
});

test('API token search narrows only the current owners tokens and distinguishes an empty result', function (): void {
    $staff = $this->createStaff([], ['api.tokens']);
    $staff->createToken('QA payment key', ['account.read']);
    $staff->createToken('QA shipping key', ['account.read']);
    $other = $this->createStaff();
    $other->createToken('QA private key', ['account.read']);

    Livewire::actingAs($staff)->test(ApiTokens::class)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->set('search', 'payment')
        ->assertSee('QA payment key')->assertDontSee('QA shipping key')
        ->assertDontSee('QA private key')
        ->set('search', 'no-matching-token')
        ->assertSee(__('admin.api_tokens.empty_filtered'))
        ->assertDontSee(__('admin.api_tokens.empty'));
});

test('discounts keep a separate out of range page state and reset pagination when filtering', function (): void {
    $discount = DiscountCode::query()->create([
        'code' => 'QA-SUMMER', 'type' => 'percent', 'value' => 10,
        'currency' => null, 'min_subtotal_amount' => 0, 'is_active' => true,
    ]);

    // Auto-increment ids are not reset by a rolled back transaction on MariaDB, so never assume id 1.
    Livewire::actingAs($this->createStaff())->test(DiscountsIndex::class)
        ->call('gotoPage', 2)
        ->assertSee(__('admin.discounts.empty_page'))
        ->assertDontSee(__('admin.discounts.empty'))
        ->set('search', 'QA-SUMMER')
        ->assertSee('wire:key="discount-'.$discount->id.'"', false)
        ->assertDontSee(__('admin.discounts.empty_page'));
});

test('a search on a truly empty discount catalogue still reports no data', function (): void {
    Livewire::actingAs($this->createStaff())->test(DiscountsIndex::class)
        ->set('search', 'missing')
        ->assertSee(__('admin.discounts.empty'))
        ->assertDontSee(__('admin.discounts.empty_filtered'));
});

test('a search on a truly empty property catalogue still reports no data', function (): void {
    CustomerPropertyDefinition::query()->delete();

    Livewire::actingAs($this->createStaff())->test(Properties::class)
        ->set('search', 'missing')
        ->assertSee(__('admin.customer_properties.empty_text'))
        ->assertDontSee(__('admin.customer_properties.empty_filtered'));
});
