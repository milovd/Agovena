<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Admin\Appearance\Customize;
use App\Livewire\Admin\Categories\Index as CategoriesIndex;
use App\Models\Category;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Category names translate per store language like products and menu items: the base name is
 * written in the store language, other languages fall back to it until they have their own.
 * They are edited in Catalog, not in the Customizer, which only edits storefront texts.
 */

beforeEach(function (): void {
    config(['agovena.locales' => ['en' => 'English', 'nl' => 'Nederlands']]);
});

test('a category shows its translation in that language and falls back to the base name', function (): void {
    $category = Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true, 'translations' => ['nl' => ['name' => 'Thee']]]);

    expect($category->localizedName('nl'))->toBe('Thee')
        ->and($category->localizedName('en'))->toBe('Tea')
        ->and($category->localizedName('fr'))->toBe('Tea')
        ->and(Category::normalizeTranslations(['nl' => ['name' => '  '], 'xx' => ['name' => 'X'], 'en' => ['name' => ' Tea ']]))->toBe(['en' => ['name' => 'Tea']]);

    app(SettingsRepository::class)->set('general', 'locale', 'nl');
    $this->get('/categories')->assertOk()->assertSeeText('Thee')->assertDontSeeText('Tea');
    app(SettingsRepository::class)->set('general', 'locale', 'en');
    $this->get('/categories')->assertOk()->assertSeeText('Tea');
});

test('the category form saves a name per store language and drops empty ones', function (): void {
    $category = Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);
    $staff = $this->createStaff([], ['categories.view', 'categories.update']);

    Livewire::actingAs($staff)->test(CategoriesIndex::class)
        ->call('edit', $category->id)
        ->assertSee(__('admin.categories.translations'))
        ->assertSeeHtml('id="category-name-nl"')
        ->assertDontSeeHtml('id="category-name-en"')
        ->set('translations.nl.name', ' Thee ')
        ->set('translations.xx.name', 'Ignored')
        ->call('save')
        ->assertHasNoErrors();
    expect($category->refresh()->translations)->toBe(['nl' => ['name' => 'Thee']])
        ->and($category->name)->toBe('Tea');

    Livewire::actingAs($staff)->test(CategoriesIndex::class)
        ->call('edit', $category->id)
        ->assertSet('translations.nl.name', 'Thee')
        ->set('translations.nl.name', '')
        ->call('save');
    expect($category->refresh()->translations)->toBeNull();
});

test('category names are catalog data: the customizer preview cannot edit them', function (): void {
    $category = Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);
    $staff = $this->createStaff();

    $editor = Livewire::actingAs($staff)->test(Customize::class)->call('switchLocale', 'nl');
    $html = $this->actingAs($staff)->get('/?theme_preview='.$editor->get('previewToken'))->getContent();
    expect($html)->not->toContain('data-ag-edit="category.');

    $editor->call('updateInlineText', 'category.'.$category->id.'.name.en', 'Coffee');
    expect($category->refresh()->name)->toBe('Tea')
        ->and($category->translations)->toBeNull();
});
