<?php

declare(strict_types=1);

use App\Agovena\Api\OpenApiDocument;
use App\Livewire\Admin\Taxes\Index;
use App\Models\TaxRate;
use Livewire\Livewire;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

test('the Admin tax form accepts a rate of exactly 100 percent and rejects anything above it', function (): void {
    $manager = $this->createStaff();

    Livewire::actingAs($manager)->test(Index::class)
        ->call('create')
        ->set('name', 'Too high')
        ->set('rate_bps', 10001)
        ->call('save')
        ->assertHasErrors(['rate_bps']);

    expect(TaxRate::query()->where('name', 'Too high')->exists())->toBeFalse();

    Livewire::actingAs($manager)->test(Index::class)
        ->call('create')
        ->set('name', 'Full rate')
        ->set('rate_bps', 10000)
        ->call('save')
        ->assertHasNoErrors();

    expect(TaxRate::query()->where('name', 'Full rate')->value('rate_bps'))->toBe(10000);
});

test('the management API holds tax rates to the same 100 percent ceiling', function (): void {
    $staff = $this->createStaff([], ['taxes.view', 'taxes.manage']);
    $token = $staff->createToken('Taxes', ['taxes.view', 'taxes.manage'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/tax-rates', [
        'name' => 'Too high',
        'rate_bps' => 10001,
        'country' => 'NL',
    ])->assertUnprocessable()->assertJsonValidationErrors(['rate_bps']);

    $this->asToken($token)->postJson('/api/v1/admin/tax-rates', [
        'name' => 'Full rate',
        'rate_bps' => 10000,
        'country' => 'NL',
    ])->assertCreated()->assertJsonPath('data.rate_bps', 10000);

    $rate = TaxRate::query()->where('country', 'NL')->firstOrFail();
    $this->asToken($token)->patchJson('/api/v1/admin/tax-rates/'.$rate->id, ['rate_bps' => 100000])
        ->assertUnprocessable()->assertJsonValidationErrors(['rate_bps']);
    expect($rate->fresh()->rate_bps)->toBe(10000);
});

test('the OpenAPI contract documents the same 100 percent ceiling for tax rates', function (): void {
    $document = app(OpenApiDocument::class)->toArray();
    $found = [];
    $collect = function (array $node) use (&$collect, &$found): void {
        foreach ($node as $key => $value) {
            if ($key === 'rate_bps' && is_array($value) && array_key_exists('maximum', $value)) {
                $found[] = $value['maximum'];
            }
            if (is_array($value)) {
                $collect($value);
            }
        }
    };
    $collect($document);

    expect($found)->not->toBeEmpty()->and(array_unique($found))->toBe([10000]);
});
