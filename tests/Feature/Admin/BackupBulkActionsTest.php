<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Livewire\Admin\System\Backups;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function () {
    Storage::fake('local');
    config()->set('agovena.backups.disk', 'local');
    config()->set('agovena.backups.directory', 'backups');
    Storage::disk('local')->put('backups/database-sqlite-one.enc', 'encrypted-one');
    Storage::disk('local')->put('backups/database-sqlite-two.enc', 'encrypted-two');
    Storage::disk('local')->put('backups/database-sqlite-three.enc', 'encrypted-three');
});

function confirmBackupPassword(User $staff): void
{
    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
    ]);
}

test('backup managers see row checkboxes and a labelled overflow bulk menu without a bulk trash button', function () {
    $staff = $this->createStaff();

    $html = Livewire::actingAs($staff)->test(Backups::class)->html();

    expect($html)
        ->toContain('x-data="agBulkSelection"')
        ->toContain('data-bulk-model="selectedBackupPaths"')
        ->toContain('wire:model="selectedBackupPaths"')
        ->toContain(e(__('admin.backups.bulk_select_row', ['name' => 'database-sqlite-one.enc'])))
        ->toContain('wire:click="bulkDeleteBackups"')
        ->toContain(e(__('admin.backups.bulk_delete')))
        ->toContain('aria-label="'.e(__('common.actions')).'"')
        ->not->toContain('bulkRestore');

    // The bulk header only holds the labelled overflow menu, never a bare trash icon.
    preg_match('/<th[^>]*ag-bulk-selection__header-actions[^>]*>(.*?)<\/th>/s', $html, $header);
    expect($header[1] ?? '')
        ->toContain('ag-menu ag-bulk-selection__actions')
        ->toContain('aria-label="'.e(__('common.actions')).'"')
        ->not->toContain('ag-icon-btn--danger');
});

test('view-only backup staff get no checkboxes or bulk menu', function () {
    $staff = $this->createStaff([], ['backups.view']);

    $html = Livewire::actingAs($staff)->test(Backups::class)->html();

    expect($html)
        ->not->toContain('agBulkSelection')
        ->not->toContain('wire:model="selectedBackupPaths"')
        ->not->toContain('wire:click="bulkDeleteBackups"');
});

test('bulk delete requires the backups manage permission', function () {
    $staff = $this->createStaff([], ['backups.view']);
    confirmBackupPassword($staff);

    Livewire::actingAs($staff)
        ->test(Backups::class)
        ->set('selectedBackupPaths', ['backups/database-sqlite-one.enc'])
        ->call('bulkDeleteBackups')
        ->assertForbidden();

    expect(Storage::disk('local')->exists('backups/database-sqlite-one.enc'))->toBeTrue();
});

test('bulk delete asks for a recent password and deletes the same selection after confirmation', function () {
    $staff = $this->createStaff();

    $component = Livewire::actingAs($staff)
        ->test(Backups::class)
        ->set('selectedBackupPaths', ['backups/database-sqlite-one.enc', 'backups/database-sqlite-two.enc'])
        ->call('bulkDeleteBackups')
        ->assertSet('showingPasswordConfirmation', true);

    expect(Storage::disk('local')->exists('backups/database-sqlite-one.enc'))->toBeTrue()
        ->and(Storage::disk('local')->exists('backups/database-sqlite-two.enc'))->toBeTrue();

    $component
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertSet('showingPasswordConfirmation', false)
        ->assertSet('selectedBackupPaths', [])
        ->assertSet('bulkDeleteResult', ['deleted' => 2, 'kept' => 0, 'skipped' => 0]);

    expect(Storage::disk('local')->exists('backups/database-sqlite-one.enc'))->toBeFalse()
        ->and(Storage::disk('local')->exists('backups/database-sqlite-two.enc'))->toBeFalse()
        ->and(Storage::disk('local')->exists('backups/database-sqlite-three.enc'))->toBeTrue();
});

test('bulk delete only accepts listed backup artifacts and skips traversal or unknown paths', function () {
    $staff = $this->createStaff();
    confirmBackupPassword($staff);
    Storage::disk('local')->put('secrets.txt', 'keep');
    Storage::disk('local')->put('backups/notes.txt', 'keep');

    Livewire::actingAs($staff)
        ->test(Backups::class)
        ->set('selectedBackupPaths', [
            'backups/database-sqlite-one.enc',
            'backups/../secrets.txt',
            '../secrets.txt',
            'backups/notes.txt',
            'backups/database-sqlite-missing.enc',
            'backups/database-sqlite-one.enc',
        ])
        ->call('bulkDeleteBackups')
        ->assertHasNoErrors()
        ->assertSet('bulkDeleteResult', ['deleted' => 1, 'kept' => 0, 'skipped' => 4])
        ->assertSee(__('admin.backups.bulk_delete_result', ['deleted' => 1, 'kept' => 0, 'skipped' => 4]), false);

    expect(Storage::disk('local')->exists('secrets.txt'))->toBeTrue()
        ->and(Storage::disk('local')->exists('backups/notes.txt'))->toBeTrue()
        ->and(Storage::disk('local')->exists('backups/database-sqlite-one.enc'))->toBeFalse();
});

test('bulk delete rejects an empty or oversized selection', function () {
    $staff = $this->createStaff();
    confirmBackupPassword($staff);

    Livewire::actingAs($staff)
        ->test(Backups::class)
        ->call('bulkDeleteBackups')
        ->assertHasErrors('selectedBackupPaths');

    Livewire::actingAs($staff)
        ->test(Backups::class)
        ->set('selectedBackupPaths', array_map(static fn (int $i): string => 'backups/database-sqlite-x'.$i.'.enc', range(1, 101)))
        ->call('bulkDeleteBackups')
        ->assertHasErrors('selectedBackupPaths');

    expect(Storage::disk('local')->files('backups'))->toHaveCount(3);
});

test('backup bulk translation keys exist in English and Dutch', function () {
    $keys = [
        'admin.backups.bulk_select_page',
        'admin.backups.bulk_deselect_page',
        'admin.backups.bulk_selected',
        'admin.backups.bulk_select_row',
        'admin.backups.bulk_delete',
        'admin.backups.bulk_confirm_delete',
        'admin.backups.bulk_delete_result',
        'admin.backups.bulk_empty',
        'admin.backups.bulk_limit',
    ];

    foreach (['en', 'nl'] as $locale) {
        foreach ($keys as $key) {
            expect(__($key, [], $locale))->not->toBe($key);
        }
    }
});
