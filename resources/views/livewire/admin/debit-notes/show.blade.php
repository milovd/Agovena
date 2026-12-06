<div class="admin-page admin-invoice">
    <x-ag.page-header
        :heading="$debitNote->number"
        :lede="__('admin.debit_notes.show_lede')"
    >
        <x-slot:back>
            <x-ag.back :href="route('admin.invoices.show', $debitNote->invoice)" :label="$debitNote->invoice->number" />
        </x-slot:back>
        <x-slot:actions>
            <a class="ag-btn ag-btn--secondary" href="{{ route('admin.debit-notes.print', $debitNote) }}">
                {{ __('admin.debit_notes.print') }}
            </a>
            <a class="ag-btn ag-btn--primary" href="{{ route('admin.debit-notes.pdf', $debitNote) }}">
                {{ __('admin.debit_notes.download_pdf') }}
            </a>
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif

    <div class="ag-grid ag-grid--2">
        <section class="ag-section" aria-labelledby="debit-items-heading">
            <h2 id="debit-items-heading" class="ag-section__title">{{ __('admin.invoices.items') }}</h2>
            <ul class="ag-list">
                @foreach ($debitNote->items as $item)
                    <li class="ag-list__row">
                        <div>
                            <strong>{{ $item->label }}</strong>
                            <p class="ag-muted">× {{ $item->quantity }}</p>
                        </div>
                        <strong>{{ \App\Support\MoneyFormatter::format($item->line_total_amount, $item->currency) }}</strong>
                    </li>
                @endforeach
            </ul>
            <dl class="ag-dl">
                <div><dt>{{ __('common.subtotal') }}</dt><dd>{{ \App\Support\MoneyFormatter::format($debitNote->subtotal_amount, $debitNote->currency) }}</dd></div>
                <div><dt>{{ __('common.tax') }}</dt><dd>{{ \App\Support\MoneyFormatter::format($debitNote->tax_amount, $debitNote->currency) }}</dd></div>
            </dl>
            <p class="ag-total">
                <span>{{ __('common.total') }}</span>
                <strong>{{ \App\Support\MoneyFormatter::format($debitNote->total_amount, $debitNote->currency) }}</strong>
            </p>
        </section>

        <section class="ag-section" aria-labelledby="debit-details-heading">
            <h2 id="debit-details-heading" class="ag-section__title">{{ __('admin.invoices.details') }}</h2>
            <dl class="ag-dl">
                <div>
                    <dt>{{ __('common.status') }}</dt>
                    <dd><span class="ag-badge ag-badge--info">{{ __('admin.debit_notes.status.'.$debitNote->status->value) }}</span></dd>
                </div>
                <div><dt>{{ __('admin.invoices.issued') }}</dt><dd>{{ $debitNote->issued_at->format('Y-m-d') }}</dd></div>
                <div>
                    <dt>{{ __('admin.invoices.number') }}</dt>
                    <dd><a href="{{ route('admin.invoices.show', $debitNote->invoice) }}">{{ $debitNote->invoice->number }}</a></dd>
                </div>
                @if ($debitNote->order)
                    <div>
                        <dt>{{ __('admin.invoices.order') }}</dt>
                        <dd><a href="{{ route('admin.orders.show', $debitNote->order) }}">{{ $debitNote->order->number }}</a></dd>
                    </div>
                @endif
                <div><dt>{{ __('admin.debit_notes.reason') }}</dt><dd>{{ $debitNote->reason }}</dd></div>
                <div><dt>{{ __('common.customer') }}</dt><dd>{{ $debitNote->customer_name }} · {{ $debitNote->customer_email }}</dd></div>
            </dl>
        </section>
    </div>
</div>
