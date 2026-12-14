<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @include('theme::account.partials.page-header', [
            'trail' => [['label' => __('provisioning::customer.title')]],
            'title' => __('provisioning::customer.title'),
            'lede' => __('provisioning::customer.lede'),
            'icon' => 'server',
        ])

        @if (session('status'))
            <p class="store-alert store-alert--success" role="status">{{ session('status') }}</p>
        @endif

        @if ($instances->isEmpty())
            <x-ag.empty :title="__('provisioning::customer.empty')">
                <x-slot:icon>
                    <x-ag.icon name="server" :size="22" />
                </x-slot:icon>
            </x-ag.empty>
        @else
            <ul class="store-order-items" role="list">
                @foreach ($instances as $instance)
                    <li class="store-order-items__row" wire:key="customer-svc-{{ $instance->id }}">
                        <div>
                            <strong>
                                <a href="{{ route('customer.services.show', $instance) }}">
                                    {{ $instance->product?->name ?? $instance->number }}
                                </a>
                            </strong>
                            <p>{{ __('provisioning::customer.status') }}: {{ __('provisioning::status.'.$instance->status->value) }}</p>
                            @if ($instance->external_ref)
                                <p>{{ __('provisioning::customer.reference') }}: {{ $instance->external_ref }}</p>
                            @endif
                        </div>
                        <a class="store-btn store-btn--secondary" href="{{ route('customer.services.show', $instance) }}">
                            {{ __('provisioning::customer.manage') }}
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
