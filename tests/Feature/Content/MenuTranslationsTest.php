<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Admin\Appearance\Customize;
use App\Livewire\Admin\Content\MenuEditor;
use App\Models\Menu;
use App\Models\MenuItem;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Menu item labels can be translated per store language. The base label is written in the
 * store language; every other language falls back to it until it has its own label.
 */

beforeEach(function (): void {
    config(['agovena.locales' => ['en' => 'English', 'nl' => 'Nederlands']]);
});

function menuPageIn(string $locale, string $path = '/'): string
{
    app(SettingsRepository::class)->set('general', 'locale', $locale);

    return test()->get($path)->assertOk()->getContent();
}

test('a menu item shows its translation in that language and falls back to the base label', function (): void {
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create([
        'menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1,
        'translations' => ['nl' => ['label' => 'Catalogus']],
    ]);

    expect($item->translatedLabel('nl'))->toBe('Catalogus')
        ->and($item->translatedLabel('en'))->toBe('Catalog')
        ->and($item->translatedLabel('fr'))->toBe('Catalog')
        ->and($item->translation('en'))->toBeNull();

    app()->setLocale('nl');
    expect($item->translatedLabel())->toBe('Catalogus');
});

test('menu translations only keep known store languages, the label and non-empty text', function (): void {
    expect(MenuItem::normalizeTranslations([
        'nl' => ['label' => '  Catalogus  ', 'url' => '/nope'],
        'xx' => ['label' => 'Ignored'],
        'en' => ['label' => '   '],
        'de' => 'not an array',
    ]))->toBe(['nl' => ['label' => 'Catalogus']])
        ->and(MenuItem::normalizeTranslations(['nl' => ['label' => str_repeat('a', 200)]]))->toBe(['nl' => ['label' => str_repeat('a', MenuItem::LABEL_MAX_LENGTH)]])
        ->and(MenuItem::normalizeTranslations(['nl' => ['label' => '']]))->toBeNull()
        ->and(MenuItem::normalizeTranslations('garbage'))->toBeNull();
});

test('saving a translation in the editor keeps the base label and shows up only in that language', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1]);

    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header', 'locale' => 'nl'])
        ->assertSet('locale', 'nl')
        ->assertSee(__('admin.content.navigation.not_translated'))
        ->call('editItem', $item->id)
        ->assertSet('label', 'Catalog')
        // The field shows the label Dutch visitors see now; saving it unchanged stores no translation.
        ->assertSet('translation', 'Catalog')
        ->assertSeeHtml('wire:model="translation"')
        ->assertSeeHtml('placeholder="Catalog"')
        ->assertDontSeeHtml('wire:model="label"')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->tap(fn () => expect($item->refresh()->translations)->toBeNull())
        ->call('editItem', $item->id)
        ->set('translation', 'Catalogus')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertDontSee(__('admin.content.navigation.not_translated'))
        ->assertSee('Catalogus')
        ->assertDispatched('customizer-preview-refresh');

    expect($item->refresh()->label)->toBe('Catalog')
        ->and($item->translations)->toBe(['nl' => ['label' => 'Catalogus']]);

    expect(menuPageIn('nl'))->toContain('>Catalogus<')->not->toContain('>Catalog<')
        ->and(menuPageIn('en'))->toContain('>Catalog<')->not->toContain('Catalogus');
});

test('a missing translation falls back to the base label in the storefront', function (): void {
    $menu = Menu::query()->create(['handle' => 'footer_legal', 'name' => 'Footer legal']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Terms', 'type' => 'url', 'url' => '/terms', 'sort' => 1]);

    expect(menuPageIn('nl'))->toContain('>Terms<');
});

test('an emptied translation is removed and a too long one is refused', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create([
        'menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1,
        'translations' => ['nl' => ['label' => 'Catalogus']],
    ]);

    $editor = Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header', 'locale' => 'nl'])
        ->call('editItem', $item->id)
        ->assertSet('translation', 'Catalogus')
        ->set('translation', str_repeat('a', MenuItem::LABEL_MAX_LENGTH + 1))
        ->call('saveItem')
        ->assertHasErrors(['translation' => 'max'])
        ->assertSet('showForm', true);

    expect($item->refresh()->translations)->toBe(['nl' => ['label' => 'Catalogus']]);

    $editor->set('translation', '   ')
        ->call('saveItem')
        ->assertHasNoErrors();

    expect($item->refresh()->translations)->toBeNull()
        ->and($item->label)->toBe('Catalog');
});

