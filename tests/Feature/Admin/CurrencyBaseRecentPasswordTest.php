<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Admin\Currencies\Index;
use App\Models\Currency;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('setting the base currency asks for the password and keeps the base without it', function (): void {
    $usd = Currency::query()->where('code', 'USD')->firstOrFail();
    $base = app(SettingsRepository::class)->get('general', 'base_currency', 'EUR');

    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('setAsBase', $usd->id)
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', 'setAsBase')
        ->assertSee(__('admin.security.confirm_password_title'));

    expect(app(SettingsRepository::class)->get('general', 'base_currency', 'EUR'))->toBe($base);
});

test('confirming the password resumes setting the base currency', function (): void {
    $usd = Currency::query()->where('code', 'USD')->firstOrFail();

    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->call('setAsBase', $usd->id)
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false);

    expect(app(SettingsRepository::class)->get('general', 'base_currency'))->toBe('USD');
});

test('staff without settings.update cannot reach the base currency password prompt', function (): void {
    $usd = Currency::query()->where('code', 'USD')->firstOrFail();

    Livewire::actingAs($this->createStaff([], ['currencies.view', 'currencies.update']))
        ->test(Index::class)
        ->call('setAsBase', $usd->id)
        ->assertForbidden();
});
