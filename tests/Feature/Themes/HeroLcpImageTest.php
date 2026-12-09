<?php

declare(strict_types=1);

use App\Agovena\Media\ImageVariants;
use App\Agovena\Theme\ThemeManager;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * The Default Theme hero cover is the homepage LCP image. It must be downloadable from the <head> and
 * visible without JavaScript, or a slow phone waits for the Livewire bundle before it paints the hero.
 */

beforeEach(function () {
    Storage::fake('public');
});

function heroLcpStore(): void
{
    $path = 'categories/hero.jpg';
    Storage::disk('public')->putFileAs('categories', UploadedFile::fake()->image('hero.jpg', 1800, 900), 'hero.jpg');
    app(ImageVariants::class)->generate($path);
    $category = Category::query()->create(['name' => 'Hero shelf', 'slug' => 'hero-shelf', 'is_active' => true, 'image_path' => $path]);
    Product::factory()->active()->create(['name' => 'Hero tee', 'slug' => 'hero-tee', 'category_id' => $category->id]);
}

/** @return array{0: DOMXPath, 1: string} */
function heroLcpPage(string $html): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);

    return [new DOMXPath($dom), $html];
}

test('a hero as first section preloads its cover from the head with the srcset and sizes of the img', function () {
    heroLcpStore();
    app(ThemeManager::class)->config()->set('homepage.sections', [
        ['type' => 'hero', 'cta_href' => '#catalog'],
        ['type' => 'featured_categories'],
    ]);

    [$xpath, $html] = heroLcpPage($this->get('/')->assertOk()->getContent());
    $preloads = $xpath->query('//head/link[@rel="preload"][@as="image"]');
    $cover = $xpath->query('//img[contains(@class,"store-hero__cover")]')->item(0);

    expect($preloads->length)->toBe(1)
        ->and($cover)->toBeInstanceOf(DOMElement::class);

    $preload = $preloads->item(0);
    expect($preload->getAttribute('href'))->toBe($cover->getAttribute('src'))
        ->and($preload->getAttribute('imagesrcset'))->toBe($cover->getAttribute('srcset'))
        ->and($preload->getAttribute('imagesizes'))->toBe($cover->getAttribute('sizes'))
        ->and($preload->getAttribute('imagesrcset'))->toContain('/storage/image-variants/categories/hero.jpg.320w.webp 320w')
        ->and($preload->getAttribute('fetchpriority'))->toBe('high')
        // Ahead of the theme styles and the stylesheet (Vite is off in tests), so the download does not wait for them.
        ->and(strpos($html, 'rel="preload" as="image"'))->toBeGreaterThan(0)->toBeLessThan(strpos($html, '<style'));
});

test('a hero further down the page does not take the preload', function () {
    heroLcpStore();
    app(ThemeManager::class)->config()->set('homepage.sections', [
        ['type' => 'featured_categories'],
        ['type' => 'hero', 'cta_href' => '#catalog'],
    ]);

    [$xpath] = heroLcpPage($this->get('/')->assertOk()->getContent());

    expect($xpath->query('//img[contains(@class,"store-hero__cover")]')->length)->toBe(1)
        ->and($xpath->query('//link[@rel="preload"][@as="image"]')->length)->toBe(0);
});

test('the hero entrance is pure css and does not wait for a javascript class', function () {
    heroLcpStore();

    $this->get('/')->assertOk()
        ->assertSee('store-hero__cover', false)
        ->assertDontSee('x-data="storefrontHero"', false);

    $css = (string) file_get_contents(base_path('themes/default/resources/css/components/store/_home-sections.css'));

    expect($css)->toContain('@keyframes store-hero-enter')
        ->and($css)->not->toContain('.store-hero.is-ready')
        // Only the animation may start transparent; the resting state of the hero must be visible.
        ->and(preg_match('~\.store-hero__(?:intro|promises|tile)[^{]*\{[^}]*opacity:\s*0~', $css))->toBe(0);
});
