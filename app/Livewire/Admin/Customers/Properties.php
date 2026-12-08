<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Customers;

use App\Agovena\Customer\Properties\CustomerPropertyValidator;
use App\Enums\CustomerPropertyType;
use App\Models\CustomerPropertyDefinition;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.admin')]
class Properties extends Component
{
    use AuthorizesRequests;

    public string $search = '';

    public bool $showForm = false;

    /** Keeps an open edit form addressable, so a refresh or shared link reopens it. */
    #[Url(as: 'edit', history: true)]
    public ?int $editingId = null;

    #[Url(as: 'new', history: true)]
    public bool $creating = false;

    public string $key = '';

    public string $label = '';

    public string $description = '';

    public string $type = 'text';

    /** Minimum length (text) or minimum value (number). Empty means no limit. */
    public ?int $minimum = null;

    /** Maximum length (text) or maximum value (number). Empty means the type default. */
    public ?int $maximum = null;

    /** @var list<array{value: string, label: string}> */
    public array $options = [];

    public bool $is_required = false;

    public bool $show_on_registration = false;

    public bool $show_on_checkout = false;

    public bool $show_on_account = true;

    public bool $show_on_invoice = false;

    public bool $customer_editable = true;

    public bool $staff_editable = true;

    public bool $internal_only = false;

    public bool $is_active = true;

    public int $sort = 0;

    public function mount(): void
    {
        Gate::authorize('customers.manage');

        if ($this->editingId !== null) {
            $definition = CustomerPropertyDefinition::query()->find($this->editingId);
            $definition !== null ? $this->fillFrom($definition) : $this->resetForm();
        } elseif ($this->creating) {
            $this->create();
        }
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
        $this->creating = true;
    }

    public function edit(int $id): void
    {
        $this->fillFrom(CustomerPropertyDefinition::query()->findOrFail($id));
    }

