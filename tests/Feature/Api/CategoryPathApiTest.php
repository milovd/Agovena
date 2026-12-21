<?php

declare(strict_types=1);

use App\Models\Product;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

/*
 * Categories in the API carry their storefront path next to the existing fields; the slug
 * stays the identifier, so nothing that clients read today changes.
 */

test('the API adds a path to categories without changing the existing fields', function (): void {
    $clothing = nestedCategory('clothing');
    $shirts = nestedCategory('shirts', $clothing);
    Product::factory()->active()->create(['slug' => 'linen-shirt', 'category_id' => $shirts->id]);

    $this->getJson('/api/v1/categories')->assertOk()
        ->assertJsonPath('data.0.slug', 'clothing')
        ->assertJsonPath('data.0.path', 'clothing')
        ->assertJsonPath('data.0.children.0.slug', 'shirts')
        ->assertJsonPath('data.0.children.0.path', 'clothing/shirts');

    $this->getJson('/api/v1/categories/shirts')->assertOk()
        ->assertJsonPath('data.category.slug', 'shirts')
        ->assertJsonPath('data.category.path', 'clothing/shirts');

    $this->getJson('/api/v1/products/linen-shirt')->assertOk()
        ->assertJsonPath('data.category.slug', 'shirts')
        ->assertJsonPath('data.category.path', 'clothing/shirts');

    $staff = $this->createStaff([], ['categories.view', 'categories.create', 'categories.update']);
    $token = $staff->createToken('Catalog', ['*'])->plainTextToken;

    $this->asToken($token)->getJson('/api/v1/admin/categories/'.$shirts->id)->assertOk()
        ->assertJsonPath('data.slug', 'shirts')
        ->assertJsonPath('data.parent_id', $clothing->id)
        ->assertJsonPath('data.path', 'clothing/shirts');

    // A move through the API keeps the old storefront path as a 301.
    $sale = $this->asToken($token)->postJson('/api/v1/admin/categories', ['name' => 'Sale'])->assertCreated()->json('data');
    $this->asToken($token)->patchJson('/api/v1/admin/categories/'.$shirts->id, ['parent_id' => $sale['id']])->assertOk()
        ->assertJsonPath('data.path', 'sale/shirts');
    $this->asToken(null)->get('/categories/clothing/shirts')->assertStatus(301)->assertRedirect(url('/categories/sale/shirts'));

    // The API refuses cycles and a third level like Admin.
    $this->asToken($token)->patchJson('/api/v1/admin/categories/'.$sale['id'], ['parent_id' => $shirts->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['parent_id' => __('admin.categories.validation.cycle')]);
    $this->asToken($token)->postJson('/api/v1/admin/categories', ['name' => 'Linen', 'parent_id' => $shirts->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['parent_id' => __('admin.categories.validation.one_level')]);
    $this->asToken($token)->patchJson('/api/v1/admin/categories/'.$clothing->id, ['parent_id' => $sale['id']])
        ->assertOk()->assertJsonPath('data.path', 'sale/clothing');
});

test('the API checks a slug in the form it is stored in', function (): void {
    $staff = $this->createStaff([], ['categories.view', 'categories.create']);
    $token = $staff->createToken('Catalog', ['*'])->plainTextToken;
    $this->asToken($token)->postJson('/api/v1/admin/categories', ['name' => 'Lighting'])->assertCreated();

    // `Lighting` is stored as `lighting`, which is taken: a validation error, not a database error.
    $this->asToken($token)->postJson('/api/v1/admin/categories', ['name' => 'Other', 'slug' => 'Lighting'])
        ->assertUnprocessable()->assertJsonValidationErrors(['slug']);
    $this->asToken($token)->postJson('/api/v1/admin/categories', ['name' => 'Desk lamps', 'slug' => 'Desk Lamps'])
        ->assertCreated()->assertJsonPath('data.slug', 'desk-lamps')->assertJsonPath('data.path', 'desk-lamps');
});
