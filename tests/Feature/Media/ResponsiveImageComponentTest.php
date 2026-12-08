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

test('the image component lists the webp variants and the larger original in srcset', function () {
    Storage::disk('public')->put('products/9/tee.jpg', responsiveImageJpeg(1800, 1200));
    app(ImageVariants::class)->generate('products/9/tee.jpg');

    $html = Blade::render('<x-ag.image path="products/9/tee.jpg" sizes="(min-width: 64rem) 25vw, 50vw" alt="Tee" class="card-photo" loading="lazy" />');

    $base = '/storage/image-variants/products/9/tee.jpg.';
    expect($html)->toContain('src="/storage/products/9/tee.jpg"')
        ->toContain('srcset="'.$base.'320w.webp 320w, '.$base.'640w.webp 640w, '.$base.'1024w.webp 1024w, '.$base.'1600w.webp 1600w, /storage/products/9/tee.jpg 1800w"')
        ->toContain('sizes="(min-width: 64rem) 25vw, 50vw"')
        ->toContain('width="1800"')
        ->toContain('height="1200"')
        ->toContain('alt="Tee"')
        ->toContain('class="card-photo"')
        ->toContain('loading="lazy"')
        ->toContain('decoding="async"');
});

test('without variants the component renders the plain original and no srcset', function () {
    Storage::disk('public')->put('products/9/plain.jpg', responsiveImageJpeg(600, 400));

    $html = Blade::render('<x-ag.image path="products/9/plain.jpg" sizes="50vw" alt="" />');

    expect($html)->toContain('src="/storage/products/9/plain.jpg"')
        ->not->toContain('srcset')
        ->not->toContain('sizes=')
        ->not->toContain('width=');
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
