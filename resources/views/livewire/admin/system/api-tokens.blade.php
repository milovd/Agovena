<div class="admin-page">
    <x-ag.page-header :heading="__('admin.api_tokens.title')" :lede="__('admin.api_tokens.lede')">
        <x-slot:actions>
            @if ($showTokenForm)
                <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelTokenForm">
                    {{ __('admin.api_tokens.cancel') }}
                </button>
            @else
                @can('api.tokens')
                    <button type="button" class="ag-btn ag-btn--primary" wire:click="create">
                        {{ __('admin.api_tokens.add') }}
                    </button>
                @endcan
            @endif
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
        <form class="ag-form ag-form--product ag-api-token-editor" wire:submit="saveToken" novalidate>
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
                            autocomplete="off"
                            aria-describedby="token-expires-help"
                        />
                        <p id="token-expires-help" class="ag-field__hint">{{ __('admin.api_tokens.expires_help') }}</p>
                        @error('tokenExpiresAt') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <section class="ag-section ag-permission-matrix" aria-labelledby="api-token-permissions-title">
                <header class="ag-section__header">
                    <h2 id="api-token-permissions-title" class="ag-section__title">{{ __('admin.api_tokens.permissions_heading') }}</h2>
                    <p class="ag-section__lede">{{ __('admin.api_tokens.permissions_lede') }}</p>
                </header>
                <div class="ag-section__body">
                    <div class="ag-permission-matrix__top">
                        <label class="ag-permission-matrix__full">
                            <input type="checkbox" value="*" wire:model.live="selectedAbilities">
                            <span class="ag-permission-matrix__full-copy">
                                <strong>{{ __('admin.api_tokens.full_access') }}</strong>
                                <small>{{ __('admin.api_tokens.full_access_help') }}</small>
                            </span>
                        </label>
                        <div class="ag-permission-matrix__tools">
                            <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="selectAllGrantable" @disabled($fullAccess)>
                                {{ __('admin.api_tokens.select_grantable') }}
                            </button>
                            <button type="button" class="ag-btn ag-btn--ghost ag-btn--sm" wire:click="clearAbilities" @disabled($fullAccess)>
                                {{ __('admin.api_tokens.clear') }}
                            </button>
                        </div>
                    </div>

                    <div class="ag-table-wrap ag-permission-matrix__wrap" role="region" tabindex="0" aria-label="{{ __('admin.api_tokens.permissions_heading') }}">
                        <table class="ag-table ag-table--permission-matrix" @if ($fullAccess) data-full-access="true" @endif>
                            <thead>
                                <tr>
                                    <th scope="col" class="ag-permission-matrix__resource-head">{{ __('admin.api_tokens.resource') }}</th>
                                    @foreach ([...\App\Agovena\Api\ApiPermissionMatrix::COLUMNS, \App\Agovena\Api\ApiPermissionMatrix::OTHER] as $column)
                                        <th scope="col" class="ag-permission-matrix__col ag-permission-matrix__col--{{ $column }}">
                                            <label class="ag-permission-matrix__col-toggle">
                                                <input
                                                    type="checkbox"
                                                    wire:click="toggleColumn('{{ $column }}')"
                                                    @checked($columnState[$column] ?? false)
                                                    @disabled($fullAccess)
                                                    aria-label="{{ __('admin.api_tokens.toggle_column', ['column' => __('admin.api_tokens.columns.'.$column)]) }}"
                                                    title="{{ __('admin.api_tokens.toggle_column', ['column' => __('admin.api_tokens.columns.'.$column)]) }}"
                                                >
                                                <span>{{ __('admin.api_tokens.columns.'.$column) }}</span>
                                            </label>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($matrix as $category)
                                    <tr class="ag-permission-matrix__category" wire:key="matrix-category-{{ $category['key'] }}">
                                        <th scope="rowgroup" colspan="6">
                                            <span class="ag-permission-matrix__category-name">{{ $category['label'] }}</span>
                                            @if ($category['customer'])
                                                <span class="ag-permission-matrix__category-hint">{{ __('admin.api_tokens.customer_hint') }}</span>
                                            @endif
                                        </th>
                                    </tr>
                                    @foreach ($category['rows'] as $row)
                                        <tr class="ag-permission-matrix__row" wire:key="matrix-row-{{ $row['key'] }}">
                                            <th scope="row" class="ag-permission-matrix__resource">
                                                <label class="ag-permission-matrix__row-toggle">
                                                    <input
                                                        type="checkbox"
                                                        wire:click="toggleRow('{{ $row['key'] }}')"
                                                        @checked($columnState['row:'.$row['key']] ?? false)
                                                        @disabled($fullAccess || $row['grantable'] === [])
                                                        aria-label="{{ __('admin.api_tokens.toggle_row', ['resource' => $row['label']]) }}"
                                                        title="{{ __('admin.api_tokens.toggle_row', ['resource' => $row['label']]) }}"
                                                    >
                                                    <span>{{ $row['label'] }}</span>
                                                </label>
                                            </th>
                                            @foreach (\App\Agovena\Api\ApiPermissionMatrix::COLUMNS as $column)
                                                @php
                                                    $cell = $row['cells'][$column];
                                                @endphp
                                                <td class="ag-permission-matrix__cell{{ $cell === null ? ' ag-permission-matrix__cell--empty' : '' }}" data-label="{{ __('admin.api_tokens.columns.'.$column) }}">
                                                    @if ($cell !== null)
                                                        @include('livewire.admin.system.partials.permission-checkbox', ['cell' => $cell, 'fullAccess' => $fullAccess, 'selectedLookup' => $selectedLookup])
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td class="ag-permission-matrix__cell ag-permission-matrix__cell--other{{ $row['other'] === [] ? ' ag-permission-matrix__cell--empty' : '' }}" data-label="{{ __('admin.api_tokens.columns.other') }}">
                                                @foreach ($row['other'] as $cell)
                                                    <label class="ag-permission-matrix__chip{{ $cell['grantable'] ? '' : ' is-disabled' }}">
                                                        @include('livewire.admin.system.partials.permission-checkbox', ['cell' => $cell, 'fullAccess' => $fullAccess, 'selectedLookup' => $selectedLookup, 'labelled' => true])
                                                        <span>{{ $cell['label'] }}</span>
                                                    </label>
                                                @endforeach
                                            </td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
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

    <x-ag.table-toolbar filters>
        <div class="ag-toolbar__filters">
            <div class="ag-field ag-field--inline">
                <label class="visually-hidden" for="api-token-search">{{ __('admin.api_tokens.search_label') }}</label>
                <input id="api-token-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('admin.api_tokens.search_placeholder') }}">
            </div>
        </div>
    </x-ag.table-toolbar>

    <section class="ag-section ag-api-token-list" aria-labelledby="api-token-list-title">
        <header class="ag-section__header">
            <h2 id="api-token-list-title" class="ag-section__title">{{ __('admin.api_tokens.list_heading') }}</h2>
            <p class="ag-section__lede">{{ __('admin.api_tokens.list_lede') }}</p>
        </header>
        <div class="ag-section__body">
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
        </div>
    </section>

    @include('livewire.admin.partials.confirm-password-modal')
</div>