<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\CategoryRedirect;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/*
 * Nested category URLs: a subcategory lives at /categories/parent/child. Only the real parent
 * chain answers; the flat v0.1.0 URL and any path from before a rename or a move answer with a
 * 301 to the current path, so old links, search results and e-mails keep working.
 */

test('a subcategory page lives at its full path and stores that path', function (): void {
    $clothing = nestedCategory('clothing');
    $shirts = nestedCategory('shirts', $clothing);

    expect($clothing->path)->toBe('clothing')
        ->and($shirts->path)->toBe('clothing/shirts')
        ->and($shirts->url())->toBe(url('/categories/clothing/shirts'));

    $this->get('/categories/clothing')->assertOk()->assertSeeText('Clothing');
    $this->get('/categories/clothing/shirts')->assertOk()->assertSeeText('Shirts');
});

test('a path that does not follow the real parent chain is not found', function (string $path): void {
    $clothing = nestedCategory('clothing');
    nestedCategory('shirts', $clothing);
    nestedCategory('shoes');

    $this->get('/categories/'.$path)->assertNotFound();
})->with([
    'wrong parent' => ['shoes/shirts'],
    'unknown parent' => ['anything/shirts'],
    'reversed' => ['shirts/clothing'],
    'extra level' => ['clothing/clothing/shirts'],
    'root under itself' => ['clothing/clothing'],
    'empty segment' => ['clothing//shirts'],
    'unknown slug' => ['clothing/hats'],
]);

test('the flat v0.1.0 URL of a subcategory answers with a 301 to its full path and keeps the query', function (): void {
    $clothing = nestedCategory('clothing');
    nestedCategory('shirts', $clothing);

    $this->get('/categories/shirts?sort=price_asc&q=linen')
        ->assertStatus(301)
        ->assertRedirect(url('/categories/clothing/shirts').'?q=linen&sort=price_asc');
    $this->get('/categories/Clothing/Shirts')
        ->assertStatus(301)
        ->assertRedirect(url('/categories/clothing/shirts'));
});

test('inactive categories are not found, also through an old path', function (): void {
    $clothing = nestedCategory('clothing');
    $shirts = nestedCategory('shirts', $clothing, ['is_active' => false]);

    $this->get('/categories/clothing/shirts')->assertNotFound();
    $this->get('/categories/shirts')->assertNotFound();

    $shirts->forceFill(['is_active' => true, 'slug' => 'tops'])->save();
    $shirts->forceFill(['is_active' => false])->save();
    $this->get('/categories/clothing/shirts')->assertNotFound();
});

test('renaming a slug serves the new path at once and sends the old ones there with a 301', function (): void {
    $clothing = nestedCategory('clothing');
    $shirts = nestedCategory('shirts', $clothing);

    $shirts->update(['slug' => 'tops']);

    $this->get('/categories/clothing/tops')->assertOk();
    $this->get('/categories/clothing/shirts')->assertStatus(301)->assertRedirect(url('/categories/clothing/tops'));
    $this->get('/categories/shirts')->assertStatus(301)->assertRedirect(url('/categories/clothing/tops'));
    $this->get('/categories/tops')->assertStatus(301)->assertRedirect(url('/categories/clothing/tops'));

    // A second rename points the oldest path straight at the newest one, without a chain.
    $shirts->update(['slug' => 'tees']);
    $this->get('/categories/clothing/shirts')->assertStatus(301)->assertRedirect(url('/categories/clothing/tees'));
    $this->get('/categories/clothing/tops')->assertStatus(301)->assertRedirect(url('/categories/clothing/tees'));
});

test('renaming a parent moves the paths of its subcategories along', function (): void {
    $clothing = nestedCategory('clothing');
    $shirts = nestedCategory('shirts', $clothing);

    $clothing->update(['slug' => 'apparel']);

    expect($shirts->refresh()->path)->toBe('apparel/shirts');
    $this->get('/categories/apparel/shirts')->assertOk();
    $this->get('/categories/clothing/shirts')->assertStatus(301)->assertRedirect(url('/categories/apparel/shirts'));
    $this->get('/categories/clothing')->assertStatus(301)->assertRedirect(url('/categories/apparel'));
});

