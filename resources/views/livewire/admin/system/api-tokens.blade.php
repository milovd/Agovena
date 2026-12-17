<div class="admin-page ag-list-page">
    <x-ag.page-header :heading="__('admin.api_tokens.title')" :lede="__('admin.api_tokens.lede')">
        <x-slot:actions>
            @can('api.tokens')
                <button type="button" class="ag-btn ag-btn--primary" wire:click="toggleTokenForm" aria-expanded="{{ $showTokenForm ? 'true' : 'false' }}" aria-controls="api-token-form">
                    {{ __('admin.api_tokens.add') }}
                </button>
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif

    @if ($plainTextToken)
        <div class="ag-alert ag-alert--warning" role="status">
            <p class="ag-alert__title">{{ __('admin.api_tokens.secret') }}</p>
            <p class="ag-alert__text">{{ __('admin.api_tokens.copy_once') }}</p>
            <pre class="ag-code" tabindex="0"><code>{{ $plainTextToken }}</code></pre>
        </div>
    @endif

    @if ($showTokenForm)
        <form id="api-token-form" class="ag-form ag-form--product ag-api-token-editor" wire:submit="saveToken" novalidate>
            <section class="ag-section" aria-labelledby="api-token-details-title">
                <header class="ag-section__header">
                    <h2 id="api-token-details-title" class="ag-section__title">
                        {{ $editingTokenId ? __('admin.api_tokens.edit') : __('admin.api_tokens.new') }}
                    </h2>
                    <p class="ag-section__lede">
                        {{ $editingTokenId ? __('admin.api_tokens.edit_lede') : __('admin.api_tokens.create_lede') }}
                    </p>
                </header>
                <div class="ag-section__body">
                    <div class="ag-field">
                        <label class="ag-field__label" for="token-name">{{ __('admin.api_tokens.name') }}</label>
                        <input
                            id="token-name"
                            class="ag-input"
                            type="text"
                            wire:model="tokenName"
                            required
                            autocomplete="off"
                            aria-describedby="token-name-help"
                        >
                        <p id="token-name-help" class="ag-field__hint">{{ __('admin.api_tokens.name_help') }}</p>
                        @error('tokenName') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="token-expires-at">{{ __('admin.api_tokens.expires_at') }}</label>
                        <x-ag.date-input
                            id="token-expires-at"
                            class="ag-input"
                            type="date"
                            wire:model="tokenExpiresAt"
                            min="{{ now()->addDay()->format('Y-m-d') }}"
                            :max="$sensitive ? $sensitiveMaxDate : $expiryMaxDate"
                            :required="$sensitive || $expiryMaxDate !== null"
                            autocomplete="off"
                            aria-describedby="token-expires-help"
                        />
                        <p id="token-expires-help" class="ag-field__hint">
                            @if ($sensitive)
                                {{ __('admin.api_tokens.expires_help_sensitive') }}
                            @elseif ($expiryMaxDate !== null)
                                {{ __('admin.api_tokens.expires_help', ['default' => $expiryDefaultDays, 'max' => $expiryMaxDays]) }}
                            @else
                                {{ __('admin.api_tokens.expires_help_unlimited', ['default' => $expiryDefaultDays]) }}
                            @endif
                        </p>
                        @error('tokenExpiresAt') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <section class="ag-section ag-access" aria-labelledby="api-token-permissions-title">
                <header class="ag-section__header">
                    <h2 id="api-token-permissions-title" class="ag-section__title">{{ __('admin.api_tokens.permissions_heading') }}</h2>
                    <p class="ag-section__lede">{{ __('admin.api_tokens.permissions_lede') }}</p>
                </header>
                <div class="ag-section__body">
                    <div class="ag-access-full">
                        <div class="ag-access-full__copy">
                            <p id="api-token-full-access-title" class="ag-access-full__title">{{ __('admin.api_tokens.full_access') }}</p>
                            <p id="api-token-full-access-help" class="ag-access-full__text">{{ __('admin.api_tokens.full_access_help') }}</p>
                        </div>
                        <x-ag.switch
                            id="token-full-access"
                            value="*"
                            wire:model.live="selectedAbilities"
                            aria-labelledby="api-token-full-access-title"
                            aria-describedby="api-token-full-access-help"
                        />
                    </div>

                    <div class="ag-access-note">
                        <p class="ag-access-note__text">
                            <span class="ag-badge ag-badge--warning ag-access-sensitive">{{ __('admin.api_tokens.sensitive') }}</span>
                            {{ __('admin.api_tokens.sensitive_note') }}
                        </p>
                        @unless ($fullAccess)
                            <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="clearAccess" @disabled($selectedAbilities === [])>{{ __('admin.api_tokens.clear_all') }}</button>
                        @endunless
                    </div>

                    @unless ($fullAccess)
                        @foreach ($matrix as $category)
                            @php
                                $groupId = 'api-access-group-'.$category['key'];
                                $header = $columns[$category['key']] ?? ['read' => null, 'write' => null];
                            @endphp
                            <section class="ag-access-group" aria-labelledby="{{ $groupId }}" wire:key="access-group-{{ $category['key'] }}">
                                <header class="ag-access-grid ag-access-group__header">
                                    <div class="ag-access-group__heading">
                                        <h3 id="{{ $groupId }}" class="ag-access-group__title">{{ $category['label'] }}</h3>
                                        @if ($category['customer'])
                                            <p class="ag-access-group__hint">{{ __('admin.api_tokens.customer_hint') }}</p>
                                        @endif
                                    </div>
                                    @foreach (['read', 'write'] as $column)
                                        <div class="ag-access-grid__cell ag-access-group__column" data-column="{{ $column }}">
                                            <span class="ag-access-group__label" aria-hidden="true">{{ __('admin.api_tokens.levels.'.$column) }}</span>
                                            @if ($header[$column] !== null)
                                                <button
                                                    type="button"
                                                    class="ag-access-check"
                                                    role="checkbox"
                                                    data-column="{{ $column }}"
                                                    aria-checked="{{ $header[$column] === 'mixed' ? 'mixed' : ($header[$column] === 'on' ? 'true' : 'false') }}"
                                                    aria-label="{{ __('admin.api_tokens.'.$column.'_section', ['group' => $category['label']]) }}"
                                                    title="{{ __('admin.api_tokens.'.$column.'_section', ['group' => $category['label']]) }}"
                                                ><span class="ag-access-check__box" aria-hidden="true"><x-ag.icon name="check" :size="12" /></span></button>
                                            @else
                                                <button type="button" class="ag-access-check" role="checkbox" data-column="{{ $column }}" aria-checked="false" aria-disabled="true" aria-label="{{ __('admin.api_tokens.'.$column.'_section', ['group' => $category['label']]) }}" title="{{ __('admin.api_tokens.not_grantable_title') }}"><span class="ag-access-check__box" aria-hidden="true"><x-ag.icon name="check" :size="12" /></span></button>
                                            @endif
                                        </div>
                                    @endforeach
                                </header>
                                <ul class="ag-access-list" role="list">
                                    @foreach ($category['rows'] as $row)
                                        @php
                                            $rowId = 'api-access-'.\Illuminate\Support\Str::slug(str_replace(':', '-', $row['key']));
                                            $current = $levels[$row['key']] ?? 'none';
                                            $check = $checks[$row['key']] ?? ['read' => null, 'write' => null];
                                        @endphp
                                        <li class="ag-access-grid ag-access-row" data-resource="{{ $row['key'] }}" data-level="{{ $current }}" wire:key="access-row-{{ $row['key'] }}">
                                            <div class="ag-access-row__copy">
                                                <p class="ag-access-row__name">
                                                    <span id="{{ $rowId }}">{{ $row['label'] }}</span>
                                                    @if ($row['sensitive'])
                                                        <span class="ag-badge ag-badge--warning ag-access-sensitive" title="{{ __('admin.api_tokens.sensitive_title') }}">{{ __('admin.api_tokens.sensitive') }}</span>
                                                    @endif
                                                    @if ($current === 'custom')
                                                        <span class="ag-badge ag-access-row__custom" title="{{ __('admin.api_tokens.custom_title') }}">{{ __('admin.api_tokens.custom') }}</span>
                                                    @endif
                                                </p>
                                                <p class="ag-access-row__hint">{{ $row['hint'] }}</p>
                                            </div>
                                            @foreach (['read', 'write'] as $column)
                                                <div class="ag-access-grid__cell" data-column="{{ $column }}">
                                                    @if ($check[$column] !== null)
                                                        @php
                                                            $ariaChecked = match ($check[$column]) { 'on' => 'true', 'mixed' => 'mixed', default => 'false' };
                                                            $label = __('admin.api_tokens.'.$column.'_in', ['resource' => $row['label']]);
                                                        @endphp
                                                        @if ($row['grantable'][$column])
                                                            <button
                                                                type="button"
                                                                class="ag-access-check"
                                                                role="checkbox"
                                                                data-column="{{ $column }}"
                                                                aria-checked="{{ $ariaChecked }}"
                                                                aria-label="{{ $label }}"
                                                                @if ($column === 'write') title="{{ __('admin.api_tokens.write_implies_read') }}" @endif
                                                            ><span class="ag-access-check__box" aria-hidden="true"><x-ag.icon name="check" :size="12" /></span></button>
                                                        @else
                                                            <button type="button" class="ag-access-check" role="checkbox" data-column="{{ $column }}" aria-checked="{{ $ariaChecked }}" aria-disabled="true" aria-label="{{ $label }}" title="{{ __('admin.api_tokens.not_grantable_title') }}"><span class="ag-access-check__box" aria-hidden="true"><x-ag.icon name="check" :size="12" /></span></button>
                                                        @endif
                                                    @endif
                                                </div>
                                            @endforeach
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endforeach
                    @endunless
                    @error('selectedAbilities') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    @error('selectedAbilities.*') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                </div>
            </section>

            <section class="ag-section" aria-labelledby="api-token-ip-title">
                <header class="ag-section__header">
                    <h2 id="api-token-ip-title" class="ag-section__title">{{ __('admin.api_tokens.ip_heading') }}</h2>
                    <p class="ag-section__lede">{{ __('admin.api_tokens.ip_lede') }}</p>
                </header>
                <div class="ag-section__body">
                    <div class="ag-field">
                        <label class="ag-field__label" for="token-ip-allowlist">{{ __('admin.api_tokens.ip_label') }}</label>
                        <textarea
                            id="token-ip-allowlist"
                            class="ag-input ag-input--area"
                            rows="5"
                            wire:model="tokenIpAllowlist"
                            placeholder="203.0.113.10&#10;2001:db8::1"
                            spellcheck="false"
                            aria-describedby="token-ip-help"
                        ></textarea>
                        <p id="token-ip-help" class="ag-field__help">{{ __('admin.api_tokens.ip_help') }}</p>
                        @error('tokenIpAllowlist') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <div class="ag-form__actions">
                <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled">
                    {{ $editingTokenId ? __('admin.api_tokens.save') : __('admin.api_tokens.create') }}
                </button>
                <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelTokenForm">
                    {{ __('common.cancel') }}
                </button>
            </div>
        </form>
    @endif

    <section class="ag-list-section ag-api-token-list" aria-labelledby="api-token-list-title">
        <header class="ag-list-section__header">
            <x-ag.icon-tile name="key" tone="blue" :size="16" />
            <div class="ag-list-section__text">
                <h2 id="api-token-list-title" class="ag-list-section__title">{{ __('admin.api_tokens.list_heading') }}</h2>
                <p class="ag-list-section__description">{{ __('admin.api_tokens.list_lede') }}</p>
            </div>
        </header>

        <x-ag.table-toolbar filters>
            <div class="ag-toolbar__filters">
                <div class="ag-field ag-field--inline ag-field--search">
                    <label class="visually-hidden" for="api-token-search">{{ __('admin.api_tokens.search_label') }}</label>
                    <input id="api-token-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('admin.api_tokens.search_placeholder') }}">
                </div>
            </div>
        </x-ag.table-toolbar>

        @if ($tokens->isEmpty())
            <div class="ag-empty" role="status">
                <p class="ag-empty__title">{{ $hasTokens ? __('admin.api_tokens.empty_filtered') : __('admin.api_tokens.empty') }}</p>
            </div>
        @else
            <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" tabindex="0" aria-label="{{ __('admin.api_tokens.list_heading') }}">
                <table class="ag-table ag-table--mobile-cards ag-table--api-tokens">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin.api_tokens.name') }}</th>
                            <th scope="col">{{ __('admin.api_tokens.access') }}</th>
                            <th scope="col">{{ __('admin.api_tokens.ip_label') }}</th>
                            <th scope="col">{{ __('admin.api_tokens.last_used') }}</th>
                            <th scope="col">{{ __('admin.api_tokens.expires_at') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tokens as $token)
                            @php
                                $tokenIpAllowlist = is_array($token->ip_allowlist) ? $token->ip_allowlist : [];
                                $summary = \App\Agovena\Api\ApiTokenAbilities::summarize(is_array($token->abilities) ? $token->abilities : []);
                            @endphp
                            <tr wire:key="pat-{{ $token->id }}">
                                <td data-label="{{ __('admin.api_tokens.name') }}">
                                    <div class="ag-table__primary">
                                        <span class="ag-table__name">{{ $token->name }}</span>
                                    </div>
                                </td>
                                <td data-label="{{ __('admin.api_tokens.access') }}">
                                    @if ($summary['full'])
                                        <span class="ag-badge ag-badge--success">{{ __('admin.api_tokens.full_access') }}</span>
                                    @else
                                        <span class="ag-muted ag-api-token-summary">
                                            @if ($summary['management'] > 0)
                                                <span>{{ trans_choice('admin.api_tokens.management_count', $summary['management'], ['count' => $summary['management']]) }}</span>
                                            @endif
                                            @if ($summary['customer'] > 0)
                                                <span>{{ trans_choice('admin.api_tokens.customer_count', $summary['customer'], ['count' => $summary['customer']]) }}</span>
                                            @endif
                                            @if ($summary['management'] === 0 && $summary['customer'] === 0)
                                                <span>{{ __('admin.api_tokens.no_permissions') }}</span>
                                            @endif
                                        </span>
                                    @endif
                                </td>
                                <td data-label="{{ __('admin.api_tokens.ip_label') }}">
                                    @if ($tokenIpAllowlist === [])
                                        <span class="ag-muted">{{ __('admin.api_tokens.ip_all') }}</span>
                                    @else
                                        <span class="ag-muted">{{ __('admin.api_tokens.ip_restricted', ['count' => count($tokenIpAllowlist)]) }}</span>
                                    @endif
                                </td>
                                <td data-label="{{ __('admin.api_tokens.last_used') }}">{{ $token->last_used_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? __('admin.api_tokens.never') }}</td>
                                <td data-label="{{ __('admin.api_tokens.expires_at') }}">
                                    @if ($token->expires_at === null)
                                        <span class="ag-muted">{{ __('admin.api_tokens.expires_never') }}</span>
                                    @elseif ($token->expires_at->isPast())
                                        <span class="ag-badge ag-badge--danger">{{ __('admin.api_tokens.expired') }}</span>
                                    @else
                                        {{ $token->expires_at->timezone(config('app.timezone'))->format('Y-m-d') }}
                                    @endif
                                </td>
                                <td class="ag-table__actions" data-label="{{ __('common.actions') }}">
                                    <x-ag.row-actions>
                                        <button
                                            type="button"
                                            class="ag-icon-btn"
                                            wire:click="edit({{ $token->id }})"
                                            title="{{ __('common.edit') }}"
                                            aria-label="{{ __('common.edit') }} {{ $token->name }}"
                                        >
                                            <x-ag.icon name="pencil" :size="16" />
                                        </button>
                                        <div class="ag-menu" x-data="agDisclosure" @keydown.escape.window="close(true)" @click.outside="close()">
                                            <button type="button" class="ag-icon-btn" @click="toggle()" :aria-expanded="open.toString()" aria-haspopup="menu" title="{{ __('common.actions') }}" aria-label="{{ __('common.actions') }}: {{ $token->name }}"><x-ag.icon name="more-horizontal" :size="16" /></button>
                                            <div class="ag-menu__panel" x-show="open" x-cloak role="menu">
                                                <button type="button" class="ag-menu__item ag-menu__item--danger" role="menuitem" wire:click="revokeToken({{ $token->id }})" wire:confirm="{{ __('admin.api_tokens.revoke_confirm') }}" aria-label="{{ __('admin.api_tokens.revoke') }}: {{ $token->name }}">{{ __('admin.api_tokens.revoke') }}</button>
                                            </div>
                                        </div>
                                    </x-ag.row-actions>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @include('livewire.admin.partials.confirm-password-modal')
</div>