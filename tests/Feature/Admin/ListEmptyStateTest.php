<?php

declare(strict_types=1);

use Agovena\Modules\Domains\Http\Livewire\Admin\RegistrationsIndex;
use Agovena\Modules\Events\Http\Livewire\Admin\EventsIndex;
use App\Agovena\Availability\Http\Livewire\Admin\StocksIndex;
use App\Agovena\Recurring\Http\Livewire\Admin\SubscriptionsIndex;
use App\Livewire\Admin\Exports\Index as ExportsIndex;
use App\Livewire\Admin\PlanChanges\Index as PlanChangesIndex;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Page-level list empty states share the centered Returns box (`.ag-empty`), not the soft,
 * left-aligned in-card variant, and a filter or search without matches offers a way back.
 */
function expectPageEmptyBox(string $html, string $title): void
{
    expect($html)->toContain('<div class="ag-empty" role="status">')
        ->toContain('<p class="ag-empty__title">'.e($title).'</p>')
        ->not->toContain('ag-empty--soft');
}

test('empty subscriptions use the page empty box and a filter without matches can be cleared', function (): void {
    $staff = $this->createStaff([], ['subscriptions.view']);

    expectPageEmptyBox(Livewire::actingAs($staff)->test(SubscriptionsIndex::class)->html(), __('subscriptions::admin.empty'));

    $filtered = Livewire::actingAs($staff)->test(SubscriptionsIndex::class)->set('status', 'past_due');
    expectPageEmptyBox($filtered->html(), __('common.no_matching_filter'));
    $filtered->assertSee('wire:click="$set(\'status\', \'\')"', false)
        ->assertSee(__('common.clear_filter'))
        ->assertDontSee(__('subscriptions::admin.empty'));
});

test('empty plan changes use the page empty box and keep the clear search path', function (): void {
    $staff = $this->createStaff();

    expectPageEmptyBox(Livewire::actingAs($staff)->test(PlanChangesIndex::class)->html(), __('admin.plan_changes.empty'));

    $filtered = Livewire::actingAs($staff)->test(PlanChangesIndex::class)->set('search', 'nothing-matches');
    expectPageEmptyBox($filtered->html(), __('common.no_matching_results'));
    $filtered->assertSee(__('common.clear_search'));
});

test('empty inventory uses the page empty box and a search without matches can be cleared', function (): void {
    $staff = $this->createStaff();

    $html = Livewire::actingAs($staff)->test(StocksIndex::class)->html();
    expectPageEmptyBox($html, __('inventory::admin.empty.title'));
    expect($html)->toContain(__('inventory::admin.empty.text'));

    $filtered = Livewire::actingAs($staff)->test(StocksIndex::class)->set('search', 'nothing-matches');
    expectPageEmptyBox($filtered->html(), __('common.no_matching_results'));
    $filtered->assertSee('wire:click="$set(\'search\', \'\')"', false)
        ->assertSee(__('common.clear_search'));
});

test('empty events use the page empty box', function (): void {
    enableFirstPartyModules(['events']);
    $staff = $this->createStaff(permissions: ['events.view']);

    expectPageEmptyBox(Livewire::actingAs($staff)->test(EventsIndex::class)->html(), __('events::admin.empty'));

    $filtered = Livewire::actingAs($staff)->test(EventsIndex::class)->set('search', 'nothing-matches');
    expectPageEmptyBox($filtered->html(), __('common.no_matching_results'));
    $filtered->assertSee(__('common.clear_search'));
});

test('empty domain registrations use the page empty box and a filter without matches can be cleared', function (): void {
    installAndEnableModules(['domains']);
    $staff = $this->createStaff();

    expectPageEmptyBox(Livewire::actingAs($staff)->test(RegistrationsIndex::class)->html(), __('domains::admin.empty'));

    $filtered = Livewire::actingAs($staff)->test(RegistrationsIndex::class)->set('status', 'expired');
    expectPageEmptyBox($filtered->html(), __('domains::admin.filtered_empty'));
    $filtered->assertSee('wire:click="$set(\'status\', \'\')"', false)
        ->assertSee(__('domains::admin.clear_filter'));
});

test('the exports screen without exportable entities uses the page empty box', function (): void {
    $staff = $this->createStaff([], ['data.export']);

    $html = Livewire::actingAs($staff)->test(ExportsIndex::class)->html();
    expectPageEmptyBox($html, __('admin.exports.empty_title'));
    expect($html)->toContain(__('admin.exports.empty_text'));
});

test('new empty state copy exists in English and Dutch', function (string $locale): void {
    app()->setLocale($locale);

    foreach (['common.no_matching_filter', 'common.clear_filter'] as $key) {
        expect(__($key))->not->toBe($key);
    }
})->with(['en', 'nl']);
