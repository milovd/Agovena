<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @component('theme::account.partials.page-header', [
            'trail' => [['label' => __('customer.tickets.heading')]],
            'title' => __('customer.tickets.heading'),
            'lede' => __('customer.tickets.lede'),
            'icon' => 'mail',
        ])
            @slot('aside')
                <a class="store-btn store-btn--primary" href="{{ route('customer.tickets.create') }}">
                    {{ __('customer.tickets.create') }}
                </a>
            @endslot
        @endcomponent

        @if ($tickets->isEmpty())
            <x-ag.empty :title="__('customer.tickets.empty')">
                <x-slot:icon>
                    <x-ag.icon name="mail" :size="22" />
                </x-slot:icon>
                <x-slot:description>{{ __('customer.tickets.empty_hint') }}</x-slot:description>
            </x-ag.empty>
        @else
            <div class="store-account-card-list" role="list">
                @foreach ($tickets as $ticket)
                    @php
                        $when = $ticket->last_reply_at ?? $ticket->updated_at ?? $ticket->created_at;
                    @endphp
                    @include('theme::account.partials.entry', [
                        'title' => $ticket->subject,
                        'meta' => [
                            $ticket->number.' · '.__('customer.tickets.priority.'.$ticket->priority->value),
                            $when?->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('j M Y H:i'),
                        ],
                        'status' => __('customer.tickets.status.'.$ticket->status->value),
                        'tone' => match ($ticket->status->value) {
                            'answered' => 'success',
                            'closed' => 'muted',
                            default => 'warning',
                        },
                        'url' => route('customer.tickets.show', $ticket),
                        'linkLabel' => $ticket->subject,
                    ])
                @endforeach
            </div>
            <div class="store-account-panel__pagination">{{ $tickets->links() }}</div>
        @endif
    </section>
</div>
