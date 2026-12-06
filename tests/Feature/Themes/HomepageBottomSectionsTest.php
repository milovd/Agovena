<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Theme\ThemeConfig;
use App\Agovena\Theme\ThemeManager;
use App\Livewire\Admin\Appearance\Customize;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Homepage bottom: the promo, a highlights band with the shop's strengths, an FAQ accordion,
 * and a footer that only lists the links customers need plus the configured business details.
 */

function homepageWith(array $sections): void
{
    app(ThemeManager::class)->config()->set('homepage.sections', $sections);
}

test('the default homepage ends with promo, highlights and faq instead of the trust strip', function (): void {
    $types = array_column(app(ThemeManager::class)->config()->sections(), 'type');

    expect($types)->toContain('promo_split', 'highlights', 'faq')
        ->not->toContain('trust_strip')
        ->and(array_search('highlights', $types, true))->toBeGreaterThan(array_search('promo_split', $types, true))
        ->and(array_search('faq', $types, true))->toBeGreaterThan(array_search('highlights', $types, true));

    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->not->toContain('store-trust')
        ->toContain('class="store-section store-highlights"')
        ->toContain('class="store-section store-faq"');
});

test('faq items render as native disclosure rows with a plus that turns into a minus', function (): void {
    homepageWith([
        ['type' => 'faq', 'title' => 'Questions?', 'items' => [
            ['question' => 'How do downloads work?', 'answer' => 'They appear in your account after payment.'],
            ['question' => 'Can I return a product?', 'answer' => 'Within 30 days.'],
        ]],
    ]);

    $html = $this->get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    expect($xpath->query('//section[contains(@class,"store-faq")]//details[contains(@class,"store-faq__item")]'))->toHaveCount(2)
        ->and($xpath->query('//details[contains(@class,"store-faq__item")]/summary[contains(@class,"store-faq__question")]//span[contains(@class,"store-faq__icon")]'))->toHaveCount(2)
        ->and($html)->toContain('How do downloads work?')
        ->toContain('They appear in your account after payment.');
    $faq = $xpath->query('//section[contains(@class,"store-faq")]')->item(0);
    expect($dom->saveHTML($faq))->not->toContain('x-data')->not->toContain('@click');
});

test('highlights and faq fall back to localized defaults when no items are stored', function (string $locale): void {
    app()->setLocale($locale);
    homepageWith([['type' => 'highlights', 'title' => ''], ['type' => 'faq', 'title' => '']]);

    $html = $this->get('/')->assertOk()->getContent();

    foreach (__('storefront.highlights.defaults') as $item) {
        expect($html)->toContain(e($item['title']));
    }
    foreach (__('storefront.faq.defaults') as $item) {
        expect($html)->toContain(e($item['question']));
    }
    expect($html)->toContain(e(__('storefront.faq.title')))
        ->toContain(e(__('storefront.highlights.title')));
})->with(['en', 'nl']);

test('section normalization keeps safe faq and highlight items and drops unknown icons and empty rows', function (): void {
    $config = app(ThemeManager::class)->config();
    $out = $config->normalizeSections([
        ['type' => 'highlights', 'title' => 'Why us', 'lede' => 'Short', 'items' => [
            ['icon' => 'download', 'title' => 'Instant downloads', 'text' => 'Right after payment.'],
            ['icon' => 'not-an-icon', 'title' => 'One cart', 'text' => ''],
            ['icon' => 'cart', 'title' => '', 'text' => 'no title'],
        ]],
        ['type' => 'faq', 'title' => 'FAQ', 'items' => [
            ['question' => '<b>Q</b>', 'answer' => 'A'],
            ['question' => '', 'answer' => 'orphan'],
        ]],
        ['type' => 'faq', 'title' => 'Defaults'],
    ]);

    // A plain string applies to every language.
    $all = fn (string $text): array => $text === '' ? [] : ['en' => $text, 'nl' => $text];
    expect($out[0]['items'])->toBe([
        ['icon' => 'download', 'title' => $all('Instant downloads'), 'text' => $all('Right after payment.')],
        ['icon' => ThemeConfig::HIGHLIGHT_ICONS[0], 'title' => $all('One cart'), 'text' => []],
    ])
        ->and($out[1]['items'])->toHaveCount(1)
        ->and($out[1]['items'][0]['answer'])->toBe($all('A'))
        ->and($out[2])->not->toHaveKey('items');
});

