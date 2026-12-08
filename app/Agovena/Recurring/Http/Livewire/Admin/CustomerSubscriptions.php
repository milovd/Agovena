<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Http\Livewire\Admin;

use App\Agovena\Recurring\Models\Subscription;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

final class CustomerSubscriptions extends Component
{
    use AuthorizesRequests;

    public Customer $customer;

    public function mount(Customer $customer): void
    {
        $this->authorize('subscriptions.view');
        $this->customer = $customer;
    }

    public function render(): View
    {
        $this->authorize('subscriptions.view');

        $subscriptions = Subscription::query()
            ->with('product')
            ->where('customer_id', $this->customer->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return view('livewire.admin.subscriptions.customer-section', [
            'subscriptions' => $subscriptions,
        ]);
    }
}
