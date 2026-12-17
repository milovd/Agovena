@php
    $steps = ['connection', 'preview', 'import', 'report'];
    $current = match ($import->status) {
        'draft' => 'connection',
        'previewing', 'previewed' => 'preview',
        'running' => 'import',
        default => 'report',
    };
    $currentIndex = array_search($current, $steps, true);
    $sourceLabel = $source?->label() ?? __('imports.unknown_source');
@endphp
<div class="admin-page c-imports" @if ($import->isBusy()) wire:poll.2s @endif>
    <x-ag.page-header :heading="__('imports.show_title', ['source' => $sourceLabel])" :lede="$source?->description()">
        <x-slot:actions>
            @include('livewire.admin.imports.partials.status', ['status' => $import->status])
            <a class="ag-btn ag-btn--secondary" href="{{ route('admin.imports.index') }}" wire:navigate>{{ __('imports.back') }}</a>
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif
    @error('import')
        <p class="ag-alert ag-alert--danger" role="alert">{{ $message }}</p>
    @enderror
    @if ($source === null)
        <p class="ag-alert ag-alert--danger" role="alert">{{ __('imports.errors.source_unavailable') }}</p>
    @endif
    @if ($import->error && ! in_array($import->status, ['failed'], true))
        <p class="ag-alert ag-alert--danger" role="alert">{{ $import->error }}</p>
    @endif

    <ol class="c-imports__steps" aria-label="{{ __('imports.steps_label') }}">
        @foreach ($steps as $index => $step)
            <li @class([
                'c-imports__step',
                'is-done' => $index < $currentIndex,
                'is-current' => $index === $currentIndex,
            ]) @if ($index === $currentIndex) aria-current="step" @endif>
                <span class="c-imports__step-number" aria-hidden="true">{{ $index + 1 }}</span>
                <span class="c-imports__step-label">{{ __('imports.steps.'.$step) }}</span>
            </li>
        @endforeach
    </ol>

    <details class="ag-card c-imports__limits">
        <summary class="c-imports__limits-summary">{{ __('imports.limitations_title') }}</summary>
        <ul class="c-imports__limits-list">
            @foreach (__('imports.limitations_core') as $line)
                <li>{{ $line }}</li>
            @endforeach
            @foreach ($source?->limitations() ?? [] as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
    </details>

    @if ($source !== null && in_array($import->status, ['draft', 'previewed'], true))
        <form class="ag-card ag-form" wire:submit="saveConnection" aria-labelledby="import-connection-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="database" tone="blue" :size="16" />
                <h2 id="import-connection-heading" class="ag-card__title">{{ __('imports.connection.title') }}</h2>
                <p class="ag-card__description">{{ __('imports.connection.description') }}</p>
            </header>
            <div class="ag-card__content">
                <div class="ag-grid ag-grid--2">
                    @foreach ($fields as $field)
                        <div class="ag-field" wire:key="import-field-{{ $field->key }}">
                            <label class="ag-field__label" for="import-connection-{{ $field->key }}">{{ __($field->label) }}</label>
                            <input
                                id="import-connection-{{ $field->key }}"
                                class="ag-input"
                                type="{{ $field->isSecret() ? 'password' : 'text' }}"
                                @if ($field->type === 'number') inputmode="numeric" @endif
                                wire:model="connection.{{ $field->key }}"
                                autocomplete="{{ $field->isSecret() ? 'new-password' : 'off' }}"
                                maxlength="{{ $field->maxLength }}"
                                @if ($field->required && ! in_array($field->key, $storedSecrets, true)) required @endif
                            >
                            @if (in_array($field->key, $storedSecrets, true))
                                <p class="ag-field__help">{{ __('imports.connection.secret_saved') }}</p>
                            @elseif ($field->help !== '')
                                <p class="ag-field__help">{{ __($field->help) }}</p>
                            @endif
                            @error('connection.'.$field->key) <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>

                @if (is_array($check))
                    <div @class(['ag-alert', 'ag-alert--success' => $check['ok'], 'ag-alert--danger' => ! $check['ok'], 'c-imports__check']) role="status">
                        <p class="c-imports__check-message">{{ $check['message'] }}</p>
                        @if (($check['source_version'] ?? null) !== null)
                            <p>{{ __('imports.connection.version', ['version' => $check['source_version']]) }}</p>
                        @endif
                        @if (($check['counts'] ?? []) !== [])
                            <ul class="c-imports__counts" aria-label="{{ __('imports.connection.found') }}">
                                @foreach ($check['counts'] as $entity => $count)
                                    <li><span>{{ __('imports.entities.'.$entity) }}</span> <strong>{{ number_format((int) $count) }}</strong></li>
                                @endforeach
                            </ul>
                        @endif
                        @foreach ($check['warnings'] ?? [] as $warning)
                            <p class="c-imports__check-warning">{{ $warning }}</p>
                        @endforeach
                    </div>
                @endif

                @if ($import->hasConnection() && $import->connection_expires_at)
                    <p class="ag-field__help">{{ __('imports.connection.expires', ['time' => $import->connection_expires_at->diffForHumans()]) }}</p>
                @endif
            </div>
            <footer class="ag-card__footer">
                <button type="submit" class="ag-btn {{ ($check['ok'] ?? false) ? 'ag-btn--secondary' : 'ag-btn--primary' }}" wire:loading.attr="disabled" wire:target="saveConnection">{{ __('imports.connection.save_test') }}</button>
                @if ($import->hasConnection())
                    @if ($import->status === 'draft' && ($check['ok'] ?? false))
                        <button type="button" class="ag-btn ag-btn--primary" wire:click="runPreview" wire:loading.attr="disabled" wire:target="runPreview">{{ __('imports.preview.run') }}</button>
                    @endif
                    <button type="button" class="ag-btn ag-btn--ghost" wire:click="forgetConnection" wire:target="forgetConnection">{{ __('imports.connection.forget') }}</button>
                @endif
            </footer>
        </form>
    @endif

    @if ($import->status === 'previewing')
        <section class="ag-card c-imports__busy" aria-live="polite">
            <div class="ag-card__content">
                <p>{{ __('imports.preview.running') }}</p>
            </div>
        </section>
    @endif

    @if ($import->status === 'previewed' && $preview !== null)
        @include('livewire.admin.imports.partials.summary', [
            'summary' => $preview,
            'heading' => __('imports.preview.summary_title'),
            'subheading' => $import->previewed_at ? __('imports.preview.previewed_at', ['time' => $import->previewed_at->isoFormat('lll')]) : null,
        ])

        <form class="ag-card ag-form" wire:submit="saveMapping" aria-labelledby="import-mapping-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="repeat" tone="violet" :size="16" />
                <h2 id="import-mapping-heading" class="ag-card__title">{{ __('imports.mapping.title') }}</h2>
                <p class="ag-card__description">{{ __('imports.mapping.description') }}</p>
            </header>
            <div class="ag-card__content">
                <div class="ag-grid ag-grid--2">
                    <div class="ag-field">
                        <label class="ag-field__label" for="import-existing-customers">{{ __('imports.mapping.existing_customers') }}</label>
                        <select id="import-existing-customers" class="ag-select" wire:model="existingCustomers">
                            <option value="skip">{{ __('imports.mapping.existing_skip') }}</option>
                            <option value="link">{{ __('imports.mapping.existing_link') }}</option>
                        </select>
                        <p class="ag-field__help">{{ __('imports.mapping.existing_help') }}</p>
                        @error('existingCustomers') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="import-invoice-prefix">{{ __('imports.mapping.invoice_prefix') }}</label>
                        <input id="import-invoice-prefix" class="ag-input" type="text" wire:model="invoicePrefix" maxlength="16" autocomplete="off">
                        <p class="ag-field__help">{{ __('imports.mapping.invoice_prefix_help') }}</p>
                        @error('invoicePrefix') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="ag-field">
                    <x-ag.switch id="import-take-over-renewals" wire:model="takeOverRenewals" :label="__('imports.mapping.renewals')" />
                    <p class="ag-field__help">{{ __('imports.mapping.renewals_help') }}</p>
                </div>

                @if (($preview['products'] ?? []) !== [])
                    <div class="c-imports__products">
                        <h3 class="c-imports__subtitle">{{ __('imports.mapping.products_title') }}</h3>
                        <p class="ag-field__help">{{ __('imports.mapping.products_help') }}</p>
                        <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" tabindex="0" aria-label="{{ __('imports.mapping.products_title') }}">
                            <table class="ag-table ag-table--mobile-cards">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('imports.mapping.source_product') }}</th>
                                        <th scope="col">{{ __('imports.mapping.target_product') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($preview['products'] as $product)
                                        <tr wire:key="import-product-{{ $product['id'] }}">
                                            <td data-label="{{ __('imports.mapping.source_product') }}">{{ $product['label'] }}</td>
                                            <td data-label="{{ __('imports.mapping.target_product') }}">
                                                <label class="visually-hidden" for="import-product-{{ $product['id'] }}">{{ __('imports.mapping.target_product') }}: {{ $product['label'] }}</label>
                                                <select id="import-product-{{ $product['id'] }}" class="ag-select" wire:model="productLinks.{{ $product['id'] }}">
                                                    <option value="">{{ __('imports.mapping.product_new') }}</option>
                                                    @foreach ($agovenaProducts as $productId => $productName)
                                                        <option value="{{ $productId }}">{{ $productName }}</option>
                                                    @endforeach
                                                </select>
                                                @error('productLinks.'.$product['id']) <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>
            <footer class="ag-card__footer">
                <button type="submit" class="ag-btn ag-btn--secondary" wire:loading.attr="disabled" wire:target="saveMapping">{{ __('imports.mapping.save') }}</button>
            </footer>
        </form>

        <section class="ag-card" aria-labelledby="import-execute-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="upload" tone="emerald" :size="16" />
                <h2 id="import-execute-heading" class="ag-card__title">{{ __('imports.execute.title') }}</h2>
                <p class="ag-card__description">{{ __('imports.execute.description') }}</p>
            </header>
            <footer class="ag-card__footer">
                <button type="button" class="ag-btn ag-btn--primary" wire:click="startImport" wire:confirm="{{ __('imports.execute.confirm') }}" wire:loading.attr="disabled" wire:target="startImport">{{ __('imports.execute.start') }}</button>
            </footer>
        </section>
    @endif

    @if ($import->status === 'running')
        <section class="ag-card c-imports__busy" aria-labelledby="import-progress-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="upload" tone="emerald" :size="16" />
                <h2 id="import-progress-heading" class="ag-card__title">{{ __('imports.execute.title') }}</h2>
                <p class="ag-card__description" aria-live="polite">{{ __('imports.execute.running') }}</p>
            </header>
            @if (is_array($progress) && ($progress['entity'] ?? null) !== null)
                <div class="ag-card__content">
                    <ul class="c-imports__progress" role="list">
                        @foreach ($progress['entities'] ?? [] as $entity => $counts)
                            <li class="c-imports__progress-row is-done">
                                <span>{{ __('imports.entities.'.$entity) }}</span>
                                <span>{{ __('imports.execute.progress', ['done' => number_format((int) $counts['found']), 'total' => number_format((int) $counts['found'])]) }}</span>
                            </li>
                        @endforeach
                        @if (! array_key_exists($progress['entity'], $progress['entities'] ?? []))
                            @php($total = max(1, (int) $progress['total']))
                            <li class="c-imports__progress-row">
                                <span>{{ __('imports.entities.'.$progress['entity']) }}</span>
                                <progress max="{{ $total }}" value="{{ min($total, (int) $progress['done']) }}" aria-label="{{ __('imports.entities.'.$progress['entity']) }}"></progress>
                                <span>{{ __('imports.execute.progress', ['done' => number_format((int) $progress['done']), 'total' => number_format((int) $progress['total'])]) }}</span>
                            </li>
                        @endif
                    </ul>
                </div>
            @endif
        </section>
    @endif

    @if ($import->status === 'failed')
        <p class="ag-alert ag-alert--danger" role="alert">{{ __('imports.report.failed', ['error' => $import->error ?? __('imports.errors.step_failed')]) }}</p>
    @endif

    @if (in_array($import->status, ['completed', 'failed', 'rolling_back', 'rolled_back'], true) && is_array($result))
        @include('livewire.admin.imports.partials.summary', [
            'summary' => $result,
            'heading' => __('imports.preview.result_title'),
            'subheading' => $import->completed_at ? __('imports.report.completed_at', ['time' => $import->completed_at->isoFormat('lll')]) : null,
        ])
    @endif

    @if ($import->status === 'rolling_back')
        <p class="ag-alert ag-alert--warning" role="status" aria-live="polite">{{ __('imports.report.rolling_back') }}</p>
    @endif

    @if ($import->status === 'rolled_back')
        <p class="ag-alert ag-alert--info" role="status">{{ __('imports.report.rolled_back', ['time' => $import->rolled_back_at?->diffForHumans()]) }}</p>
    @endif

    @if (in_array($import->status, ['completed', 'rolled_back'], true) && $source !== null)
        <section class="ag-card" aria-labelledby="import-delta-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="refresh-cw" tone="blue" :size="16" />
                <h2 id="import-delta-heading" class="ag-card__title">{{ $import->status === 'completed' ? __('imports.report.delta') : __('imports.report.new_import') }}</h2>
                <p class="ag-card__description">{{ __('imports.report.delta_help') }}</p>
            </header>
            <footer class="ag-card__footer">
                <button type="button" class="ag-btn ag-btn--secondary" wire:click="startDelta" wire:loading.attr="disabled" wire:target="startDelta">{{ $import->status === 'completed' ? __('imports.report.delta') : __('imports.report.new_import') }}</button>
            </footer>
        </section>
    @endif

    @if (in_array($import->status, ['completed', 'failed'], true) && $hasExecuted)
        <x-ag.danger-zone :title="__('imports.report.rollback_title')" :description="__('imports.report.rollback_description')">
            <button type="button" class="ag-btn ag-btn--danger" wire:click="rollBack" wire:confirm="{{ __('imports.report.rollback_confirm') }}" wire:loading.attr="disabled" wire:target="rollBack">{{ __('imports.report.rollback') }}</button>
        </x-ag.danger-zone>
    @endif

    @include('livewire.admin.partials.confirm-password-modal')
</div>
