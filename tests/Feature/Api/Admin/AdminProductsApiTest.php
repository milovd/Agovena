<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

test('management api requires both a token ability and the matching staff permission', function () {
    $staff = $this->createStaff([], ['products.view']);
    Product::factory()->active()->create(['name' => 'Managed lamp']);

    // Ability present and permission present: allowed.
    $full = $staff->createToken('Catalog sync', ['products.view'])->plainTextToken;
    $this->asToken($full)->getJson('/api/v1/admin/products')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Managed lamp');

    // Ability missing on the token: 403 insufficient_scope.
    $scoped = $staff->createToken('Account only', ['account.read'])->plainTextToken;
    $this->asToken($scoped)->getJson('/api/v1/admin/products')
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_scope')
        ->assertJsonPath('errors.required_ability.0', 'products.view');

    // Ability present but the staff user lacks the permission: 403 insufficient_permission.
    $overreach = $staff->createToken('Orders', ['orders.view'])->plainTextToken;
    $this->asToken($overreach)->getJson('/api/v1/admin/orders')
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_permission')
        ->assertJsonPath('errors.required_permission.0', 'orders.view');

    // Wildcard token is still bounded by the user's permissions.
    $wildcard = $staff->createToken('Everything', ['*'])->plainTextToken;
    $this->asToken($wildcard)->getJson('/api/v1/admin/products')->assertOk();
    $this->asToken($wildcard)->getJson('/api/v1/admin/orders')
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_permission');
});

test('customers cannot reach the management api even with a wildcard token', function () {
    $customer = Customer::factory()->create();
    $token = $customer->user->createToken('Customer wildcard', ['*'])->plainTextToken;

    $this->asToken($token)->getJson('/api/v1/admin/products')
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_permission');

    $this->asToken(null)->getJson('/api/v1/admin/products')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'unauthenticated');
});

test('management product list supports search, filters, sorting and pagination', function () {
    $staff = $this->createStaff([], ['products.view']);
    $category = Category::factory()->create();
    Product::factory()->active()->create(['name' => 'Alpha lamp', 'sku' => 'ALPHA-1', 'price_amount' => 500, 'category_id' => $category->id]);
    Product::factory()->active()->create(['name' => 'Beta chair', 'sku' => 'BETA-1', 'price_amount' => 1500]);
    Product::factory()->draft()->create(['name' => 'Gamma draft', 'sku' => 'GAMMA-1', 'price_amount' => 1000]);
    $token = $staff->createToken('Catalog', ['products.view'])->plainTextToken;

    $this->asToken($token)->getJson('/api/v1/admin/products?q=lamp')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sku', 'ALPHA-1');

    $this->asToken($token)->getJson('/api/v1/admin/products?status=draft')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Gamma draft');

    $this->asToken($token)->getJson('/api/v1/admin/products?category_id='.$category->id)
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $sorted = $this->asToken($token)->getJson('/api/v1/admin/products?sort=-price_amount')->assertOk()->json('data');
    expect(array_column($sorted, 'sku'))->toBe(['BETA-1', 'GAMMA-1', 'ALPHA-1']);

    $this->asToken($token)->getJson('/api/v1/admin/products?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 3)
        ->assertJsonStructure(['data', 'links', 'meta']);

    $this->asToken($token)->getJson('/api/v1/admin/products?sort=password')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_error');

    $this->asToken($token)->getJson('/api/v1/admin/products?per_page=500')
        ->assertUnprocessable();

    $this->asToken($token)->getJson('/api/v1/admin/products/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'not_found');
});

test('management api creates, updates, publishes and deletes a product through the domain actions', function () {
    $staff = $this->createStaff([], ['products.view', 'products.create', 'products.update', 'products.delete']);
    $token = $staff->createToken('Catalog', ['products.view', 'products.create', 'products.update', 'products.delete'])->plainTextToken;
    $category = Category::factory()->create();

    $this->asToken($token)->postJson('/api/v1/admin/products', [
        'name' => 'API lamp',
        'status' => 'draft',
        'price_amount' => -5,
        'currency' => 'EUR',
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'validation_error')
        ->assertJsonValidationErrors(['price_amount']);

    $created = $this->asToken($token)->postJson('/api/v1/admin/products', [
        'name' => 'API lamp',
        'sku' => 'API-LAMP',
        'status' => 'draft',
        'price_amount' => 2500,
        'currency' => 'eur',
        'category_id' => $category->id,
        'specifications' => [['label' => 'Colour', 'value' => 'Brass']],
        'currency_prices' => ['USD' => 2900],
    ])->assertCreated()->json('data');

    expect($created['slug'])->toBe('api-lamp')
        ->and($created['status'])->toBe('draft')
        ->and($created['price']['amount'])->toBe(2500)
        ->and($created['price']['currency'])->toBe('EUR')
        ->and($created['category']['id'])->toBe($category->id)
        ->and($created['currency_prices'])->toBe([['currency' => 'USD', 'amount' => 2900]]);

    $product = Product::query()->findOrFail($created['id']);
    expect(AuditLog::query()->where('action', 'product.created')->exists())->toBeTrue();

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id, [
        'name' => 'API lamp XL',
        'price_amount' => 2600,
    ])->assertOk()
        ->assertJsonPath('data.name', 'API lamp XL')
        ->assertJsonPath('data.price.amount', 2600)
        ->assertJsonPath('data.sku', 'API-LAMP');

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/status', ['status' => 'active'])
        ->assertOk()
        ->assertJsonPath('data.status', 'active');
    expect(AuditLog::query()->where('action', 'product.status_changed')->exists())->toBeTrue();

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/status', ['status' => 'archived'])
        ->assertUnprocessable();

    $this->asToken($token)->deleteJson('/api/v1/admin/products/'.$product->id)
        ->assertOk()
        ->assertJsonPath('ok', true);
    expect(Product::query()->whereKey($product->id)->exists())->toBeFalse();
});

test('management product writes need the write permissions, not only products.view', function () {
    $staff = $this->createStaff([], ['products.view']);
    $token = $staff->createToken('Read only', ['*'])->plainTextToken;
    $product = Product::factory()->active()->create();

    $this->asToken($token)->postJson('/api/v1/admin/products', ['name' => 'x', 'status' => 'draft', 'price_amount' => 1, 'currency' => 'EUR'])
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_permission');
    $this->asToken($token)->deleteJson('/api/v1/admin/products/'.$product->id)
        ->assertForbidden();
    expect(Product::query()->whereKey($product->id)->exists())->toBeTrue();
});
