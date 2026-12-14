<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @include('theme::account.partials.page-header', [
            'trail' => [['label' => __('customer.account.invoices_title')]],
            'title' => __('customer.account.invoices_title'),
            'lede' => __('customer.account.invoices_lede'),
            'icon' => 'file-text',
        ])

        @if ($invoices->isEmpty())
            <x-ag.empty :title="__('customer.account.no_invoices')">
                <x-slot:icon>
                    <x-ag.icon name="file-text" :size="22" />
                </x-slot:icon>
                <x-slot:description>{{ __('customer.account.no_invoices_hint') }}</x-slot:description>
            </x-ag.empty>
        @else
            <div class="store-account-card-list" role="list">
                @foreach ($invoices as $invoice)
                    @include('theme::account.partials.entry', [
                        'title' => $invoice->number,
                        'meta' => [$invoice->issued_at?->timezone(config('app.timezone'))?->locale(app()->getLocale())->translatedFormat('j F Y')],
                        'status' => __('customer.account.invoice_statuses.'.$invoice->status->value),
                        'tone' => match ($invoice->status->value) {
                            'paid' => 'success',
                            'void' => 'muted',
                            default => 'warning',
                        },
                        'amount' => \App\Support\MoneyFormatter::formatDisplay($invoice->total_amount, $invoice->currency),
                        'url' => route('customer.invoices.show', $invoice),
                        'linkLabel' => __('customer.account.view_invoice'),
                    ])
                @endforeach
            </div>
            <div class="store-account-panel__pagination">{{ $invoices->links() }}</div>
        @endif

        <section class="store-account-dashboard__recent" aria-labelledby="credit-notes-heading">
            <div class="store-account-dashboard__recent-head">
                <h2 id="credit-notes-heading" class="store-account-dashboard__section-title">{{ __('customer.account.credit_notes_title') }}</h2>
            </div>

            @if ($creditNotes->isEmpty())
                <p class="store-account-panel__empty">{{ __('customer.account.no_credit_notes') }}</p>
            @else
                <div class="store-account-card-list" role="list">
                    @foreach ($creditNotes as $creditNote)
                        @include('theme::account.partials.entry', [
                            'title' => $creditNote->number,
                            'meta' => [$creditNote->issued_at?->timezone(config('app.timezone'))?->locale(app()->getLocale())->translatedFormat('j F Y')],
                            'amount' => \App\Support\MoneyFormatter::formatDisplay($creditNote->total_amount, $creditNote->currency),
                            'url' => route('customer.credit-notes.show', $creditNote),
                            'linkLabel' => __('customer.account.view_credit_note'),
                        ])
                    @endforeach
                </div>
                <div class="store-account-panel__pagination">{{ $creditNotes->links() }}</div>
            @endif
        </section>
    </section>
</div>