    private function fillFrom(CustomerPropertyDefinition $definition): void
    {
        $this->editingId = $definition->id;
        $this->key = $definition->key;
        $this->label = $definition->label;
        $this->description = (string) ($definition->description ?? '');
        $this->type = $definition->type->value;
        $constraints = is_array($definition->constraints) ? $definition->constraints : [];
        $isNumber = $definition->type === CustomerPropertyType::Number;
        $this->minimum = isset($constraints[$isNumber ? 'min' : 'min_length']) ? (int) $constraints[$isNumber ? 'min' : 'min_length'] : null;
        $this->maximum = isset($constraints[$isNumber ? 'max' : 'max_length']) ? (int) $constraints[$isNumber ? 'max' : 'max_length'] : null;
        $this->options = $definition->options ?? [];
        $this->is_required = $definition->is_required;
        $this->show_on_registration = $definition->show_on_registration;
        $this->show_on_checkout = $definition->show_on_checkout;
        $this->show_on_account = $definition->show_on_account;
        $this->show_on_invoice = $definition->show_on_invoice;
        $this->customer_editable = $definition->customer_editable;
        $this->staff_editable = $definition->staff_editable;
        $this->internal_only = $definition->internal_only;
        $this->is_active = $definition->is_active;
        $this->sort = $definition->sort;
        $this->creating = false;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(CustomerPropertyValidator $validator): void
    {
        Gate::authorize('customers.manage');

        // The key is immutable once a property exists: stored values and the address
        // mapping depend on it. The disabled input is only presentation.
        if ($this->editingId !== null) {
            $this->key = (string) CustomerPropertyDefinition::query()->findOrFail($this->editingId)->key;
        }

        $this->validate([
            'key' => [
                'required',
                'string',
                'max:63',
                'regex:/^[a-z][a-z0-9_]{0,62}$/',
                Rule::unique('customer_property_definitions', 'key')->ignore($this->editingId),
            ],
            'label' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', Rule::enum(CustomerPropertyType::class)],
            'minimum' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'maximum' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'options' => ['array'],
            'options.*.value' => ['nullable', 'string', 'max:63'],
            'options.*.label' => ['nullable', 'string', 'max:255'],
            'sort' => ['integer', 'min:0', 'max:9999'],
        ]);

        $validator->assertKey($this->key);

        if ($this->minimum !== null && $this->maximum !== null && $this->minimum > $this->maximum) {
            $this->addError('maximum', __('admin.customer_properties.minimum_above_maximum'));

            return;
        }

        $type = CustomerPropertyType::from($this->type);
        $constraints = $this->constraintsFor($type);
        $options = $type === CustomerPropertyType::Select
            ? $validator->sanitizeOptions($this->options)
            : [];

        if ($type === CustomerPropertyType::Select && $options === []) {
            $this->addError('options', __('admin.customer_properties.options_required'));

            return;
        }

        $payload = [
            'key' => strtolower(trim($this->key)),
            'label' => trim($this->label),
            'description' => trim($this->description) !== '' ? trim($this->description) : null,
            'type' => $type,
            'options' => $options,
            'constraints' => $constraints,
            'is_required' => $this->is_required,
            'show_on_registration' => $this->show_on_registration,
            'show_on_checkout' => $this->show_on_checkout,
            'show_on_account' => $this->show_on_account,
            'show_on_invoice' => $this->show_on_invoice,
            'customer_editable' => $this->customer_editable,
            'staff_editable' => $this->staff_editable,
            'internal_only' => $this->internal_only,
            'is_active' => $this->is_active,
            'sort' => $this->sort,
        ];

        if ($this->editingId !== null) {
            CustomerPropertyDefinition::query()->whereKey($this->editingId)->update($payload);
            session()->flash('status', __('admin.customer_properties.updated'));
        } else {
            CustomerPropertyDefinition::query()->create($payload);
            session()->flash('status', __('admin.customer_properties.created'));
        }

        $this->resetForm();
    }

    public function deleteProperty(int $id): void
    {
        Gate::authorize('customers.manage');
        CustomerPropertyDefinition::query()->findOrFail($id)->delete();
        if ($this->editingId === $id) {
            $this->resetForm();
        }
        session()->flash('status', __('admin.customer_properties.deleted'));
    }

    public function toggleField(int $id, string $field): void
    {
        Gate::authorize('customers.manage');

        $allowed = ['is_required', 'show_on_invoice', 'customer_editable'];
        if (! in_array($field, $allowed, true)) {
            return;
        }

        $definition = CustomerPropertyDefinition::query()->findOrFail($id);
        $definition->update([
            $field => ! $definition->{$field},
        ]);
    }

    public function addOption(): void
    {
        $this->options[] = ['value' => '', 'label' => ''];
    }

    public function removeOption(int $index): void
    {
        $options = $this->options;
        unset($options[$index]);
        $this->options = array_values($options);
    }

    public function render(): View
    {
        Gate::authorize('customers.manage');

        $definitions = CustomerPropertyDefinition::query()
            ->when(trim($this->search) !== '', fn ($query) => $query->where(function ($query): void {
                $term = '%'.trim($this->search).'%';
                $query->where('label', 'like', $term)->orWhere('key', 'like', $term);
            }))
            ->ordered()->get();

        return view('livewire.admin.customers.properties', [
            'definitions' => $definitions,
            'hasDefinitions' => $definitions->isNotEmpty() || CustomerPropertyDefinition::query()->exists(),
            'types' => CustomerPropertyType::cases(),
            'formHeading' => $title = $this->pageTitle(),
        ])->title($title);
    }

    private function resetForm(): void
    {
        $this->reset([
            'showForm',
            'editingId',
            'key',
            'label',
            'description',
            'type',
            'creating',
            'minimum',
            'maximum',
            'options',
            'is_required',
            'show_on_registration',
            'show_on_checkout',
            'show_on_account',
            'show_on_invoice',
            'customer_editable',
            'staff_editable',
            'internal_only',
            'is_active',
            'sort',
        ]);
        $this->showForm = false;
        $this->type = 'text';
        $this->show_on_account = true;
        $this->customer_editable = true;
        $this->staff_editable = true;
        $this->is_active = true;
    }

    private function pageTitle(): string
    {
        if (! $this->showForm) {
            return __('admin.customer_properties.title');
        }

        if ($this->editingId === null) {
            return __('admin.customer_properties.new');
        }

        $label = (string) CustomerPropertyDefinition::query()->whereKey($this->editingId)->value('label');

        return __('admin.customer_properties.edit_named', ['name' => $label]);
    }

    /**
     * Only free text and numbers carry limits; other types validate by their format.
     *
     * @return array<string, int>
     */
    private function constraintsFor(CustomerPropertyType $type): array
    {
        $isNumber = $type === CustomerPropertyType::Number;
        if (! $isNumber && ! in_array($type, [CustomerPropertyType::Text, CustomerPropertyType::Textarea], true)) {
            return [];
        }

        return app(CustomerPropertyValidator::class)->sanitizeConstraints([
            ($isNumber ? 'min' : 'min_length') => $this->minimum,
            ($isNumber ? 'max' : 'max_length') => $this->maximum,
        ]);
    }
}
