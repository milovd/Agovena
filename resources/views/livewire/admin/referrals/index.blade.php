<div class="admin-page ag-list-page ag-referrals" id="referrals-overview">
    <x-ag.page-header :heading="__('admin.referrals.title')" :lede="__('admin.referrals.lede')">
        <x-slot:actions>
            @can('referrals.manage')
                @php $newCodeFormOpen = $showCodeForm && $editingCodeId === null; @endphp
                <button type="button" class="ag-btn ag-btn--primary" wire:click="{{ $newCodeFormOpen ? 'cancelCode' : 'createCode' }}" aria-expanded="{{ $newCodeFormOpen ? 'true' : 'false' }}" aria-controls="referral-code-form">{{ __('admin.referrals.add_code') }}</button>
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <div class="ag-alert ag-alert--success" role="status" aria-live="polite">
            <div class="ag-alert__body">{{ session('status') }}</div>
        </div>
    @endif

    <section class="ag-metrics ag-referrals__metrics" role="list" aria-label="{{ __('admin.referrals.stats_label') }}">
        <x-ag.metric-card icon="ticket" tone="blue" :label="__('admin.referrals.active_codes')" :value="$activeCodeCount" :hint="__('admin.referrals.active_codes_hint')" />
        <x-ag.metric-card icon="circle-alert" tone="amber" :label="__('admin.referrals.needs_review')" :value="$reviewCount" :hint="__('admin.referrals.needs_review_hint')" />
        <x-ag.metric-card icon="gift" tone="emerald" :label="__('admin.referrals.posted_rewards')" :value="$postedRewardCount" :hint="__('admin.referrals.posted_rewards_hint')" />
        <x-ag.metric-card icon="external-link" tone="indigo" :label="__('admin.referrals.link_clicks')" :value="$linkClicks" :hint="__('admin.referrals.link_clicks_hint')" />
        <x-ag.metric-card icon="users" tone="violet" :label="__('admin.referrals.unique_visitors')" :value="$uniqueVisitors" :hint="__('admin.referrals.unique_visitors_hint')" />
        <x-ag.metric-card icon="shopping-bag" tone="cyan" :label="__('admin.referrals.paid_purchases')" :value="$paidPurchases" :hint="__('admin.referrals.paid_purchases_hint')" />
    </section>

    @can('referrals.manage')
        @if ($showCodeForm)
            <form wire:submit="saveCode" class="ag-card ag-form" id="referral-code-form" aria-labelledby="new-referral-code-heading" novalidate>
                <header class="ag-card__header">
                    <x-ag.icon-tile name="gift" tone="emerald" :size="16" />
                    <h2 id="new-referral-code-heading" class="ag-card__title">{{ $editingCodeId !== null ? __('admin.referrals.edit_code') : __('admin.referrals.new_code') }}</h2>
                </header>
                <div class="ag-card__content">
                    <div class="ag-grid ag-grid--2">
                        @if ($editingCodeId !== null)
                            <div class="ag-field">
                                <label class="ag-field__label" for="referral-code-customer">{{ __('admin.referrals.customer') }}</label>
                                <div id="referral-code-customer" class="ag-input ag-input--static" role="status">{{ $customerSearch }}</div>
                            </div>
                        @else
                            <div class="ag-field ag-combobox">
                            <label class="ag-field__label" for="referral-code-customer">{{ __('admin.referrals.customer') }}</label>
                            <div class="ag-combobox__control">
                                <input id="referral-code-customer" class="ag-input" type="search" wire:model.live.debounce.300ms="customerSearch" role="combobox" aria-autocomplete="list" aria-controls="referral-customer-options" aria-expanded="{{ $customerId === null && $customers->isNotEmpty() ? 'true' : 'false' }}" placeholder="{{ __('admin.referrals.customer_placeholder') }}" autocomplete="off" required>
                                @if ($customerId === null && $customers->isNotEmpty())
                                    <div id="referral-customer-options" class="ag-combobox__options" role="listbox">
                                        @foreach ($customers as $customer)
                                            <button type="button" class="ag-combobox__option" role="option" wire:click="selectCustomer({{ $customer->id }})">
                                                <span>{{ $customer->name }}</span>
                                                <span class="ag-combobox__option-email">{{ $customer->email }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @elseif ($customerSearch !== '' && $customerId === null)
                                    <p class="ag-combobox__empty">{{ __('admin.referrals.no_customers') }}</p>
                                @endif
                            </div>
                            <p class="ag-field__help">{{ __('admin.referrals.customer_help') }}</p>
                            @error('customerId') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            </div>
                        @endif
                        <div class="ag-field">
                            <label class="ag-field__label" for="referral-code-value">{{ __('admin.referrals.code') }}</label>
                            @if ($editingCodeId !== null)
                                <div id="referral-code-value" class="ag-input ag-input--static" role="status">{{ $newCode }}</div>
                            @else
                                <input id="referral-code-value" class="ag-input" type="text" wire:model="newCode" required maxlength="64" autocomplete="off">
                                <p class="ag-field__help">{{ __('admin.referrals.code_help') }}</p>
                                @error('newCode') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            @endif
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="referral-code-reward-percentage">{{ __('admin.referrals.reward_percentage') }}</label>
                            <input id="referral-code-reward-percentage" class="ag-input" type="number" min="0" max="100" step="1" wire:model.number="rewardPercentage">
                            <p class="ag-field__help">{{ __('admin.referrals.reward_percentage_help', ['percentage' => $defaultRewardPercentage]) }}</p>
                            @error('rewardPercentage') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="referral-code-window-days">{{ __('admin.referrals.window_days') }}</label>
                            <input id="referral-code-window-days" class="ag-input" type="number" min="1" max="365" step="1" wire:model.number="windowDays">
                            <p class="ag-field__help">{{ __('admin.referrals.window_days_help', ['days' => $defaultWindowDays]) }}</p>
                            @error('windowDays') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="referral-code-max-uses">{{ __('admin.referrals.max_uses') }}</label>
                            <input id="referral-code-max-uses" class="ag-input" type="number" min="1" wire:model.number="maxUses">
                            <p class="ag-field__help">{{ __('admin.referrals.max_uses_help') }}</p>
                            @error('maxUses') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="referral-code-expires-at">{{ __('admin.referrals.expires_at') }}</label>
                            <x-ag.date-input id="referral-code-expires-at" class="ag-input" type="datetime-local" wire:model="expiresAt" />
                            <p class="ag-field__help">{{ __('admin.referrals.expires_at_help') }}</p>
                            @error('expiresAt') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
                <footer class="ag-card__footer">
                    <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="saveCode">{{ __('common.save') }}</button>
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelCode">{{ __('common.cancel') }}</button>
                </footer>
            </form>
        @endif
    @endcan

    <section class="ag-list-section" aria-labelledby="referral-codes-heading">
        <header class="ag-list-section__header">
            <x-ag.icon-tile name="ticket" tone="blue" :size="16" />
            <div class="ag-list-section__text">
                <h2 id="referral-codes-heading" class="ag-list-section__title">{{ __('admin.referrals.codes_title') }}</h2>
                <p class="ag-list-section__description">{{ __('admin.referrals.codes_description') }}</p>
            </div>
        </header>

        <x-ag.table-toolbar filters>
            <div class="ag-toolbar__filters">
                <div class="ag-field ag-field--inline ag-field--search">
                    <label class="visually-hidden" for="referral-list-search">{{ __('common.search_list', ['list' => \Illuminate\Support\Str::lower(__('admin.referrals.codes_title'))]) }}</label>
                    <input id="referral-list-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="codeSearch" placeholder="{{ __('common.search_list', ['list' => \Illuminate\Support\Str::lower(__('admin.referrals.codes_title'))]) }}">
                </div>
            </div>
        </x-ag.table-toolbar>

        @if ($codes->isEmpty())
            <div class="ag-empty" role="status">
                @if (trim($codeSearch) !== '')
                    <p class="ag-empty__title">{{ __('common.no_matching_results') }}</p>
                    <p class="ag-empty__actions"><button type="button" class="ag-btn ag-btn--secondary" wire:click="$set('codeSearch', '')">{{ __('common.clear_search') }}</button></p>
                @else
                    <p class="ag-empty__title">{{ __('admin.referrals.codes_empty') }}</p>
                    <p class="ag-empty__text">{{ __('admin.referrals.codes_empty_text') }}</p>
                @endif
            </div>
        @else
        <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" tabindex="0" aria-labelledby="referral-codes-heading">
            <table class="ag-table ag-table--mobile-cards ag-table--referrals">
                <caption class="visually-hidden">{{ __('admin.referrals.codes_title') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin.referrals.code') }}</th>
                        <th scope="col">{{ __('admin.referrals.customer') }}</th>
                        <th scope="col">{{ __('admin.referrals.link_clicks') }}</th>
                        <th scope="col">{{ __('admin.referrals.unique_visitors') }}</th>
                        <th scope="col">{{ __('admin.referrals.paid_purchases') }}</th>
                        <th scope="col">{{ __('admin.referrals.reward') }}</th>
                        <th scope="col">{{ __('admin.referrals.window_days') }}</th>
                        <th scope="col">{{ __('admin.referrals.status') }}</th>
                        <th scope="col">{{ __('admin.referrals.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($codes as $code)
                        <tr>
                            <td data-label="{{ __('admin.referrals.code') }}">
                                <div class="ag-table__primary">
                                    <strong class="ag-referrals__code">{{ $code->code }}</strong>
                                    <a href="{{ route('referrals.visit', ['code' => $code->code]) }}" target="_blank" rel="noreferrer" class="ag-muted">{{ __('admin.referrals.share_link') }}</a>
                                    <span class="ag-muted">{{ $code->uses_count }}{{ $code->max_uses ? ' / '.$code->max_uses : '' }} {{ __('admin.referrals.uses') }}</span>
                                </div>
                            </td>
                            <td data-label="{{ __('admin.referrals.customer') }}">{{ $code->customer?->name ?? __('admin.referrals.not_available') }}</td>
                            <td data-label="{{ __('admin.referrals.link_clicks') }}">{{ $code->visits_sum_clicks_count ?? 0 }}</td>
                            <td data-label="{{ __('admin.referrals.unique_visitors') }}">{{ $code->visits_count }}</td>
                            <td data-label="{{ __('admin.referrals.paid_purchases') }}">{{ $code->paid_purchases_count }}</td>
                            <td data-label="{{ __('admin.referrals.reward') }}">
                                @if ($code->reward_percentage !== null)
                                    {{ $code->reward_percentage }}%
                                @elseif ((int) $code->reward_amount > 0)
                                    <span class="ag-muted">{{ __('admin.referrals.legacy_fixed_reward') }}</span>
                                @else
                                    <span class="ag-muted">{{ __('admin.referrals.store_default_percentage', ['percentage' => $defaultRewardPercentage]) }}</span>
                                @endif
                            </td>
                            <td data-label="{{ __('admin.referrals.window_days') }}">{{ $code->window_days ?? $defaultWindowDays }}</td>
                            <td data-label="{{ __('admin.referrals.status') }}">
                                <span class="ag-badge {{ $code->is_active ? 'ag-badge--success' : 'ag-badge--muted' }}">
                                    {{ $code->is_active ? __('admin.referrals.active') : __('admin.referrals.inactive') }}
                                </span>
                            </td>
                            <td class="ag-table__actions" data-label="{{ __('admin.referrals.actions') }}">
                                @can('referrals.manage')
                                    <div class="ag-row-actions">
                                        <button type="button" class="ag-icon-btn" wire:click="editCode({{ $code->id }})" title="{{ __('admin.referrals.edit') }}" aria-label="{{ __('admin.referrals.edit') }}: {{ $code->code }}"><x-ag.icon name="pencil" :size="16" /><span class="ag-table__action-label">{{ __('admin.referrals.edit') }}</span></button>
                                        @if ($code->is_active)
                                            <button type="button" class="ag-icon-btn" wire:click="deactivateCode({{ $code->id }})" wire:loading.attr="disabled" title="{{ __('admin.referrals.deactivate') }}" aria-label="{{ __('admin.referrals.deactivate') }}: {{ $code->code }}"><x-ag.icon name="x" :size="16" /><span class="ag-table__action-label">{{ __('admin.referrals.deactivate') }}</span></button>
                                        @else
                                            <button type="button" class="ag-icon-btn" wire:click="activateCode({{ $code->id }})" wire:loading.attr="disabled" title="{{ __('admin.referrals.activate') }}" aria-label="{{ __('admin.referrals.activate') }}: {{ $code->code }}"><x-ag.icon name="check" :size="16" /><span class="ag-table__action-label">{{ __('admin.referrals.activate') }}</span></button>
                                        @endif
                                    </div>
                                @else
                                    <span class="ag-muted">{{ __('admin.referrals.read_only') }}</span>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>

    <section class="ag-list-section" aria-labelledby="referral-attributions-heading">
        <header class="ag-list-section__header">
            <x-ag.icon-tile name="users" tone="violet" :size="16" />
            <div class="ag-list-section__text">
                <h2 id="referral-attributions-heading" class="ag-list-section__title">{{ __('admin.referrals.attributions_title') }}</h2>
                <p class="ag-list-section__description">{{ __('admin.referrals.attributions_description') }}</p>
            </div>
        </header>

        <x-ag.table-toolbar filters>
            <div class="ag-toolbar__filters">
                <div class="ag-field ag-field--inline ag-field--search">
                    <label class="visually-hidden" for="referral-attribution-search">{{ __('common.search_list', ['list' => \Illuminate\Support\Str::lower(__('admin.referrals.attributions_title'))]) }}</label>
                    <input id="referral-attribution-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="attributionSearch" placeholder="{{ __('common.search_list', ['list' => \Illuminate\Support\Str::lower(__('admin.referrals.attributions_title'))]) }}">
                </div>
            </div>
        </x-ag.table-toolbar>

        @if ($attributions->isEmpty())
            <div class="ag-empty" role="status">
                @if (trim($attributionSearch) !== '')
                    <p class="ag-empty__title">{{ __('common.no_matching_results') }}</p>
                    <p class="ag-empty__actions"><button type="button" class="ag-btn ag-btn--secondary" wire:click="$set('attributionSearch', '')">{{ __('common.clear_search') }}</button></p>
                @else
                    <p class="ag-empty__title">{{ __('admin.referrals.empty') }}</p>
                    <p class="ag-empty__text">{{ __('admin.referrals.attributions_empty_text') }}</p>
                @endif
            </div>
        @else
        <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" tabindex="0" aria-labelledby="referral-attributions-heading">
            <table class="ag-table ag-table--mobile-cards ag-table--referrals">
                <caption class="visually-hidden">{{ __('admin.referrals.attributions_title') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin.referrals.code') }}</th>
                        <th scope="col">{{ __('admin.invoices.order') }}</th>
                        <th scope="col">{{ __('admin.referrals.reward') }}</th>
                        <th scope="col">{{ __('admin.referrals.status') }}</th>
                        <th scope="col">{{ __('admin.referrals.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($attributions as $attribution)
                        @php
                            $statusClass = match ($attribution->status) {
                                'review' => 'ag-badge--warning',
                                'posted' => 'ag-badge--success',
                                'void' => 'ag-badge--danger',
                                default => 'ag-badge--muted',
                            };
                        @endphp
                        <tr>
                            <td data-label="{{ __('admin.referrals.code') }}"><strong>{{ $attribution->code_snapshot }}</strong></td>
                            <td data-label="{{ __('admin.invoices.order') }}">{{ $attribution->order?->number ?? __('admin.referrals.not_available') }}</td>
                            <td data-label="{{ __('admin.referrals.reward') }}">
                                {{ $attribution->reward_percentage !== null ? $attribution->reward_percentage.'%' : __('admin.referrals.not_available') }}
                                <span class="ag-muted">({{ \App\Support\MoneyFormatter::format($attribution->reward_amount, $attribution->reward_currency ?? 'EUR') }})</span>
                            </td>
                            <td data-label="{{ __('admin.referrals.status') }}">
                                <span class="ag-badge {{ $statusClass }}">
                                    {{ __('admin.referrals.statuses.'.$attribution->status) }}
                                </span>
                            </td>
                            <td class="ag-table__actions" data-label="{{ __('admin.referrals.actions') }}">
                                @can('referrals.manage')
                                    @if ($attribution->status === 'review')
                                        <div class="ag-row-actions">
                                            <button type="button" class="ag-icon-btn" wire:click="approve({{ $attribution->id }})" wire:loading.attr="disabled" title="{{ __('admin.referrals.approve') }}" aria-label="{{ __('admin.referrals.approve') }}: {{ $attribution->code_snapshot }}"><x-ag.icon name="check" :size="16" /><span class="ag-table__action-label">{{ __('admin.referrals.approve') }}</span></button>
                                            <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="reject({{ $attribution->id }})" wire:loading.attr="disabled" title="{{ __('admin.referrals.reject') }}" aria-label="{{ __('admin.referrals.reject') }}: {{ $attribution->code_snapshot }}"><x-ag.icon name="x" :size="16" /><span class="ag-table__action-label">{{ __('admin.referrals.reject') }}</span></button>
                                        </div>
                                    @else
                                        <span class="ag-muted">{{ __('admin.referrals.no_action') }}</span>
                                    @endif
                                @else
                                    <span class="ag-muted">{{ __('admin.referrals.read_only') }}</span>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>
</div>
