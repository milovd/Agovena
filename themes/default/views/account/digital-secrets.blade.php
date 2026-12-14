<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @include('theme::account.partials.page-header', [
            'trail' => [['label' => __('digital-delivery::customer.title')]],
            'title' => __('digital-delivery::customer.title'),
            'lede' => __('digital-delivery::customer.lede'),
            'icon' => 'key',
        ])

        @if ($deliveries->isEmpty())
            <x-ag.empty :title="__('digital-delivery::customer.empty')">
                <x-slot:icon>
                    <x-ag.icon name="key" :size="22" />
                </x-slot:icon>
            </x-ag.empty>
        @else
            <div class="store-account-card-list" role="list">
                @foreach ($deliveries as $delivery)
                    @php
                        $revealed = $values[$delivery->id] ?? null;
                    @endphp
                    @include('theme::account.partials.entry', [
                        'title' => $delivery->product?->name ?? __('digital-delivery::customer.item'),
                        'meta' => [
                            __('digital-delivery::customer.order').': '.$delivery->order?->number,
                            $revealed === null && $delivery->isPendingManual() ? __('digital-delivery::customer.pending') : null,
                            $revealed === null && $delivery->isRevoked() ? __('digital-delivery::customer.revoked') : null,
                        ],
                        'extra' => $revealed !== null
                            ? new \Illuminate\Support\HtmlString('<p class="store-account-entry__code"><code class="store-code">'.e($revealed).'</code></p>')
                            : null,
                        'endText' => $delivery->granted_at?->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('j M Y'),
                    ])
                @endforeach
            </div>
        @endif
    </section>
</div>