test('the customizer adds, customizes and limits faq and highlight items', function (): void {
    $staff = $this->createStaff();
    homepageWith([['type' => 'faq', 'title' => 'FAQ'], ['type' => 'highlights', 'title' => 'Why us']]);

    Livewire::actingAs($staff)->test(Customize::class)
        ->set('tab', 'homepage')
        ->assertSee('wire:click="customizeSectionItems(0)"', false)
        ->call('customizeSectionItems', 0)
        ->assertCount('sections.0.items', count(__('storefront.faq.defaults')))
        ->assertSeeHtml('="sections.0.items.0.question.en"')
        ->call('addSectionItem', 0)
        ->call('removeSectionItem', 0, 0)
        ->call('customizeSectionItems', 1)
        ->assertCount('sections.1.items', 4)
        ->call('addSectionItem', 1)
        ->assertCount('sections.1.items', 4)
        ->call('addSection', 'faq')
        ->assertSet('sections.2.type', 'faq')
        ->call('addSection', 'highlights')
        ->assertSet('sections.3.type', 'highlights');
});

test('the footer keeps the essentials and shows configured business details', function (): void {
    installAndEnableModule('downloads');
    $settings = app(SettingsRepository::class);
    $settings->set('store', 'seller_name', 'Northwind BV');
    $settings->set('store', 'seller_address', "Main street 1\n9000 Gent");
    $settings->set('store', 'seller_vat_number', 'BE0123456789');

    $html = $this->actingAs(User::factory()->create())->get('/')->assertOk()->getContent();
    $footer = substr($html, strpos($html, '<footer class="store-footer"'));

    expect($footer)->toContain('Northwind BV')
        ->toContain('9000 Gent')
        ->toContain('BE0123456789')
        ->toContain(route('customer.orders.index'))
        ->not->toContain(route('customer.downloads'))
        ->not->toContain('store-footer__legal-inline');
});

test('highlights pair a feature image with a swipeable, keyboard reachable card rail', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('theme/why.jpg', 'image');
    homepageWith([['type' => 'highlights', 'title' => 'Why us', 'lede' => 'Short and clear.', 'image' => 'theme/why.jpg']]);

    $stored = collect(app(ThemeManager::class)->config()->sections())->firstWhere('type', 'highlights');
    expect($stored['image'])->toBe('theme/why.jpg');

    $html = $this->get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    $feature = $xpath->query('//section[contains(@class,"store-highlights")]//figure[contains(@class,"store-highlights__feature")]');
    expect($feature)->toHaveCount(1)
        ->and($xpath->query('.//img[contains(@src,"theme/why.jpg")]', $feature->item(0)))->toHaveCount(1)
        ->and($xpath->query('.//h2[@id="highlights-heading"]', $feature->item(0))->item(0)?->textContent)->toBe('Why us');

    $rail = $xpath->query('//ul[contains(@class,"store-highlights__list")]')->item(0);
    expect($rail->getAttribute('tabindex'))->toBe('0')
        ->and($rail->getAttribute('aria-labelledby'))->toBe('highlights-heading')
        ->and($rail->getAttribute('style'))->toBe('')
        ->and($xpath->query('./li', $rail))->toHaveCount(4);
});

test('highlights fall back to an ink feature tile when the store has no images', function (): void {
    homepageWith([['type' => 'highlights', 'title' => '']]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('store-highlights__feature store-highlights__feature--plain');
});
