<div class="admin-page">
    <x-ag.page-header :heading="__('admin.updates.title')" :lede="__('admin.updates.lede')" />

    <section class="ag-card" aria-labelledby="operations-status-heading">
        <header class="ag-card__header">
            <x-ag.icon-tile name="server" tone="blue" :size="16" />
            <h2 id="operations-status-heading" class="ag-card__title">{{ __('admin.updates.operations_heading') }}</h2>
        </header>
        <div class="ag-card__content">
            <dl class="c-updates__rows">
                <div>
                    <dt>{{ __('admin.updates.platform_version') }}</dt>
                    <dd>{{ $platformVersion }}</dd>
                </div>
                <div>
                    <dt>{{ __('admin.updates.database') }}</dt>
                    <dd>
                        @if ($pendingCount === 0)
                            <span class="ag-badge ag-badge--success">{{ __('admin.updates.current_title') }}</span>
                        @else
                            <span class="ag-badge ag-badge--warning">{{ __('admin.updates.pending_title') }}</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>{{ __('admin.updates.scheduler') }}</dt>
                    <dd>
                        @if ($scheduler['stale'])
                            <span class="ag-badge ag-badge--warning">{{ __('admin.updates.scheduler_stale') }}</span>
                            <span class="ag-muted">{{ __('admin.updates.scheduler_last', ['time' => $scheduler['last'] ?? __('admin.updates.scheduler_never')]) }}</span>
                        @elseif ($scheduler['last'])
                            <span class="ag-badge ag-badge--success">{{ __('admin.updates.scheduler_ok') }}</span>
                            <span class="ag-muted">{{ __('admin.updates.scheduler_last', ['time' => $scheduler['last']]) }}</span>
                        @else
                            <span class="ag-badge ag-badge--muted">{{ __('admin.updates.scheduler_idle') }}</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>{{ __('admin.updates.queue') }}</dt>
                    <dd><code>{{ $queue }}</code></dd>
                </div>
                <div>
                    <dt>{{ __('admin.updates.mail') }}</dt>
                    <dd><code>{{ $mail }}</code></dd>
                </div>
                <div>
                    <dt>{{ __('admin.failed_jobs.title') }}</dt>
                    <dd>
                        @if ($failedJobs > 0)
                            <a class="ag-badge ag-badge--danger" href="{{ route('admin.failed-jobs') }}">{{ $failedJobs }}</a>
                        @else
                            {{ $failedJobs }}
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>{{ __('admin.updates.packages_heading') }}</dt>
                    <dd>
                        @forelse ($packageUpdates as $package)
                            <a class="ag-badge ag-badge--info" href="{{ $package['kind'] === 'module' ? route('admin.modules.index') : route('admin.extensions.index') }}" wire:key="package-update-{{ $package['kind'] }}-{{ $package['id'] }}">
                                {{ $package['available'] !== null
                                    ? __('admin.updates.package_update', ['name' => $package['name'], 'from' => $package['version'], 'to' => $package['available']])
                                    : $package['name'].' '.$package['version'] }}
                            </a>
                        @empty
                            <span class="ag-muted">{{ __('admin.updates.packages_current') }}</span>
                        @endforelse
                        <span class="ag-muted c-updates__checked">
                            {{ $packageUpdatesCheckedAt !== null
                                ? __('admin.packages.updates.last_checked', ['time' => $packageUpdatesCheckedAt])
                                : __('admin.packages.updates.never_checked') }}
                        </span>
                    </dd>
                </div>
            </dl>
        </div>
    </section>

    <section class="ag-card" aria-labelledby="operations-providers-heading">
        <header class="ag-card__header">
            <x-ag.icon-tile name="puzzle" tone="violet" :size="16" />
            <h2 id="operations-providers-heading" class="ag-card__title">{{ __('admin.updates.providers_heading') }}</h2>
        </header>
        <div class="ag-card__content">
            @if ($providerHealth === [])
                <p class="ag-muted">{{ __('admin.updates.providers_empty') }}</p>
            @else
                <dl class="c-updates__rows">
                    @foreach ($providerHealth as $provider)
                        <div wire:key="provider-health-{{ $provider['id'] }}">
                            <dt>{{ $provider['name'] }}</dt>
                            <dd>
                                @if ($provider['configured'])
                                    @if ($provider['ok'])
                                        <span class="ag-badge ag-badge--success">{{ __('admin.updates.providers_ok') }}</span>
                                    @else
                                        <span class="ag-badge ag-badge--danger">{{ __('admin.updates.providers_fail') }}</span>
                                    @endif
                                @else
                                    <span class="ag-badge ag-badge--warning">{{ __('admin.provider_status.not_configured') }}</span>
                                    @if ($provider['missing'] !== [])
                                        <span class="ag-muted">{{ __('admin.provider_status.missing', ['fields' => implode(', ', $provider['missing'])]) }}</span>
                                    @endif
                                    @can('extensions.manage')
                                        <a class="ag-icon-btn" href="{{ route('admin.extensions.index') }}" title="{{ __('admin.provider_status.open_extension_settings') }}" aria-label="{{ __('admin.provider_status.open_extension_settings') }}">
                                            <x-ag.icon name="settings" :size="16" />
                                        </a>
                                    @endcan
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </div>
    </section>

    @if ($pendingCount > 0)
        <div class="ag-alert ag-alert--warning" role="status">
            <div class="ag-alert__body">
                <p class="ag-alert__title">{{ __('admin.updates.pending_title') }}</p>
                <p class="ag-alert__text">{{ __('admin.updates.pending_text') }}</p>
            </div>
        </div>

        <section class="ag-card" aria-labelledby="operations-command-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="scroll-text" tone="cyan" :size="16" />
                <h2 id="operations-command-heading" class="ag-card__title">{{ __('admin.updates.command_heading') }}</h2>
            </header>
            <div class="ag-card__content">
                <p class="ag-field__help">{{ __('admin.updates.command_help') }}</p>
                <pre class="ag-code" tabindex="0"><code>{{ $upgradeCommand }}</code></pre>
                <p class="ag-field__help">{{ __('admin.updates.migrate_alternative', ['command' => $migrateCommand]) }}</p>
                <p class="ag-field__help">{{ __('admin.updates.doctor_hint') }}</p>
            </div>
        </section>

        <section class="ag-card" aria-labelledby="operations-pending-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="circle-arrow-up" tone="amber" :size="16" />
                <h2 id="operations-pending-heading" class="ag-card__title">{{ trans_choice('admin.updates.pending_heading', $pendingCount, ['count' => $pendingCount]) }}</h2>
            </header>
            <div class="ag-card__content">
                <div class="ag-table-wrap" role="region" tabindex="0" aria-labelledby="operations-pending-heading">
                    <table class="ag-table">
                        <caption class="visually-hidden">{{ trans_choice('admin.updates.pending_heading', $pendingCount, ['count' => $pendingCount]) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.updates.migration') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pending as $migration)
                                <tr wire:key="migration-{{ $migration }}">
                                    <td><code>{{ $migration }}</code></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif
</div>
