<?php

declare(strict_types=1);

use App\Agovena\Media\ImageVariants;
use App\Agovena\Media\ResponsiveImage;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;

function responsiveImageJpeg(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    for ($x = 0; $x < $width; $x += 12) {
        imagefilledrectangle($image, $x, 0, $x + 5, $height - 1, (int) imagecolorallocate($image, ($x * 5) % 255, 120, 60));
    }
    ob_start();
    imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

beforeEach(function () {
    Storage::fake('public');
});

test('the image component lists the webp variants in srcset and a webp at the own width replaces the original', function () {
    Storage::disk('public')->put('products/9/tee.jpg', responsiveImageJpeg(1800, 1200));
    app(ImageVariants::class)->generate('products/9/tee.jpg');

    $html = Blade::render('<x-ag.image path="products/9/tee.jpg" sizes="(min-width: 64rem) 25vw, 50vw" alt="Tee" class="card-photo" loading="lazy" />');

    $base = '/storage/image-variants/products/9/tee.jpg.';
    expect($html)->toContain('src="/storage/products/9/tee.jpg"')
        ->toContain('srcset="'.$base.'320w.webp 320w, '.$base.'640w.webp 640w, '.$base.'1024w.webp 1024w, '.$base.'1600w.webp 1600w, '.$base.'1800w.webp 1800w"')
        ->not->toContain('tee.jpg 1800w')
        ->toContain('sizes="(min-width: 64rem) 25vw, 50vw"')
        ->toContain('width="1800"')
        ->toContain('height="1200"')
        ->toContain('alt="Tee"')
        ->toContain('class="card-photo"')
        ->toContain('loading="lazy"')
        ->toContain('decoding="async"');
});

test('an original wider than the widest step stays the sharpest candidate above it', function () {
    Storage::disk('public')->put('products/9/camera.jpg', responsiveImageJpeg(3000, 2000));
    app(ImageVariants::class)->generate('products/9/camera.jpg');

    $html = Blade::render('<x-ag.image path="products/9/camera.jpg" sizes="100vw" alt="" />');

    $base = '/storage/image-variants/products/9/camera.jpg.';
    expect($html)->toContain($base.'1600w.webp 1600w, '.$base.'2400w.webp 2400w, /storage/products/9/camera.jpg 3000w"');
});

test('without variants the component renders the plain original and no srcset', function () {
    Storage::disk('public')->put('products/9/plain.jpg', responsiveImageJpeg(600, 400));

    $html = Blade::render('<x-ag.image path="products/9/plain.jpg" sizes="50vw" alt="" />');

    expect($html)->toContain('src="/storage/products/9/plain.jpg"')
        ->not->toContain('srcset')
        ->not->toContain('sizes=')
        ->not->toContain('width=');
});

test('a landscape photo covering a square box widens every sizes entry by its aspect ratio', function () {
    Storage::disk('public')->put('products/9/wide.jpg', responsiveImageJpeg(1800, 1200));
    app(ImageVariants::class)->generate('products/9/wide.jpg');

    $html = Blade::render('<x-ag.image path="products/9/wide.jpg" sizes="(min-width: 64rem) 25vw, 50vw" cover-ratio="1 / 1" alt="" />');

    // object-fit: cover scales a 3:2 photo to the box height, so it is shown 1.5 times the box width.
    expect($html)->toContain('sizes="(min-width: 64rem) calc(25vw * 1.5), calc(50vw * 1.5)"')
        ->toContain('width="1800"')
        ->toContain('height="1200"')
        ->not->toContain('cover-ratio');
});

test('a portrait photo covering a square box keeps the sizes of the box width', function () {
    Storage::disk('public')->put('products/9/tall.jpg', responsiveImageJpeg(1200, 1800));
    app(ImageVariants::class)->generate('products/9/tall.jpg');

    $html = Blade::render('<x-ag.image path="products/9/tall.jpg" sizes="(min-width: 64rem) 25vw, 50vw" cover-ratio="1/1" alt="" />');

    expect($html)->toContain('sizes="(min-width: 64rem) 25vw, 50vw"')
        ->not->toContain('calc(')
        ->not->toContain('cover-ratio');
});

test('a portrait box needs a wider candidate than a square one and a ratio list follows the sizes entries', function () {
    Storage::disk('public')->put('products/9/wide.jpg', responsiveImageJpeg(1800, 1200));
    app(ImageVariants::class)->generate('products/9/wide.jpg');

    $portrait = Blade::render('<x-ag.image path="products/9/wide.jpg" sizes="20rem" cover-ratio="3/4" alt="" />');
    // One ratio per entry, the last one repeats: a 2:1 box shows a 3:2 photo at the box width.
    $list = Blade::render(
        '<x-ag.image path="products/9/wide.jpg" :sizes="$sizes" :cover-ratio="[0.75, 2]" alt="" />',
        ['sizes' => '(min-width: 60rem) min(30vw, 24rem), (min-width: 40rem) 50vw, 90vw'],
    );

    expect($portrait)->toContain('sizes="calc(20rem * 2)"')
        ->and($list)->toContain('sizes="(min-width: 60rem) calc(min(30vw, 24rem) * 2), (min-width: 40rem) 50vw, 90vw"');
});

test('without a cover ratio, an unusable one or variants the sizes stay as the theme wrote them', function () {
    Storage::disk('public')->put('products/9/wide.jpg', responsiveImageJpeg(1800, 1200));
    app(ImageVariants::class)->generate('products/9/wide.jpg');
    Storage::disk('public')->put('products/9/plain.jpg', responsiveImageJpeg(600, 400));

    $plain = Blade::render('<x-ag.image path="products/9/wide.jpg" sizes="50vw" alt="" />');
    $invalid = Blade::render('<x-ag.image path="products/9/wide.jpg" sizes="50vw" cover-ratio="square" alt="" />');
    $zero = Blade::render('<x-ag.image path="products/9/wide.jpg" sizes="50vw" cover-ratio="0" alt="" />');
    $noVariants = Blade::render('<x-ag.image path="products/9/plain.jpg" sizes="50vw" cover-ratio="1 / 1" alt="" />');

    expect($plain)->toContain('sizes="50vw"')
        ->and($invalid)->toContain('sizes="50vw"')->not->toContain('cover-ratio')
        ->and($zero)->toContain('sizes="50vw"')
        ->and($noVariants)->toContain('src="/storage/products/9/plain.jpg"')
        ->not->toContain('sizes=')
        ->not->toContain('cover-ratio');
});

test('cover sizes round the factor up and leave keywords alone', function () {
    $image = new ResponsiveImage('/storage/a.jpg', [320 => '/storage/a.320w.webp'], 1000, 700);

    // 1000 / 700 = 1.42857..., rounded up so the candidate is never too small.
    expect($image->coverSizes('(min-width: 48rem) 24rem, 90vw', '1 / 1'))->toBe('(min-width: 48rem) calc(24rem * 1.429), calc(90vw * 1.429)')
        ->and($image->coverSizes('auto, 50vw', 1))->toBe('auto, calc(50vw * 1.429)')
        ->and($image->coverSizes('50vw', null))->toBe('50vw')
        ->and((new ResponsiveImage('/storage/a.jpg'))->coverSizes('50vw', 1))->toBe('50vw');
});

test('a missing file renders nothing and a plain url still renders as before', function () {
    expect(trim(Blade::render('<x-ag.image path="products/9/gone.jpg" alt="" />')))->toBe('')
        ->and(ResponsiveImage::fromPath('products/9/gone.jpg'))->toBeNull()
        ->and(Blade::render('<x-ag.image src="https://cdn.example.test/a.png" alt="" />'))->toContain('src="https://cdn.example.test/a.png"');
});

test('a public storage url passed as src finds the variants of the file behind it', function () {
    Storage::disk('public')->put('demo/hero photo.jpg', responsiveImageJpeg(1000, 500));
    app(ImageVariants::class)->generate('demo/hero photo.jpg');

    $html = Blade::render('<x-ag.image :src="$url" sizes="50vw" alt="" />', ['url' => '/storage/demo/hero%20photo.jpg']);

    expect($html)->toContain('src="/storage/demo/hero%20photo.jpg"')
        ->toContain('/storage/image-variants/demo/hero%20photo.jpg.320w.webp 320w')
        ->toContain('/storage/image-variants/demo/hero%20photo.jpg.1000w.webp 1000w"')
        ->and(ResponsiveImage::fromUrl('/storage/demo/missing.jpg')?->src)->toBe('/storage/demo/missing.jpg')
        ->and(ResponsiveImage::fromUrl('/storage/demo/missing.jpg')?->srcset)->toBeNull()
        ->and(ResponsiveImage::fromUrl(null))->toBeNull();
});
