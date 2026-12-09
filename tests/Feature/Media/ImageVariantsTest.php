<?php

declare(strict_types=1);

use App\Agovena\Media\ImageVariants;
use Illuminate\Support\Facades\Storage;

function imageVariantsFixture(int $width, int $height, string $type = 'jpeg'): string
{
    $image = imagecreatetruecolor($width, $height);
    for ($x = 0; $x < $width; $x += 16) {
        imagefilledrectangle($image, $x, 0, $x + 7, $height - 1, (int) imagecolorallocate($image, ($x * 7) % 255, 90, 160));
    }
    ob_start();
    match ($type) {
        'png' => imagepng($image),
        'gif' => imagegif($image),
        'webp' => imagewebp($image),
        default => imagejpeg($image, null, 90),
    };

    return (string) ob_get_clean();
}

beforeEach(function () {
    Storage::fake('public');
});

test('variants are written as webp at the fixed widths below the original width', function () {
    Storage::disk('public')->put('products/1/photo.jpg', imageVariantsFixture(1200, 800));

    $set = app(ImageVariants::class)->generate('products/1/photo.jpg');

    expect($set)->not->toBeNull()
        ->and($set->sourceWidth)->toBe(1200)
        ->and($set->sourceHeight)->toBe(800)
        ->and(array_column($set->variants, 'width'))->toBe([320, 640, 1024, 1200])
        ->and(array_column($set->variants, 'height'))->toBe([213, 427, 683, 800]);

    foreach ($set->variants as $variant) {
        $bytes = Storage::disk('public')->get($variant['path']);
        $info = getimagesizefromstring((string) $bytes);
        expect($info['mime'])->toBe('image/webp')
            ->and($info[0])->toBe($variant['width'])
            ->and($info[1])->toBe($variant['height']);
    }
});

test('store logos and favicons under branding get a 64 px png icon that is listed, found and forgotten', function () {
    Storage::disk('public')->put('branding/logo.png', imageVariantsFixture(512, 256, 'png'));
    Storage::disk('public')->put('products/1/photo.png', imageVariantsFixture(512, 256, 'png'));

    $variants = app(ImageVariants::class);
    $logo = $variants->generate('branding/logo.png');
    $photo = $variants->generate('products/1/photo.png');

    expect($logo->icon)->toBe('image-variants/branding/logo.png.icon.png')
        ->and($photo->icon)->toBeNull()
        ->and(Storage::disk('public')->exists('image-variants/products/1/photo.png.icon.png'))->toBeFalse()
        ->and($variants->find('branding/logo.png')?->icon)->toBe($logo->icon);

    $info = getimagesizefromstring((string) Storage::disk('public')->get($logo->icon));
    expect($info['mime'])->toBe('image/png')
        ->and([$info[0], $info[1]])->toBe([64, 32]);

    $variants->forget('branding/logo.png');

    expect(Storage::disk('public')->exists($logo->icon))->toBeFalse();
});

test('a branding set made before icons existed is out of date for its path only', function () {
    Storage::disk('public')->put('branding/logo.png', imageVariantsFixture(512, 512, 'png'));
    $variants = app(ImageVariants::class);
    $variants->generate('branding/logo.png');

    $manifest = ImageVariants::DIRECTORY.'/branding/logo.png.json';
    $data = json_decode((string) Storage::disk('public')->get($manifest), true);
    unset($data['icon']);
    Storage::disk('public')->put($manifest, (string) json_encode($data, JSON_UNESCAPED_SLASHES));
    $set = $variants->find('branding/logo.png');

    expect($set->icon)->toBeNull()
        ->and($variants->isCurrent($set))->toBeTrue()
        ->and($variants->isCurrent($set, 'branding/logo.png'))->toBeFalse();
});

test('variants never exceed the original width or the largest fixed width', function () {
    Storage::disk('public')->put('huge.jpg', imageVariantsFixture(3000, 1500));
    Storage::disk('public')->put('small.png', imageVariantsFixture(200, 100, 'png'));

    $huge = app(ImageVariants::class)->generate('huge.jpg');
    $small = app(ImageVariants::class)->generate('small.png');

    expect(array_column($huge->variants, 'width'))->toBe([320, 640, 1024, 1600, 2400])
        ->and(array_column($huge->variants, 'height'))->toBe([160, 320, 512, 800, 1200])
        ->and(array_column($small->variants, 'width'))->toBe([200]);
});

