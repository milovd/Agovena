<?php

declare(strict_types=1);

use App\Enums\CustomerPropertyType;
use App\Livewire\Admin\Customers\Properties as CustomerProperties;
use App\Models\CustomerPropertyDefinition;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function formLayoutProperty(array $overrides = []): CustomerPropertyDefinition
{
    return CustomerPropertyDefinition::query()->create(array_merge([
        'key' => 'company_reference',
        'label' => 'Company reference',
        'type' => CustomerPropertyType::Text,
        'is_required' => false,
        'constraints' => ['max_length' => 40],
        'options' => [],
        'sort' => 5,
        'is_active' => true,
        'show_on_registration' => false,
        'show_on_checkout' => false,
        'show_on_account' => true,
        'show_on_invoice' => false,
        'customer_editable' => true,
        'staff_editable' => true,
        'internal_only' => false,
    ], $overrides));
}

test('editing a property shows a full width sectioned form with a real breadcrumb and no list tabs', function (): void {
    $property = formLayoutProperty();

    $html = Livewire::actingAs($this->createStaff())
        ->test(CustomerProperties::class)
        ->call('edit', $property->id)
        ->html();

    expect($html)
        ->toContain('<nav class="admin-breadcrumbs"')
        ->toContain('href="'.route('admin.customers.index').'"')
        ->toContain('href="'.route('admin.customers.properties').'"')
        ->toMatch('/<span\s+aria-current="page"\s*>'.preg_quote(e(__('admin.customer_properties.edit_named', ['name' => 'Company reference'])), '/').'<\/span>/')
        ->toContain('class="ag-back"')
        ->toContain('<h1 class="admin-page__heading">'.e(__('admin.customer_properties.edit_named', ['name' => 'Company reference'])).'</h1>')
        ->toContain('id="property-general-heading"')
        ->toContain('id="property-validation-heading"')
        ->toContain('id="property-visibility-heading"')
        ->toContain('id="property-behavior-heading"')
        ->toContain('ag-card ag-form-section')
        ->toContain('ag-icon-btn--danger')
        ->toContain('wire:confirm="'.e(__('admin.customer_properties.delete_confirm')).'"')
        ->not->toContain('aria-label="'.e(__('admin.customers.tabs_label')).'"')
        ->not->toContain('ag-form--constrained')
        ->not->toContain('admin-page__crumb')
        ->not->toContain('id="property-options-heading"')
        ->not->toContain('placeholder="string|max:255"');
});

test('a new property gets its own breadcrumb and heading', function (): void {
    $html = Livewire::actingAs($this->createStaff())
        ->test(CustomerProperties::class)
        ->call('create')
        ->html();

    expect($html)
        ->toMatch('/<span\s+aria-current="page"\s*>'.preg_quote(e(__('admin.customer_properties.new')), '/').'<\/span>/')
        ->toContain('<h1 class="admin-page__heading">'.e(__('admin.customer_properties.new')).'</h1>')
        ->not->toContain('wire:click="deleteProperty(');
});

test('the edit form is addressable so a refresh or link reopens it', function (): void {
    $property = formLayoutProperty();
    $staff = $this->createStaff();

    Livewire::actingAs($staff)->withQueryParams(['edit' => $property->id])
        ->test(CustomerProperties::class)
        ->assertSet('showForm', true)
        ->assertSet('editingId', $property->id)
        ->assertSet('label', 'Company reference');

    Livewire::actingAs($staff)->withQueryParams(['new' => '1'])
        ->test(CustomerProperties::class)
        ->assertSet('showForm', true)
        ->assertSet('editingId', null);

    Livewire::actingAs($staff)->withQueryParams(['edit' => 999999])
        ->test(CustomerProperties::class)
        ->assertSet('showForm', false)
        ->assertSet('editingId', null);
});

test('length limits use plain minimum and maximum fields instead of a raw rule string', function (): void {
    $property = formLayoutProperty();

    $component = Livewire::actingAs($this->createStaff())
        ->test(CustomerProperties::class)
        ->call('edit', $property->id)
        ->assertSet('minimum', null)
        ->assertSet('maximum', 40)
        ->set('minimum', 2)
        ->set('maximum', 64)
        ->call('save')
        ->assertHasNoErrors();

    expect($property->refresh()->constraints)->toBe(['min_length' => 2, 'max_length' => 64]);
    $component->assertDontSee('property-validation');
});

test('number properties store a minimum and maximum value', function (): void {
    $property = formLayoutProperty(['key' => 'employees', 'label' => 'Employees', 'type' => CustomerPropertyType::Number, 'constraints' => []]);

    Livewire::actingAs($this->createStaff())
        ->test(CustomerProperties::class)
        ->call('edit', $property->id)
        ->assertSet('maximum', null)
        ->set('minimum', 1)
        ->set('maximum', 500)
        ->call('save')
        ->assertHasNoErrors();

    expect($property->refresh()->constraints)->toBe(['min' => 1, 'max' => 500]);
});

test('a minimum above the maximum is rejected', function (): void {
    $property = formLayoutProperty();

    Livewire::actingAs($this->createStaff())
        ->test(CustomerProperties::class)
        ->call('edit', $property->id)
        ->set('minimum', 50)
        ->set('maximum', 10)
        ->call('save')
        ->assertHasErrors(['maximum']);

    expect($property->refresh()->constraints)->toBe(['max_length' => 40]);
});

test('internal only properties disable the customer facing switches and explain why', function (): void {
    $property = formLayoutProperty(['internal_only' => true]);

    $html = Livewire::actingAs($this->createStaff())
        ->test(CustomerProperties::class)
        ->call('edit', $property->id)
        ->html();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    foreach (['show_on_registration', 'show_on_checkout', 'show_on_account', 'show_on_invoice', 'customer_editable'] as $field) {
        expect($xpath->query('//input[@*[name()="wire:model"]="'.$field.'" and @disabled]'))->toHaveCount(1);
    }
    expect($xpath->query('//input[@*[name()="wire:model"]="staff_editable" and @disabled]'))->toHaveCount(0)
        ->and($html)->toContain(e(__('admin.customer_properties.internal_only_hint')));
});

test('the new property form copy exists in English and Dutch', function (string $locale): void {
    app()->setLocale($locale);

    foreach ([
        'admin.customer_properties.edit_named',
        'admin.customer_properties.section_general',
        'admin.customer_properties.section_general_lede',
        'admin.customer_properties.section_validation',
        'admin.customer_properties.section_validation_lede',
        'admin.customer_properties.section_options_lede',
        'admin.customer_properties.section_visibility_lede',
        'admin.customer_properties.section_behavior_lede',
        'admin.customer_properties.min_length',
        'admin.customer_properties.max_length',
        'admin.customer_properties.min',
        'admin.customer_properties.max',
        'admin.customer_properties.sort_help',
        'admin.customer_properties.internal_only_hint',
        'admin.customer_properties.minimum_above_maximum',
    ] as $key) {
        expect(__($key))->not->toBe($key);
    }
})->with(['en', 'nl']);
