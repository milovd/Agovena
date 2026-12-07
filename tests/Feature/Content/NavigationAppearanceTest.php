<?php

declare(strict_types=1);

use App\Livewire\Admin\Appearance\Customize;
use App\Livewire\Admin\Content\MenuEditor;
use App\Models\Menu;
use App\Models\MenuItem;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('the old navigation page redirects permanently to the customizer header tab', function (): void {
    $staff = $this->createStaff();

    $this->actingAs($staff)
        ->get('/admin/appearance/navigation')
        ->assertRedirect('/admin/appearance/customize?tab=header')
        ->assertStatus(301);

    $this->actingAs($staff)
        ->get('/admin/appearance/customize?tab=header')
        ->assertOk()
        ->assertSee(__('admin.content.navigation.group_names.header'), false);
});

test('the customizer opens the tab from the URL and falls back for unknown tabs', function (): void {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)->withQueryParams(['tab' => 'storefront'])->test(Customize::class)
        ->assertSet('tab', 'storefront');

    Livewire::actingAs($staff)->withQueryParams(['tab' => 'nope'])->test(Customize::class)
        ->assertSet('tab', 'homepage')
        ->set('tab', 'also-not-a-tab')
        ->assertSet('tab', 'homepage');
});

test('the header tab edits the header menu and the footer tab edits both footer menus', function (): void {
    $staff = $this->createStaff();
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1]);

    $header = Livewire::actingAs($staff)->test(Customize::class)->set('tab', 'header')->html();
    $footer = Livewire::actingAs($staff)->test(Customize::class)->set('tab', 'storefront')->html();
    $design = Livewire::actingAs($staff)->test(Customize::class)->set('tab', 'design')->html();

    expect($header)->toContain('data-menu="header"', 'Catalog', '/catalog', __('admin.content.navigation.menu_help.header'))
        ->not->toContain('data-menu="footer"')
        ->and($footer)->toContain('data-menu="footer"', 'data-menu="footer_legal"', __('admin.content.navigation.group_names.footer_legal'))
        ->not->toContain('data-menu="header"')
        ->and($design)->not->toContain('data-menu="')
        // Menu editing has no save button of its own and never sits inside a form.
        ->and(substr_count($header, 'data-customizer-save'))->toBe(1)
        ->and(substr_count($footer, 'data-customizer-save'))->toBe(1);
});

test('the menu editors are never nested inside a form, so the theme save cannot lock or submit them', function (): void {
    $staff = $this->createStaff();
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1]);

    // Regression: inside the customizer's <form wire:submit>, Livewire marked the menu fields read-only and
    // its selects disabled on every theme save, and Enter in a menu field could submit the theme form.
    foreach (['header', 'storefront'] as $tab) {
        $html = $this->actingAs($staff)->get('/admin/appearance/customize?tab='.$tab)->assertOk()->getContent();
        $dom = new DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);

        expect($xpath->query('//*[@data-menu]')->length)->toBeGreaterThan(0)
            ->and($xpath->query('//form//*[@data-menu]')->length)->toBe(0)
            ->and($xpath->query('//*[@data-customizer-save][@type="button"][@*[name()="wire:click"]="save"]')->length)->toBe(1)
            ->and($html)->not->toContain('autofocus');
    }
});

test('opening a menu item for editing only focuses the preview and never reloads it', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1]);

    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header'])
        ->call('editItem', $item->id)
        ->assertDispatched('navigation-preview-focus', target: 'header')
        ->assertNotDispatched('customizer-preview-refresh')
        ->assertSeeHtml('x-data="agMenuItemForm"')
        ->assertSeeHtml('data-menu-focus')
        ->call('cancelForm')
        ->assertNotDispatched('customizer-preview-refresh')
        ->assertDontSeeHtml('data-menu-form');
});

test('the customizer hides the menu editors from staff without navigation access', function (): void {
    $staff = $this->createStaff([], ['theme.view', 'theme.manage']);

    $html = Livewire::actingAs($staff)->test(Customize::class)->set('tab', 'header')->html();

    expect($html)->not->toContain('data-menu="header"')
        ->and(Menu::query()->count())->toBe(0);
});

