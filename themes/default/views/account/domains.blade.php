<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @include('theme::account.partials.page-header', [
            'trail' => [['label' => __('domains::customer.title')]],
            'title' => __('domains::customer.title'),
            'lede' => __('domains::customer.lede'),
            'icon' => 'globe',
        ])

        @if ($registrations->isEmpty())
            <x-ag.empty :title="__('domains::customer.empty')">
                <x-slot:icon>
                    <x-ag.icon name="globe" :size="22" />
                </x-slot:icon>
            </x-ag.empty>
        @else
            <ul class="store-order-items" role="list">
                @foreach ($registrations as $registration)
                    <li class="store-order-items__row" wire:key="customer-domain-{{ $registration->id }}">
                        <div>
                            <strong><a href="{{ route('customer.domains.show', $registration) }}">{{ $registration->domain_name ?? __('domains::customer.awaiting_domain') }}</a></strong>
                            <p>{{ __('domains::customer.status') }}: {{ __('domains::status.'.$registration->status->value) }}</p>
                            @if ($registration->expires_at)
                                <p>{{ __('domains::customer.expires') }}: {{ $registration->expires_at->toDateString() }}</p>
                            @endif
                        </div>
                        @if ($registration->status->value === 'active')
                            <a class="store-btn store-btn--secondary" href="{{ route('customer.domains.show', $registration) }}">{{ __('domains::customer.open') }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
