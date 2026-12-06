<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Theme\ThemeManager;
use App\Livewire\Admin\Appearance\Customize;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Storefront copy lives in the lang files. A merchant overrides it per language; every language
 * they leave empty keeps the theme text in that language.
 */

function visitStorefrontIn(string $locale): string
{
    app(SettingsRepository::class)->set('general', 'locale', $locale);

    return test()->get('/')->assertOk()->getContent();
}

test('a fresh store shows the hero, benefits bar and footer text in the visitor language', function (string $locale): void {
    $html = visitStorefrontIn($locale);

    foreach ([
        'storefront.theme_defaults.hero.lede',
        'storefront.theme_defaults.promo_split.title',
        'storefront.theme_defaults.footer_tagline',
    ] as $key) {
        expect($html)->toContain(e(trans($key, [], $locale)));
    }
    // The emphasis word renders bold, so check the words after it.
    $usp = trans('storefront.theme_defaults.usp', [], $locale)[1];
    expect($html)->toContain(e(trim(str_replace($usp['emphasis'], '', $usp['text']))));
})->with(['en', 'nl']);

test('text saved for one language only changes that language', function (): void {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)->test(Customize::class)
        ->call('switchLocale', 'nl')
        ->assertSet('locale', 'nl')
        ->set('sections.0.title.nl', 'Alles voor je winkel')
        ->set('footerTagline.nl', 'Lokaal en eerlijk')
        ->set('uspItems.0.text.nl', 'Gratis bezorging vandaag')
        ->call('switchLocale', 'xx')
        ->assertSet('locale', 'nl')
        ->call('save')
        ->assertHasNoErrors();

    $nl = visitStorefrontIn('nl');
    expect($nl)->toContain('Alles voor je winkel')->toContain('Lokaal en eerlijk')->toContain('bezorging vandaag');

    $en = visitStorefrontIn('en');
    expect($en)->not->toContain('Alles voor je winkel')
        ->toContain(e(trans('storefront.theme_defaults.hero.lede', [], 'en')))
        ->toContain(e(trans('storefront.theme_defaults.footer_tagline', [], 'en')));
});

test('older stores with built-in English defaults follow the visitor language again', function (): void {
    app(ThemeManager::class)->config()->set('homepage.sections', [
        ['type' => 'hero', 'title' => 'Products, downloads and services in one store', 'cta_label' => 'Shop the catalog', 'cta_href' => '#catalog'],
        ['type' => 'promo_split', 'title' => 'My own promo', 'body' => '', 'cta_label' => '', 'cta_href' => '', 'image' => ''],
    ]);

    $nl = visitStorefrontIn('nl');

    expect($nl)->toContain(e(trans('storefront.theme_defaults.hero.lede', [], 'nl')))
        ->not->toContain('Products, downloads and services in one store')
        ->toContain('My own promo');
});

test('the preview renders the language being edited', function (): void {
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class)->call('switchLocale', 'nl');

    $this->actingAs($staff)->get('/?theme_preview='.$editor->get('previewToken'))
        ->assertOk()
        ->assertSee(trans('storefront.theme_defaults.hero.lede', [], 'nl'))
        ->assertSee('data-ag-edit="sections.0.title.nl"', false);
});

test('an old English benefits bar follows the visitor language, own texts stay', function (): void {
    app(ThemeManager::class)->config()->set('header.usp_items', [
        ['text' => 'Free shipping from €25', 'short' => 'Free shipping', 'emphasis' => 'Free', 'href' => '', 'highlight' => false],
        ['text' => 'Pick up in Ghent', 'short' => '', 'emphasis' => '', 'href' => '', 'highlight' => false],
    ]);

    $nl = visitStorefrontIn('nl');

    expect($nl)->not->toContain('shipping from')
        ->toContain('verzending vanaf')
        ->toContain('Pick up in Ghent');
});

test('the language to edit is one dropdown that lists every store language', function (): void {
    config(['agovena.locales' => ['en' => 'English', 'nl' => 'Nederlands', 'de' => 'Deutsch', 'fr' => 'Français']]);

    $html = Livewire::actingAs($this->createStaff())->test(Customize::class)->html();

    // The shared Admin dropdown, not a native select.
    expect($html)->toContain('class="ag-menu theme-editor__locales"')
        ->toContain('x-data="agDisclosure"')
        ->toContain("wire:click=\"switchLocale('de')\"")
        ->toContain("wire:click=\"switchLocale('fr')\"")
        ->not->toContain('<select class="theme-editor__locale-select"');
});

test('the store language menu inside the preview switches the language being edited', function (): void {
    $preview = file_get_contents(resource_path('js/storefront/theme-preview.js'));
    $editor = file_get_contents(resource_path('js/admin/customizer.js'));

    expect($preview)->toContain("send({ type: 'locale', locale })")
        ->and($editor)->toContain("data.type === 'locale'")
        ->and($editor)->toContain("this.\$wire.call('switchLocale', data.locale)");
});

test('the hero leads with the store name until the merchant writes a title', function (): void {
    app(SettingsRepository::class)->set('general', 'site_name', 'Corner Shop');

    expect(visitStorefrontIn('en'))->toContain('>Corner Shop</h1>');
});