test('the menu editor lists items with compact customizer tools', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1]);

    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header'])
        ->assertSee('class="theme-editor__group c-menu-editor"', false)
        ->assertSee('Catalog')
        ->assertSee('/catalog')
        ->assertSee('wire:click="editItem('.$item->id.')"', false)
        ->assertSee('wire:click="deleteItem('.$item->id.')"', false)
        ->assertSee('wire:confirm="'.__('admin.content.navigation.remove_confirm').'"', false)
        ->assertSee('class="ag-icon-btn ag-icon-btn--danger"', false)
        ->assertDontSee('data-menu-form', false)
        ->assertDontSee('<form', false)
        ->assertDontSee('type="submit"', false)
        ->call('openForm')
        ->assertDispatched('navigation-preview-focus', target: 'header')
        ->assertSee('data-menu-form', false)
        ->assertSee(__('admin.content.navigation.saves_immediately'))
        ->assertSee('wire:model.live="type"', false)
        ->assertSee('value="page"', false)
        ->assertSee('value="category"', false)
        ->assertDontSee('<form', false)
        ->assertDontSee('type="submit"', false);
});

test('menu items can be added, edited in place and reordered', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $first = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'First', 'type' => 'url', 'url' => '/first', 'sort' => 1]);
    $second = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Second', 'type' => 'url', 'url' => '/second', 'sort' => 2]);

    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header'])
        ->call('editItem', $first->id)
        ->assertSet('label', 'First')
        ->assertDispatched('navigation-preview-focus', target: 'header')
        ->set('label', 'Renamed')
        ->set('url', '/renamed')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertSee(__('admin.content.navigation.item_updated'))
        ->assertDispatched('customizer-preview-refresh')
        ->call('moveItem', $second->id, 'up')
        ->assertDispatched('customizer-preview-refresh')
        ->call('openForm')
        ->set('label', 'Third')
        ->set('url', '/third')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertSee(__('admin.content.navigation.item_added'));

    expect($first->refresh()->only(['label', 'url']))->toBe(['label' => 'Renamed', 'url' => '/renamed'])
        ->and($menu->allItems()->pluck('label')->all())->toBe(['Second', 'Renamed', 'Third'])
        ->and(MenuItem::query()->count())->toBe(3);
});

test('deleting a menu item refreshes the preview', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'footer', 'name' => 'Footer']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Terms', 'type' => 'url', 'url' => '/terms', 'sort' => 1]);

    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'footer'])
        ->call('deleteItem', $item->id)
        ->assertDispatched('customizer-preview-refresh')
        ->assertSee(__('admin.content.navigation.item_removed'))
        ->call('focusPreview')
        ->assertDispatched('navigation-preview-focus', target: 'footer');

    expect($item->fresh())->toBeNull();
});

test('items of another menu cannot be edited, moved or removed from an editor', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $footer = Menu::query()->create(['handle' => 'footer', 'name' => 'Footer']);
    $foreign = MenuItem::query()->create(['menu_id' => $footer->id, 'label' => 'Terms', 'type' => 'url', 'url' => '/terms', 'sort' => 1]);

    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header'])
        ->call('editItem', $foreign->id)
        ->assertSet('editingId', null)
        ->call('moveItem', $foreign->id, 'down')
        ->call('deleteItem', $foreign->id);

    expect($foreign->fresh())->not->toBeNull()
        ->and($foreign->fresh()->sort)->toBe(1);
});

test('an unknown handle falls back to the header menu', function (): void {
    $manager = $this->createStaff([], ['navigation.view']);

    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'sidebar'])
        ->assertSet('handle', 'header');
});

test('view-only staff cannot reorder or edit menu items', function (): void {
    $viewer = $this->createStaff([], ['navigation.view']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1]);

    Livewire::actingAs($viewer)->test(MenuEditor::class, ['handle' => 'header'])
        ->assertSee('Catalog')
        ->assertSee('/catalog')
        ->assertDontSee('wire:click="moveItem('.$item->id, false)
        ->assertDontSee('wire:click="editItem('.$item->id.')"', false)
        ->assertDontSee('wire:click="deleteItem('.$item->id.')"', false)
        ->assertDontSee('wire:click="openForm"', false)
        ->call('moveItem', $item->id, 'down')
        ->assertForbidden();

    Livewire::actingAs($viewer)->test(MenuEditor::class, ['handle' => 'header'])
        ->call('openForm')
        ->assertForbidden();
});

test('read-only empty menus show feedback instead of a blank list', function (): void {
    $viewer = $this->createStaff([], ['navigation.view']);

    Livewire::actingAs($viewer)->test(MenuEditor::class, ['handle' => 'footer_legal'])
        ->assertSee('class="theme-customizer__empty" role="status"', false)
        ->assertDontSee('<table', false)
        ->assertSee(__('admin.content.navigation.empty_text'));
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
