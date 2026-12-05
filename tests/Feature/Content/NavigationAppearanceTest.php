<?php

declare(strict_types=1);

use App\Livewire\Admin\Content\NavigationIndex;
use App\Models\Menu;
use App\Models\MenuItem;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('known menu tabs lead in header order without dropping third-party handles', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    Menu::query()->create(['handle' => 'extra_links', 'name' => 'A Custom Menu']);

    $html = Livewire::actingAs($manager)->test(NavigationIndex::class)->html();
    preg_match_all('/wire:click="selectMenu\(\'([^\']+)\'\)"/', $html, $matches);
    $handles = $matches[1];

    expect($handles)->toBe(['header', 'footer', 'footer_legal', 'extra_links']);
});

test('the navigation editor lists menu items beside a live store preview', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1]);

    $component = Livewire::actingAs($manager)->test(NavigationIndex::class)
        ->assertSee('c-navigation__tabs', false)
        ->assertSee('aria-current="true"', false)
        ->assertSee('theme-editor__stage', false)
        ->assertSee('Catalog')
        ->assertSee('/catalog')
        ->assertSee('wire:click="editItem('.$item->id.')"', false)
        ->assertSee('wire:click="deleteItem('.$item->id.')"', false)
        ->assertSee('wire:confirm="'.__('admin.content.navigation.remove_confirm').'"', false)
        ->assertSee('class="ag-icon-btn ag-icon-btn--danger"', false)
        ->assertDontSee('wire:submit="addItem"', false)
        ->call('openForm')
        ->assertSee('wire:submit="addItem"', false)
        ->assertSee('wire:model.live="type"', false)
        ->assertSee('value="page"', false)
        ->assertSee('value="category"', false);

    $this->actingAs($manager)->get('/?theme_preview='.$component->get('previewToken'))
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});

test('menu items can be edited in place and reordered', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $first = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'First', 'type' => 'url', 'url' => '/first', 'sort' => 1]);
    $second = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Second', 'type' => 'url', 'url' => '/second', 'sort' => 2]);

    Livewire::actingAs($manager)->test(NavigationIndex::class)
        ->call('editItem', $first->id)
        ->assertSet('label', 'First')
        ->set('label', 'Renamed')
        ->set('url', '/renamed')
        ->call('addItem')
        ->assertHasNoErrors()
        ->assertDispatched('customizer-preview-refresh')
        ->call('moveItem', $second->id, 'up')
        ->assertDispatched('customizer-preview-refresh');

    expect($first->refresh()->only(['label', 'url']))->toBe(['label' => 'Renamed', 'url' => '/renamed'])
        ->and($menu->allItems()->pluck('label')->all())->toBe(['Second', 'Renamed'])
        ->and(MenuItem::query()->count())->toBe(2);
});

test('items of another menu cannot be edited, moved or removed from the open menu', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $footer = Menu::query()->create(['handle' => 'footer', 'name' => 'Footer']);
    $foreign = MenuItem::query()->create(['menu_id' => $footer->id, 'label' => 'Terms', 'type' => 'url', 'url' => '/terms', 'sort' => 1]);

    Livewire::actingAs($manager)->test(NavigationIndex::class)
        ->call('editItem', $foreign->id)
        ->assertSet('editingId', null)
        ->call('deleteItem', $foreign->id);

    expect($foreign->fresh())->not->toBeNull();
});

test('view-only staff cannot reorder or edit menu items', function (): void {
    $viewer = $this->createStaff([], ['navigation.view']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1]);

    Livewire::actingAs($viewer)->test(NavigationIndex::class)
        ->assertDontSee('wire:click="moveItem('.$item->id, false)
        ->assertDontSee('wire:click="editItem('.$item->id.')"', false)
        ->call('moveItem', $item->id, 'down')
        ->assertForbidden();
});

test('tables inside flush Admin cards share the card frame instead of drawing a nested border', function (): void {
    $card = file_get_contents(resource_path('css/admin/components/_card.css'));
    $entry = file_get_contents(resource_path('css/admin.css'));

    expect($card)->toContain('.ag-card--flush > .ag-card__content > :is(.ag-table-wrap, .admin-table-wrap)')
        ->toContain('border-width: 1px 0 0;')
        ->toContain('border-radius: 0;')
        ->and(strpos($entry, "@import './admin/components/_card.css';"))
        ->toBeGreaterThan(strpos($entry, "@import './admin/components/_table.css';"));
});

test('read-only empty menus show feedback in the content area without a blank table', function (): void {
    $viewer = $this->createStaff([], ['navigation.view']);

    Livewire::actingAs($viewer)->test(NavigationIndex::class)
        ->assertSee('class="ag-empty ag-empty--soft" role="status"', false)
        ->assertDontSee('<table', false)
        ->assertSee(__('admin.content.navigation.empty_title'));
});

test('view-only staff can read menu items but cannot see management controls', function (): void {
    $viewer = $this->createStaff([], ['navigation.view']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1]);

    Livewire::actingAs($viewer)->test(NavigationIndex::class)
        ->assertSee('Catalog')
        ->assertSee('/catalog')
        ->assertDontSee('wire:submit="addItem"', false)
        ->assertDontSee('href="#navigation-item-form"', false)
        ->assertDontSee('wire:click="deleteItem('.$item->id.')"', false);
});
