{{-- Customer workspace sidebar: store credit card. Part of livewire.admin.customers.show. --}}
<section class="ag-card customer-workspace__card" aria-labelledby="credits-heading">
    <header class="ag-card__header">
        <x-ag.icon-tile name="wallet" tone="emerald" />
        <h2 id="credits-heading" class="ag-card__title">{{ __('admin.customers.credit_heading') }}</h2>
        <strong class="ag-card__action customer-workspace__balance">{{ $formatMoney($balanceAmount, $currency) }}</strong>
    </header>
    <div class="ag-card__content">
        <dl class="customer-workspace__credit-breakdown">
            <div><dt>{{ __('admin.customers.available_credit') }}</dt><dd>{{ $formatMoney($availableAmount, $currency) }}</dd></div>
            <div><dt>{{ __('admin.customers.reserved_credit') }}</dt><dd>{{ $formatMoney($reservedAmount, $currency) }}</dd></div>
        </dl>
    </div>
    @if ($accountManageable && auth()->user()?->can('customers.manage'))
        <form wire:submit="adjustCredit" novalidate>
            <div class="ag-card__content customer-workspace__subsection customer-workspace__stack">
                <div class="customer-workspace__field-grid customer-workspace__field-grid--compact">
                    <div class="ag-field">
                        <label class="ag-field__label" for="credit-type">{{ __('admin.customers.entry_type') }}</label>
                        <select id="credit-type" class="ag-select" wire:model="entry_type">
                            <option value="credit">{{ __('admin.customers.credit') }}</option>
                            <option value="debit">{{ __('admin.customers.debit') }}</option>
                        </select>
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="credit-amount">{{ __('admin.customers.amount_minor') }}</label>
                        <input id="credit-amount" class="ag-input" type="number" min="1" step="1" inputmode="numeric" wire:model.number="amount" required aria-describedby="credit-amount-help">
                        @error('amount') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>
                <p id="credit-amount-help" class="ag-field__help">{{ __('admin.customers.amount_minor_hint', ['example' => $formatMoney(1000, $currency)]) }}</p>
                <div class="ag-field">
                    <label class="ag-field__label" for="credit-reason">{{ __('admin.customers.reason') }}</label>
                    <input id="credit-reason" class="ag-input" wire:model="reason" maxlength="255" required>
                    @error('reason') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>
            <footer class="ag-card__footer">
                <button class="ag-btn ag-btn--secondary" type="submit" wire:loading.attr="disabled" wire:target="adjustCredit">{{ __('admin.customers.adjust_credit') }}</button>
            </footer>
        </form>
    @elseif (auth()->user()?->can('customers.manage'))
        <div class="ag-card__content customer-workspace__subsection">
            <p class="customer-workspace__locked">{{ __('admin.customers.credit_protected') }}</p>
        </div>
    @endif
    <div class="ag-card__content customer-workspace__subsection">
        <h3 class="customer-workspace__minor-heading">{{ __('admin.customers.credit_history') }}</h3>
        @forelse ($entries as $entry)
            <div class="customer-workspace__ledger-entry">
                <span class="{{ $entry->entry_type === 'credit' ? 'customer-workspace__ledger-mark customer-workspace__ledger-mark--credit' : 'customer-workspace__ledger-mark customer-workspace__ledger-mark--debit' }}" aria-hidden="true"></span>
                <div><strong>{{ __('admin.customers.'.$entry->entry_type) }}</strong><span>{{ $entry->reason }}</span></div>
                <strong>{{ $entry->entry_type === 'debit' ? '-' : '+' }}{{ $formatMoney($entry->amount, $currency) }}</strong>
            </div>
        @empty
            <p class="customer-workspace__empty">{{ __('admin.customers.no_credit_entries') }}</p>
        @endforelse
    </div>
</section>
