<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @include('theme::account.partials.page-header', [
            'trail' => [['label' => __('events::customer.title')]],
            'title' => __('events::customer.title'),
            'lede' => __('events::customer.lede'),
            'icon' => 'ticket',
        ])

        @if ($tickets->isEmpty())
            <x-ag.empty :title="__('events::customer.empty')">
                <x-slot:icon>
                    <x-ag.icon name="ticket" :size="22" />
                </x-slot:icon>
            </x-ag.empty>
        @else
            <div class="store-account-card-list" role="list">
                @foreach ($tickets as $ticket)
                    @include('theme::account.partials.entry', [
                        'title' => $ticket->event?->name,
                        'meta' => [
                            $ticket->performance?->starts_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                            $ticket->number,
                        ],
                        'status' => __('events::customer.status_'.$ticket->status->value),
                        'tone' => match ($ticket->status->value) {
                            'issued' => 'success',
                            'void' => 'muted',
                            default => 'warning',
                        },
                        'url' => route('customer.event-tickets.show', $ticket),
                        'linkLabel' => __('events::customer.view'),
                    ])
                @endforeach
            </div>
        @endif
    </section>
</div>
