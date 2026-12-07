<?php

declare(strict_types=1);

use App\Agovena\Storefront\StorefrontPreferences;
use App\Models\Customer;

$dutch = [StorefrontPreferences::SESSION_LOCALE => 'nl'];

dataset('missing account paths', [
    'unknown account page' => ['/account/nope'],
    'missing order' => ['/account/orders/999999'],
    'missing ticket' => ['/account/tickets/999999'],
    'outside the account' => ['/does-not-exist'],
]);

dataset('missing public paths', [
    'unknown account page' => ['/account/nope'],
    'deep unknown path' => ['/products/nope/deeper'],
    'outside the account' => ['/does-not-exist'],
]);

test('a signed in customer sees the 404 page in the chosen language under the account', function (string $path) use ($dutch) {
    $customer = Customer::factory()->create();

    $this->actingAs($customer->user)
        ->withSession($dutch)
        ->get($path)
        ->assertNotFound()
        ->assertSee('<html lang="nl"', false)
        ->assertSee(trans('errors.404.heading', [], 'nl'), false);
})->with('missing account paths');

test('a guest sees the 404 page in the chosen language under the account', function (string $path) use ($dutch) {
    $this->withSession($dutch)
        ->get($path)
        ->assertNotFound()
        ->assertSee('<html lang="nl"', false)
        ->assertSee(trans('errors.404.heading', [], 'nl'), false);
})->with('missing public paths');

test('unknown api paths stay json and do not start a web session', function () {
    $response = $this->getJson('/api/v1/nope-nope')->assertNotFound()->assertJsonPath('code', 'not_found');

    expect($response->headers->getCookies())->toBe([]);
});

test('a path that only exists for another method still answers 405 in the chosen language', function () use ($dutch) {
    $this->withSession($dutch)
        ->get('/account/logout')
        ->assertStatus(405)
        ->assertSee('<html lang="nl"', false);
});
