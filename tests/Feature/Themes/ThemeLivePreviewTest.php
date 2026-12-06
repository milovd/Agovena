<?php

declare(strict_types=1);

use App\Agovena\Theme\ThemeManager;
use App\Livewire\Admin\Appearance\Customize;
use App\Models\User;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * The customizer keeps an unsaved draft per editor and shows it in a same-origin preview frame.
 * Only the editor who owns the draft sees it; the live store keeps the saved settings.
 */

function customizerPreviewUrl(object $component): string
{
    $token = $component->get('previewToken');
    expect($token)->toMatch('/^[A-Za-z0-9]{40}$/');

    return '/?theme_preview='.$token;
}

test('an unsaved hero title shows in the editor preview but not on the live store', function (): void {
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class)
        ->set('sections.0.title', 'Draft hero title');

    $url = customizerPreviewUrl($editor);

    $this->actingAs($staff)->get($url)->assertOk()->assertSeeText('Draft hero title');
    $this->actingAs($staff)->get('/')->assertOk()->assertDontSeeText('Draft hero title');
    expect(app(ThemeManager::class)->config()->sections()[0]['title'] ?? '')->not->toBe('Draft hero title');
});

test('a preview token is useless for guests, other users and staff without theme rights', function (): void {
    $staff = $this->createStaff();
    $url = customizerPreviewUrl(Livewire::actingAs($staff)->test(Customize::class)->set('sections.0.title', 'Secret draft'));

    auth()->logout();
    $this->get($url)->assertOk()->assertDontSeeText('Secret draft');
    $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertDontSeeText('Secret draft');
    $this->actingAs($this->createStaff([], ['orders.view']))->get($url)->assertOk()->assertDontSeeText('Secret draft');
});

test('only the preview may be framed, by the Admin on the same origin', function (): void {
    $staff = $this->createStaff();
    $url = customizerPreviewUrl(Livewire::actingAs($staff)->test(Customize::class));

    $preview = $this->actingAs($staff)->get($url)->assertOk();
    expect($preview->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($preview->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")
        ->and($preview->headers->get('Cache-Control'))->toContain('no-store');

    $live = $this->actingAs($staff)->get('/')->assertOk();
    expect($live->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($live->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
});

test('the preview marks sections and editable text, the live store does not', function (): void {
    $staff = $this->createStaff();
    $url = customizerPreviewUrl(Livewire::actingAs($staff)->test(Customize::class));

    $preview = $this->actingAs($staff)->get($url)->getContent();
    expect($preview)->toContain('data-ag-preview')
        ->toContain('data-ag-section="0"')
        ->toContain('data-ag-edit="sections.0.title.en"');

    $live = $this->actingAs($staff)->get('/')->getContent();
    expect($live)->not->toContain('data-ag-edit=')->not->toContain('data-ag-section=');
});

test('text edits update the preview in place while layout changes ask for a reload', function (): void {
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class);

    $editor->set('sections.0.title', 'Typed live')->assertNotDispatched('customizer-preview-refresh');
    $editor->call('moveSection', 0, 'down')->assertDispatched('customizer-preview-refresh');
    $editor->set('values.colors.accent', '#112233')->assertDispatched('customizer-preview-refresh');
});

test('selecting a section opens its editor and tells the preview', function (): void {
    Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->call('selectSection', 2)
        ->assertSet('tab', 'homepage')
        ->assertSet('selectedSection', 2)
        ->assertDispatched('customizer-section-selected', index: 2)
        ->call('selectSection', 99)
        ->assertSet('selectedSection', null);
});

test('invalid draft colors never reach the preview', function (): void {
    $staff = $this->createStaff();
    $editor = Livewire::actingAs($staff)->test(Customize::class)->set('values.colors.accent', 'red;}body{display:none');

    $html = $this->actingAs($staff)->get(customizerPreviewUrl($editor))->assertOk()->getContent();
    expect($html)->not->toContain('display:none}');
});
