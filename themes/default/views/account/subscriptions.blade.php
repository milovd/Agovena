<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @include('theme::account.partials.page-header', [
            'trail' => [['label' => __('subscriptions::customer.title')]],
            'title' => __('subscriptions::customer.title'),
            'lede' => __('subscriptions::customer.lede'),
            'icon' => 'repeat',
        ])

        @if (session('status'))
            <p class="store-alert store-alert--success" role="status">{{ session('status') }}</p>
        @endif

        @if ($subscriptions->isEmpty())
            <x-ag.empty :title="__('subscriptions::customer.empty')">
                <x-slot:icon>
                    <x-ag.icon name="repeat" :size="22" />
                </x-slot:icon>
            </x-ag.empty>
        @else
            <div class="store-account-card-list" role="list">
                @foreach ($subscriptions as $subscription)
                    @include('theme::account.partials.entry', [
                        'title' => $subscription->product?->name ?? $subscription->number,
                        'meta' => [
                            __('subscriptions::customer.next_renewal').': '.($subscription->next_billing_at?->toDateString() ?? '-'),
                            $subscription->cancel_at_period_end ? __('subscriptions::customer.ends_at_period') : null,
                        ],
                        'status' => __('subscriptions::status.'.$subscription->status->value),
                        'tone' => match ($subscription->status->value) {
                            'active' => 'success',
                            'cancelled', 'ended' => 'muted',
                            default => 'warning',
                        },
                        'amount' => \App\Support\MoneyFormatter::formatDisplay($subscription->price_amount * $subscription->quantity, $subscription->currency),
                        'url' => route('customer.subscriptions.show', $subscription),
                        'linkLabel' => __('subscriptions::customer.manage'),
                    ])
                @endforeach
            </div>
        @endif
    </section>
</div>
