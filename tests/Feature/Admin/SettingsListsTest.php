<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Livewire\Admin\Notifications\Index as NotificationsIndex;
use App\Livewire\Admin\Roles\Index as RolesIndex;
use App\Models\NotificationTemplate;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function customizeTemplate(string $key): NotificationTemplate
{
    return NotificationTemplate::query()->create(['key' => $key, 'subject' => 'Custom', 'body' => 'Custom body', 'enabled' => true]);
}

function confirmSettingsBulkPassword(User $staff): void
{
    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
    ]);
}

test('notification templates render as a plain list with a source filter and a bulk menu', function (): void {
    $html = Livewire::actingAs($this->createStaff())->test(NotificationsIndex::class)
        ->assertSee('data-bulk-model="selectedKeys"', false)
        ->assertSee('aria-controls="notification-bulk-actions"', false)
        ->assertSee('wire:click="bulkResetTemplates"', false)
        ->assertSee('wire:model.live="source"', false)
        ->html();

    expect($html)
        ->not->toContain('notification-templates__eyebrow')
        ->not->toContain('notification-templates__count')
        ->not->toContain('name="bell"')
        ->not->toContain('ag-card ag-card--flush');
});

test('view-only staff get no bulk selection on notification templates', function (): void {
    Livewire::actingAs($this->createStaff([], ['notifications.view']))->test(NotificationsIndex::class)
        ->assertDontSee('selectedKeys', false)
        ->assertDontSee('bulkResetTemplates', false);
});

test('the source filter narrows templates and offers a clear action when nothing matches', function (): void {
    customizeTemplate('order_placed');

    Livewire::actingAs($this->createStaff())->test(NotificationsIndex::class)
        ->set('source', 'customized')
        ->assertSee('notification-template-order_placed', false)
        ->assertDontSee('notification-template-invoice_issued', false)
        ->set('source', 'default')
        ->assertDontSee('notification-template-order_placed', false)
        ->set('search', 'no-such-template')
        ->assertSee(__('common.no_matching_filter'))
        ->assertSee('wire:click="clearFilters"', false)
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSet('source', '');
});

test('bulk reset restores defaults for the selected customized templates only', function (): void {
    customizeTemplate('order_placed');
    customizeTemplate('invoice_issued');
    customizeTemplate('ticket_replied');

    Livewire::actingAs($this->createStaff())->test(NotificationsIndex::class)
        ->set('selectedKeys', ['order_placed', 'invoice_issued', 'payment_recorded', 'not_a_template'])
        ->call('bulkResetTemplates')
        ->assertSet('selectedKeys', [])
        ->assertSet('bulkResult', ['reset' => 2, 'unchanged' => 1, 'skipped' => 1]);

    expect(NotificationTemplate::query()->pluck('key')->all())->toBe(['ticket_replied']);
});

test('bulk reset needs the manage permission', function (): void {
    customizeTemplate('order_placed');

    Livewire::actingAs($this->createStaff([], ['notifications.view']))->test(NotificationsIndex::class)
        ->set('selectedKeys', ['order_placed'])
        ->call('bulkResetTemplates')
        ->assertForbidden();

    expect(NotificationTemplate::query()->count())->toBe(1);
});

test('roles show a readable identity, a permission badge and a disabled trash for protected roles', function (): void {
    $staff = $this->createStaff();
    Role::findOrCreate('support', User::GUARD);
    $inUse = Role::findOrCreate('warehouse', User::GUARD);
    User::factory()->create()->assignRole($inUse);

    $html = Livewire::actingAs($staff)->test(RolesIndex::class)->html();

    expect($html)
        ->toContain('class="ag-identity"')
        ->toContain('>Owner<')
        ->toContain(e(__('admin.roles.all_permissions')))
        ->toContain('data-bulk-model="selectedRoleIds"')
        ->toContain('aria-controls="role-bulk-actions"')
        ->toContain('wire:click="bulkDeleteRoles"')
        ->toContain(e(__('admin.roles.cannot_delete_owner')))
        ->toContain(e(__('admin.roles.in_use')));

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//button[contains(@class,"ag-icon-btn--danger") and @disabled and @aria-disabled="true"]'))->toHaveCount(2)
        ->and($xpath->query('//button[contains(@class,"ag-icon-btn--danger") and not(@disabled) and contains(@*[name()="wire:click"], "deleteRole(")]'))->toHaveCount(1);
});

