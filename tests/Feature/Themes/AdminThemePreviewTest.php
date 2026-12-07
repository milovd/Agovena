<?php

declare(strict_types=1);

use App\Agovena\Theme\ThemeManager;
use App\Livewire\Admin\Appearance\Customize;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * The customizer previews the Admin too: the frame loads an Admin page with the editor's unsaved
 * colours. Saving repaints the page hosting the editor from the same server-side colour mapping.
 */

function adminPreviewUrl(object $component, string $path = '/admin'): string
{
    $token = $component->get('previewToken');
    expect($token)->toMatch('/^[A-Za-z0-9]{40}$/');

    return $path.'?theme_preview='.$token;
}

test('saving sends the resolved admin colour variables to the page', function (): void {
    Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->set('values.colors.accent', '#B91C1C')
        ->set('values.colors.dark_background', '#101820')
        ->call('save')
        ->assertDispatched('agovena-theme-colors-saved', variables: [
            '--theme-custom-light-accent' => '#b91c1c',
            '--theme-custom-light-accent-foreground' => '#ffffff',
            '--theme-custom-dark-background' => '#101820',
        ]);

    expect(app(ThemeManager::class)->config()->customizedColorVariables())->toBe([
        '--theme-custom-light-accent' => '#b91c1c',
        '--theme-custom-light-accent-foreground' => '#ffffff',
        '--theme-custom-dark-background' => '#101820',
    ]);
});

test('saving the shipped colours sends an empty map, so the page drops its overrides', function (): void {
    app(ThemeManager::class)->config()->setMany(['colors.accent' => '#b91c1c']);
    $default = app(ThemeManager::class)->schemaFor(app(ThemeManager::class)->active())->field('colors.accent')?->default;

    Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->set('values.colors.accent', $default)
        ->call('save')
        ->assertDispatched('agovena-theme-colors-saved', variables: []);
});

test('the preview switches between the store and an admin page, both with the draft token', function (): void {
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class);
    $token = $editor->get('previewToken');

    $editor->assertSet('previewArea', 'store')
        ->assertSeeHtml('data-preview-url="'.e(route('storefront.home', ['theme_preview' => $token])).'"')
        ->call('setPreviewArea', 'admin')
        ->assertSet('previewArea', 'admin')
        ->assertSeeHtml('data-preview-url="'.e(route('admin.dashboard', ['theme_preview' => $token])).'"')
        ->assertSee(__('admin.appearance.customize.preview_hint_admin'))
        ->call('setPreviewArea', 'elsewhere')
        ->assertSet('previewArea', 'store');
});

test('an admin page in the preview shows the unsaved colours and may be framed by the same origin', function (): void {
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class)->set('values.colors.accent', '#112233');

    $preview = $this->actingAs($staff)->get(adminPreviewUrl($editor))->assertOk();
    expect($preview->getContent())->toContain('--theme-custom-light-accent: #112233;')
        ->toContain('--theme-custom-light-accent-foreground: #ffffff;')
        ->toContain('data-ag-admin-preview')
        ->and($preview->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($preview->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")
        ->and($preview->headers->get('Cache-Control'))->toContain('no-store');
});

test('unsaved admin colours stay in the preview frame', function (): void {
    $staff = $this->createStaff();
    $url = adminPreviewUrl(Livewire::actingAs($staff)->test(Customize::class)->set('values.colors.accent', '#112233'));

    // Another Admin tab of the same editor: saved colours, not frameable.
    $tab = $this->actingAs($staff)->get('/admin')->assertOk();
    expect($tab->getContent())->not->toContain('#112233')->not->toContain('data-ag-admin-preview')
        ->and($tab->headers->get('X-Frame-Options'))->toBe('DENY');

    // The token is useless for other staff, also for those without theme rights.
    $other = $this->actingAs($this->createStaff())->get($url)->assertOk();
    expect($other->getContent())->not->toContain('#112233');
    $limited = $this->actingAs($this->createStaff([], ['dashboard.view']))->get($url)->assertOk();
    expect($limited->getContent())->not->toContain('#112233')
        ->and($limited->headers->get('X-Frame-Options'))->toBe('DENY');
});

test('the customizer never loads inside its own preview frame', function (): void {
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class)->set('values.colors.accent', '#112233');

    $nested = $this->actingAs($staff)->get(adminPreviewUrl($editor, '/admin/appearance/customize'))->assertOk();
    expect($nested->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($nested->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'")
        ->and($nested->getContent())->not->toContain('data-ag-admin-preview')
        ->not->toContain('--theme-custom-light-accent: #112233;');

    $this->actingAs($staff)->get(adminPreviewUrl($editor, '/admin/appearance/navigation'))
        ->assertRedirect()
        ->assertHeader('X-Frame-Options', 'DENY');
});

test('the admin preview keeps the staff language while the store preview uses the edited one', function (): void {
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class)->call('switchLocale', 'nl');

    expect($this->actingAs($staff)->get(adminPreviewUrl($editor))->getContent())->toContain('<html lang="en"')
        ->and($this->actingAs($staff)->get(adminPreviewUrl($editor, '/'))->getContent())->toContain('<html lang="nl"');
});
