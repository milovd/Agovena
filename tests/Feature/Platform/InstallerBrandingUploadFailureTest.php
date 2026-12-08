<?php

declare(strict_types=1);

use App\Agovena\Installation\InstallationState;
use App\Livewire\Installer\Wizard;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    app(InstallationState::class)->reset();
    Storage::fake('public');
});

/**
 * A failed disk write must not be mistaken for a stored file (UploadedFile::store()
 * returns false, Livewire's temporary upload returns the path regardless). The
 * installer must show an error on the final step, remove files it already
 * stored and not run the installation.
 */
function installerAtThemeStep(): Testable
{
    return Livewire::test(Wizard::class)
        ->set('ownerName', 'Owner')
        ->set('ownerEmail', 'upload-failure@example.test')
        ->set('ownerPassword', 'Secret-Pass-123')
        ->set('ownerPasswordConfirmation', 'Secret-Pass-123')
        ->set('siteName', 'Upload Failure Shop')
        ->set('step', 'theme');
}

it('shows an installer error and does not install when the logo cannot be written', function (): void {
    $failing = Mockery::mock(Storage::disk('public'))->makePartial();
    $failing->shouldReceive('put')->andReturn(false);
    Storage::set('public', $failing);

    installerAtThemeStep()
        ->set('logo', UploadedFile::fake()->image('logo.png'))
        ->call('install')
        ->assertSet('installError', __('installer.errors.branding_upload'))
        ->assertSet('step', 'theme')
        ->assertSee(__('installer.errors.branding_upload'), false);

    expect(app(InstallationState::class)->installed())->toBeFalse()
        ->and(User::query()->where('email', 'upload-failure@example.test')->exists())->toBeFalse();
});

it('removes the stored logo when the favicon cannot be written', function (): void {
    $real = Storage::disk('public');
    $writes = 0;
    $failing = Mockery::mock($real)->makePartial();
    $failing->shouldReceive('put')->andReturnUsing(
        function (mixed ...$arguments) use ($real, &$writes): bool|string {
            // The logo is stored first and succeeds, the favicon write fails.
            return ++$writes === 1 ? $real->put(...$arguments) : false;
        },
    );
    Storage::set('public', $failing);

    installerAtThemeStep()
        ->set('useLogoAsFavicon', false)
        ->set('logo', UploadedFile::fake()->image('logo.png'))
        ->set('favicon', UploadedFile::fake()->image('favicon.png'))
        ->call('install')
        ->assertSet('installError', __('installer.errors.branding_upload'))
        ->assertSet('step', 'theme');

    expect($writes)->toBe(2)
        ->and($real->allFiles('branding'))->toBe([])
        ->and(app(InstallationState::class)->installed())->toBeFalse()
        ->and(User::query()->where('email', 'upload-failure@example.test')->exists())->toBeFalse();
});

it('still installs with an uploaded logo when the disk can write', function (): void {
    installerAtThemeStep()
        ->set('logo', UploadedFile::fake()->image('logo.png'))
        ->call('install')
        ->assertSet('installError', '')
        ->assertSet('step', 'complete');

    expect(Storage::disk('public')->allFiles('branding'))->toHaveCount(1)
        ->and(app(InstallationState::class)->installed())->toBeTrue();
});
