<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Referrals;

use App\Agovena\Referrals\ReferralService;
use App\Agovena\Referrals\SaveReferralCode;
use App\Models\Customer;
use App\Models\ReferralAttribution;
use App\Models\ReferralCode;
use App\Models\ReferralVisit;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

final class Index extends Component
{
    use AuthorizesRequests;

    public bool $showCodeForm = false;

    public ?int $editingCodeId = null;

    public ?int $customerId = null;

    public string $customerSearch = '';

    public string $newCode = '';

    public ?int $maxUses = null;

    public ?int $rewardPercentage = null;

    public ?int $windowDays = null;

    public string $expiresAt = '';

    public string $codeSearch = '';

    public string $attributionSearch = '';

    public function mount(): void
    {
        $this->authorize('referrals.view');
    }

    public function approve(int $id, ReferralService $referrals): void
    {
        $this->authorize('referrals.manage');
        $attribution = ReferralAttribution::query()->findOrFail($id);
        $referrals->approveReview($attribution);
        session()->flash('status', __('admin.referrals.approved'));
    }

    public function reject(int $id, ReferralService $referrals): void
    {
        $this->authorize('referrals.manage');
        $attribution = ReferralAttribution::query()->findOrFail($id);
        $referrals->rejectReview($attribution);
        session()->flash('status', __('admin.referrals.rejected'));
    }

    public function createCode(): void
    {
        $this->authorize('referrals.manage');
        $this->resetCodeForm();
        $this->showCodeForm = true;
    }

    public function editCode(int $id): void
    {
        $this->authorize('referrals.manage');
        $code = ReferralCode::query()->findOrFail($id);

        $this->editingCodeId = $code->id;
        $this->customerId = $code->customer_id;
        $this->customerSearch = $code->customer?->name.' ('.$code->customer?->email.')';
        $this->newCode = $code->code;
        $this->maxUses = $code->max_uses;
        $this->rewardPercentage = $code->reward_percentage;
        $this->windowDays = $code->window_days;
        $this->expiresAt = $code->expires_at?->format('Y-m-d\\TH:i') ?? '';
        $this->showCodeForm = true;
    }

    public function selectCustomer(int $id): void
    {
        $this->authorize('referrals.manage');
        $customer = Customer::query()->findOrFail($id);

        $this->customerSearch = $customer->name.' ('.$customer->email.')';
        $this->customerId = $customer->id;
        $this->resetValidation('customerId');
    }

    public function updatedCustomerSearch(): void
    {
        $this->customerId = null;
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'customerId' => __('admin.referrals.customer'),
            'newCode' => __('admin.referrals.code'),
            'maxUses' => __('admin.referrals.max_uses'),
            'expiresAt' => __('admin.referrals.expires_at'),
            'rewardPercentage' => __('admin.referrals.reward_percentage'),
            'windowDays' => __('admin.referrals.window_days'),
        ];
    }

    public function saveCode(SaveReferralCode $codes): void
    {
        $this->authorize('referrals.manage');
        $this->newCode = SaveReferralCode::normaliseCode($this->newCode);

        $data = $this->validate($codes->rules(
            $this->editingCodeId,
            'customerId',
            'newCode',
            'maxUses',
            'expiresAt',
            'rewardPercentage',
            'windowDays',
        ));

        $expiresAt = $data['expiresAt'] !== null && $data['expiresAt'] !== ''
            ? Carbon::parse($data['expiresAt'])
            : null;

        if ($this->editingCodeId !== null) {
            $code = ReferralCode::query()->findOrFail($this->editingCodeId);
            $codes->update($code, $data['maxUses'], $expiresAt, $data['rewardPercentage'], $data['windowDays']);
            session()->flash('status', __('admin.referrals.updated'));
            $this->resetCodeForm();

            return;
        }

        $customer = Customer::query()->findOrFail((int) $data['customerId']);
        $codes->create(
            $customer,
            $data['newCode'],
            $data['maxUses'],
            $expiresAt,
            $data['rewardPercentage'],
            $data['windowDays'],
        );

        session()->flash('status', __('admin.referrals.created'));
        $this->resetCodeForm();
    }

    public function cancelCode(): void
    {
        $this->resetCodeForm();
    }

    public function deactivateCode(int $id, SaveReferralCode $codes): void
    {
        $this->authorize('referrals.manage');
        $codes->setActive(ReferralCode::query()->findOrFail($id), false);
        session()->flash('status', __('admin.referrals.deactivated'));
    }

    public function activateCode(int $id, SaveReferralCode $codes): void
    {
        $this->authorize('referrals.manage');
        $codes->setActive(ReferralCode::query()->findOrFail($id), true);
        session()->flash('status', __('admin.referrals.activated'));
    }

    public function render(ReferralService $referrals): View
    {
        $this->authorize('referrals.view');

        return view('livewire.admin.referrals.index', [
            'attributions' => ReferralAttribution::query()
                ->when(trim($this->attributionSearch) !== '', function ($query): void {
                    $term = '%'.trim($this->attributionSearch).'%';
                    $query->where(static fn ($attributions) => $attributions->where('code_snapshot', 'like', $term)
                        ->orWhereHas('order', static fn ($order) => $order->where('number', 'like', $term)));
                })
                ->with(['code', 'order', 'referrer', 'referred'])
                ->latest('id')
                ->limit(100)
                ->get(),
            'codes' => ReferralCode::query()
                ->when(trim($this->codeSearch) !== '', function ($query): void {
                    $term = '%'.trim($this->codeSearch).'%';
                    $query->where(static fn ($codes) => $codes->where('code', 'like', $term)
                        ->orWhereHas('customer', static fn ($customer) => $customer->where('name', 'like', $term)));
                })
                ->with('customer')
                ->withCount('visits')
                ->withSum('visits', 'clicks_count')
                ->withCount([
                    'attributions as paid_purchases_count' => static fn ($query) => $query->where(static function ($query): void {
                        $query->whereNotNull('purchased_at')->orWhere('status', 'posted');
                    }),
                ])
                ->latest('id')
                ->limit(100)
                ->get(),
            'customers' => auth()->user()?->can('referrals.manage') && $this->showCodeForm && trim($this->customerSearch) !== ''
                ? Customer::query()
                    ->where(function ($query): void {
                        $term = '%'.trim($this->customerSearch).'%';
                        $query->where('name', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    })
                    ->orderBy('name')
                    ->orderBy('id')
                    ->limit(50)
                    ->get(['id', 'name', 'email'])
                : collect(),
            'activeCodeCount' => ReferralCode::query()->where('is_active', true)->count(),
            'reviewCount' => ReferralAttribution::query()->where('status', 'review')->count(),
            'postedRewardCount' => ReferralAttribution::query()->where('status', 'posted')->count(),
            'linkClicks' => (int) ReferralVisit::query()->sum('clicks_count'),
            'uniqueVisitors' => ReferralVisit::query()->count(),
            'paidPurchases' => ReferralAttribution::query()
                ->where(static function ($query): void {
                    $query->whereNotNull('purchased_at')->orWhere('status', 'posted');
                })
                ->count(),
            'defaultRewardPercentage' => $referrals->defaultRewardPercentage(),
            'defaultWindowDays' => $referrals->defaultWindowDays(),
        ])->layout('layouts.admin', [
            'title' => __('admin.referrals.title'),
        ]);
    }

    private function resetCodeForm(): void
    {
        $this->reset(['showCodeForm', 'editingCodeId', 'customerId', 'customerSearch', 'newCode', 'maxUses', 'rewardPercentage', 'windowDays', 'expiresAt']);
        $this->resetValidation();
    }
}
