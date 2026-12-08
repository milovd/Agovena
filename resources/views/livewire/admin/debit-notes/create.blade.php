<div class="admin-page admin-note admin-note--debit">
    <x-ag.page-header
        :heading="__('admin.debit_notes.create_title', ['number' => $invoice->number])"
        :lede="__('admin.debit_notes.create_lede')"
    >
        <x-slot:back>
            <x-ag.back :href="route('admin.invoices.show', $invoice)" :label="$invoice->number" />
        </x-slot:back>
    </x-ag.page-header>

    @if ($errors->any())
        <div class="ag-alert ag-alert--danger" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="ag-card admin-note__form" aria-labelledby="debit-note-heading">
        <header class="ag-card__header">
            <x-ag.icon-tile name="file-text" tone="amber" />
            <h2 id="debit-note-heading" class="ag-card__title">{{ __('admin.debit_notes.singular') }}</h2>
        </header>
        <div class="ag-card__content">
            <p class="ag-muted">{{ __('admin.debit_notes.tax_hint') }}</p>

            <div class="ag-field">
                <div class="ag-table-wrap" role="region" aria-label="{{ __('admin.invoices.items') }}" tabindex="0">
                    <table class="ag-table admin-note__table admin-note__table--debit">
                        <thead>
                            <tr>
                                <th scope="col" class="admin-note__col-label">{{ __('admin.debit_notes.line_label') }}</th>
                                <th scope="col" class="admin-note__col-qty">{{ __('common.quantity') }}</th>
                                <th scope="col" class="admin-note__col-amount">{{ __('admin.debit_notes.unit_amount', ['currency' => $invoice->currency]) }}</th>
                                <th scope="col" class="admin-note__col-action"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lines as $index => $line)
                                <tr wire:key="debit-line-{{ $index }}">
                                    <td>
                                        <input class="ag-input" type="text" maxlength="255" wire:model="lines.{{ $index }}.label" aria-label="{{ __('admin.debit_notes.line_label') }}">
                                    </td>
                                    <td>
                                        <input class="ag-input" type="number" min="1" wire:model="lines.{{ $index }}.quantity" aria-label="{{ __('common.quantity') }}">
                                    </td>
                                    <td>
                                        <input class="ag-input" type="text" inputmode="decimal" wire:model="lines.{{ $index }}.amount" aria-label="{{ __('admin.debit_notes.unit_amount', ['currency' => $invoice->currency]) }}">
                                    </td>
                                    <td>
                                        @if (count($lines) > 1)
                                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="removeLine({{ $index }})">
                                                {{ __('admin.debit_notes.remove_line') }}
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (count($lines) < $maxLines)
                    <div>
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="addLine">
                            {{ __('admin.debit_notes.add_line') }}
                        </button>
                    </div>
                @endif
            </div>

            <div class="ag-field">
                <label class="ag-field__label" for="debit-reason">{{ __('admin.debit_notes.reason') }}</label>
                <textarea id="debit-reason" class="ag-input" rows="3" wire:model="reason" required></textarea>
            </div>

            @if ($confirming)
                <div class="ag-confirm" role="dialog" aria-labelledby="confirm-debit-title" aria-modal="true">
                    <h4 id="confirm-debit-title">{{ __('admin.debit_notes.confirm_title') }}</h4>
                    <p>{{ __('admin.debit_notes.confirm_text') }}</p>
                    <div class="ag-confirm__actions">
                        <button type="button" class="ag-btn ag-btn--primary" wire:click="issue">{{ __('common.confirm') }}</button>
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelConfirm">{{ __('common.cancel') }}</button>
                    </div>
                </div>
            @endif
        </div>
        @unless ($confirming)
            <footer class="ag-card__footer">
                <button type="button" class="ag-btn ag-btn--primary" wire:click="startConfirm">
                    {{ __('admin.debit_notes.issue') }}
                </button>
                <a class="ag-btn ag-btn--secondary" href="{{ route('admin.invoices.show', $invoice) }}">{{ __('common.cancel') }}</a>
            </footer>
        @endunless
    </section>

    @include('livewire.admin.partials.confirm-password-modal')
</div>