test('moving a category to another parent keeps its old path as a 301 until it moves back', function (): void {
    $clothing = nestedCategory('clothing');
    $sale = nestedCategory('sale');
    $shirts = nestedCategory('shirts', $clothing);

    $shirts->update(['parent_id' => $sale->id]);

    $this->get('/categories/sale/shirts')->assertOk();
    $this->get('/categories/clothing/shirts')->assertStatus(301)->assertRedirect(url('/categories/sale/shirts'));

    $shirts->update(['parent_id' => null]);
    $this->get('/categories/shirts')->assertOk();
    $this->get('/categories/sale/shirts')->assertStatus(301)->assertRedirect(url('/categories/shirts'));

    // Back where it started: the path is current again, so its history entry is gone.
    $shirts->update(['parent_id' => $clothing->id]);
    $this->get('/categories/clothing/shirts')->assertOk();
    expect(CategoryRedirect::query()->where('path', 'clothing/shirts')->exists())->toBeFalse()
        ->and(CategoryRedirect::query()->where('category_id', $shirts->id)->pluck('path')->sort()->values()->all())->toBe(['sale/shirts', 'shirts']);
});

test('a category that takes over an old path wins over the history entry', function (): void {
    $clothing = nestedCategory('clothing');
    $shirts = nestedCategory('shirts', $clothing);
    $shirts->update(['slug' => 'tops']);

    nestedCategory('shirts', $clothing, ['name' => 'New shirts']);

    $this->get('/categories/clothing/shirts')->assertOk()->assertSeeText('New shirts');
    expect(CategoryRedirect::query()->where('path', 'clothing/shirts')->exists())->toBeFalse();
});

test('deleting a category removes its old paths', function (): void {
    $shirts = nestedCategory('shirts');
    $shirts->update(['slug' => 'tops']);
    expect(CategoryRedirect::query()->where('category_id', $shirts->id)->count())->toBe(1);

    $shirts->delete();

    expect(CategoryRedirect::query()->count())->toBe(0);
    $this->get('/categories/shirts')->assertNotFound();
});

test('breadcrumbs and storefront links use the full path', function (): void {
    $clothing = nestedCategory('clothing');
    $shirts = nestedCategory('shirts', $clothing);
    $product = Product::factory()->active()->create(['name' => 'Linen shirt', 'slug' => 'linen-shirt', 'category_id' => $shirts->id]);

    $this->get('/categories/clothing/shirts')->assertOk()
        ->assertSeeHtml('<a href="'.url('/categories/clothing').'">Clothing</a>')
        ->assertSeeHtml('action="'.url('/categories/clothing/shirts').'"');

    $this->get('/products/'.$product->slug)->assertOk()
        ->assertSeeHtml('<a href="'.url('/categories/clothing').'">Clothing</a>')
        ->assertSeeHtml('<a href="'.url('/categories/clothing/shirts').'">Shirts</a>');

    $this->get('/categories')->assertOk()
        ->assertSeeHtml('href="'.url('/categories/clothing/shirts').'"')
        ->assertDontSeeHtml('href="'.url('/categories/shirts').'"');

    $this->get('/')->assertOk()
        ->assertSeeHtml('href="'.url('/categories/clothing/shirts').'"')
        ->assertDontSeeHtml('href="'.url('/categories/shirts').'"');
});

test('the canonical tag and the sitemap use the full path', function (): void {
    $clothing = nestedCategory('clothing');
    nestedCategory('shirts', $clothing);
    nestedCategory('hidden', $clothing, ['is_active' => false]);

    $this->get('/categories/clothing/shirts?sort=price_asc')->assertOk()
        ->assertSeeHtml('<link rel="canonical" href="'.rtrim((string) config('app.url'), '/').'/categories/clothing/shirts">');

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>'.url('/categories/clothing').'</loc>', false)
        ->assertSee('<loc>'.url('/categories/clothing/shirts').'</loc>', false)
        ->assertDontSee('/categories/shirts<', false)
        ->assertDontSee('hidden', false);
});

test('the sitemap reads every category path in one query', function (): void {
    foreach (range(1, 5) as $i) {
        $root = nestedCategory('root-'.$i);
        foreach (range(1, 4) as $j) {
            nestedCategory('child-'.$i.'-'.$j, $root);
        }
    }

    $categoryQueries = 0;
    DB::listen(function ($query) use (&$categoryQueries): void {
        if (preg_match('/from ["`]categor/', $query->sql) === 1) {
            $categoryQueries++;
        }
    });
    $this->get('/sitemap.xml')->assertOk()->assertSee(url('/categories/root-5/child-5-4'), false);

    expect($categoryQueries)->toBe(1);
});
