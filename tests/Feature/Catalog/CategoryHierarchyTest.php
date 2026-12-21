<?php

declare(strict_types=1);

use App\Agovena\Imports\Platform\SourceReferences;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\Writers\CategoryWriter;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Livewire\Admin\Categories\Index as CategoriesIndex;
use App\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * One parent rule for Admin, the API and the importers: no category under itself or one of its
 * own subcategories, and one subcategory level at most (Category::MAX_DEPTH). Older, deeper
 * data keeps working and stays editable as long as its parent does not change.
 */

test('the Admin form saves renames and moves through the model, so old paths redirect', function (): void {
    $clothing = nestedCategory('clothing');
    $sale = nestedCategory('sale');
    $shirts = nestedCategory('shirts', $clothing);
    $staff = $this->createStaff([], ['categories.view', 'categories.update']);

    Livewire::actingAs($staff)->test(CategoriesIndex::class)
        ->call('edit', $shirts->id)
        ->assertSeeHtml('href="'.url('/categories/clothing/shirts').'"')
        ->set('slug', 'Linen Tops')
        ->set('parent_id', $sale->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($shirts->refresh()->slug)->toBe('linen-tops')
        ->and($shirts->path)->toBe('sale/linen-tops');
    $this->get('/categories/clothing/shirts')->assertStatus(301)->assertRedirect(url('/categories/sale/linen-tops'));
});

test('Admin refuses cycles and nesting deeper than one subcategory level', function (): void {
    $clothing = nestedCategory('clothing');
    $shirts = nestedCategory('shirts', $clothing);
    $sale = nestedCategory('sale');
    $staff = $this->createStaff([], ['categories.view', 'categories.create', 'categories.update']);

    // Under its own subcategory: a cycle.
    Livewire::actingAs($staff)->test(CategoriesIndex::class)
        ->call('edit', $clothing->id)
        ->set('parent_id', $shirts->id)
        ->call('save')
        ->assertHasErrors(['parent_id'])
        ->assertSee(__('admin.categories.validation.cycle'));

    // Under itself.
    Livewire::actingAs($staff)->test(CategoriesIndex::class)
        ->call('edit', $clothing->id)
        ->set('parent_id', $clothing->id)
        ->call('save')
        ->assertHasErrors(['parent_id']);

    // A new category under a subcategory: a third level.
    Livewire::actingAs($staff)->test(CategoriesIndex::class)
        ->call('create')
        ->set('name', 'Linen')
        ->set('parent_id', $shirts->id)
        ->call('save')
        ->assertHasErrors(['parent_id'])
        ->assertSee(__('admin.categories.validation.one_level'));

    // A category that has subcategories cannot become a subcategory itself.
    Livewire::actingAs($staff)->test(CategoriesIndex::class)
        ->call('edit', $clothing->id)
        ->assertViewHas('parentOptions', [])
        ->set('parent_id', $sale->id)
        ->call('save')
        ->assertHasErrors(['parent_id']);

    expect($clothing->refresh()->parent_id)->toBeNull()
        ->and(Category::query()->where('slug', 'linen')->exists())->toBeFalse();

    // The parent list only offers categories that leave room for one more level.
    Livewire::actingAs($staff)->test(CategoriesIndex::class)
        ->call('create')
        ->assertViewHas('parentOptions', [
            ['id' => $clothing->id, 'label' => 'Clothing'],
            ['id' => $sale->id, 'label' => 'Sale'],
        ]);
});

test('older data deeper than the limit keeps working and stays editable', function (): void {
    // Imports before v0.1.1 could nest deeper than Admin allows.
    $now = now();
    $a = DB::table('categories')->insertGetId(['name' => 'A', 'slug' => 'a', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
    $b = DB::table('categories')->insertGetId(['name' => 'B', 'slug' => 'b', 'parent_id' => $a, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
    $c = DB::table('categories')->insertGetId(['name' => 'C', 'slug' => 'c', 'parent_id' => $b, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);

    // Without a stored path (a raw insert) the path is worked out from the chain.
    $this->get('/categories/c')->assertStatus(301)->assertRedirect(url('/categories/a/b/c'));
    $this->get('/categories/a/b/c')->assertOk()
        ->assertSeeHtml('href="'.url('/categories/a/b').'"')
        ->assertSeeHtml('href="'.url('/categories/a').'"');

    $staff = $this->createStaff([], ['categories.view', 'categories.update']);
    Livewire::actingAs($staff)->test(CategoriesIndex::class)
        ->call('edit', $c)
        ->set('name', 'C renamed')
        ->call('save')
        ->assertHasNoErrors();
    expect(Category::query()->find($c)?->path)->toBe('a/b/c');
});

test('an import deeper than the limit places the category under the nearest category that fits', function (): void {
    $references = new SourceReferences('test');
    $context = new WriteContext('test', [], 'EUR', $references, CarbonImmutable::now(), false);
    $writer = new CategoryWriter;

    $write = function (string $id, string $name, ?string $parent) use ($writer, $context, $references): array {
        $written = $writer->write(new SourceRecord('category', $id, $name, ['name' => $name, 'parent' => $parent]), $context);
        $references->remember('category', $id, Category::class, $written->modelId);

        return [Category::query()->findOrFail($written->modelId), $written->warnings];
    };

    [$root] = $write('1', 'Hosting', null);
    [$child, $childWarnings] = $write('2', 'Games', '1');
    [$grandchild, $grandchildWarnings] = $write('3', 'Minecraft', '2');

    expect($childWarnings)->toBe([])
        ->and($child->parent_id)->toBe($root->id)
        ->and($child->path)->toBe('hosting/games')
        ->and($grandchildWarnings)->toBe(['category_too_deep'])
        ->and($grandchild->parent_id)->toBe($root->id)
        ->and($grandchild->path)->toBe('hosting/minecraft');
});
