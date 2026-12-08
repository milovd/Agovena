<?php

declare(strict_types=1);

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\PermissionGroups;
use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Livewire\Admin\Roles\Index as RolesIndex;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * @return array<string, list<string>> group key => abilities rendered inside that group
 */
function renderedRoleGroups(string $html): array
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    try {
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    $xpath = new DOMXPath($document);
    $groups = [];
    foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " ag-role-group ")]') as $fieldset) {
        $key = $fieldset->getAttribute('data-permission-group');
        $groups[$key] = [];
        foreach ($xpath->query('.//input[@type="checkbox"]', $fieldset) as $input) {
            $groups[$key][] = $input->getAttribute('value');
        }
    }

    return $groups;
}

test('every registered permission lands in exactly one permission group', function (): void {
    $permissions = app(AdminRegistrar::class)->permissions();
    $groups = app(PermissionGroups::class)->group($permissions);

    $grouped = collect($groups)->flatMap(fn (array $group): array => array_keys($group['permissions']))->all();

    expect($grouped)->toHaveCount(count($permissions))
        ->and(array_unique($grouped))->toHaveCount(count($permissions))
        ->and(array_diff(array_keys($permissions), $grouped))->toBe([]);
});

test('unknown prefixes from Modules fall into a trailing Other group', function (): void {
    $groups = app(PermissionGroups::class)->group([
        'orders.view' => 'admin.permissions.orders.view',
        'qa_widgets.view' => 'QA widgets',
        'qa_widgets.manage' => 'QA widgets manage',
        'products.view' => 'admin.permissions.products.view',
    ]);

    $keys = array_column($groups, 'key');
    expect(end($keys))->toBe('other')
        ->and(array_keys(end($groups)['permissions']))->toBe(['qa_widgets.view', 'qa_widgets.manage'])
        ->and(array_search('catalog', $keys, true))->toBeLessThan(array_search('sales', $keys, true))
        ->and(array_keys($groups[0]['permissions']))->toBe(['products.view']);
});

test('the group heading translations exist in every locale', function (): void {
    $keys = array_merge(array_keys(PermissionGroups::SECTIONS), [PermissionGroups::OTHER]);
    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        foreach ($keys as $key) {
            expect(__('admin.roles.groups.'.$key))->not->toBe('admin.roles.groups.'.$key);
        }
        foreach (['group_select', 'group_clear', 'group_count'] as $key) {
            expect(__('admin.roles.'.$key))->not->toBe('admin.roles.'.$key);
        }
    }
});

test('the role form renders every registered permission once inside a labelled group', function (): void {
    $owner = $this->createStaff();
    app(AdminRegistrar::class)->permission('qa_widgets.view', 'QA widgets view');
    $registered = array_keys(app(AdminRegistrar::class)->permissions());

    $html = Livewire::actingAs($owner)->test(RolesIndex::class)->call('create')->html();
    $groups = renderedRoleGroups($html);
    $rendered = array_merge(...array_values($groups));

    expect($rendered)->toHaveCount(count($registered))
        ->and(array_diff($registered, $rendered))->toBe([])
        ->and(count($groups))->toBeGreaterThan(5)
        ->and($groups['other'])->toBe(['qa_widgets.view'])
        ->and($groups['catalog'])->toContain('products.view', 'categories.update')
        ->and($html)->toContain('wire:model="selectedPermissions"')
        ->toContain('agPermissionGroup')
        ->toContain('data-group-model="selectedPermissions"')
        ->toContain('aria-labelledby="perm-group-title-catalog"');
});

test('a group select-all control lists exactly the abilities of its group', function (): void {
    $owner = $this->createStaff();

    $html = Livewire::actingAs($owner)->test(RolesIndex::class)->call('create')->html();
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    try {
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    $xpath = new DOMXPath($document);
    $checked = 0;
    foreach (renderedRoleGroups($html) as $key => $abilities) {
        $fieldset = $xpath->query('//*[@data-permission-group="'.$key.'"]')->item(0);
        $abilitiesAttribute = $fieldset->getAttribute('data-group-abilities');
        expect(json_decode($abilitiesAttribute, true))->toBe($abilities)
            ->and($xpath->query('.//button[@data-group-toggle]', $fieldset))->toHaveCount(1);
        $checked++;
    }
    expect($checked)->toBeGreaterThan(5);
});

test('staff only see groups for permissions they hold', function (): void {
    $staff = $this->createStaff(permissions: ['roles.view', 'roles.create', 'users.view']);

    $groups = renderedRoleGroups(Livewire::actingAs($staff)->test(RolesIndex::class)->call('create')->html());
    $rendered = array_merge(...array_values($groups));

    expect($rendered)->toContain('roles.view', 'roles.create', 'users.view')
        ->not->toContain('products.view', 'settings.update')
        ->and(array_filter($rendered, fn (string $ability): bool => ! $staff->can($ability)))->toBe([])
        ->and(count($rendered))->toBeLessThan(count(app(AdminRegistrar::class)->permissions()))
        ->and(array_keys($groups))->toContain('access');
});

test('grouped checkboxes still save the same permissions payload', function (): void {
    $owner = $this->createStaff();
    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $owner->id,
    ]);

    Livewire::actingAs($owner)->test(RolesIndex::class)
        ->call('create')
        ->set('name', 'qa_grouped_role')
        ->set('selectedPermissions', ['products.view', 'orders.view'])
        ->call('save')
        ->assertHasNoErrors();

    $role = Role::query()->where('name', 'qa_grouped_role')->firstOrFail();
    expect($role->permissions->pluck('name')->all())->toEqualCanonicalizing(['products.view', 'orders.view']);
});
