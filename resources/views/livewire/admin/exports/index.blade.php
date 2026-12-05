<div class="admin-page c-exports" id="data-exports">
    <x-ag.page-header
        :heading="__('admin.exports.title')"
        :lede="__('admin.exports.lede')"
    />

    @if ($entityOptions === [])
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ __('admin.exports.empty_title') }}</p>
            <p class="ag-empty__text">{{ __('admin.exports.empty_text') }}</p>
        </div>
    @else
        <section class="ag-card" aria-labelledby="data-export-form-heading">
            <header class="ag-card__header">
                <x-ag.icon-tile name="download" tone="blue" :size="16" />
                <h2 id="data-export-form-heading" class="ag-card__title">{{ __('admin.exports.form_title') }}</h2>
                <p class="ag-card__description">{{ __('admin.exports.form_description') }}</p>
            </header>
            <form class="c-exports__form" wire:submit="export">
                <div class="ag-card__content c-exports__content">
                    <div class="ag-grid ag-grid--2">
                        <div class="ag-field">
                            <label class="ag-field__label" for="data-export-entity">{{ __('admin.exports.entity') }}</label>
                            <select id="data-export-entity" class="ag-input" wire:model.live="entity" required>
                                @foreach ($entityOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('entity')
                                <p class="ag-field__error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="ag-field">
                            <label class="ag-field__label" for="data-export-format">{{ __('admin.exports.format') }}</label>
                            <select id="data-export-format" class="ag-input" wire:model="format" required>
                                @foreach ($formatOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('format')
                                <p class="ag-field__error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="ag-field">
                            <label class="ag-field__label" for="data-export-created-from">{{ __('admin.exports.created_from') }}</label>
                            <x-ag.date-input id="data-export-created-from" type="date" class="ag-input" wire:model="createdFrom" aria-describedby="data-export-date-help" />
                            @error('createdFrom')
                                <p class="ag-field__error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="ag-field">
                            <label class="ag-field__label" for="data-export-created-to">{{ __('admin.exports.created_to') }}</label>
                            <x-ag.date-input id="data-export-created-to" type="date" class="ag-input" wire:model="createdTo" aria-describedby="data-export-date-help" />
                            @error('createdTo')
                                <p class="ag-field__error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <p id="data-export-date-help" class="ag-field__help c-exports__date-help">{{ __('admin.exports.date_help') }}</p>

                    @if ($columns !== [])
                        <div class="c-exports__columns-block" wire:key="export-columns-{{ $entity }}">
                            <p class="ag-field__label" id="data-export-columns-label">{{ __('admin.exports.columns_title') }}</p>
                            <ul class="c-exports__columns" aria-labelledby="data-export-columns-label">
                                @foreach ($columns as $column)
                                    <li class="c-exports__column">{{ $column }}</li>
                                @endforeach
                            </ul>
                            <p class="ag-field__help">{{ __('admin.exports.columns_help') }}</p>
                        </div>
                    @endif
                </div>

                <footer class="ag-card__footer">
                    <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="export">
                        <x-ag.icon name="download" :size="16" />
                        <span>{{ __('admin.exports.download') }}</span>
                    </button>
                </footer>
            </form>
        </section>
    @endif
</div>
