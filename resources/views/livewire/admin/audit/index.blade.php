<div class="admin-page ag-list-page audit-log">
    <x-ag.page-header :heading="__('admin.audit.title')" :lede="__('admin.audit.lede')">
        <x-slot:actions>
            <a class="ag-btn ag-btn--secondary" href="{{ $exportUrl }}">
                <x-ag.icon name="download" :size="16" />
                {{ __('admin.audit.export') }}
            </a>
        </x-slot:actions>
    </x-ag.page-header>

    @php
        $activeFilters = count(array_filter([$category, $severity, $outcome, $actorType], static fn ($value): bool => $value !== null && $value !== ''));
    @endphp
    <x-ag.table-toolbar filters class="audit-log__filters">
        <div class="ag-toolbar__filters" x-data="agDisclosure">
            <div class="ag-field ag-field--inline audit-log__search">
                <label class="visually-hidden" for="audit-search">{{ __('admin.audit.search_label') }}</label>
                <input id="audit-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('admin.audit.search_placeholder') }}">
            </div>
            <button type="button" class="ag-btn ag-btn--secondary audit-log__filter-toggle" @click="toggle()" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="audit-filter-panel">
                {{ __('admin.audit.filters') }}
                @if ($activeFilters > 0)
                    <span class="ag-badge audit-log__filter-count">{{ $activeFilters }}</span>
                @endif
            </button>
            <div id="audit-filter-panel" class="audit-log__filter-panel">
                <div class="ag-field ag-field--inline">
                    <label class="visually-hidden" for="audit-category">{{ __('admin.audit.category') }}</label>
                    <select id="audit-category" class="ag-select" wire:model.live="category">
                        <option value="">{{ __('admin.audit.all_categories') }}</option>
                        @foreach ($categories as $value)
                            <option value="{{ $value }}">{{ __('admin.audit.categories.'.$value) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ag-field ag-field--inline">
                    <label class="visually-hidden" for="audit-severity">{{ __('admin.audit.severity') }}</label>
                    <select id="audit-severity" class="ag-select" wire:model.live="severity">
                        <option value="">{{ __('admin.audit.all_severities') }}</option>
                        @foreach ($severities as $value)
                            <option value="{{ $value }}">{{ __('admin.audit.severities.'.$value) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ag-field ag-field--inline">
                    <label class="visually-hidden" for="audit-outcome">{{ __('admin.audit.outcome') }}</label>
                    <select id="audit-outcome" class="ag-select" wire:model.live="outcome">
                        <option value="">{{ __('admin.audit.all_outcomes') }}</option>
                        @foreach ($outcomes as $value)
                            <option value="{{ $value }}">{{ __('admin.audit.outcomes.'.$value) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ag-field ag-field--inline">
                    <label class="visually-hidden" for="audit-actor-type">{{ __('admin.audit.actor_type') }}</label>
                    <select id="audit-actor-type" class="ag-select" wire:model.live="actorType">
                        <option value="">{{ __('admin.audit.all_actor_types') }}</option>
                        <option value="staff">{{ __('admin.audit.actor_types.staff') }}</option>
                        <option value="customer">{{ __('admin.audit.actor_types.customer') }}</option>
                        <option value="system">{{ __('admin.audit.actor_types.system') }}</option>
                    </select>
                </div>
            </div>
        </div>
        @if ($filtered && $logs->isNotEmpty())
            <div class="ag-toolbar__actions">
                <button class="ag-btn ag-btn--ghost" type="button" wire:click="resetFilters">{{ __('admin.audit.reset') }}</button>
            </div>
        @endif
    </x-ag.table-toolbar>

    @if ($logs->isEmpty())
        <div class="ag-empty" role="status">
            @if ($filtered)
                <p class="ag-empty__title">{{ __('admin.audit.empty_filtered') }}</p>
                <p class="ag-empty__text">{{ __('admin.audit.empty_hint') }}</p>
                <p class="ag-empty__actions"><button type="button" class="ag-btn ag-btn--secondary" wire:click="resetFilters">{{ __('admin.audit.reset') }}</button></p>
            @else
                <p class="ag-empty__title">{{ __('admin.audit.empty') }}</p>
            @endif
        </div>
    @else
        <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" aria-label="{{ __('admin.audit.results_heading') }}" tabindex="0" wire:loading.class="is-loading" wire:target="search,actorType,category,outcome,severity,resetFilters,gotoPage,previousPage,nextPage">
            <table class="ag-table ag-table--mobile-cards audit-log__table">
                <caption class="visually-hidden">{{ __('admin.audit.table_caption') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin.audit.time') }}</th>
                        <th scope="col">{{ __('admin.audit.action') }}</th>
                        <th scope="col">{{ __('admin.audit.outcome') }}</th>
                        <th scope="col">{{ __('admin.audit.actor') }}</th>
                        <th scope="col">{{ __('admin.audit.subject') }}</th>
                        <th scope="col"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr wire:key="audit-{{ $log->id }}">
                            <td data-label="{{ __('admin.audit.time') }}">
                                <div class="audit-log__cell-stack">
                                    <time class="audit-log__time" datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->translatedFormat('d M Y H:i') }}</time>
                                    <span class="audit-log__event-id">{{ $log->event_id }}</span>
                                </div>
                            </td>
                            <td data-label="{{ __('admin.audit.action') }}">
                                <div class="audit-log__cell-stack">
                                    <strong class="audit-log__action">{{ $log->action }}</strong>
                                    <span class="audit-log__category">{{ __('admin.audit.categories.'.$log->category) }}</span>
                                </div>
                            </td>
                            <td data-label="{{ __('admin.audit.outcome') }}">
                                <div class="audit-log__cell-stack">
                                    <span class="ag-badge ag-badge--{{ $log->severity === 'critical' ? 'danger' : ($log->severity === 'warning' ? 'warning' : 'muted') }}">{{ __('admin.audit.severities.'.$log->severity) }}</span>
                                    <span class="audit-log__outcome">{{ __('admin.audit.outcomes.'.$log->outcome) }}</span>
                                </div>
                            </td>
                            <td data-label="{{ __('admin.audit.actor') }}">{{ __('admin.audit.actor_types.'.$log->actor_type) }}{{ $log->actor_id ? ' #'.$log->actor_id : '' }}</td>
                            <td data-label="{{ __('admin.audit.subject') }}">{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : __('common.em_dash') }}</td>
                            <td class="ag-table__actions">
                                <a class="ag-icon-btn" href="{{ route('admin.audit.show', $log) }}" title="{{ __('admin.audit.details') }}" aria-label="{{ __('admin.audit.details') }}: {{ $log->action }}"><x-ag.icon name="eye" :size="16" /></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="ag-pagination">{{ $logs->links() }}</div>
    @endif
</div>
