<?php

declare(strict_types=1);

namespace App\Agovena\Physical\Http\Livewire\Admin;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Physical\Enums\ShippingMethodType;
use App\Agovena\Physical\Models\ShippingMethod;
use App\Agovena\Physical\Models\ShippingZone;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Livewire\Component;

final class MethodsIndex extends Component
{
    use AuthorizesRequests;

    public string $name = '';

    public string $code = '';

    public string $type = 'flat';

    public ?int $zone_id = null;

    public string $currency = 'EUR';

    public string $amount = '0';

    public string $min_subtotal = '';

    public string $tiers_json = '';

    public bool $is_active = true;

    public string $search = '';

    public bool $showForm = false;

    public function mount(): void
    {
        $this->authorize('shipping.view');
    }

    public function save(): void
    {
        $this->authorize('shipping.manage');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:64', 'alpha_dash', Rule::unique('shipping_methods', 'code')],
            'type' => ['required', Rule::enum(ShippingMethodType::class)],
            'zone_id' => ['nullable', 'integer', 'exists:shipping_zones,id'],
            'currency' => ['required', 'string', 'size:3'],
            'amount' => ['nullable', 'integer', 'min:0'],
            'min_subtotal' => ['nullable', 'integer', 'min:0'],
            'tiers_json' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $type = ShippingMethodType::from($data['type']);
        $config = [];
        if ($data['min_subtotal'] !== '' && $data['min_subtotal'] !== null) {
            $config['min_subtotal'] = (int) $data['min_subtotal'];
        }

        if (in_array($type, [ShippingMethodType::Flat, ShippingMethodType::Zone, ShippingMethodType::Free], true)) {
            $config['amount'] = (int) ($data['amount'] ?? 0);
        }

        if (in_array($type, [ShippingMethodType::Price, ShippingMethodType::Weight], true)) {
            $tiers = json_decode((string) $data['tiers_json'], true);
            $config['tiers'] = is_array($tiers) ? $tiers : [];
        }

        ShippingMethod::query()->create([
            'name' => $data['name'],
            'code' => $data['code'],
            'type' => $type,
            'zone_id' => $data['zone_id'] ?: null,
            'config' => $config,
            'currency' => strtoupper($data['currency']),
            'is_active' => (bool) $data['is_active'],
            'sort' => (int) ShippingMethod::query()->max('sort') + 10,
        ]);

        $this->reset(['name', 'code', 'amount', 'min_subtotal', 'tiers_json']);
        $this->type = 'flat';
        $this->is_active = true;
        $this->showForm = false;
        session()->flash('status', __('shipping::admin.saved'));
    }

    public function deleteMethod(int $id): void
    {
        $this->authorize('shipping.manage');
        ShippingMethod::query()->whereKey($id)->delete();
        session()->flash('status', __('shipping::admin.deleted'));
    }

    public function render(AdminRegistrar $admin): View
    {
        $this->authorize('shipping.view');

        return view('livewire.admin.shipping.methods-index', [
            'methods' => ShippingMethod::query()->with('zone')
                ->when(trim($this->search) !== '', function ($query): void {
                    $term = '%'.trim($this->search).'%';
                    $query->where(static fn ($methods) => $methods->where('name', 'like', $term)->orWhere('code', 'like', $term));
                })
                ->orderBy('sort')->orderBy('id')->get(),
            'zones' => ShippingZone::query()->orderBy('sort')->orderBy('name')->get(),
            'types' => ShippingMethodType::cases(),
        ])->layout('layouts.admin', [
            'title' => __('shipping::admin.methods_title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }
}
