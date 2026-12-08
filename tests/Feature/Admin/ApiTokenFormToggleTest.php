<?php

declare(strict_types=1);

use App\Livewire\Admin\System\ApiTokens;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;
use Tests\Support\FormToggleHtml;

uses(CreatesStaff::class);

test('the api token header button toggles the form and the footer holds the only cancel', function (): void {
    $manager = $this->createStaff();

    $component = Livewire::actingAs($manager)->test(ApiTokens::class);
    expect(FormToggleHtml::header($component->html()))->toContain('wire:click="toggleTokenForm"')->toContain('aria-expanded="false"');

    $open = $component->call('toggleTokenForm')->assertSet('showTokenForm', true)->html();
    expect(FormToggleHtml::header($open))->toContain('wire:click="toggleTokenForm"')->toContain('aria-expanded="true"')
        ->not->toContain('Cancel editing')
        ->not->toContain(__('common.cancel'))
        ->and(substr_count($open, 'wire:click="cancelTokenForm"'))->toBe(1);

    $component->call('toggleTokenForm')->assertSet('showTokenForm', false);
});

test('the api token list is a list section with the toolbar inside and no second frame', function (): void {
    $manager = $this->createStaff();
    $manager->createToken('Section probe', ['*']);

    $html = Livewire::actingAs($manager)->test(ApiTokens::class)->html();

    expect($html)->toMatch('/<section class="ag-list-section[^"]*"[^>]*>.*?class="ag-toolbar.*?<table/s')
        ->and($html)->not->toContain('ag-section ag-api-token-list');
});

test('clear all in the token picker is a real button', function (): void {
    $manager = $this->createStaff();

    $html = Livewire::actingAs($manager)->test(ApiTokens::class)->call('create')->html();

    expect($html)->toMatch('/<button[^>]*class="ag-btn ag-btn--secondary ag-btn--sm"[^>]*wire:click="clearAccess"/s');
});
