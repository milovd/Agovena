<?php

declare(strict_types=1);

use App\Agovena\Catalog\RenameCategory;
use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Admin\Appearance\Customize;
use App\Models\Category;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Category names translate per store language like products and menu items: the base name is
 * written in the store language, other languages fall back to it until they have their own.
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

test('renaming keeps the base name required and removes a translation equal to empty', function (): void {
    $category = Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);
    $rename = app(RenameCategory::class);

    $rename->handle($category, 'nl', 'Thee', 'en');
    expect($category->refresh()->translations)->toBe(['nl' => ['name' => 'Thee']])
        ->and($category->name)->toBe('Tea');

    $rename->handle($category, 'nl', '', 'en');
    expect($category->refresh()->translations)->toBeNull();

    expect(fn () => $rename->handle($category, 'en', ' ', 'en'))->toThrow(ValidationException::class);
});

test('a category name typed in the customizer preview is saved for the edited language', function (): void {
    $category = Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);
    $staff = $this->createStaff();

    $editor = Livewire::actingAs($staff)->test(Customize::class)->call('switchLocale', 'nl');
    $html = $this->actingAs($staff)->get('/?theme_preview='.$editor->get('previewToken'))->getContent();
    expect($html)->toContain('data-ag-edit="category.'.$category->id.'.name.nl"');

    $editor->call('updateInlineText', 'category.'.$category->id.'.name.nl', 'Thee');
    expect($category->refresh()->translation('nl'))->toBe('Thee')
        ->and($category->name)->toBe('Tea');

    // The base name typed into another language means "no translation".
    $editor->call('updateInlineText', 'category.'.$category->id.'.name.nl', 'Tea');
    expect($category->refresh()->translations)->toBeNull();
});

test('staff without category rights cannot rename categories from the preview', function (): void {
    $category = Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);
    $staff = $this->createStaff([], ['theme.view', 'theme.manage']);

    Livewire::actingAs($staff)->test(Customize::class)
        ->call('updateInlineText', 'category.'.$category->id.'.name.en', 'Coffee')
        ->assertForbidden();
    expect($category->refresh()->name)->toBe('Tea');
});
