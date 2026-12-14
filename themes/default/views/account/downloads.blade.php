<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @include('theme::account.partials.page-header', [
            'trail' => [['label' => __('digital::customer.title')]],
            'title' => __('digital::customer.title'),
            'lede' => __('digital::customer.lede'),
            'icon' => 'download',
        ])

        @if ($entitlements->isEmpty())
            <x-ag.empty :title="__('digital::customer.empty')">
                <x-slot:icon>
                    <x-ag.icon name="download" :size="22" />
                </x-slot:icon>
            </x-ag.empty>
        @else
            <div class="store-account-card-list" role="list">
                @foreach ($entitlements as $entitlement)
                    @include('theme::account.partials.entry', [
                        'title' => $entitlement->asset?->label ?? __('digital::customer.file'),
                        'meta' => [
                            __('digital::customer.order').': '.$entitlement->order?->number,
                            $entitlement->download_limit !== null ? __('digital::customer.remaining', ['count' => $entitlement->remainingDownloads()]) : null,
                        ],
                        'endText' => $entitlement->canDownload() ? null : __('digital::customer.exhausted'),
                        'url' => $entitlement->canDownload() ? route('customer.downloads.file', $entitlement->token) : null,
                        'icon' => 'download',
                        'linkLabel' => __('digital::customer.download'),
                    ])
                @endforeach
            </div>
        @endif
    </section>
</div>
