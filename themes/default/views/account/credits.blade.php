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
            <div class="store-account-card-list" role="list">
                @foreach ($entries as $entry)
                    @include('theme::account.partials.entry', [
                        'title' => __('customer.credits.'.$entry->entry_type),
                        'meta' => [
                            $entry->reason,
                            $entry->created_at?->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('j F Y'),
                        ],
                        'amount' => ($entry->entry_type === 'debit' ? '−' : '+').\App\Support\MoneyFormatter::format(\App\Agovena\Money\Money::of($entry->amount, $balance->currency)),
                    ])
                @endforeach
            </div>

            <div class="store-account-panel__pagination">
                {{ $entries->links() }}
            </div>
        @endif
    </section>
</div>
