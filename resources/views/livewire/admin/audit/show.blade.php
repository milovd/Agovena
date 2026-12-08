@php
    $severityClass = $auditLog->severity === 'critical' ? 'danger' : ($auditLog->severity === 'warning' ? 'warning' : 'muted');
    $jsonOptions = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $empty = __('common.em_dash');
@endphp

<div class="admin-page audit-log audit-log-detail admin-audit">
    <x-ag.page-header :heading="$auditLog->action">
        <x-slot:back>
            <x-ag.back :href="route('admin.audit.index')" :label="__('admin.audit.back_to_list')" />
        </x-slot:back>
        <div class="admin-audit__summary">
            <span class="ag-badge ag-badge--{{ $severityClass }}">{{ __('admin.audit.severities.'.$auditLog->severity) }}</span>
            <span class="ag-badge">{{ __('admin.audit.outcomes.'.$auditLog->outcome) }}</span>
            <time datetime="{{ $auditLog->created_at?->toIso8601String() }}">{{ $auditLog->created_at?->toDayDateTimeString() }}</time>
        </div>
    </x-ag.page-header>

    <div class="audit-log-detail__layout">
        <section class="ag-card audit-log-detail__summary" aria-labelledby="audit-summary-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="file-text" tone="blue" :size="16" />
                <h2 id="audit-summary-heading" class="ag-card__title">{{ __('admin.audit.summary') }}</h2>
            </header>
            <div class="ag-card__content">
                <dl class="audit-log-detail__facts">
                    <div class="audit-log-detail__fact--wide">
                        <dt>{{ __('admin.audit.event_id') }}</dt>
                        <dd><code>{{ $auditLog->event_id }}</code></dd>
                    </div>
                    <div>
                        <dt>{{ __('admin.audit.time') }}</dt>
                        <dd>{{ $auditLog->created_at?->toDayDateTimeString() }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('admin.audit.category') }}</dt>
                        <dd>{{ __('admin.audit.categories.'.$auditLog->category) }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('admin.audit.actor') }}</dt>
                        <dd>{{ __('admin.audit.actor_types.'.$auditLog->actor_type) }}{{ $auditLog->actor_id ? ' #'.$auditLog->actor_id : '' }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('admin.audit.subject') }}</dt>
                        <dd>{{ $auditLog->subject_type ? class_basename($auditLog->subject_type).' #'.$auditLog->subject_id : $empty }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('admin.audit.request_id') }}</dt>
                        <dd><code>{{ $auditLog->request_id ?: $empty }}</code></dd>
                    </div>
                    <div>
                        <dt>{{ __('admin.audit.correlation_id') }}</dt>
                        <dd><code>{{ $auditLog->correlation_id ?: $empty }}</code></dd>
                    </div>
                </dl>
            </div>
        </section>

        <aside class="audit-log-detail__side">
            <section class="ag-card" aria-labelledby="audit-integrity-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="shield" tone="emerald" :size="16" />
                    <h2 id="audit-integrity-heading" class="ag-card__title">{{ __('admin.audit.integrity') }}</h2>
                </header>
                <div class="ag-card__content">
                    <div class="audit-log-detail__integrity {{ $auditLog->integrityIsValid() ? 'is-valid' : 'is-legacy' }}">
                        <span class="audit-log-detail__integrity-dot" aria-hidden="true"></span>
                        <div>
                            <strong>{{ $auditLog->integrityIsValid() ? __('admin.audit.integrity_valid') : __('admin.audit.integrity_unavailable') }}</strong>
                            <p>{{ __('admin.audit.integrity_help') }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="ag-card" aria-labelledby="audit-network-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="globe" tone="cyan" :size="16" />
                    <h2 id="audit-network-heading" class="ag-card__title">{{ __('admin.audit.network_context') }}</h2>
                </header>
                <div class="ag-card__content">
                    <dl class="audit-log-detail__compact-facts">
                        <div><dt>{{ __('admin.audit.method') }}</dt><dd><code>{{ $auditLog->method ?: $empty }}</code></dd></div>
                        <div><dt>{{ __('admin.audit.ip') }}</dt><dd><code>{{ $auditLog->ip ?: $empty }}</code></dd></div>
                        <div><dt>{{ __('admin.audit.user_agent') }}</dt><dd>{{ $auditLog->user_agent ?: $empty }}</dd></div>
                        <div><dt>{{ __('admin.audit.route') }}</dt><dd><code>{{ $auditLog->route ?: $empty }}</code></dd></div>
                    </dl>
                </div>
            </section>
        </aside>
    </div>

    <section class="audit-log-detail__payloads" aria-labelledby="audit-payload-heading">
        <div class="audit-log-detail__section-heading">
            <h2 id="audit-payload-heading">{{ __('admin.audit.payload_heading') }}</h2>
            <p>{{ __('admin.audit.payload_help') }}</p>
        </div>

        <div class="audit-log-detail__payload-grid">
            @foreach (['properties', 'before', 'after', 'context'] as $field)
                <section class="ag-card audit-log-detail__payload" aria-labelledby="audit-payload-{{ $field }}-heading">
                    <header class="ag-card__header">
                        <x-ag.icon-tile name="file-text" tone="blue" :size="16" />
                        <h3 id="audit-payload-{{ $field }}-heading" class="ag-card__title">{{ __('admin.audit.'.$field) }}</h3>
                        <span class="ag-card__action audit-log-detail__count">{{ is_countable($auditLog->{$field}) ? count($auditLog->{$field}) : 0 }}</span>
                    </header>
                    <div class="ag-card__content">
                        <pre>{{ json_encode(app(\App\Agovena\Audit\AuditLogger::class)->redactForOutput($auditLog->{$field} ?? []), $jsonOptions) }}</pre>
                    </div>
                </section>
            @endforeach
        </div>
    </section>
</div>
