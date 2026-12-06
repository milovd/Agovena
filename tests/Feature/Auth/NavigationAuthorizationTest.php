<?php

declare(strict_types=1);

use App\Livewire\Admin\Content\MenuEditor;
use App\Models\Menu;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

it('does not initialize navigation menus for staff without navigation access', function () {
    $staff = $this->createStaff(permissions: ['admin.access', 'theme.view', 'theme.manage']);

    // The old page now redirects into the customizer, which only mounts the menu editors for navigation staff.
    $this->actingAs($staff)
        ->get(route('admin.appearance.navigation'))
        ->assertRedirect(route('admin.appearance.customize', ['tab' => 'header']));

    $this->actingAs($staff)
        ->get(route('admin.appearance.customize', ['tab' => 'header']))
        ->assertOk()
        ->assertDontSee('data-menu=', false);

    expect(Menu::query()->count())->toBe(0);
});

it('forbids the menu editor itself for staff without navigation access', function () {
    $staff = $this->createStaff(permissions: ['admin.access']);

    Livewire::actingAs($staff)->test(MenuEditor::class, ['handle' => 'header'])->assertForbidden();

    expect(Menu::query()->count())->toBe(0);
});