test('a new item in another language needs a base label and may carry a translation at once', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);

    $editor = Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header', 'locale' => 'nl'])
        ->call('openForm')
        ->assertSeeHtml('wire:model="label"')
        ->assertSeeHtml('wire:model="translation"')
        ->assertSee(__('admin.content.navigation.label_in', ['language' => 'English']))
        ->assertSee(__('admin.content.navigation.label_in', ['language' => 'Nederlands']))
        ->set('translation', 'Catalogus')
        ->set('url', '/catalog')
        ->call('saveItem')
        ->assertHasErrors(['label' => 'required']);

    $editor->set('label', 'Catalog')
        ->call('saveItem')
        ->assertHasNoErrors();

    $item = $menu->allItems()->firstOrFail();
    expect($item->label)->toBe('Catalog')
        ->and($item->translations)->toBe(['nl' => ['label' => 'Catalogus']]);
});

test('the editor follows the customizer language and an unknown language is ignored', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $item = MenuItem::query()->create([
        'menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1,
        'translations' => ['nl' => ['label' => 'Catalogus']],
    ]);

    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header'])
        ->assertSet('locale', 'en')
        ->call('editItem', $item->id)
        ->assertSet('label', 'Catalog')
        ->assertSeeHtml('wire:model="label"')
        ->assertDontSee('Catalogus')
        ->dispatch('customizer-locale-changed', locale: 'nl')
        ->assertSet('locale', 'nl')
        ->assertSet('translation', 'Catalogus')
        ->assertSet('showForm', true)
        ->assertSeeHtml('wire:model="translation"')
        ->dispatch('customizer-locale-changed', locale: 'xx')
        ->assertSet('locale', 'nl');

    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header', 'locale' => 'xx'])
        ->assertSet('locale', 'en');
});

test('switching the customizer language tells the menu editors', function (): void {
    Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->call('switchLocale', 'nl')
        ->assertSet('locale', 'nl')
        ->assertDispatched('customizer-locale-changed', locale: 'nl');
});

test('a menu label clicked in the preview opens that item in its menu editor', function (): void {
    $manager = $this->createStaff([], ['navigation.view', 'navigation.manage', 'theme.manage']);
    $header = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    $footer = Menu::query()->create(['handle' => 'footer', 'name' => 'Footer']);
    $about = MenuItem::query()->create(['menu_id' => $header->id, 'label' => 'About us', 'type' => 'url', 'url' => '/about', 'sort' => 1]);
    $guide = MenuItem::query()->create(['menu_id' => $footer->id, 'label' => 'Guide', 'type' => 'url', 'url' => '/guide', 'sort' => 1]);

    Livewire::actingAs($manager)->test(Customize::class)
        ->call('reveal', 'menu.'.$about->id.'.label.en')
        ->assertSet('tab', 'header')
        ->assertSet('revealMenuItem', $about->id)
        ->assertDispatched('customizer-reveal-menu-item', id: $about->id);

    // The header editor opens the item; the footer editor ignores an item of another menu.
    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'header', 'locale' => 'en', 'reveal' => $about->id])
        ->assertSet('editingId', $about->id)
        ->assertSeeHtml('data-preview="menu.'.$about->id.'.label.en"');
    Livewire::actingAs($manager)->test(MenuEditor::class, ['handle' => 'footer', 'locale' => 'en'])
        ->call('revealItem', $about->id)
        ->assertSet('editingId', null)
        ->call('revealItem', $guide->id)
        ->assertSet('editingId', $guide->id);

    // Staff who may only view menus get no edit form.
    $viewer = $this->createStaff([], ['navigation.view']);
    Livewire::actingAs($viewer)->test(MenuEditor::class, ['handle' => 'header', 'locale' => 'en', 'reveal' => $about->id])
        ->assertSet('editingId', null);
});

test('header menu labels carry the preview edit mark on the text, not on the padded link', function (): void {
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'About us', 'type' => 'url', 'url' => '/about', 'sort' => 1]);

    $header = file_get_contents(base_path('themes/default/views/partials/header.blade.php'));
    $drawer = file_get_contents(base_path('themes/default/views/partials/header/drawer.blade.php'));

    expect($header)->toContain('data-ag-content><span @previewMenu(')
        ->and($drawer)->toContain('<span @previewMenu(');
});
