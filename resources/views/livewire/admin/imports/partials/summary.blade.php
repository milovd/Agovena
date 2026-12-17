@php
    $columns = ['found', 'imported', 'linked', 'existing', 'skipped', 'conflicts', 'failed'];
    $resetCount = (int) ($summary['warnings']['password_reset_required']['count'] ?? 0);
@endphp
<section class="ag-card c-imports__summary" aria-labelledby="import-summary-heading-{{ $summary['run_id'] ?? 'preview' }}">
    <header class="ag-card__header">
        <x-ag.icon-tile name="list" tone="cyan" :size="16" />
        <h2 id="import-summary-heading-{{ $summary['run_id'] ?? 'preview' }}" class="ag-card__title">{{ $heading }}</h2>
        @if ($subheading)
            <p class="ag-card__description">{{ $subheading }}</p>
        @endif
    </header>
    <div class="ag-card__content">
        <div class="ag-table-wrap c-imports__table-wrap" role="region" tabindex="0" aria-label="{{ $heading }}">
            <table class="ag-table c-imports__table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('imports.preview.entity') }}</th>
                        @foreach ($columns as $column)
                            <th scope="col" class="c-imports__number">{{ __('imports.preview.'.$column) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($summary['entities'] ?? [] as $entity => $counts)
                        <tr wire:key="import-summary-{{ $entity }}">
                            <th scope="row" data-label="{{ __('imports.preview.entity') }}">{{ __('imports.entities.'.$entity) }}</th>
                            @foreach ($columns as $column)
                                <td class="c-imports__number" data-label="{{ __('imports.preview.'.$column) }}">{{ number_format((int) ($counts[$column] ?? 0)) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" data-label="{{ __('imports.preview.entity') }}">{{ __('imports.preview.total') }}</th>
                        @foreach ($columns as $column)
                            <td class="c-imports__number" data-label="{{ __('imports.preview.'.$column) }}">{{ number_format((int) ($summary['totals'][$column] ?? 0)) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>

        @if ($resetCount > 0)
            <p class="ag-alert ag-alert--info">{{ __('imports.report.password_resets', ['count' => number_format($resetCount)]) }}</p>
        @endif

        @foreach (['conflicts', 'errors'] as $list)
            @if (($summary[$list] ?? []) !== [])
                <div class="c-imports__issues">
                    <h3 class="c-imports__subtitle">{{ $list === 'conflicts' ? __('imports.preview.conflicts_title') : __('imports.preview.errors_title') }}</h3>
                    @if ($list === 'conflicts')
                        <p class="ag-field__help">{{ __('imports.preview.conflicts_description') }}</p>
                    @endif
                    <ul class="c-imports__issue-list" role="list">
                        @foreach ($summary[$list] as $issue)
                            <li class="c-imports__issue">
                                <span class="c-imports__issue-label">{{ __('imports.entities.'.$issue['entity']) }}: {{ $issue['label'] }}</span>
                                <span class="c-imports__issue-message">{{ $issue['message'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @php($listedTotal = $list === 'conflicts' ? (int) ($summary['totals']['conflicts'] ?? 0) : (int) ($summary['totals']['failed'] ?? 0))
                    @if ($listedTotal > count($summary[$list]))
                        <p class="ag-field__help">{{ __('imports.preview.listed', ['count' => count($summary[$list])]) }}</p>
                    @endif
                </div>
            @endif
        @endforeach

        @if (($summary['warnings'] ?? []) !== [])
            <div class="c-imports__issues">
                <h3 class="c-imports__subtitle">{{ __('imports.preview.warnings_title') }}</h3>
                <ul class="c-imports__issue-list" role="list">
                    @foreach ($summary['warnings'] as $code => $warning)
                        <li class="c-imports__issue">
                            <span class="c-imports__issue-label">{{ str_contains($code, '::') ? __($code) : __('imports.warnings.'.$code) }} <strong>({{ number_format((int) $warning['count']) }})</strong></span>
                            @if (($warning['samples'] ?? []) !== [])
                                <span class="c-imports__issue-message">{{ __('imports.preview.samples', ['samples' => implode(', ', $warning['samples'])]) }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</section>
