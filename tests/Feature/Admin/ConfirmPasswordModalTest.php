<?php

declare(strict_types=1);

use App\Livewire\Admin\System\Backups;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function () {
    Storage::fake('local');
    config()->set('agovena.backups.disk', 'local');
    config()->set('agovena.backups.directory', 'backups');
    Storage::disk('local')->put('backups/database-sqlite-modal.enc', 'encrypted');
});

test('the confirm password dialog is compact, focused and tells how long the confirmation lasts', function () {
    $staff = $this->createStaff(['email' => 'owner@example.test']);

    $html = Livewire::actingAs($staff)
        ->test(Backups::class)
        ->call('deleteBackup', 'backups/database-sqlite-modal.enc')
        ->assertSet('showingPasswordConfirmation', true)
        ->html();

    expect($html)
        ->toContain('ag-password-confirm')
        ->toContain('x-data="agPasswordConfirm"')
        ->toContain(e(__('admin.security.confirm_password_title')))
        ->toContain(e(trans_choice('admin.security.confirm_password_lede_hours', 3, ['count' => 3])))
        ->toContain('owner@example.test')
        ->toContain('autocomplete="username"')
        ->toContain('autocomplete="current-password"')
        ->toMatch('/<input[^>]*id="recent-password"[^>]*autofocus/s')
        ->toContain('wire:keydown.escape="cancelPasswordConfirmation"')
        ->toContain('wire:click="cancelPasswordConfirmation"');

    // Cancel comes before Confirm so the primary action sits on the right.
    $footer = substr($html, (int) strpos($html, 'ag-password-confirm__footer'));
    expect(strpos($footer, e(__('common.cancel'))))->toBeLessThan(strpos($footer, 'type="submit"'));
});

test('the confirm password dialog falls back to minutes for a short timeout', function () {
    config()->set('agovena.security.password_timeout', 900);
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(Backups::class)
        ->call('deleteBackup', 'backups/database-sqlite-modal.enc')
        ->assertSee(trans_choice('admin.security.confirm_password_lede_minutes', 15, ['count' => 15]));
});

test('the confirm password dialog shows an inline error for a wrong password', function () {
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(Backups::class)
        ->call('deleteBackup', 'backups/database-sqlite-modal.enc')
        ->set('recentPassword', 'not-the-password')
        ->call('confirmRecentPassword')
        ->assertHasErrors('recentPassword')
        ->assertSee(__('admin.security.password_invalid'), false)
        ->assertSet('showingPasswordConfirmation', true);

    expect(Storage::disk('local')->exists('backups/database-sqlite-modal.enc'))->toBeTrue();
});

test('confirm password dialog translations exist in English and Dutch', function () {
    foreach (['en', 'nl'] as $locale) {
        foreach ([
            'admin.security.confirm_password_title',
            'admin.security.confirm_password_lede_hours',
            'admin.security.confirm_password_lede_minutes',
            'admin.security.confirm_password_account',
            'admin.security.password',
        ] as $key) {
            expect(__($key, [], $locale))->not->toBe($key);
        }
    }

    expect(__('admin.security.confirm_password_title', [], 'en'))->toBe('Confirm it\'s you')
        ->and(trans_choice('admin.security.confirm_password_lede_hours', 3, ['count' => 3], 'en'))
        ->toBe('Enter your password to continue. We won\'t ask again for 3 hours.');
});

test('the confirm password dialog renders nothing for a component without the password concern', function () {
    // Legacy Core copies of Module views include the dialog; Modules released before the
    // password gate render them from components that do not define the dialog state.
    expect(trim(Blade::render("@include('livewire.admin.partials.confirm-password-modal')")))->toBe('');
});
