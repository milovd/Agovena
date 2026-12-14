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
            <div class="store-account-card-list" role="list">
                @foreach ($instances as $instance)
                    @include('theme::account.partials.entry', [
                        'title' => $instance->product?->name ?? $instance->number,
                        'meta' => [$instance->external_ref ? __('provisioning::customer.reference').': '.$instance->external_ref : null],
                        'status' => __('provisioning::status.'.$instance->status->value),
                        'tone' => match ($instance->status->value) {
                            'active' => 'success',
                            'terminated' => 'muted',
                            default => 'warning',
                        },
                        'url' => route('customer.services.show', $instance),
                        'linkLabel' => __('provisioning::customer.manage'),
                    ])
                @endforeach
            </div>
        @endif
    </section>
</div>
