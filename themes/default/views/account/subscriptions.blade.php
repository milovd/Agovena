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
            <ul class="store-order-items" role="list">
                @foreach ($subscriptions as $subscription)
                    <li class="store-order-items__row" wire:key="customer-sub-{{ $subscription->id }}">
                        <div>
                            <strong>
                                <a href="{{ route('customer.subscriptions.show', $subscription) }}">
                                    {{ $subscription->product?->name ?? $subscription->number }}
                                </a>
                            </strong>
                            <p>{{ __('subscriptions::customer.status') }}: {{ __('subscriptions::status.'.$subscription->status->value) }}</p>
                            <p>{{ __('subscriptions::customer.next_renewal') }}: {{ $subscription->next_billing_at?->toDateString() ?? '-' }}</p>
                            <p>{{ __('subscriptions::customer.price') }}:
                                {{ \App\Support\MoneyFormatter::formatDisplay($subscription->price_amount * $subscription->quantity, $subscription->currency) }}
                            </p>
                            @if ($subscription->cancel_at_period_end)
                                <p class="store-muted">{{ __('subscriptions::customer.ends_at_period') }}</p>
                            @endif
                        </div>
                        <a class="store-btn store-btn--secondary" href="{{ route('customer.subscriptions.show', $subscription) }}">
                            {{ __('subscriptions::customer.manage') }}
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
