<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @component('theme::account.partials.page-header', [
            'trail' => [['label' => __('customer.credits.heading')]],
            'title' => __('customer.credits.heading'),
            'lede' => __('customer.credits.lede'),
            'icon' => 'coins',
        ])
            @slot('aside')
                <strong class="store-support-hero__balance">{{ \App\Support\MoneyFormatter::format($balance) }}</strong>
            @endslot
        @endcomponent

        @if ($entries->isEmpty())
            <x-ag.empty :title="__('customer.credits.empty')">
                <x-slot:icon>
                    <x-ag.icon name="coins" :size="22" />
                </x-slot:icon>
            </x-ag.empty>
        @else
            <div role="list">
                @foreach ($entries as $entry)
                    <div class="store-account-row" role="listitem">
                        <span><strong>{{ __('customer.credits.'.$entry->entry_type) }}</strong><small>{{ $entry->reason }}</small></span>
                        <span>{{ $entry->entry_type === 'debit' ? '−' : '+' }}{{ \App\Support\MoneyFormatter::format(\App\Agovena\Money\Money::of($entry->amount, $balance->currency)) }}</span>
                    </div>
                @endforeach
            </div>

            <div class="store-account-panel__pagination">
                {{ $entries->links() }}
            </div>
        @endif
    </section>
</div>
