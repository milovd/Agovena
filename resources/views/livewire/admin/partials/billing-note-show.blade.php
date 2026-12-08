{{-- Credit note and debit note detail: same anatomy as the invoice page. Expects $note and $type ('credit' or 'debit'). --}}
@php
    $ns = $type === 'debit' ? 'admin.debit_notes' : 'admin.credit_notes';
    $routePrefix = $type === 'debit' ? 'admin.debit-notes' : 'admin.credit-notes';
    $money = static fn (int $amount, string $currency): string => \App\Support\MoneyFormatter::format($amount, $currency);
@endphp

<div class="admin-page admin-invoice admin-note admin-note--{{ $type }}">
    <x-ag.page-header :heading="$note->number">
        <x-slot:back>
            <x-ag.back :href="route('admin.invoices.show', $note->invoice)" :label="$note->invoice->number" />
        </x-slot:back>
        <div class="admin-invoice__summary">
            <x-ag.badge variant="info">{{ __($ns.'.status.'.$note->status->value) }}</x-ag.badge>
            <span>{{ __('admin.invoices.issued') }} {{ $note->issued_at?->format('Y-m-d') }}</span>
            <span>{{ $money($note->total_amount, $note->currency) }}</span>
        </div>
        <p class="admin-page__lede">{{ __($ns.'.show_lede') }}</p>
        <x-slot:actions>
            <div class="admin-invoice__documents">
                <a class="ag-btn ag-btn--secondary" href="{{ route($routePrefix.'.print', $note) }}">
                    {{ __($ns.'.print') }}
                </a>
                <a class="ag-btn ag-btn--primary" href="{{ route($routePrefix.'.pdf', $note) }}">
                    {{ __($ns.'.download_pdf') }}
                </a>
            </div>
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif

    <div class="ag-order-layout">
        <div class="ag-order-layout__main">
            <section class="ag-card admin-invoice__items" aria-labelledby="note-items-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="file-text" tone="blue" />
                    <h2 id="note-items-heading" class="ag-card__title">{{ __('admin.invoices.items') }}</h2>
                </header>
                <div class="ag-card__content">
                    @if ($note->items->isEmpty())
                        <x-ag.empty :title="__('admin.invoices.no_lines')" />
                    @else
                        <div class="ag-table-wrap" role="region" aria-labelledby="note-items-heading" tabindex="0">
                            <table class="ag-table">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('common.description') }}</th>
                                        <th scope="col">{{ __('common.quantity') }}</th>
                                        <th scope="col">{{ __('common.total') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($note->items as $item)
                                        <tr wire:key="note-item-{{ $item->id }}">
                                            <td>{{ $item->label }}</td>
                                            <td>{{ $item->quantity }}</td>
                                            <td>{{ $money($item->line_total_amount, $item->currency) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    <dl class="ag-dl ag-dl--totals">
                        <div>
                            <dt>{{ __('common.subtotal') }}</dt>
                            <dd>{{ $money($note->subtotal_amount, $note->currency) }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('common.tax') }}</dt>
                            <dd>{{ $money($note->tax_amount, $note->currency) }}</dd>
                        </div>
                        <div class="ag-dl__total">
                            <dt>{{ __('common.total') }}</dt>
                            <dd>{{ $money($note->total_amount, $note->currency) }}</dd>
                        </div>
                    </dl>
                </div>
            </section>
        </div>

        <aside class="ag-order-layout__side">
            <section class="ag-card admin-invoice__details" aria-labelledby="note-details-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="scroll-text" tone="violet" />
                    <h2 id="note-details-heading" class="ag-card__title">{{ __('admin.invoices.details') }}</h2>
                </header>
                <div class="ag-card__content">
                    <dl class="ag-dl">
                        <div>
                            <dt>{{ __('common.status') }}</dt>
                            <dd><x-ag.badge variant="info">{{ __($ns.'.status.'.$note->status->value) }}</x-ag.badge></dd>
                        </div>
                        <div>
                            <dt>{{ __('admin.invoices.issued') }}</dt>
                            <dd>{{ $note->issued_at?->format('Y-m-d') }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('admin.invoices.number') }}</dt>
                            <dd><a href="{{ route('admin.invoices.show', $note->invoice) }}">{{ $note->invoice->number }}</a></dd>
                        </div>
                        @if ($note->order)
                            <div>
                                <dt>{{ __('admin.invoices.order') }}</dt>
                                <dd><a href="{{ route('admin.orders.show', $note->order) }}">{{ $note->order->number }}</a></dd>
                            </div>
                        @endif
                        <div>
                            <dt>{{ __($ns.'.reason') }}</dt>
                            <dd>{{ $note->reason }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('common.customer') }}</dt>
                            <dd>{{ $note->customer_name }} · {{ $note->customer_email }}</dd>
                        </div>
                        @if ($note->billing_line1)
                            <div>
                                <dt>{{ __('admin.invoices.billing') }}</dt>
                                <dd>
                                    {{ $note->billing_name }}<br>
                                    @if ($note->billing_company){{ $note->billing_company }}<br>@endif
                                    {{ $note->billing_line1 }}<br>
                                    @if ($note->billing_line2){{ $note->billing_line2 }}<br>@endif
                                    {{ $note->billing_postal_code }} {{ $note->billing_city }}<br>
                                    @if ($note->billing_region){{ $note->billing_region }}<br>@endif
                                    {{ $note->billing_country }}
                                    @if ($note->billing_phone)<br>{{ $note->billing_phone }}@endif
                                </dd>
                            </div>
                        @endif
                        @foreach ($note->custom_properties_snapshot ?? [] as $property)
                            <div>
                                <dt>{{ $property['label'] ?? $property['key'] }}</dt>
                                <dd>{{ $property['value'] ?? '' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </section>
        </aside>
    </div>
</div>
