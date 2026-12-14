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
            <ul class="store-order-items" role="list">
                @foreach ($entitlements as $entitlement)
                    <li class="store-order-items__row" wire:key="entitlement-{{ $entitlement->id }}">
                        <div>
                            <strong>{{ $entitlement->asset?->label ?? __('digital::customer.file') }}</strong>
                            <p>
                                {{ __('digital::customer.order') }}:
                                {{ $entitlement->order?->number }}
                            </p>
                            @if ($entitlement->download_limit !== null)
                                <p>{{ __('digital::customer.remaining', ['count' => $entitlement->remainingDownloads()]) }}</p>
                            @endif
                        </div>
                        @if ($entitlement->canDownload())
                            <a class="store-btn store-btn--secondary" href="{{ route('customer.downloads.file', $entitlement->token) }}">
                                {{ __('digital::customer.download') }}
                            </a>
                        @else
                            <span class="store-muted">{{ __('digital::customer.exhausted') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
