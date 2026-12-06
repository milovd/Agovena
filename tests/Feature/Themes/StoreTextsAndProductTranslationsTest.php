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
 * Every storefront and customer account text can be changed per language in the customizer,
 * and product name, subtitle and description can be translated per store language.
 */

function storefrontPageIn(string $locale, string $path = '/'): string
{
    app(SettingsRepository::class)->set('general', 'locale', $locale);

    return test()->get($path)->assertOk()->getContent();
}

test('a store text changed for one language only changes that language', function (): void {
    Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->call('switchLocale', 'nl')
        ->set('texts.storefront.nav.browse_categories.nl', 'Alle categorieën bekijken')
        ->call('save')
        ->assertHasNoErrors();

    expect(storefrontPageIn('nl'))->toContain('Alle categorieën bekijken')
        ->and(storefrontPageIn('en'))->not->toContain('Alle categorieën bekijken')
        ->toContain(e(__('storefront.nav.browse_categories', [], 'en')));
});

test('only known store texts are kept and texts with their own editor are left out', function (): void {
    $config = app(ThemeManager::class)->config();
    $texts = $config->normalizeTexts([
        'storefront' => [
            'nav' => ['browse_categories' => ['en' => ' Browse ', 'xx' => 'Nope']],
            'theme_defaults' => ['hero' => ['title' => ['en' => 'Edited in sections']]],
            'not_a_key' => ['en' => 'Unknown'],
        ],
        'admin' => ['dashboard' => ['title' => ['en' => 'Not storefront']]],
    ]);

    expect($texts)->toBe(['storefront' => ['nav' => ['browse_categories' => ['en' => 'Browse']]]])
        ->and(app(StorefrontTexts::class)->isEditable('storefront.theme_defaults.hero.title'))->toBeFalse()
        ->and(app(StorefrontTexts::class)->isEditable('admin.dashboard.title'))->toBeFalse()
        ->and(app(StorefrontTexts::class)->isEditable('customer.orders.title'))->toBeTrue();
});

test('the texts tab lists groups and finds texts by their words', function (): void {
    Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->set('tab', 'texts')
        ->assertSee(__('admin.appearance.customize.texts.heading'))
        ->set('textSearch', 'browse categories')
        ->assertSeeHtml('="texts.storefront.nav.browse_categories.en"')
        ->set('textSearch', '')
        ->call('openTextGroup', 'storefront.nav')
        ->assertSet('textGroup', 'storefront.nav')
        ->assertSeeHtml('="texts.storefront.nav.categories.en"')
        ->call('openTextGroup', 'admin.dashboard')
        ->assertSet('textGroup', '');
});

test('the preview lists the store texts on the page so they can be typed in place', function (): void {
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class)
        ->set('texts.storefront.nav.browse_categories.en', 'Draft label');

    $html = $this->actingAs($staff)->get('/?theme_preview='.$editor->get('previewToken'))->assertOk()->getContent();

    expect($html)->toContain('id="ag-preview-texts"')
        ->toContain('Draft label')
        ->and(storefrontPageIn('en'))->not->toContain('Draft label')->not->toContain('ag-preview-texts');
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
