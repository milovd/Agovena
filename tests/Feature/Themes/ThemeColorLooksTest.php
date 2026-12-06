<?php

declare(strict_types=1);

use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemeSettingField;
use App\Agovena\Theme\ThemeSettingsSchema;
use App\Livewire\Admin\Appearance\Customize;
use App\Livewire\Admin\Appearance\ThemesIndex;
use Illuminate\Support\Arr;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function looksSchema(): ThemeSettingsSchema
{
    $themes = app(ThemeManager::class);

    return $themes->schemaFor($themes->active());
}

test('the default theme ships named looks and the first one matches the color defaults', function () {
    $schema = looksSchema();
    $looks = $schema->looks();

    expect(count($looks))->toBeGreaterThanOrEqual(6)
        ->and($looks[0]['key'])->toBe('agovena');

    $colorKeys = collect($schema->fields)->filter(fn ($field) => $field->type === 'color')->pluck('key')->sort()->values()->all();
    foreach ($looks as $look) {
        expect(array_keys($look['colors']))->toEqualCanonicalizing($colorKeys)
            ->and($look['swatches'])->toHaveCount(4)
            ->and(__($look['label']))->not->toBe($look['label']);
        app()->setLocale('nl');
        expect(__($look['label']))->not->toBe($look['label']);
        app()->setLocale('en');
    }

    expect($schema->activeLook([]))->toBe('agovena');
});

test('looks keep only valid colors of the schema and drop broken presets', function () {
    $schema = new ThemeSettingsSchema([
        new ThemeSettingField(key: 'colors.accent', label: 'a', type: 'color', default: '#111111', group: 'branding'),
        new ThemeSettingField(key: 'header.title', label: 'b', type: 'text', default: '', group: 'header'),
    ], colorPresets: [
        ['key' => 'ok', 'label' => 'x', 'colors' => ['colors.accent' => '#ABCDEF', 'header.title' => '#000000', 'colors.unknown' => '#000000']],
        ['key' => 'bad', 'colors' => ['colors.accent' => 'red;background:url(x)']],
        ['key' => 'Bad Key!', 'colors' => ['colors.accent' => '#000000']],
    ]);

    expect($schema->looks())->toHaveCount(1)
        ->and($schema->looks()[0]['colors'])->toBe(['colors.accent' => '#abcdef'])
        ->and($schema->activeLook(['colors.accent' => '#ABCDEF']))->toBe('ok')
        ->and($schema->activeLook(['colors.accent' => '#111111']))->toBeNull();
});

test('the style tab renders a swatch card per look and marks the active one', function () {
    $html = Livewire\Livewire::actingAs($this->createStaff())
        ->test(Customize::class)
        ->set('tab', 'design')
        ->html();

    $document = new DOMDocument;
    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    $xpath = new DOMXPath($document);

    $cards = $xpath->query("//button[contains(concat(' ', normalize-space(@class), ' '), ' theme-editor__look ')]");
    expect($cards->length)->toBe(count(looksSchema()->looks()));

    $first = $cards->item(0);
    expect($first->getAttribute('wire:click'))->toBe("applyLook('agovena')")
        ->and($first->getAttribute('aria-pressed'))->toBe('true')
        ->and($first->getAttribute('class'))->toContain('is-active')
        ->and(trim($first->textContent))->toBe('Agovena');

    $swatches = $xpath->query(".//span[contains(@class, 'theme-editor__look-swatch')]", $first);
    expect($swatches->length)->toBe(4);
    foreach ($swatches as $swatch) {
        expect($swatch->getAttribute('style'))->toMatch('/^--look-swatch: #[0-9a-f]{6}$/');
    }
    expect($xpath->query("//button[contains(@class, 'theme-editor__look') and @aria-pressed='true']")->length)->toBe(1);
});

test('applying a look fills the draft colors, updates the preview draft and persists on save', function () {
    $look = collect(looksSchema()->looks())->firstWhere('key', 'meadow');
    expect($look)->not->toBeNull();

    $component = Livewire\Livewire::actingAs($this->createStaff())
        ->test(Customize::class)
        ->set('tab', 'design')
        ->call('applyLook', 'meadow');

    foreach ($look['colors'] as $field => $color) {
        $component->assertSet('values.'.$field, $color);
    }
    $component->assertSeeHtml('data-look="meadow"');
    expect(looksSchema()->activeLook(Arr::dot($component->get('values'))))->toBe('meadow');

    // Not saved yet: the stored theme keeps its colors.
    expect(app(ThemeManager::class)->config()->string('colors.accent'))->toBe('#155EEF');

    $component->call('save')->assertHasNoErrors();
    expect(strtolower((string) app(ThemeManager::class)->config()->string('colors.accent')))->toBe($look['colors']['colors.accent'])
        ->and(strtolower((string) app(ThemeManager::class)->config()->string('colors.dark_background')))->toBe($look['colors']['colors.dark_background']);
});

test('an unknown look changes nothing', function () {
    $component = Livewire\Livewire::actingAs($this->createStaff())
        ->test(Customize::class)
        ->set('tab', 'design');
    $before = $component->get('values');

    $component->call('applyLook', 'does-not-exist')
        ->call('applyLook', "agovena'); alert(1); ('");

    expect($component->get('values'))->toBe($before);
});

test('theme cards show a compact palette strip with the matching look', function () {
    $staff = $this->createStaff();

    Livewire\Livewire::actingAs($staff)
        ->test(ThemesIndex::class)
        ->assertSeeHtml('c-theme-card__palette-bar')
        ->assertSeeHtml('--palette-swatch: #155eef')
        ->assertSee('Agovena')
        ->assertSeeHtml('c-theme-card__title-row')
        ->assertDontSee('Look: Agovena');

    app(ThemeManager::class)->config()->set('colors.accent', '#123456');

    Livewire\Livewire::actingAs($staff)
        ->test(ThemesIndex::class)
        ->assertSeeHtml('--palette-swatch: #123456')
        ->assertSee(__('admin.appearance.themes.palette_custom'));
});
