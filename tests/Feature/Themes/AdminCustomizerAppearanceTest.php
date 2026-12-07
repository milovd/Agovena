<?php

declare(strict_types=1);

use App\Agovena\Theme\ThemeManager;
use App\Livewire\Admin\Appearance\Customize;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function customizerXpath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

test('homepage composition separates its existing add actions from the section editors', function () {
    $html = Livewire\Livewire::actingAs($this->createStaff())
        ->test(Customize::class)
        ->set('tab', 'homepage')
        ->html();
    $xpath = customizerXpath($html);

    $layout = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' theme-customizer__home-layout ')]");
    expect($layout)->toHaveCount(1);
    $rail = $xpath->query("./aside[contains(concat(' ', normalize-space(@class), ' '), ' theme-customizer__section-rail ')]", $layout->item(0));
    $editor = $xpath->query("./div[contains(concat(' ', normalize-space(@class), ' '), ' theme-customizer__section-editor ')]", $layout->item(0));
    expect($rail)->toHaveCount(1)->and($editor)->toHaveCount(1);
    foreach (['hero', 'featured_products', 'featured_categories', 'promo_split', 'highlights', 'faq', 'rich_text', 'trust_strip'] as $type) {
        expect($xpath->query(".//button[@*[name()='wire:click']=\"addSection('{$type}')\"]", $rail->item(0)))->toHaveCount(1);
    }
    expect($xpath->query('.//article[@*[name()="wire:key"]]', $editor->item(0)))->toHaveCount(6)
        ->and($xpath->query(".//button[starts-with(@*[name()='wire:click'], 'moveSection(')]", $editor->item(0)))->toHaveCount(12)
        ->and($xpath->query(".//button[starts-with(@*[name()='wire:click'], 'removeSection(')]", $editor->item(0)))->toHaveCount(6);
});

test('all four tabs retain their schema controls and existing repeater actions in both locales', function () {
    $staff = $this->createStaff();
    $groups = app(ThemeManager::class)->schemaFor(app(ThemeManager::class)->active())->grouped();
    $tabGroups = [
        'design' => ['appearance', 'branding'],
        'header' => ['header'],
        'storefront' => ['footer', 'catalog'],
        'homepage' => [],
    ];

    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        foreach ($tabGroups as $tab => $keys) {
            $html = Livewire\Livewire::actingAs($staff)->test(Customize::class)->set('tab', $tab)->html();
            $xpath = customizerXpath($html);
            $models = [];
            foreach ($xpath->query('//*[@*[starts-with(name(), "wire:model")]]') as $control) {
                foreach ($control->attributes as $attribute) {
                    if (str_starts_with($attribute->name, 'wire:model')) {
                        $models[] = $attribute->value;
                    }
                }
            }
            $expected = [];
            foreach ($keys as $key) {
                foreach ($groups[$key] ?? [] as $field) {
                    if (! in_array($field->type, ['sections', 'usp_items'], true)) {
                        // Storefront copy is edited per language.
                        $expected[] = $field->key === 'footer.tagline' ? 'footerTagline.'.$locale : 'values.'.$field->key;
                    }
                }
                expect($xpath->query("//fieldset[@*[name()='wire:key']='group-{$key}']/legend/*[local-name()='svg']"))->toHaveCount(1);
            }
            foreach ($expected as $model) {
                expect($models)->toContain($model);
            }
            // One save, a plain button: the panel embeds the menu editors and must never be a submitting form.
            expect($xpath->query('//button[@data-customizer-save]'))->toHaveCount(1)
                ->and($xpath->query('//button[@type="submit"]'))->toHaveCount(0);
            if ($tab === 'header') {
                expect($models)->toContain("uspItems.0.text.{$locale}", "uspItems.0.short.{$locale}", "uspItems.0.emphasis.{$locale}", 'uspItems.0.href', 'uspItems.0.highlight');
                expect($xpath->query("//button[@*[name()='wire:click']='addUspItem']"))->toHaveCount(1);
            }
            if ($tab === 'homepage') {
                expect($models)->toContain("sections.0.title.{$locale}", "sections.0.lede.{$locale}", "sections.0.cta_label.{$locale}", 'sections.0.cta_href', "sections.4.title.{$locale}", "sections.4.lede.{$locale}", "sections.5.title.{$locale}");
                expect($xpath->query("//button[starts-with(@*[name()='wire:click'], 'customizeSectionItems(')]"))->toHaveCount(2);
            }
        }
    }
});

test('view-only staff cannot open or mutate the customizer', function () {
    $staff = $this->createStaff([], ['theme.view']);
    $this->actingAs($staff)->get(route('admin.appearance.customize'))->assertForbidden();
    Livewire\Livewire::actingAs($staff)->test(Customize::class)->assertForbidden();
});
