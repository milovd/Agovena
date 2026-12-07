<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Storefront\StorefrontTexts;
use App\Agovena\Theme\ThemeManager;
use App\Livewire\Admin\Appearance\Customize;
use App\Livewire\Admin\Products\Edit;
use App\Models\Product;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Store texts saved by earlier versions keep overriding the lang files per language, although the
 * customizer no longer edits them. Product name, subtitle and description translate per language.
 */

function storefrontPageIn(string $locale, string $path = '/'): string
{
    app(SettingsRepository::class)->set('general', 'locale', $locale);

    return test()->get($path)->assertOk()->getContent();
}

function storeSavedText(string $key, array $perLocale): void
{
    $texts = [];
    data_set($texts, $key, $perLocale);
    app(ThemeManager::class)->config()->set('texts', $texts);
}

test('a saved store text for one language only changes that language', function (): void {
    storeSavedText('storefront.nav.browse_categories', ['nl' => 'Alle categorieën bekijken']);

    expect(storefrontPageIn('nl'))->toContain('Alle categorieën bekijken')
        ->and(storefrontPageIn('en'))->not->toContain('Alle categorieën bekijken')
        ->toContain(e(__('storefront.nav.browse_categories', [], 'en')));
});

test('only storefront and account texts without their own editor can be overridden', function (): void {
    $texts = app(StorefrontTexts::class);

    expect($texts->isEditable('storefront.theme_defaults.hero.title'))->toBeFalse()
        ->and($texts->isEditable('admin.dashboard.title'))->toBeFalse()
        ->and($texts->isEditable('customer.orders.title'))->toBeTrue();
});

test('the customizer has no texts tab and saving keeps the stored texts', function (): void {
    storeSavedText('storefront.nav.browse_categories', ['en' => 'Every category']);

    Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->assertDontSee('wire:click="$set(\'tab\', \'texts\')"', false)
        ->set('tab', 'texts')
        ->assertSet('tab', 'homepage')
        ->call('save')
        ->assertHasNoErrors();

    expect(Customize::TABS)->not->toContain('texts')
        ->and(app(ThemeManager::class)->config()->get('texts'))->toBe(['storefront' => ['nav' => ['browse_categories' => ['en' => 'Every category']]]])
        ->and(storefrontPageIn('en'))->toContain('Every category');
});

test('the preview shows a stored homepage text, editable in place and prefilled in the panel', function (): void {
    storeSavedText('storefront.nav.browse_categories', ['en' => 'Every category']);
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class)
        ->assertSet('texts.storefront.nav.browse_categories.en', 'Every category')
        ->assertSet('texts.storefront.hero.orders.en', __('storefront.hero.orders'));

    $html = $this->actingAs($staff)->get('/?theme_preview='.$editor->get('previewToken'))->assertOk()->getContent();

    expect($html)->toContain('Every category')
        ->toContain('data-ag-edit="texts.storefront.nav.browse_categories.en"')
        ->not->toContain('ag-preview-texts');
});

test('a product shows its translation in that language and falls back to the store language', function (): void {
    $product = Product::factory()->create([
        'name' => 'Wool sweater',
        'subtitle' => 'Warm and soft',
        'description' => 'Knitted from merino wool.',
        'translations' => ['nl' => ['name' => 'Wollen trui', 'description' => 'Gebreid van merinowol.']],
    ]);

    app()->setLocale('nl');
    expect($product->localizedName())->toBe('Wollen trui')
        ->and($product->localizedSubtitle())->toBe('Warm and soft')
        ->and($product->localizedDescription())->toBe('Gebreid van merinowol.');

    app()->setLocale('en');
    expect($product->localizedName())->toBe('Wool sweater');
});

test('product translations are saved from the product form and shown on the product page', function (): void {
    config(['agovena.locales' => ['en' => 'English', 'nl' => 'Nederlands']]);
    $product = Product::factory()->create(['name' => 'Wool sweater', 'status' => 'active']);

    Livewire::actingAs($this->createStaff())->test(Edit::class, ['product' => $product])
        ->assertSee(__('admin.products.form.translations'))
        ->assertSeeHtml('wire:model="translations.nl.name"')
        ->set('translations.nl.name', 'Wollen trui')
        ->set('translations.xx.name', 'Ignored')
        ->call('save')
        ->assertHasNoErrors();

    expect($product->fresh()->translations)->toBe(['nl' => ['name' => 'Wollen trui']]);

    expect(storefrontPageIn('nl', '/products/'.$product->slug))->toContain('Wollen trui')
        ->and(storefrontPageIn('en', '/products/'.$product->slug))->toContain('Wool sweater')->not->toContain('Wollen trui');
});
