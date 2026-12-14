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
            <div class="store-account-card-list" role="list">
                @foreach ($registrations as $registration)
                    @php
                        $statusKey = 'domains::customer.statuses.'.$registration->status->value;
                    @endphp
                    @include('theme::account.partials.entry', [
                        'title' => $registration->domain_name ?? __('domains::customer.awaiting_domain'),
                        'meta' => [$registration->expires_at ? __('domains::customer.expires').': '.$registration->expires_at->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('j F Y') : null],
                        'status' => trans()->has($statusKey) ? __($statusKey) : \Illuminate\Support\Str::headline($registration->status->value),
                        'tone' => match ($registration->status->value) {
                            'active' => 'success',
                            'expired', 'cancelled' => 'muted',
                            default => 'warning',
                        },
                        'url' => route('customer.domains.show', $registration),
                        'linkLabel' => __('domains::customer.open'),
                    ])
                @endforeach
            </div>
        @endif
    </section>
</div>
