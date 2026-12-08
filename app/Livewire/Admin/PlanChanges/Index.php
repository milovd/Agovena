<?php

declare(strict_types=1);

namespace App\Livewire\Admin\PlanChanges;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\PlanChanges\SavePlanChange;
use App\Models\Product;
use App\Models\ProductPlanChange;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

final class Index extends Component
{
    use AuthorizesRequests;

    public int|string $from_product_id = '';

    public int|string $to_product_id = '';

    public string $change_type = 'upgrade';

    public string $timing = 'immediate';

    public bool $is_active = true;

    public int $sort = 0;

    public string $search = '';

    public function mount(): void
    {
        $this->authorize('plan-changes.view');
    }

    public function save(SavePlanChange $save): void
    {
        $this->authorize('plan-changes.manage');
        $data = $this->validate($save->rules());

        $save->handle([
            'from_product_id' => (int) $data['from_product_id'],
            'to_product_id' => (int) $data['to_product_id'],
            'change_type' => (string) $data['change_type'],
            'timing' => (string) $data['timing'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort' => (int) ($data['sort'] ?? 0),
        ]);

        session()->flash('status', __('admin.plan_changes.saved'));
        $this->reset(['to_product_id', 'sort']);
    }

    public function deletePlanChange(int $id): void
    {
        $this->authorize('plan-changes.manage');
        ProductPlanChange::query()->findOrFail($id)->delete();
        session()->flash('status', __('admin.plan_changes.deleted'));
    }

    public function render(AdminRegistrar $admin): View
    {
        $this->authorize('plan-changes.view');

        return view('livewire.admin.plan-changes.index', [
            'products' => Product::query()->active()->with('capabilities')->orderBy('name')->get(),
            'changes' => ProductPlanChange::query()
                ->when(trim($this->search) !== '', function ($query): void {
                    $term = '%'.trim($this->search).'%';
                    $query->where(static fn ($changes) => $changes
                        ->whereHas('fromProduct', static fn ($product) => $product->where('name', 'like', $term))
                        ->orWhereHas('toProduct', static fn ($product) => $product->where('name', 'like', $term)));
                })
                ->with(['fromProduct', 'toProduct'])
                ->orderBy('from_product_id')
                ->orderBy('sort')
                ->get(),
        ])->layout('layouts.admin', [
            'title' => __('admin.plan_changes.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }
}