test('an original wider than 1600 px up to the widest step gets a webp at its own width', function () {
    // Without it the original JPEG is the only candidate above 1600 px, which a cover photo at DPR 2 or 3 picks.
    Storage::disk('public')->put('wide.jpg', imageVariantsFixture(2000, 1000));

    $set = app(ImageVariants::class)->generate('wide.jpg');

    expect(array_column($set->variants, 'width'))->toBe([320, 640, 1024, 1600, 2000]);
    $info = getimagesizefromstring((string) Storage::disk('public')->get(ImageVariants::DIRECTORY.'/wide.jpg.2000w.webp'));
    expect($info['mime'])->toBe('image/webp')
        ->and([$info[0], $info[1]])->toBe([2000, 1000]);
});

test('the manifest records the width steps it was made with so a new step marks it out of date', function () {
    Storage::disk('public')->put('wide.jpg', imageVariantsFixture(2000, 1000));
    Storage::disk('public')->put('narrow.jpg', imageVariantsFixture(1200, 600));
    $variants = app(ImageVariants::class);
    $variants->generate('wide.jpg');
    $variants->generate('narrow.jpg');

    $manifest = json_decode((string) Storage::disk('public')->get(ImageVariants::DIRECTORY.'/wide.jpg.json'), true);
    expect($manifest['widths'])->toBe(ImageVariants::WIDTHS)
        ->and($variants->isCurrent($variants->find('wide.jpg')))->toBeTrue()
        ->and($variants->isCurrent($variants->find('narrow.jpg')))->toBeTrue();

    // A manifest from before the 2400 px step: no `widths` and no own-width variant above 1600 px.
    foreach (['wide.jpg' => 2000, 'narrow.jpg' => null] as $path => $dropWidth) {
        $file = ImageVariants::DIRECTORY.'/'.$path.'.json';
        $data = json_decode((string) Storage::disk('public')->get($file), true);
        unset($data['widths']);
        $data['variants'] = array_values(array_filter($data['variants'], static fn (array $v): bool => $v['width'] !== $dropWidth));
        Storage::disk('public')->put($file, (string) json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    $wide = $variants->find('wide.jpg');
    $narrow = $variants->find('narrow.jpg');

    // Still served as before until the backfill catches up, but only the wide one needs new variants.
    expect($wide)->not->toBeNull()
        ->and(array_column($wide->variants, 'width'))->toBe([320, 640, 1024, 1600])
        ->and($variants->isCurrent($wide))->toBeFalse()
        ->and($variants->isCurrent($narrow))->toBeTrue();
});

test('a variant that would not be smaller than the original file is dropped', function () {
    // Noise saved as a heavily compressed JPEG is smaller than a quality 80 WebP of the same pixels.
    $image = imagecreatetruecolor(64, 64);
    mt_srand(7);
    for ($x = 0; $x < 64; $x++) {
        for ($y = 0; $y < 64; $y++) {
            imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
        }
    }
    ob_start();
    imagejpeg($image, null, 5);
    Storage::disk('public')->put('noise.jpg', (string) ob_get_clean());

    $set = app(ImageVariants::class)->generate('noise.jpg');

    expect($set)->not->toBeNull()
        ->and($set->variants)->toBe([]);
});

test('a generated set is found again from its manifest until the original changes', function () {
    Storage::disk('public')->put('products/2/a.jpg', imageVariantsFixture(800, 600));
    app(ImageVariants::class)->generate('products/2/a.jpg');

    $found = (new ImageVariants)->find('products/2/a.jpg');
    expect($found)->not->toBeNull()
        ->and($found->sourceWidth)->toBe(800)
        ->and(array_column($found->variants, 'width'))->toBe([320, 640, 800])
        ->and((new ImageVariants)->find('products/2/missing.jpg'))->toBeNull();

    Storage::disk('public')->put('products/2/a.jpg', imageVariantsFixture(500, 500));
    expect((new ImageVariants)->find('products/2/a.jpg'))->toBeNull();
});

test('forgetting an original removes its variants and manifest but leaves other images alone', function () {
    Storage::disk('public')->put('products/3/a.jpg', imageVariantsFixture(700, 700));
    Storage::disk('public')->put('products/3/b.jpg', imageVariantsFixture(700, 700));
    $variants = app(ImageVariants::class);
    $a = $variants->generate('products/3/a.jpg');
    $b = $variants->generate('products/3/b.jpg');

    $variants->forget('products/3/a.jpg');

    foreach ($a->variants as $variant) {
        Storage::disk('public')->assertMissing($variant['path']);
    }
    Storage::disk('public')->assertMissing(ImageVariants::DIRECTORY.'/products/3/a.jpg.json');
    Storage::disk('public')->assertExists(ImageVariants::DIRECTORY.'/products/3/b.jpg.json');
    Storage::disk('public')->assertExists($b->variants[0]['path']);
    expect($variants->find('products/3/a.jpg'))->toBeNull();
});

test('regenerating replaces the previous variant files of the same original', function () {
    Storage::disk('public')->put('c.jpg', imageVariantsFixture(1200, 600));
    $variants = app(ImageVariants::class);
    $first = $variants->generate('c.jpg');

    Storage::disk('public')->put('c.jpg', imageVariantsFixture(500, 250));
    $second = $variants->generate('c.jpg');

    expect(array_column($second->variants, 'width'))->toBe([320, 500]);
    Storage::disk('public')->assertMissing(ImageVariants::DIRECTORY.'/c.jpg.1024w.webp');
    Storage::disk('public')->assertMissing(ImageVariants::DIRECTORY.'/c.jpg.1200w.webp');
});

function imageVariantsPngChunk(string $type, string $data): string
{
    return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
}

/** A real PNG whose IHDR claims other dimensions, so a decoder would allocate them. */
function imageVariantsPngClaiming(int $width, int $height): string
{
    $png = imageVariantsFixture(4, 4, 'png');
    $ihdr = pack('NN', $width, $height).substr($png, 24, 5);

    return substr($png, 0, 8).imageVariantsPngChunk('IHDR', $ihdr).substr($png, 33);
}

test('svg, corrupt and animated images are skipped without writing anything', function (string $name, string $bytes) {
    Storage::disk('public')->put($name, $bytes);

    expect(app(ImageVariants::class)->generate($name))->toBeNull();
    expect(Storage::disk('public')->allFiles(ImageVariants::DIRECTORY))->toBe([]);
})->with([
    'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="900"><script>alert(1)</script></svg>'],
    'corrupt jpeg' => ['broken.jpg', "\xFF\xD8\xFF\xE0".str_repeat('x', 400)],
    'animated gif' => ['anim.gif', (function (): string {
        $gif = imageVariantsFixture(400, 300, 'gif');
        $packed = ord($gif[10]);
        $start = 13 + (($packed & 0x80) !== 0 ? 3 * (2 ** (($packed & 0x07) + 1)) : 0);
        $frames = substr($gif, $start, -1);

        // The same frame twice, then the trailer.
        return substr($gif, 0, $start).$frames.$frames."\x3B";
    })()],
    'animated png' => ['anim.png', (function (): string {
        $png = imageVariantsFixture(400, 300, 'png');

        return substr($png, 0, 33).imageVariantsPngChunk('acTL', pack('NN', 2, 0)).substr($png, 33);
    })()],
    'animated webp' => ['anim.webp', 'RIFF'.pack('V', 30).'WEBPVP8X'.pack('V', 10)."\x02\x00\x00\x00".substr(pack('V', 399), 0, 3).substr(pack('V', 299), 0, 3).'ANIM'.pack('V', 6).str_repeat("\x00", 6)],
]);

test('decompression bombs and oversized files are skipped before decoding', function () {
    Storage::disk('public')->put('bomb.png', imageVariantsPngClaiming(30000, 30000));
    Storage::disk('public')->put('heavy.jpg', imageVariantsFixture(900, 600));

    expect(app(ImageVariants::class)->generate('bomb.png'))->toBeNull()
        ->and((new ImageVariants(maxSourceBytes: 1024))->generate('heavy.jpg'))->toBeNull()
        ->and(Storage::disk('public')->allFiles(ImageVariants::DIRECTORY))->toBe([]);
});

test('without webp support nothing is generated and the original stays the only image', function () {
    Storage::disk('public')->put('d.jpg', imageVariantsFixture(900, 600));

    $variants = new ImageVariants(webpSupported: false);

    expect($variants->supported())->toBeFalse()
        ->and($variants->generate('d.jpg'))->toBeNull()
        ->and($variants->find('d.jpg'))->toBeNull()
        ->and(Storage::disk('public')->allFiles(ImageVariants::DIRECTORY))->toBe([]);
});

test('a still gif still gets variants', function () {
    Storage::disk('public')->put('still.gif', imageVariantsFixture(700, 350, 'gif'));

    expect(array_column(app(ImageVariants::class)->generate('still.gif')->variants, 'width'))->toBe([320, 640, 700]);
});

test('exif orientation is applied and metadata is not copied into the variants', function () {
    // Stored 800x400: left half red, right half blue. Orientation 6 displays it rotated 90 degrees clockwise.
    $image = imagecreatetruecolor(800, 400);
    imagefilledrectangle($image, 0, 0, 399, 399, (int) imagecolorallocate($image, 220, 20, 20));
    imagefilledrectangle($image, 400, 0, 799, 399, (int) imagecolorallocate($image, 20, 20, 220));
    ob_start();
    imagejpeg($image, null, 92);
    $jpeg = (string) ob_get_clean();
    $ifd = "\x00\x01"."\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00"."\x00\x00\x00\x00";
    $exif = "Exif\x00\x00"."MM\x00\x2A\x00\x00\x00\x08".$ifd.'GPS secret 50.85N 4.35E';
    Storage::disk('public')->put('phone.jpg', "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));

    $set = app(ImageVariants::class)->generate('phone.jpg');

    expect($set->sourceWidth)->toBe(400)
        ->and($set->sourceHeight)->toBe(800)
        ->and(array_column($set->variants, 'width'))->toBe([320, 400])
        ->and(array_column($set->variants, 'height'))->toBe([640, 800]);

    $webp = (string) Storage::disk('public')->get($set->variants[0]['path']);
    $decoded = imagecreatefromstring($webp);
    $top = imagecolorsforindex($decoded, imagecolorat($decoded, 160, 100));
    $bottom = imagecolorsforindex($decoded, imagecolorat($decoded, 160, 540));

    expect($top['red'])->toBeGreaterThan(150)
        ->and($top['blue'])->toBeLessThan(90)
        ->and($bottom['blue'])->toBeGreaterThan(150)
        ->and($bottom['red'])->toBeLessThan(90)
        ->and($webp)->not->toContain('Exif')
        ->and($webp)->not->toContain('GPS secret');
});

test('transparent pixels of palette and truecolor images stay transparent', function (bool $palette) {
    $image = $palette ? imagecreate(900, 450) : imagecreatetruecolor(900, 450);
    if ($palette) {
        imagecolortransparent($image, (int) imagecolorallocate($image, 0, 255, 0));
    } else {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 255, 0, 127));
    }
    for ($x = 450; $x < 900; $x += 10) {
        imagefilledrectangle($image, $x, 0, $x + 4, 449, (int) imagecolorallocate($image, ($x * 3) % 255, 40, 200));
    }
    ob_start();
    imagepng($image);
    Storage::disk('public')->put('logo.png', (string) ob_get_clean());

    $set = app(ImageVariants::class)->generate('logo.png');
    $decoded = imagecreatefromstring((string) Storage::disk('public')->get($set->variants[0]['path']));

    expect(imagecolorsforindex($decoded, imagecolorat($decoded, 40, 40))['alpha'])->toBe(127);
})->with(['palette' => true, 'truecolor' => false]);
