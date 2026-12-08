<?php

declare(strict_types=1);

use App\Livewire\Admin\Currencies\Index as CurrenciesIndex;
use App\Models\Currency;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;
use Tests\Support\FormToggleHtml;

uses(CreatesStaff::class);

test('the currency header button toggles the form and the footer holds the only cancel', function (): void {
    $manager = $this->createStaff();

    $component = Livewire::actingAs($manager)->test(CurrenciesIndex::class);
    expect(FormToggleHtml::header($component->html()))->toContain('wire:click="toggleForm"')->toContain('aria-expanded="false"');

    $open = $component->call('toggleForm')->assertSet('showForm', true)->html();
    expect(FormToggleHtml::header($open))->toContain('wire:click="toggleForm"')->toContain('aria-expanded="true"')
        ->not->toContain(__('common.cancel'))
        ->and(substr_count($open, 'wire:click="cancel"'))->toBe(1)
        ->and(FormToggleHtml::footer($open))->toContain('wire:click="cancel"');

    $component->call('toggleForm')->assertSet('showForm', false);
});

test('creators without update rights can toggle the currency form but not forge an edit', function (): void {
    $creator = $this->createStaff(permissions: ['currencies.view', 'currencies.create']);

    $component = Livewire::actingAs($creator)->test(CurrenciesIndex::class);
    expect(FormToggleHtml::header($component->html()))->toContain('wire:click="toggleForm"');
    $component->call('toggleForm')->assertSet('showForm', true)->call('toggleForm')->assertSet('showForm', false);

    $viewer = $this->createStaff(permissions: ['currencies.view']);
    $viewerView = Livewire::actingAs($viewer)->test(CurrenciesIndex::class);
    expect($viewerView->html())->not->toContain('wire:click="toggleForm"');
    $viewerView->call('toggleForm')->assertForbidden();
});

test('the currency form explains symbol and suffix with visible help instead of faint placeholders', function (string $locale): void {
    app()->setLocale($locale);
    $manager = $this->createStaff();

    $html = Livewire::actingAs($manager)->test(CurrenciesIndex::class)->call('create')->html();

    expect($html)->not->toContain('placeholder="€"')
        ->not->toContain('placeholder=" kr"')
        ->toContain(e(__('admin.currencies.prefix_hint')))
        ->toContain(e(__('admin.currencies.suffix_hint')));
})->with(['en', 'nl']);

test('the currency list says what the star does and hides that note from viewers', function (string $locale): void {
    app()->setLocale($locale);
    $manager = $this->createStaff();
    $usd = Currency::query()->where('code', 'USD')->firstOrFail();

    $html = Livewire::actingAs($manager)->test(CurrenciesIndex::class)->html();
    expect($html)->toContain(__('admin.currencies.set_base_hint'))
        ->toContain('title="'.__('admin.currencies.set_base').': USD"')
        ->toContain('aria-label="'.__('admin.currencies.set_base').': USD"')
        ->toContain('wire:click="setAsBase('.$usd->id.')"');

    $viewer = $this->createStaff(permissions: ['currencies.view']);
    expect(Livewire::actingAs($viewer)->test(CurrenciesIndex::class)->html())->not->toContain(__('admin.currencies.set_base_hint'));
})->with(['en', 'nl']);