test('the role form opens full width above the list with a card footer', function (): void {
    $html = Livewire::actingAs($this->createStaff())->test(RolesIndex::class)->call('create')->html();

    expect($html)
        ->toContain('class="ag-card ag-role-form"')
        ->toContain('class="ag-card__footer"')
        ->not->toContain('ag-form--constrained');
    expect(strpos($html, 'ag-role-form'))->toBeLessThan(strpos($html, 'id="role-search"'));
});

test('bulk delete removes only unused manageable roles and keeps owner and roles in use', function (): void {
    $staff = $this->createStaff();
    $free = Role::findOrCreate('support', User::GUARD);
    $alsoFree = Role::findOrCreate('editor', User::GUARD);
    $inUse = Role::findOrCreate('warehouse', User::GUARD);
    User::factory()->create()->assignRole($inUse);
    $owner = Role::query()->where('name', 'owner')->firstOrFail();
    confirmSettingsBulkPassword($staff);

    Livewire::actingAs($staff)->test(RolesIndex::class)
        ->set('selectedRoleIds', array_map('strval', [$free->id, $alsoFree->id, $inUse->id, $owner->id, 999999]))
        ->call('bulkDeleteRoles')
        ->assertSet('selectedRoleIds', [])
        ->assertSet('bulkDeleteResult', ['deleted' => 2, 'kept' => 2, 'skipped' => 1]);

    expect(Role::query()->whereKey([$free->id, $alsoFree->id])->exists())->toBeFalse()
        ->and(Role::query()->whereKey([$inUse->id, $owner->id])->count())->toBe(2);
});

test('bulk role deletion asks for the password first and is forbidden for viewers', function (): void {
    $staff = $this->createStaff();
    $free = Role::findOrCreate('support', User::GUARD);

    Livewire::actingAs($staff)->test(RolesIndex::class)
        ->set('selectedRoleIds', [(string) $free->id])
        ->call('bulkDeleteRoles')
        ->assertSet('pendingPasswordAction', 'bulkDeleteRoles');
    expect(Role::query()->whereKey($free->id)->exists())->toBeTrue();

    Livewire::actingAs($this->createStaff([], ['roles.view']))->test(RolesIndex::class)
        ->assertDontSee('selectedRoleIds', false)
        ->set('selectedRoleIds', [(string) $free->id])
        ->call('bulkDeleteRoles')
        ->assertForbidden();
});

test('the new settings list copy exists in English and Dutch', function (string $locale): void {
    app()->setLocale($locale);

    foreach ([
        'admin.notifications.source_all', 'admin.notifications.bulk_reset', 'admin.notifications.bulk_confirm_reset',
        'admin.notifications.bulk_result', 'admin.notifications.bulk_select_page', 'admin.notifications.bulk_deselect_page',
        'admin.notifications.bulk_selected', 'admin.notifications.bulk_select_row', 'admin.notifications.bulk_empty',
        'admin.roles.all_permissions', 'admin.roles.permission_count', 'admin.roles.bulk_delete', 'admin.roles.bulk_confirm_delete',
        'admin.roles.bulk_delete_result', 'admin.roles.bulk_select_page', 'admin.roles.bulk_deselect_page',
        'admin.roles.bulk_selected', 'admin.roles.bulk_select_row', 'admin.roles.bulk_empty', 'admin.roles.bulk_limit',
    ] as $key) {
        expect(__($key))->not->toBe($key);
    }
})->with(['en', 'nl']);
