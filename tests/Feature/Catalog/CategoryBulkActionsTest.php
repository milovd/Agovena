<?php

declare(strict_types=1);

use App\Agovena\Catalog\DeleteSelectedCategories;
use App\Agovena\Catalog\SetSelectedCategoryStatus;
use App\Livewire\Admin\Categories\Index;
use App\Models\Category;
use App\Models\Product;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

it('offers bulk selection with an overflow menu only to staff who may change categories', function (): void {
    $category = Category::factory()->create(['name' => 'Bulk target']);

    $manager = $this->createStaff([], ['categories.view', 'categories.update', 'categories.delete']);
    $html = Livewire::actingAs($manager)->test(Index::class)
        ->assertSee('data-bulk-model="selectedCategoryIds"', false)
        ->assertSee('aria-label="'.__('admin.categories.bulk_select_row', ['name' => $category->name]).'"', false)
        ->assertSee('aria-controls="category-bulk-actions"', false)
        ->assertSee('wire:click="bulkSetActive(true)"', false)
        ->assertSee('wire:click="bulkSetActive(false)"', false)
        ->assertSee('wire:click="bulkDeleteCategories"', false)
        ->assertSee('wire:confirm="'.e(__('admin.categories.bulk_confirm_delete')).'"', false)
        ->html();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $menus = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " ag-bulk-selection__actions ")]');
    expect($menus->length)->toBeGreaterThan(0)
        ->and($xpath->query('//button[@aria-controls="category-bulk-actions" and @aria-label="'.__('common.actions').'"]'))->toHaveCount(1);
    foreach ($menus as $menu) {
        expect($menu->getAttribute('class'))->toContain('ag-menu')
            ->and($xpath->query('.//button[contains(@class, "ag-icon-btn--danger")]', $menu))->toHaveCount(0);
    }

    Livewire::actingAs($this->createStaff([], ['categories.view', 'categories.update']))->test(Index::class)
        ->assertSee('data-bulk-model="selectedCategoryIds"', false)
        ->assertSee('wire:click="bulkSetActive(true)"', false)
        ->assertDontSee('bulkDeleteCategories', false);

    Livewire::actingAs($this->createStaff([], ['categories.view']))->test(Index::class)
        ->assertDontSee('selectedCategoryIds', false)
        ->assertDontSee('category-bulk-actions', false);
});

it('activates and deactivates the selected categories on the current page', function (): void {
    $staff = $this->createStaff([], ['categories.view', 'categories.update']);
    $active = Category::factory()->create(['name' => 'Alpha', 'is_active' => true]);
    $inactive = Category::factory()->create(['name' => 'Beta', 'is_active' => false]);
    $untouched = Category::factory()->create(['name' => 'Gamma', 'is_active' => false]);

    Livewire::actingAs($staff)->test(Index::class)
        ->set('selectedCategoryIds', array_map('strval', [$active->id, $inactive->id, 999999]))
        ->call('bulkSetActive', false)
        ->assertHasNoErrors()
        ->assertSet('selectedCategoryIds', [])
        ->assertSet('bulkResult', ['updated' => 1, 'unchanged' => 1, 'skipped' => 1, 'failed' => 0])
        ->assertSee(__('admin.categories.bulk_result', ['updated' => 1, 'unchanged' => 1, 'skipped' => 1, 'failed' => 0]));

    expect($active->fresh()->is_active)->toBeFalse()
        ->and($inactive->fresh()->is_active)->toBeFalse()
        ->and($untouched->fresh()->is_active)->toBeFalse();

    Livewire::actingAs($staff)->test(Index::class)
        ->set('selectedCategoryIds', [(string) $active->id])
        ->call('bulkSetActive', true)
        ->assertSet('bulkResult', ['updated' => 1, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0]);

    expect($active->fresh()->is_active)->toBeTrue();
});

it('deletes selected categories and keeps categories that still have products or subcategories', function (): void {
    $staff = $this->createStaff([], ['categories.view', 'categories.update', 'categories.delete']);
    $free = Category::factory()->create(['name' => 'Free']);
    $withProduct = Category::factory()->create(['name' => 'With product']);
    Product::factory()->create(['category_id' => $withProduct->id]);
    $parent = Category::factory()->create(['name' => 'Parent']);
    $child = Category::factory()->create(['name' => 'Child', 'parent_id' => $parent->id]);

    Livewire::actingAs($staff)->test(Index::class)
        ->set('selectedCategoryIds', array_map('strval', [$free->id, $withProduct->id, $parent->id, 999999]))
        ->call('bulkDeleteCategories')
        ->assertHasNoErrors()
        ->assertSet('selectedCategoryIds', [])
        ->assertSet('bulkDeleteResult', ['deleted' => 1, 'in_use' => 2, 'skipped' => 1, 'failed' => 0])
        ->assertSee(__('admin.categories.bulk_delete_result', ['deleted' => 1, 'in_use' => 2, 'skipped' => 1, 'failed' => 0]));

    expect($free->fresh())->toBeNull()
        ->and($withProduct->fresh())->not->toBeNull()
        ->and($parent->fresh())->not->toBeNull()
        ->and($child->fresh())->not->toBeNull();
});

it('refuses bulk category actions without permission, without a selection and above the limit', function (): void {
    $category = Category::factory()->create();

    Livewire::actingAs($this->createStaff([], ['categories.view', 'categories.update']))->test(Index::class)
        ->set('selectedCategoryIds', [(string) $category->id])
        ->call('bulkDeleteCategories')
        ->assertForbidden();

    Livewire::actingAs($this->createStaff([], ['categories.view', 'categories.delete']))->test(Index::class)
        ->set('selectedCategoryIds', [(string) $category->id])
        ->call('bulkSetActive', false)
        ->assertForbidden();

    $manager = $this->createStaff([], ['categories.view', 'categories.update', 'categories.delete']);
    Livewire::actingAs($manager)->test(Index::class)
        ->call('bulkDeleteCategories')
        ->assertHasErrors(['selectedCategoryIds']);
    Livewire::actingAs($manager)->test(Index::class)
        ->set('selectedCategoryIds', array_fill(0, 501, (string) $category->id))
        ->call('bulkSetActive', false)
        ->assertHasErrors(['selectedCategoryIds']);

    expect($category->fresh())->not->toBeNull()
        ->and($category->fresh()->is_active)->toBeTrue();
});

it('clears the selection when the search or page changes', function (): void {
    $staff = $this->createStaff([], ['categories.view', 'categories.update']);
    $category = Category::factory()->create();

    Livewire::actingAs($staff)->test(Index::class)
        ->set('selectedCategoryIds', [(string) $category->id])
        ->set('search', 'x')
        ->assertSet('selectedCategoryIds', []);
});

it('re-checks permissions per category inside the domain actions', function (): void {
    $category = Category::factory()->create(['is_active' => true]);
    $this->actingAs($this->createStaff([], ['categories.view']));

    expect(app(DeleteSelectedCategories::class)->handle([$category->id]))->toBe(['deleted' => 0, 'in_use' => 0, 'skipped' => 1, 'failed' => 0])
        ->and(app(SetSelectedCategoryStatus::class)->handle([$category->id], false))->toBe(['updated' => 0, 'unchanged' => 0, 'skipped' => 1, 'failed' => 0])
        ->and($category->fresh()->is_active)->toBeTrue();
});
