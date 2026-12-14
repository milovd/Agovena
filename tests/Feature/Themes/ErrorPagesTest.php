<?php

declare(strict_types=1);

use App\Agovena\Media\ImageVariants;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Customer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('missing storefront pages use the branded 404', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee(__('errors.404.heading'), false)
        ->assertDontSee('SQLSTATE', false);
});

test('customers cannot open Admin and see a branded 403', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer->user)
        ->get(route('admin.dashboard'))
        ->assertForbidden()
        ->assertSee(__('errors.403.heading'), false);
});

test('production mode hides exception details behind a branded 500', function () {
    config(['app.debug' => false]);

    Route::middleware('web')->get('/__forced-error', function (): never {
        throw new RuntimeException('secret diagnostic detail');
    });

    $this->get('/__forced-error')
        ->assertStatus(500)
        ->assertSee(__('errors.500.heading'), false)
        ->assertDontSee('secret diagnostic detail', false)
        ->assertDontSee('RuntimeException', false);
});

test('expired sessions use a branded 419 page', function () {
    config(['app.debug' => false]);

    Route::middleware('web')->get('/__forced-419', fn () => abort(419));

    $this->get('/__forced-419')
        ->assertStatus(419)
        ->assertSee(__('errors.419.heading'), false);
});

test('rate limits and maintenance use branded pages', function () {
    config(['app.debug' => false]);

    Route::middleware('web')->get('/__forced-429', fn () => abort(429));
    Route::middleware('web')->get('/__forced-503', fn () => abort(503));

    $this->get('/__forced-429')
        ->assertStatus(429)
        ->assertSee(__('errors.429.heading'), false);

    $this->get('/__forced-503')
        ->assertStatus(503)
        ->assertSee(__('errors.503.heading'), false)
        ->assertDontSee('SQLSTATE', false);
});

test('unsupported methods and HTTP version errors use branded pages', function () {
    config(['app.debug' => false]);

    Route::middleware('web')->get('/__forced-405', fn () => abort(405));
    Route::middleware('web')->get('/__forced-505', fn () => abort(505));

    $this->get('/__forced-405')
        ->assertStatus(405)
        ->assertSee(__('errors.405.heading'), false);

    $this->get('/__forced-505')
        ->assertStatus(505)
        ->assertSee(__('errors.505.heading'), false);
});
test('doctor fails when debug is enabled in production', function () {
    config([
        'app.env' => 'production',
        'app.debug' => true,
    ]);

    $this->artisan('agovena:doctor')->assertFailed();
});

test('the 404 page uses a small icon instead of the full bundled logo', function () {
    $html = (string) $this->get('/this-page-does-not-exist')->assertNotFound()->getContent();

    expect($html)->toContain('<link rel="icon" href="/vendor/agovena/logo-icon.png" type="image/png">')
        ->and($html)->not->toContain('<link rel="icon" href="/vendor/agovena/logo.png"')
        // Header and footer offer the WebP variant; the PNG stays only as the widest candidate.
        ->and($html)->toContain('srcset="/vendor/agovena/logo-320w.webp 320w, /vendor/agovena/logo.png 512w"')
        ->and(filesize(public_path('vendor/agovena/logo-icon.png')))->toBeLessThan(16 * 1024);

    $size = getimagesize(public_path('vendor/agovena/logo-icon.png'));
    expect($size[0] ?? 0)->toBe(ImageVariants::ICON_SIZE)
        ->and($size['mime'] ?? '')->toBe('image/png')
        ->and(getimagesize(public_path('vendor/agovena/logo-320w.webp'))[0] ?? 0)->toBe(320);
});

test('the 404 page uses the store favicon icon like the storefront when one is set', function () {
    Storage::fake('public');
    $logo = Storage::disk('public')->putFileAs('branding', UploadedFile::fake()->image('logo.png', 512, 512), 'logo.png');
    app(SettingsRepository::class)->set('branding', 'logo_path', $logo);
    app(ImageVariants::class)->generate($logo);

    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('<link rel="icon" href="/storage/image-variants/branding/logo.png.icon.png">', false)
        ->assertDontSee('/vendor/agovena/logo', false);
});
