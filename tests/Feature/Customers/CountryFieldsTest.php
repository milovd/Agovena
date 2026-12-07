<?php

declare(strict_types=1);

use App\Enums\CustomerPropertyType;
use App\Livewire\Customer\Auth\Register;
use App\Models\CustomerPropertyDefinition;
use Livewire\Livewire;

function selectOptionTexts(string $html, string $selectId): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xpath = new DOMXPath($document);
    $texts = [];

    foreach ($xpath->query('//select[@id="'.$selectId.'"]/option') as $option) {
        $texts[] = trim($option->textContent);
    }

    return $texts;
}

test('the registration country field starts on a "Select a country" prompt in English', function (): void {
    app()->setLocale('en');

    $options = selectOptionTexts(Livewire::test(Register::class)->html(), 'propertyValues-country');

    expect($options[0])->toBe('Select a country')
        ->and($options)->not->toContain('None')
        ->and($options)->toContain('Belgium', 'Germany');
});

test('the registration country field starts on a "Kies een land" prompt in Dutch with Dutch names', function (): void {
    app()->setLocale('nl');

    $options = selectOptionTexts(Livewire::test(Register::class)->html(), 'propertyValues-country');

    expect($options[0])->toBe('Kies een land')
        ->and($options)->toContain('België', 'Duitsland')
        ->and($options)->not->toContain('Belgium');
});

test('the registration country field lists every country once', function (): void {
    app()->setLocale('en');

    $options = array_slice(selectOptionTexts(Livewire::test(Register::class)->html(), 'propertyValues-country'), 1);
    $duplicates = array_keys(array_filter(array_count_values($options), fn (int $count): bool => $count > 1));

    expect(count($options))->toBe(250)
        ->and($duplicates)->toBe([]);
});

test('a required choice field asks for an option and an optional one offers None', function (): void {
    app()->setLocale('en');

    CustomerPropertyDefinition::query()->create([
        'key' => 'qa_required_choice',
        'label' => 'Required choice',
        'type' => CustomerPropertyType::Select,
        'is_required' => true,
        'options' => [['value' => 'a', 'label' => 'Option A']],
        'sort' => 900,
        'is_active' => true,
        'show_on_registration' => true,
        'customer_editable' => true,
    ]);
    CustomerPropertyDefinition::query()->create([
        'key' => 'qa_optional_choice',
        'label' => 'Optional choice',
        'type' => CustomerPropertyType::Select,
        'is_required' => false,
        'options' => [['value' => 'b', 'label' => 'Option B']],
        'sort' => 901,
        'is_active' => true,
        'show_on_registration' => true,
        'customer_editable' => true,
    ]);

    $html = Livewire::test(Register::class)->html();

    expect(selectOptionTexts($html, 'propertyValues-qa_required_choice')[0])->toBe('Select an option')
        ->and(selectOptionTexts($html, 'propertyValues-qa_optional_choice')[0])->toBe('None');
});
