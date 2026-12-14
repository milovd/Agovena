@php
    $money = static fn (int $amount, string $currency): string => \App\Support\MoneyFormatter::format($amount, $currency);
    $statusBadge = match ($invoice->status->value) {
        'paid' => 'ag-badge--success',
        'void' => 'ag-badge--danger',
        default => 'ag-badge--info',
    };
@endphp

<div class="admin-page admin-invoice admin-page--invoice-show">
    <x-ag.page-header :heading="$invoice->number">
        <x-slot:breadcrumbs>
            <x-ag.breadcrumbs :items="[
                ['label' => __('admin.nav_groups.overview'), 'url' => route('admin.dashboard')],
                ['label' => __('admin.invoices.title'), 'url' => route('admin.invoices.index')],
                ['label' => $invoice->number],
            ]" />
        </x-slot:breadcrumbs>
        <x-slot:back>
            <x-ag.back :href="route('admin.invoices.index')" :label="__('admin.invoices.title')" />
        </x-slot:back>
        <div class="admin-invoice__summary">
            <span class="ag-badge {{ $statusBadge }}">{{ __('admin.invoices.status.'.$invoice->status->value) }}</span>
            <span>{{ __('admin.invoices.issued') }} {{ $invoice->issued_at?->format('Y-m-d') }}</span>
            @if ($invoice->due_at)
                <span>{{ __('admin.invoices.edit.due_at') }} {{ $invoice->due_at->format('Y-m-d') }}</span>
            @endif
            <span>{{ $money($invoice->total_amount, $invoice->currency) }}</span>
        </div>
        <p class="admin-page__lede">{{ __('admin.invoices.show_lede') }}</p>
        <x-slot:actions>
            <div class="admin-invoice__documents">
                <a class="ag-btn ag-btn--secondary" href="{{ route('admin.invoices.print', $invoice) }}">
                    {{ __('admin.invoices.print') }}
                </a>
                <a class="ag-btn ag-btn--primary" href="{{ route('admin.invoices.pdf', $invoice) }}">
                    {{ __('admin.invoices.download_pdf') }}
                </a>
                @if ($canDelete)
                    <button type="button" class="ag-icon-btn ag-icon-btn--header ag-icon-btn--danger" wire:click="startDelete" title="{{ __('admin.invoices.delete_action') }}" aria-label="{{ __('admin.invoices.delete_action') }} {{ $invoice->number }}"><x-ag.icon name="trash" :size="18" /></button>
                @endif
            </div>
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="ag-alert ag-alert--danger" role="alert">{{ session('error') }}</p>
    @endif

    <div class="ag-order-layout">
        <div class="ag-order-layout__main">
            <section class="ag-card admin-invoice__items" aria-labelledby="invoice-items-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="file-text" tone="blue" />
                    <h2 id="invoice-items-heading" class="ag-card__title">{{ __('admin.invoices.items') }}</h2>
                </header>
                <div class="ag-card__content">
                    <div class="ag-table-wrap">
                        <table class="ag-table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('common.product') }}</th>
                                    <th scope="col">{{ __('common.quantity') }}</th>
                                    <th scope="col">{{ __('common.total') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($invoice->items as $item)
                                    <tr>
                                        <td>{{ $item->label }}</td>
                                        <td>{{ $item->quantity }}</td>
                                        <td>{{ $money($item->line_total_amount, $item->currency) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <dl class="ag-dl ag-dl--totals">
                        <div>
                            <dt>{{ __('common.subtotal') }}</dt>
                            <dd>{{ $money($invoice->subtotal_amount, $invoice->currency) }}</dd>
                        </div>
                        @if ($invoice->discount_amount > 0)
                            <div>
                                <dt>{{ __('common.discount') }}</dt>
                                <dd>−{{ $money($invoice->discount_amount, $invoice->currency) }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt>{{ __('common.tax') }}</dt>
                            <dd>{{ $money($invoice->tax_amount, $invoice->currency) }}</dd>
                        </div>
                        <div class="ag-dl__total">
                            <dt>{{ __('common.total') }}</dt>
                            <dd>{{ $money($invoice->total_amount, $invoice->currency) }}</dd>
                        </div>
                    </dl>
                    <p class="ag-muted">{{ __('admin.invoices.immutable_hint') }}</p>
                </div>
            </section>

            @include('livewire.admin.invoices.partials.show-details')

            @if ($invoice->creditNotes->isNotEmpty())
                <section class="ag-card" aria-labelledby="invoice-credits-heading">
                    <header class="ag-card__header">
                        <x-ag.icon-tile name="file-text" tone="emerald" />
                        <h2 id="invoice-credits-heading" class="ag-card__title">{{ __('admin.credit_notes.title') }}</h2>
                    </header>
                    <div class="ag-card__content">
                        <ul class="ag-list">
                            @foreach ($invoice->creditNotes as $note)
                                <li class="ag-list__row">
                                    <div>
                                        <a href="{{ route('admin.credit-notes.show', $note) }}"><strong>{{ $note->number }}</strong></a>
                                        <p class="ag-muted">{{ $note->issued_at?->format('Y-m-d') }} · {{ $note->reason }}</p>
                                    </div>
                                    <strong>{{ $money($note->total_amount, $note->currency) }}</strong>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif

            @if ($invoice->debitNotes->isNotEmpty())
                <section class="ag-card" aria-labelledby="invoice-debits-heading">
                    <header class="ag-card__header">
                        <x-ag.icon-tile name="file-text" tone="amber" />
                        <h2 id="invoice-debits-heading" class="ag-card__title">{{ __('admin.debit_notes.title') }}</h2>
                    </header>
                    <div class="ag-card__content">
                        <ul class="ag-list">
                            @foreach ($invoice->debitNotes as $note)
                                <li class="ag-list__row">
                                    <div>
                                        <a href="{{ route('admin.debit-notes.show', $note) }}"><strong>{{ $note->number }}</strong></a>
                                        <p class="ag-muted">{{ $note->issued_at->format('Y-m-d') }} · {{ $note->reason }}</p>
                                    </div>
                                    <strong>{{ $money($note->total_amount, $note->currency) }}</strong>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif

            @if ($invoice->refunds->isNotEmpty())
                <section class="ag-card" aria-labelledby="invoice-refunds-heading">
                    <header class="ag-card__header">
                        <x-ag.icon-tile name="rotate-ccw" tone="cyan" />
                        <h2 id="invoice-refunds-heading" class="ag-card__title">{{ __('admin.refunds.history') }}</h2>
                    </header>
                    <div class="ag-card__content">
                        <ul class="ag-list">
                            @foreach ($invoice->refunds as $refund)
                                <li class="ag-list__row">
                                    <div>
                                        <strong>{{ $money($refund->amount, $refund->currency) }}</strong>
                                        <p class="ag-muted">
                                            {{ __('admin.refunds.status.'.$refund->status->value) }}
                                            · {{ $refund->created_at?->toDayDateTimeString() }}
                                            @if ($refund->reason)
                                                · {{ $refund->reason }}
                                            @endif
                                        </p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif
        </div>

        <aside class="ag-order-layout__side">
            <section class="ag-card admin-invoice__details" aria-labelledby="invoice-details-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="scroll-text" tone="violet" />
                    <h2 id="invoice-details-heading" class="ag-card__title">{{ __('admin.invoices.details') }}</h2>
                </header>
                <div class="ag-card__content">
                    <dl class="ag-dl">
                        <div>
                            <dt>{{ __('common.status') }}</dt>
                            <dd><span class="ag-badge {{ $statusBadge }}">{{ __('admin.invoices.status.'.$invoice->status->value) }}</span></dd>
                        </div>
                        <div>
                            <dt>{{ __('admin.invoices.issued') }}</dt>
                            <dd>{{ $invoice->issued_at?->format('Y-m-d') }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('admin.invoices.order') }}</dt>
                            @if ($invoice->order)
                                <dd><a href="{{ route('admin.orders.show', $invoice->order) }}">{{ $invoice->order->number }}</a></dd>
                            @else
                                <dd class="ag-muted">{{ __('admin.invoices.order_none') }}</dd>
                            @endif
                        </div>
                        <div>
                            <dt>{{ __('admin.invoices.credited') }}</dt>
                            <dd>{{ $money($invoice->creditedAmount(), $invoice->currency) }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('admin.invoices.remaining_creditable') }}</dt>
                            <dd>{{ $money($invoice->remainingCreditable(), $invoice->currency) }}</dd>
                        </div>
                        @if ($payment)
                            <div>
                                <dt>{{ __('admin.refunds.refunded') }}</dt>
                                <dd>{{ $money($payment->refundedAmount(), $payment->currency) }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('admin.refunds.remaining') }}</dt>
                                <dd>{{ $money($payment->remainingRefundable(), $payment->currency) }}</dd>
                            </div>
                        @endif
                        @foreach ($invoice->custom_properties_snapshot ?? [] as $property)
                            <div>
                                <dt>{{ $property['label'] ?? $property['key'] }}</dt>
                                <dd>{{ $property['value'] ?? '' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </section>

            @if ($canVoid || $canCredit || $canDebit || $canRefund)
                <section class="ag-card admin-invoice__financial-actions" aria-labelledby="invoice-actions-heading">
                    <header class="ag-card__header">
                        <x-ag.icon-tile name="wallet" tone="emerald" />
                        <h2 id="invoice-actions-heading" class="ag-card__title">{{ __('admin.invoices.actions') }}</h2>
                    </header>
                    <div class="ag-card__content">
                        {{-- Each action says what it does; the button alone (Void, Debit note) is not self-explanatory. --}}
                        <div class="admin-invoice__actions">
                            @if ($canCredit)
                                <div class="admin-invoice__action">
                                    <a class="ag-btn ag-btn--secondary" href="{{ route('admin.invoices.credit', $invoice) }}">
                                        {{ __('admin.credit_notes.issue') }}
                                    </a>
                                    <p class="admin-invoice__action-help">{{ __('admin.invoices.action_help.credit') }}</p>
                                </div>
                            @endif

                            @if ($canDebit)
                                <div class="admin-invoice__action">
                                    <a class="ag-btn ag-btn--secondary" href="{{ route('admin.invoices.debit', $invoice) }}">
                                        {{ __('admin.debit_notes.issue') }}
                                    </a>
                                    <p class="admin-invoice__action-help">{{ __('admin.invoices.action_help.debit') }}</p>
                                </div>
                            @endif

                            @if ($canVoid)
                                <div class="admin-invoice__action">
                                    <button type="button" class="ag-btn ag-btn--danger-outline" wire:click="startVoid">
                                        {{ __('admin.invoices.void_action') }}
                                    </button>
                                    <p class="admin-invoice__action-help">{{ __('admin.invoices.action_help.void') }}</p>
                                </div>
                            @endif

                            @if ($canRefund)
                                @if (! $confirmingRefund)
                                    <div class="admin-invoice__action">
                                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="startRefund">
                                            {{ __('admin.refunds.record') }}
                                        </button>
                                        <p class="admin-invoice__action-help">{{ __('admin.invoices.action_help.refund') }}</p>
                                    </div>
                                @else
                                    <div class="ag-confirm" role="dialog" aria-labelledby="confirm-refund-title" aria-modal="true">
                                        <h4 id="confirm-refund-title">{{ __('admin.refunds.confirm_title') }}</h4>
                                        <p>{{ __('admin.refunds.confirm_text') }}</p>
                                        @error('refundPayment') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                        <div class="ag-field">
                                            <label class="ag-field__label" for="refund-amount">{{ __('admin.refunds.amount') }}</label>
                                            <input id="refund-amount" class="ag-input" type="text" wire:model="refundAmount" inputmode="decimal">
                                            @error('refundAmount') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                        </div>
                                        <div class="ag-field">
                                            <label class="ag-field__label" for="refund-reason">{{ __('admin.refunds.reason') }}</label>
                                            <textarea id="refund-reason" class="ag-input" rows="3" wire:model="refundReason"></textarea>
                                            @error('refundReason') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                        </div>
                                        @if ($invoice->creditNotes->isNotEmpty())
                                            <div class="ag-field">
                                                <label class="ag-field__label" for="refund-credit-note">{{ __('admin.refunds.credit_note_optional') }}</label>
                                                <select id="refund-credit-note" class="ag-select" wire:model="refundCreditNoteId">
                                                    <option value="">{{ __('admin.refunds.no_credit_note') }}</option>
                                                    @foreach ($invoice->creditNotes as $note)
                                                        <option value="{{ $note->id }}">{{ $note->number }}</option>
                                                    @endforeach
                                                </select>
                                                @error('refundCreditNoteId') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                            </div>
                                        @endif
                                        <div class="ag-confirm__actions">
                                            <button type="button" class="ag-btn ag-btn--primary" wire:click="recordRefund">{{ __('common.confirm') }}</button>
                                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelRefund">{{ __('common.cancel') }}</button>
                                        </div>
                                    </div>
                                @endif
                            @endif
                        </div>
                    </div>
                </section>
            @endif
        </aside>
    </div>

    @if ($canUpdate)
        {{-- One save for the editable details, shown once something changed (same bar as the order page). --}}
        <div @class(['admin-order__savebar', 'is-dirty' => $isDirty]) wire:dirty.class="is-visible" role="region" aria-label="{{ __('admin.invoices.unsaved') }}">
            <span class="admin-order__savebar-text">{{ __('admin.invoices.unsaved') }}</span>
            <button type="button" class="ag-icon-btn" wire:click="resetForm" title="{{ __('admin.invoices.discard') }}" aria-label="{{ __('admin.invoices.discard') }}">
                <x-ag.icon name="rotate-ccw" :size="16" />
            </button>
            <button type="button" class="ag-btn ag-btn--primary" wire:click="save" wire:loading.attr="disabled" wire:target="save">
                <x-ag.icon name="check" :size="16" /> {{ __('common.save') }}
            </button>
        </div>
    @endif

    @include('livewire.admin.partials.confirm-password-modal')

    @if ($confirmingVoid && $canVoid)
        <div class="ag-modal" role="dialog" aria-modal="true" aria-labelledby="void-invoice-title">
            <div class="ag-modal__backdrop" wire:click="cancelVoid"></div>
            <div class="ag-modal__panel">
                <h2 id="void-invoice-title" class="ag-modal__title">{{ __('admin.invoices.void_confirm_title', ['number' => $invoice->number]) }}</h2>
                <ul class="ag-modal__text admin-invoice__void-points">
                    <li>{{ __('admin.invoices.void_points.kept') }}</li>
                    <li>{{ __('admin.invoices.void_points.cancelled') }}</li>
                    <li>{{ __('admin.invoices.void_points.final') }}</li>
                </ul>
                <div class="ag-modal__actions">
                    <button type="button" class="ag-btn ag-btn--danger" wire:click="voidInvoice">{{ __('admin.invoices.void_action') }}</button>
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelVoid">{{ __('common.cancel') }}</button>
                </div>
            </div>
        </div>
    @endif

    @if ($confirmingDelete && $canDelete)
        <div class="ag-modal" role="dialog" aria-modal="true" aria-labelledby="delete-invoice-title">
            <div class="ag-modal__backdrop" wire:click="cancelDelete"></div>
            <div class="ag-modal__panel">
                <h2 id="delete-invoice-title" class="ag-modal__title">{{ __('admin.invoices.delete_confirm_title') }}</h2>
                <p class="ag-modal__text">{{ __('admin.invoices.delete_confirm_text') }}</p>
                <div class="ag-modal__actions">
                    <button type="button" class="ag-btn ag-btn--danger" wire:click="deleteInvoice">{{ __('admin.invoices.delete_action') }}</button>
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelDelete">{{ __('common.cancel') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
