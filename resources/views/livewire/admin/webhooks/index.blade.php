<div class="admin-page admin-page--webhooks ag-list-page">
    <x-ag.page-header :heading="__('admin.webhooks.title')" :lede="__('admin.webhooks.lede')">
        <x-slot:actions>
            @can('webhooks.manage')
                <button type="button" class="ag-btn ag-btn--primary" wire:click="toggleForm" aria-expanded="{{ $showForm ? 'true' : 'false' }}" aria-controls="webhook-form">{{ __('admin.webhooks.create') }}</button>
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->has('delivery'))
        <p class="ag-alert ag-alert--danger" role="alert">{{ $errors->first('delivery') }}</p>
    @endif

    @can('webhooks.manage')
        @if ($showForm)
            <form id="webhook-form" class="ag-card ag-form ag-webhook-form" wire:submit="save" aria-labelledby="webhook-form-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="webhook" tone="blue" :size="16" />
                    <h2 id="webhook-form-heading" class="ag-card__title">{{ $editingId ? __('admin.webhooks.edit') : __('admin.webhooks.create') }}</h2>
                    <p class="ag-card__description">{{ __('admin.webhooks.form_lede') }}</p>
                </header>
                <div class="ag-card__content">
                    <div class="ag-grid ag-grid--2">
                        <div class="ag-field">
                            <label class="ag-field__label" for="webhook-name">{{ __('admin.webhooks.name') }}</label>
                            <input id="webhook-name" class="ag-input" type="text" wire:model="name" autocomplete="off">
                            @error('name') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="webhook-destination">{{ __('admin.webhooks.destination') }}</label>
                            <select id="webhook-destination" class="ag-select" wire:model.live="destination">
                                <option value="http">{{ __('admin.webhooks.destination_http') }}</option>
                                <option value="discord">{{ __('admin.webhooks.destination_discord') }}</option>
                            </select>
                            @error('destination') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="webhook-url">{{ __('admin.webhooks.url') }}</label>
                            <input id="webhook-url" class="ag-input" type="url" wire:model="url" placeholder="{{ $editingUrl ?? ($destination === 'discord' ? 'https://discord.com/api/webhooks/...' : 'https://example.com/webhooks/agovena') }}" autocomplete="url">
                            @if ($editingUrl)
                                <p class="ag-field__help">{{ __('admin.webhooks.url_edit_help', ['url' => $editingUrl]) }}</p>
                            @endif
                            <p class="ag-field__help">{{ $destination === 'discord' ? __('admin.webhooks.url_help_discord') : __('admin.webhooks.url_help') }}</p>
                            @error('url') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="webhook-secret">{{ __('admin.webhooks.secret') }}</label>
                            <input id="webhook-secret" class="ag-input" type="password" wire:model="secret" autocomplete="new-password">
                            <p class="ag-field__help">{{ $editingId ? __('admin.webhooks.secret_edit_help') : ($destination === 'discord' ? __('admin.webhooks.secret_help_discord') : __('admin.webhooks.secret_help')) }}</p>
                            @error('secret') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="ag-field ag-webhook-form__personal">
                        <x-ag.switch id="webhook-personal-data" wire:model="includePersonalData" :label="__('admin.webhooks.personal_data')" />
                        <p class="ag-field__help">{{ __('admin.webhooks.personal_data_help') }}</p>
                    </div>

                    <div class="ag-field ag-webhook-events" role="group" aria-labelledby="webhook-events-heading">
                        <div class="ag-webhook-events__head">
                            <h3 id="webhook-events-heading" class="ag-role-form__permissions-title">{{ __('admin.webhooks.events') }}</h3>
                            <x-ag.switch id="webhook-all-events" wire:model.live="allEvents" :label="__('admin.webhooks.all_events')" />
                        </div>
                        @if ($allEvents)
                            <p class="ag-field__help">{{ __('admin.webhooks.all_events_help', ['count' => $subscribableCount]) }}</p>
                        @else
                            @foreach ($eventGroups as $groupKey => $group)
                                @php($groupEvents = array_map(static fn ($definition) => $definition->name, $group['events']))
                                <div
                                    class="ag-fieldset ag-role-group"
                                    role="group"
                                    aria-labelledby="webhook-group-title-{{ $groupKey }}"
                                    wire:key="webhook-group-{{ $groupKey }}"
                                    x-data="agPermissionGroup"
                                    data-webhook-group="{{ $groupKey }}"
                                    data-group-model="events"
                                    data-group-abilities="{{ json_encode($groupEvents) }}"
                                    data-group-select-label="{{ __('admin.roles.group_select') }}"
                                    data-group-clear-label="{{ __('admin.roles.group_clear') }}"
                                    data-group-select-aria="{{ __('admin.webhooks.group_select_aria', ['group' => $group['label']]) }}"
                                    data-group-clear-aria="{{ __('admin.webhooks.group_clear_aria', ['group' => $group['label']]) }}"
                                    data-group-count-label="{{ __('admin.roles.group_count') }}"
                                >
                                    <div class="ag-role-group__head">
                                        <h4 id="webhook-group-title-{{ $groupKey }}" class="ag-role-group__title">{{ $group['label'] }}</h4>
                                        <span class="ag-role-group__count" aria-live="polite" x-text="countLabel"></span>
                                        <button type="button" class="ag-btn ag-btn--ghost ag-btn--sm" data-group-toggle @click="toggleAll" x-text="toggleLabel" aria-label="{{ __('admin.webhooks.group_select_aria', ['group' => $group['label']]) }}" :aria-label="toggleAria">{{ __('admin.roles.group_select') }}</button>
                                    </div>
                                    <div class="ag-role-permissions">
                                        @foreach ($group['events'] as $definition)
                                            <div class="ag-role-permissions__item" wire:key="webhook-event-{{ $definition->name }}" title="{{ $definition->name }}">
                                                <x-ag.checkbox :id="'webhook-event-'.str_replace('.', '-', $definition->name)" :label="$definition->translatedLabel()" :value="$definition->name" wire:model="events" />
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        @endif
                        @error('events') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        @error('events.*') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>
                <footer class="ag-card__footer">
                    <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="save">{{ __('admin.webhooks.save') }}</button>
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelEdit">{{ __('common.cancel') }}</button>
                </footer>
            </form>
        @endif
    @endcan

    <section class="ag-list-section" aria-labelledby="webhook-endpoints-heading">
        <header class="ag-list-section__header">
            <x-ag.icon-tile name="globe" tone="cyan" :size="16" />
            <div class="ag-list-section__text">
                <h2 id="webhook-endpoints-heading" class="ag-list-section__title">{{ __('admin.webhooks.endpoints') }}</h2>
                <p class="ag-list-section__description">{{ __('admin.webhooks.endpoints_lede') }}</p>
            </div>
        </header>

        @if ($endpoints->total() > 0 || $endpointSearch !== '')
            <x-ag.table-toolbar filters>
                <div class="ag-toolbar__filters">
                    <div class="ag-field ag-field--inline ag-field--search">
                        <label class="visually-hidden" for="webhook-endpoint-search">{{ __('common.search_list', ['list' => \Illuminate\Support\Str::lower(__('admin.webhooks.endpoints'))]) }}</label>
                        <input id="webhook-endpoint-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="endpointSearch" placeholder="{{ __('common.search_list', ['list' => \Illuminate\Support\Str::lower(__('admin.webhooks.endpoints'))]) }}">
                    </div>
                </div>
            </x-ag.table-toolbar>
        @endif

        @if ($endpoints->isEmpty())
            <div class="ag-empty" role="status">
                <p class="ag-empty__title">{{ $endpointSearch !== '' ? __('common.no_matching_results') : __('admin.webhooks.empty') }}</p>
                @if ($endpointSearch === '')
                    <p class="ag-empty__text">{{ auth()->user()?->can('webhooks.manage') ? __('admin.webhooks.empty_text') : __('admin.webhooks.empty_viewer_text') }}</p>
                @else
                    <div class="ag-empty__actions">
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="$set('endpointSearch', '')">{{ __('common.clear_search') }}</button>
                    </div>
                @endif
            </div>
        @else
            <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" tabindex="0" aria-label="{{ __('admin.webhooks.endpoints') }}">
                <table class="ag-table ag-table--mobile-cards ag-table--webhooks c-system-table">
                    <caption class="visually-hidden">{{ __('admin.webhooks.endpoints') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin.webhooks.name') }}</th>
                            <th scope="col">{{ __('admin.webhooks.destination') }}</th>
                            <th scope="col">{{ __('admin.webhooks.events') }}</th>
                            <th scope="col">{{ __('admin.webhooks.status') }}</th>
                            <th scope="col">{{ __('admin.webhooks.last_delivery') }}</th>
                            @can('webhooks.manage')
                                <th scope="col"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($endpoints as $endpoint)
                            @php($endpointHost = parse_url($endpoint->url, PHP_URL_HOST))
                            @php($endpointEvents = $endpoint->events ?? [])
                            @php($latest = $endpoint->latestDelivery)
                            <tr wire:key="webhook-endpoint-{{ $endpoint->id }}">
                                <td data-label="{{ __('admin.webhooks.name') }}">
                                    <div class="ag-webhook-cell">
                                        <span class="ag-table__name">{{ $endpoint->name }}</span>
                                        <span class="ag-webhook-meta"><code>{{ is_string($endpointHost) && $endpointHost !== '' ? $endpointHost : __('common.em_dash') }}</code></span>
                                    </div>
                                </td>
                                <td data-label="{{ __('admin.webhooks.destination') }}">{{ $endpoint->destination === 'discord' ? __('admin.webhooks.destination_discord') : __('admin.webhooks.destination_http') }}</td>
                                <td data-label="{{ __('admin.webhooks.events') }}">
                                    <div class="ag-webhook-cell">
                                    @if (in_array('*', $endpointEvents, true))
                                        {{ __('admin.webhooks.all_events_short') }}
                                    @else
                                        <span title="{{ implode(', ', array_map(static fn ($name) => $catalog->find($name)?->translatedLabel() ?? $name, $endpointEvents)) }}">{{ trans_choice('admin.webhooks.event_count', count($endpointEvents), ['count' => count($endpointEvents)]) }}</span>
                                    @endif
                                    @if ($endpoint->include_personal_data)
                                        <span class="ag-webhook-meta">{{ __('admin.webhooks.personal_data_short') }}</span>
                                    @endif
                                    </div>
                                </td>
                                <td data-label="{{ __('admin.webhooks.status') }}">
                                    <span @class(['ag-badge', 'ag-badge--success' => $endpoint->active, 'ag-badge--muted' => ! $endpoint->active])>
                                        {{ $endpoint->active ? __('admin.webhooks.active') : __('admin.webhooks.inactive') }}
                                    </span>
                                </td>
                                <td data-label="{{ __('admin.webhooks.last_delivery') }}">
                                    <div class="ag-webhook-cell">
                                    @if ($latest)
                                        @include('livewire.admin.webhooks.partials.delivery-status', ['delivery' => $latest])
                                        <span class="ag-webhook-meta">{{ $latest->created_at?->diffForHumans() }}</span>
                                    @else
                                        <span class="ag-webhook-meta">{{ __('admin.webhooks.never') }}</span>
                                    @endif
                                    </div>
                                </td>
                                @can('webhooks.manage')
                                <td class="ag-table__actions" data-label="{{ __('common.actions') }}">
                                    <div class="ag-row-actions">
                                        <button type="button" class="ag-icon-btn" wire:click="sendTest({{ $endpoint->id }})" wire:loading.attr="disabled" wire:target="sendTest({{ $endpoint->id }})" title="{{ __('admin.webhooks.send_test') }}" aria-label="{{ __('admin.webhooks.send_test') }}: {{ $endpoint->name }}">
                                            <x-ag.icon name="send" :size="16" />
                                            <span class="ag-table__action-label">{{ __('admin.webhooks.send_test') }}</span>
                                        </button>
                                        <button type="button" class="ag-icon-btn" wire:click="edit({{ $endpoint->id }})" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $endpoint->name }}">
                                            <x-ag.icon name="pencil" :size="16" />
                                            <span class="ag-table__action-label">{{ __('common.edit') }}</span>
                                        </button>
                                        <button type="button" class="ag-icon-btn" wire:click="toggleActive({{ $endpoint->id }})" title="{{ $endpoint->active ? __('admin.webhooks.disable') : __('admin.webhooks.enable') }}" aria-label="{{ $endpoint->active ? __('admin.webhooks.disable') : __('admin.webhooks.enable') }}: {{ $endpoint->name }}">
                                            <x-ag.icon :name="$endpoint->active ? 'pause' : 'play'" :size="16" />
                                            <span class="ag-table__action-label">{{ $endpoint->active ? __('admin.webhooks.disable') : __('admin.webhooks.enable') }}</span>
                                        </button>
                                        <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="deleteEndpoint({{ $endpoint->id }})" wire:confirm="{{ __('admin.webhooks.delete_confirm') }}" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}: {{ $endpoint->name }}">
                                            <x-ag.icon name="trash" :size="16" />
                                            <span class="ag-table__action-label">{{ __('common.delete') }}</span>
                                        </button>
                                    </div>
                                </td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($endpoints->hasPages())
            <div class="ag-pagination">{{ $endpoints->links() }}</div>
        @endif
    </section>

    <section class="ag-list-section" aria-labelledby="webhook-deliveries-heading">
        <header class="ag-list-section__header">
            <x-ag.icon-tile name="scroll-text" tone="indigo" :size="16" />
            <div class="ag-list-section__text">
                <h2 id="webhook-deliveries-heading" class="ag-list-section__title">{{ __('admin.webhooks.delivery_log') }}</h2>
                <p class="ag-list-section__description">{{ __('admin.webhooks.delivery_log_lede') }}</p>
            </div>
        </header>

        @if ($deliveries->total() > 0 || $deliveryFiltering)
            <x-ag.table-toolbar filters>
                <div class="ag-toolbar__filters">
                    <div class="ag-field ag-field--inline ag-field--search">
                        <label class="visually-hidden" for="webhook-delivery-search">{{ __('common.search_list', ['list' => \Illuminate\Support\Str::lower(__('admin.webhooks.delivery_log'))]) }}</label>
                        <input id="webhook-delivery-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="deliverySearch" placeholder="{{ __('common.search_list', ['list' => \Illuminate\Support\Str::lower(__('admin.webhooks.delivery_log'))]) }}">
                    </div>
                    <div class="ag-field ag-field--inline">
                        <label class="visually-hidden" for="webhook-delivery-endpoint">{{ __('admin.webhooks.filter_endpoint') }}</label>
                        <select id="webhook-delivery-endpoint" class="ag-select" wire:model.live="deliveryEndpoint">
                            <option value="">{{ __('admin.webhooks.all_endpoints') }}</option>
                            @foreach ($endpointOptions as $optionId => $optionName)
                                <option value="{{ $optionId }}">{{ $optionName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ag-field ag-field--inline">
                        <label class="visually-hidden" for="webhook-delivery-status">{{ __('admin.webhooks.filter_status') }}</label>
                        <select id="webhook-delivery-status" class="ag-select" wire:model.live="deliveryStatus">
                            <option value="">{{ __('admin.webhooks.all_statuses') }}</option>
                            @foreach ($deliveryStatuses as $statusOption)
                                <option value="{{ $statusOption }}">{{ __('admin.webhooks.delivery_statuses.'.$statusOption) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </x-ag.table-toolbar>
        @endif

        @if ($deliveries->isEmpty())
            <div class="ag-empty" role="status">
                <p class="ag-empty__title">{{ $deliveryFiltering ? __('common.no_matching_results') : __('admin.webhooks.no_deliveries') }}</p>
                @if (! $deliveryFiltering)
                    <p class="ag-empty__text">{{ __('admin.webhooks.no_deliveries_text') }}</p>
                @else
                    <div class="ag-empty__actions">
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="$set('deliverySearch', ''); $set('deliveryEndpoint', ''); $set('deliveryStatus', '')">{{ __('common.clear_filter') }}</button>
                    </div>
                @endif
            </div>
        @else
            <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" tabindex="0" aria-label="{{ __('admin.webhooks.delivery_log') }}">
                <table class="ag-table ag-table--mobile-cards ag-table--webhooks c-system-table">
                    <caption class="visually-hidden">{{ __('admin.webhooks.delivery_log') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin.webhooks.event') }}</th>
                            <th scope="col">{{ __('admin.webhooks.endpoint') }}</th>
                            <th scope="col">{{ __('admin.webhooks.status') }}</th>
                            <th scope="col">{{ __('admin.webhooks.attempts') }}</th>
                            <th scope="col">{{ __('admin.webhooks.time') }}</th>
                            @can('webhooks.manage')
                                <th scope="col"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($deliveries as $delivery)
                            <tr wire:key="webhook-delivery-{{ $delivery->id }}">
                                <td data-label="{{ __('admin.webhooks.event') }}">
                                    <div class="ag-webhook-cell">
                                        <span class="ag-table__name">{{ $catalog->find($delivery->event_type)?->translatedLabel() ?? $delivery->event_type }}</span>
                                        <span class="ag-webhook-meta"><code>{{ $delivery->event_type }}</code></span>
                                    </div>
                                </td>
                                <td data-label="{{ __('admin.webhooks.endpoint') }}">{{ $delivery->endpoint?->name ?? __('common.em_dash') }}</td>
                                <td data-label="{{ __('admin.webhooks.status') }}">
                                    <div class="ag-webhook-cell">
                                        @include('livewire.admin.webhooks.partials.delivery-status', ['delivery' => $delivery])
                                        @if ($delivery->status !== 'delivered' && ($delivery->response_status || $delivery->failure_code))
                                            <span class="ag-webhook-meta">{{ $delivery->response_status ? 'HTTP '.$delivery->response_status : $delivery->failure_code }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="{{ __('admin.webhooks.attempts') }}">{{ $delivery->attempt_count }}</td>
                                <td data-label="{{ __('admin.webhooks.time') }}">
                                    <time datetime="{{ $delivery->created_at?->toIso8601String() }}" title="{{ $delivery->delivery_id }}">{{ $delivery->created_at?->diffForHumans() }}</time>
                                </td>
                                @can('webhooks.manage')
                                @php($canRetry = in_array($delivery->status, ['dead_letter', 'failed', 'retrying'], true))
                                <td @class(['ag-table__actions', 'ag-webhook-delivery__no-actions' => ! $canRetry]) data-label="{{ __('common.actions') }}">
                                    @if ($canRetry)
                                        <button type="button" class="ag-icon-btn" wire:click="retryDelivery({{ $delivery->id }})" title="{{ __('admin.webhooks.retry') }}" aria-label="{{ __('admin.webhooks.retry') }}: {{ $delivery->delivery_id }}">
                                            <x-ag.icon name="rotate-ccw" :size="16" />
                                            <span class="ag-table__action-label">{{ __('admin.webhooks.retry') }}</span>
                                        </button>
                                    @endif
                                </td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($deliveries->hasPages())
            <div class="ag-pagination">{{ $deliveries->links() }}</div>
        @endif
    </section>
</div>
