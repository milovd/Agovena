<?php

declare(strict_types=1);

use App\Livewire\Admin\Settings\EditGroup;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('the settings hub uses one name that follows the sidebar and a card title without the tab repeated as settings', function (string $locale): void {
    $this->app->setLocale($locale);
    $staff = $this->createStaff();
    $store = __('admin.nav.store_settings');
    $branding = __('admin.settings.groups.branding');

    $html = $this->actingAs($staff)->get(route('admin.settings.index', ['tab' => 'branding']))->assertOk()->getContent();

    expect($html)->toMatch('/<h1[^>]*>\s*'.preg_quote(e($store), '/').'\s*<\/h1>/')
        ->toMatch('/<span aria-current="page">\s*'.preg_quote(e($store), '/').'\s*<\/span>/')
        ->toMatch('/<h2 id="settings-group-branding-heading" class="ag-card__title">\s*'.preg_quote(e($branding), '/').'\s*<\/h2>/');
})->with(['en', 'nl']);

test('the settings group deep link keeps opening the matching hub tab', function (): void {
    $staff = $this->createStaff();

    $this->actingAs($staff)->get('/admin/settings/mail')
        ->assertRedirect();

    Livewire::actingAs($staff)->test(EditGroup::class, ['group' => 'mail'])
        ->assertRedirect(route('admin.settings.index', ['tab' => 'mail']));

    $this->actingAs($staff)->followingRedirects()->get(route('admin.settings.edit', ['group' => 'branding']))
        ->assertOk()
        ->assertSee('id="settings-group-branding-heading"', false);

    $viewer = $this->createStaff([], ['settings.view', 'dashboard.view']);
    $this->actingAs($viewer)->get('/admin/settings/mail')->assertRedirect();
});
