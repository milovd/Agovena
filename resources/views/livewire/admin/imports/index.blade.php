<div class="admin-page c-imports ag-list-page">
    <x-ag.page-header :heading="__('imports.title')" :lede="__('imports.lede')" />

    @error('source')
        <p class="ag-alert ag-alert--danger" role="alert">{{ $message }}</p>
    @enderror

    @if ($sources === [])
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ __('imports.sources_empty_title') }}</p>
            <p class="ag-empty__text">{{ __('imports.sources_empty_text') }}</p>
            @can('extensions.view')
                <div class="ag-empty__actions">
                    <a class="ag-btn ag-btn--secondary" href="{{ url('/admin/extensions') }}" wire:navigate>{{ __('imports.sources_empty_action') }}</a>
                </div>
            @endcan
        </div>
    @else
        <section class="ag-card" aria-labelledby="import-start-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="upload" tone="blue" :size="16" />
                <h2 id="import-start-heading" class="ag-card__title">{{ __('imports.start_title') }}</h2>
                <p class="ag-card__description">{{ __('imports.start_description') }}</p>
            </header>
            <div class="ag-card__content">
                <ul class="c-imports__sources" role="list">
                    @foreach ($sources as $source)
                        <li class="c-imports__source" wire:key="import-source-{{ $source->id() }}">
                            <div class="c-imports__source-text">
                                <p class="c-imports__source-name">{{ $source->label() }}</p>
                                <p class="c-imports__source-description">{{ $source->description() }}</p>
                            </div>
                            <button type="button" class="ag-btn ag-btn--primary" wire:click="start('{{ $source->id() }}')" wire:loading.attr="disabled" wire:target="start" aria-label="{{ __('imports.start') }}: {{ $source->label() }}">{{ __('imports.start') }}</button>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    <section class="ag-list-section" aria-labelledby="import-sessions-heading">
        <header class="ag-list-section__header">
            <x-ag.icon-tile name="database" tone="cyan" :size="16" />
            <div class="ag-list-section__text">
                <h2 id="import-sessions-heading" class="ag-list-section__title">{{ __('imports.sessions_title') }}</h2>
                <p class="ag-list-section__description">{{ __('imports.sessions_description') }}</p>
            </div>
        </header>

        @if ($imports->isEmpty())
            <div class="ag-empty" role="status">
                <p class="ag-empty__title">{{ __('imports.sessions_empty') }}</p>
            </div>
        @else
            <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" tabindex="0" aria-label="{{ __('imports.sessions_title') }}">
                <table class="ag-table ag-table--mobile-cards c-system-table">
                    <caption class="visually-hidden">{{ __('imports.sessions_title') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('imports.columns.source') }}</th>
                            <th scope="col">{{ __('imports.columns.status') }}</th>
                            <th scope="col">{{ __('imports.columns.result') }}</th>
                            <th scope="col">{{ __('imports.columns.started_by') }}</th>
                            <th scope="col">{{ __('imports.columns.created') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($imports as $import)
                            @php($totals = $import->result['totals'] ?? null)
                            <tr wire:key="import-session-{{ $import->id }}">
                                <td data-label="{{ __('imports.columns.source') }}">
                                    <span class="c-imports__session"><span class="ag-table__name">{{ $sourceLabels[$import->source] ?? __('imports.unknown_source') }}</span> <span class="c-imports__muted">#{{ $import->id }}</span></span>
                                </td>
                                <td data-label="{{ __('imports.columns.status') }}">@include('livewire.admin.imports.partials.status', ['status' => $import->status])</td>
                                <td data-label="{{ __('imports.columns.result') }}">
                                    @if (is_array($totals))
                                        {{ __('imports.result_counts', ['imported' => $totals['imported'] ?? 0, 'failed' => ($totals['failed'] ?? 0) + ($totals['conflicts'] ?? 0)]) }}
                                    @else
                                        {{ __('common.em_dash') }}
                                    @endif
                                </td>
                                <td data-label="{{ __('imports.columns.started_by') }}">{{ $import->creator?->name ?? __('common.em_dash') }}</td>
                                <td data-label="{{ __('imports.columns.created') }}"><time datetime="{{ $import->created_at?->toIso8601String() }}">{{ $import->created_at?->isoFormat('lll') }}</time></td>
                                <td class="ag-table__actions" data-label="{{ __('common.actions') }}">
                                    <a class="ag-btn ag-btn--secondary ag-btn--sm" href="{{ route('admin.imports.show', $import) }}" wire:navigate>{{ __('imports.view') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $imports->links() }}
        @endif
    </section>
</div>
