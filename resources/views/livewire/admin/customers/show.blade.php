@php
    $nameParts = collect(preg_split('/\s+/', trim($customer->name)) ?: [])->filter();
    $initials = $nameParts->take(2)->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $formatMoney = static fn (int $amount, string $currency): string => \App\Support\MoneyFormatter::format($amount, $currency);
@endphp

<div class="admin-page customer-workspace">
    <x-ag.page-header :heading="$customer->name">
        <p class="customer-workspace__summary">
            <span>{{ $customer->email }}</span>
            <span aria-hidden="true">·</span>
            <span>{{ __('admin.customers.customer_since', ['date' => $customer->created_at?->format('d M Y')]) }}</span>
        </p>
        <x-slot:breadcrumbs>
            <x-ag.breadcrumbs :items="[
                ['label' => __('admin.nav_groups.overview'), 'url' => route('admin.dashboard')],
                ['label' => __('admin.customers.title'), 'url' => route('admin.customers.index')],
                ['label' => $customer->name],
            ]" />
        </x-slot:breadcrumbs>
        <x-slot:back>
            <x-ag.back :href="route('admin.customers.index')" :label="__('admin.customers.back')" />
        </x-slot:back>
        <x-slot:actions>
            @if ($customer->anonymized_at)
                <span class="ag-badge">{{ __('admin.customers.anonymized_badge') }}</span>
            @elseif ($customer->deletion_requested_at)
                <span class="ag-badge ag-badge--warning">{{ __('admin.customers.deletion_requested_badge') }}</span>
            @endif
            @if ($user?->hasVerifiedEmail())
                <span class="ag-badge ag-badge--success">{{ __('admin.customers.email_verified') }}</span>
            @else
                <span class="ag-badge ag-badge--warning">{{ __('admin.customers.email_unverified') }}</span>
            @endif
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif

    <div class="ag-metrics customer-workspace__metrics" role="list" aria-label="{{ __('admin.customers.summary_aria') }}">
        <x-ag.metric-card icon="shopping-bag" tone="blue" :label="__('admin.orders.title')" :value="$stats['orders']" :hint="__('admin.customers.summary_orders')" />
        <x-ag.metric-card icon="file-text" tone="violet" :label="__('admin.invoices.title')" :value="$stats['invoices']" :hint="__('admin.customers.summary_invoices')" />
        <x-ag.metric-card icon="ticket" tone="amber" :label="__('admin.tickets.title')" :value="$stats['tickets']" :hint="__('admin.customers.summary_tickets')" />
        <x-ag.metric-card icon="wallet" tone="emerald" :label="__('admin.customers.credit_heading')" :value="$formatMoney($balanceAmount, $currency)" :hint="__('admin.customers.summary_credit')" />
    </div>

    <div class="customer-workspace__layout">
        <main class="customer-workspace__main">
            @include('livewire.admin.customers.partials.show-profile')

            @include('livewire.admin.customers.partials.show-activity')

            <section class="ag-card customer-workspace__card" aria-labelledby="capabilities-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="puzzle" tone="indigo" />
                    <h2 id="capabilities-heading" class="ag-card__title">{{ __('admin.customers.capabilities_heading') }}</h2>
                    <p class="ag-card__description">{{ __('admin.customers.capabilities_lede') }}</p>
                </header>
                <div class="ag-card__content customer-workspace__capabilities">
                    @forelse ($customerDetailSections ?? [] as $section)
                        @if ($section->permission === null || auth()->user()?->can($section->permission))
                            @livewire($section->component, ['customer' => $customer], key($section->id.'-'.$customer->id))
                        @endif
                    @empty
                        <p class="customer-workspace__empty">{{ __('admin.customers.no_capability_sections') }}</p>
                    @endforelse
                </div>
            </section>
        </main>

        <aside class="customer-workspace__sidebar">
            @include('livewire.admin.customers.partials.show-security')

            @include('livewire.admin.customers.partials.show-credits')

            @include('livewire.admin.customers.partials.show-access')

            @include('livewire.admin.customers.partials.show-danger-zone')
        </aside>
    </div>

    @include('livewire.admin.partials.confirm-password-modal')
</div>