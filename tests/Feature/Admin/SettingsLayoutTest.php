<?php

use App\Agovena\Admin\AdminRegistrar;
use App\Livewire\Admin\Settings\Hub;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('settings forms group registered fields in a shared responsive section without losing controls', function () {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(Hub::class)
        ->assertSee('class="ag-card ag-form ag-settings-form"', false)
        ->assertSee('aria-labelledby="settings-group-', false)
        ->assertSee('class="ag-card__header"', false)
        ->assertSee('class="ag-card__content"', false)
        ->assertSee('class="ag-settings-form__fields"', false)
        ->assertSee('class="ag-card__footer"', false)
        ->assertSee('wire:model="values.site_name"', false)
        ->assertSee('wire:model="values.base_currency"', false)
        ->assertSee('wire:submit="save"', false)
        ->set('tab', 'store')
        ->assertSee('class="ag-settings-form__fields"', false)
        ->assertSee('wire:model="values.customer_registration"', false)
        ->assertSee('wire:model="values.prices_include_tax"', false)
        ->assertSee('wire:submit="save"', false)
        ->set('tab', 'branding')
        ->assertSee('wire:model="uploads.logo_path"', false)
        ->assertSee('wire:model="uploads.favicon_path"', false);
});

test('settings forms fill the page width instead of a constrained column', function () {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(Hub::class)
        ->assertDontSee('ag-form--constrained', false)
        ->assertDontSee('ag-settings-form__header', false)
        ->assertDontSee('class="ag-form__actions"', false);
});

test('view-only settings show the same card with non-editable values', function () {
    $viewer = $this->createStaff([], ['settings.view', 'dashboard.view']);

    Livewire::actingAs($viewer)
        ->test(Hub::class)
        ->assertSee('class="ag-card ag-form ag-settings-form"', false)
        ->assertSee('aria-labelledby="settings-group-', false)
        ->assertSee('wire:model="values.site_name"', false)
        ->assertSee('readonly', false)
        ->assertSee(__('admin.settings.read_only'))
        ->assertDontSee('wire:submit="save"', false);
});

test('the base currency shows one short help line with a themed link to currencies', function (string $locale) {
    app()->setLocale($locale);
    $staff = $this->createStaff();

    $html = Livewire::actingAs($staff)->test(Hub::class)->html();

    expect(substr_count($html, 'href="'.route('admin.currencies.index').'"'))->toBe(1)
        ->and($html)->toContain('class="ag-settings-form__link" href="'.route('admin.currencies.index').'"')
        ->and($html)->not->toContain('lang/{code}')
        ->and($html)->not->toContain('config/agovena.php')
        ->and($html)->not->toContain('→');
})->with(['en', 'nl']);

test('core settings help stays short and free of developer paths', function (string $locale) {
    app()->setLocale($locale);

    $texts = array_merge(
        array_values(__('admin.settings.field_help')),
        array_values(__('admin.settings.group_help')),
        [__('admin.settings.locale_help'), __('admin.settings.image_hint'), __('admin.settings.currency_help')],
    );

    foreach ($texts as $text) {
        expect(mb_strlen($text))->toBeLessThanOrEqual(120, $text)
            ->and($text)->not->toContain('.env')
            ->and($text)->not->toContain('config/')
            ->and($text)->not->toContain('lang/')
            ->and($text)->not->toContain('GOOGLE_PLACES_API_KEY')
            ->and($text)->not->toContain('MAIL_FROM_ADDRESS');
    }
})->with(['en', 'nl']);

test('every core settings field help resolves to a translation', function (string $locale) {
    app()->setLocale($locale);
    $admin = app(AdminRegistrar::class);

    $fields = collect($admin->settingsGroups())
        ->flatMap(fn ($group) => $admin->settingsFieldsFor($group->id))
        ->filter(fn ($field) => is_string($field->help) && str_starts_with($field->help, 'admin.settings.'));

    expect($fields)->not->toBeEmpty();

    foreach ($fields as $field) {
        expect(__($field->help))->not->toBe($field->help);
    }
})->with(['en', 'nl']);

test('branding upload help never recommends the SVG format rejected by validation', function () {
    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        expect(__('admin.settings.image_hint'))->not->toContain('SVG');
        expect(__('admin.settings.field_help.logo_path'))->not->toContain('SVG');
    }
});
