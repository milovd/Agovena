<?php

declare(strict_types=1);

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Settings\SettingsRepository;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\TaxRate;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

test('management api lists settings groups and reads a group without secrets', function () {
    $staff = $this->createStaff([], ['settings.view']);
    $token = $staff->createToken('Settings', ['settings.view'])->plainTextToken;

    $groups = $this->asToken($token)->getJson('/api/v1/admin/settings/groups')
        ->assertOk()
        ->json('data');
    expect(array_column($groups, 'id'))->toContain('general', 'mail', 'store');

    $this->asToken($token)->getJson('/api/v1/admin/settings/groups/general')
        ->assertOk()
        ->assertJsonPath('data.id', 'general')
        ->assertJsonStructure(['data' => ['id', 'label', 'fields' => [['key', 'type', 'value', 'writable']]]]);

    $secretKeys = collect(app(AdminRegistrar::class)->settingsFieldsFor('store'))
        ->filter(fn ($field): bool => $field->type === 'password')
        ->pluck('key')
        ->all();
    expect($secretKeys)->not->toBeEmpty();
    $storeKeys = array_column($this->asToken($token)->getJson('/api/v1/admin/settings/groups/store')->assertOk()->json('data.fields'), 'key');
    expect(array_intersect($secretKeys, $storeKeys))->toBe([])
        ->and($storeKeys)->not->toBeEmpty();

    $this->asToken($token)->getJson('/api/v1/admin/settings/groups/does-not-exist')->assertNotFound();
});

test('management api writes settings with the Admin field rules', function () {
    $staff = $this->createStaff([], ['settings.view', 'settings.update']);
    $token = $staff->createToken('Settings', ['settings.update'])->plainTextToken;
    $secretKey = collect(app(AdminRegistrar::class)->settingsFieldsFor('store'))
        ->first(fn ($field): bool => $field->type === 'password')->key;

    $this->asToken($token)->patchJson('/api/v1/admin/settings/groups/general', ['site_name' => 'Lamp Shop', 'timezone' => 'Europe/Brussels'])
        ->assertOk()
        ->assertJsonFragment(['key' => 'site_name', 'value' => 'Lamp Shop']);
    expect(app(SettingsRepository::class)->get('general', 'site_name'))->toBe('Lamp Shop')
        ->and(AuditLog::query()->where('action', 'settings.updated')->exists())->toBeTrue();

    $this->asToken($token)->patchJson('/api/v1/admin/settings/groups/general', ['timezone' => 'Mars/Olympus', 'unknown_key' => 'x'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['timezone', 'unknown_key']);

    $this->asToken($token)->patchJson('/api/v1/admin/settings/groups/store', [$secretKey => 'hunter2'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$secretKey]);

    $this->asToken($token)->patchJson('/api/v1/admin/settings/groups/general', [])
        ->assertUnprocessable();
});

test('management api manages currencies like the Admin currency screen', function () {
    $staff = $this->createStaff([], ['currencies.view', 'currencies.create', 'currencies.update']);
    $token = $staff->createToken('Currencies', ['currencies.view', 'currencies.create', 'currencies.update'])->plainTextToken;

    $created = $this->asToken($token)->postJson('/api/v1/admin/currencies', [
        'code' => 'chf',
        'name' => 'Swiss franc',
        'prefix' => 'CHF ',
        'precision' => 2,
        'exchange_rate' => '1.0850',
    ])->assertCreated()
        ->assertJsonPath('data.code', 'CHF')
        ->assertJsonPath('data.exchange_rate', '1.08500000')
        ->assertJsonPath('data.is_active', true)
        ->json('data');

    $this->asToken($token)->postJson('/api/v1/admin/currencies', ['code' => 'CHF', 'name' => 'Duplicate', 'precision' => 2, 'exchange_rate' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);

    $this->asToken($token)->patchJson('/api/v1/admin/currencies/'.$created['id'], ['is_active' => false, 'exchange_rate' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['exchange_rate']);

    $this->asToken($token)->patchJson('/api/v1/admin/currencies/'.$created['id'], ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    $inactive = array_column($this->asToken($token)->getJson('/api/v1/admin/currencies?is_active=0')->assertOk()->json('data'), 'code');
    expect($inactive)->toContain('CHF');
    $this->asToken($token)->getJson('/api/v1/admin/currencies/'.$created['id'])->assertOk()->assertJsonPath('data.name', 'Swiss franc');
    expect(Currency::query()->where('code', 'CHF')->value('is_active'))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'currency.created')->exists())->toBeTrue();
});

test('management api manages tax rates like the Admin tax screen', function () {
    $staff = $this->createStaff([], ['taxes.view', 'taxes.manage']);
    $token = $staff->createToken('Taxes', ['taxes.view', 'taxes.manage'])->plainTextToken;

    $rate = $this->asToken($token)->postJson('/api/v1/admin/tax-rates', [
        'name' => 'Belgian VAT',
        'rate_bps' => 2100,
        'country' => 'be',
        'applies_to_shipping' => true,
    ])->assertCreated()
        ->assertJsonPath('data.country', 'BE')
        ->assertJsonPath('data.rate_bps', 2100)
        ->assertJsonPath('data.is_active', true)
        ->json('data');

    $this->asToken($token)->postJson('/api/v1/admin/tax-rates', ['name' => 'Again', 'rate_bps' => 600, 'country' => 'BE'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['country']);

    $this->asToken($token)->postJson('/api/v1/admin/tax-rates', ['name' => 'No country', 'rate_bps' => 0, 'is_disabled' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['country']);

    $this->asToken($token)->patchJson('/api/v1/admin/tax-rates/'.$rate['id'], ['is_disabled' => true])
        ->assertOk()
        ->assertJsonPath('data.is_disabled', true)
        ->assertJsonPath('data.rate_bps', 0);

    $this->asToken($token)->getJson('/api/v1/admin/tax-rates')->assertOk()->assertJsonCount(1, 'data');
    $this->asToken($token)->getJson('/api/v1/admin/tax-rates/'.$rate['id'])->assertOk()->assertJsonPath('data.name', 'Belgian VAT');

    $this->asToken($token)->deleteJson('/api/v1/admin/tax-rates/'.$rate['id'])->assertOk()->assertJsonPath('ok', true);
    expect(TaxRate::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'tax_rate.deleted')->exists())->toBeTrue();
});
