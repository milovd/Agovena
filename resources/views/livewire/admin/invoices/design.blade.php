@php
    $descriptionKey = static fn (string $template): string => 'admin.invoice_design.templates.'.$template.'.description';
    $panelTabs = ['template' => 'layout-template', 'color' => 'palette', 'details' => 'file-text', 'content' => 'pencil'];
@endphp
<div
    class="admin-page theme-editor invoice-design"
    x-data="agInvoiceDesign" x-bind:data-pane="pane" x-bind:data-tab="tab" x-bind:style="editorStyle"
    data-dirty="{{ $dirty ? '1' : '0' }}"
>
    <header class="theme-editor__bar">
        <div class="theme-editor__identity">
            <div class="theme-editor__titles">
                {{-- Same breadcrumb as other sub pages: Overview, parent, current. --}}
                <x-ag.breadcrumbs :items="[
                    ['label' => __('admin.nav_groups.overview'), 'url' => route('admin.dashboard')],
                    ['label' => __('admin.invoices.title'), 'url' => auth()->user()?->can('invoices.view') ? route('admin.invoices.index') : null],
                    ['label' => __('admin.invoice_design.title')],
                ]" />
                @if (auth()->user()?->can('invoices.view'))
                    <div class="admin-page__back">
                        <x-ag.back :href="route('admin.invoices.index')" :label="__('admin.invoices.title')" />
                    </div>
                @endif
                <div class="theme-editor__title-row">
                    <h1 class="admin-page__heading">{{ __('admin.invoice_design.title') }}</h1>
                    <span class="theme-editor__status" role="status" title="{{ $dirty ? __('admin.invoice_design.unsaved') : __('admin.invoice_design.all_saved') }}">
                        @if ($dirty)
                            <span class="theme-editor__status-dot theme-editor__status-dot--dirty" aria-hidden="true"></span>
                            {{ __('admin.invoice_design.unsaved') }}
                        @else
                            <span class="theme-editor__status-dot" aria-hidden="true"></span>
                            {{ __('admin.invoice_design.all_saved') }}
                        @endif
                    </span>
                </div>
            </div>
        </div>

        <div class="theme-editor__center" aria-hidden="true"></div>

        <div class="theme-editor__actions">
            <button type="button" class="ag-btn ag-btn--ghost invoice-design__discard" wire:click="resetDesign" title="{{ __('admin.invoice_design.discard') }}">
                <x-ag.icon name="rotate-ccw" :size="16" />
                <span class="invoice-design__discard-label">{{ __('admin.invoice_design.discard') }}</span>
            </button>
            <button type="submit" form="invoice-design-form" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="save">
                <x-ag.icon name="check" :size="16" />
                <span>{{ __('admin.invoice_design.save') }}</span>
            </button>
        </div>
    </header>

    {{-- Same place as on the Invoices list: left, directly under the page title. --}}
    @include('livewire.admin.invoices.partials.tabs', ['activeTab' => 'design'])

    @if (session('status'))
        <div class="ag-alert ag-alert--success theme-editor__flash" role="status" aria-live="polite">
            <div class="ag-alert__body">{{ session('status') }}</div>
        </div>
    @endif

    @if ($themeOverride)
        <div class="ag-alert ag-alert--warning theme-editor__flash" role="status">
            <div class="ag-alert__body">{{ __('admin.invoice_design.theme_override') }}</div>
        </div>
    @endif

    <div class="theme-editor__panes" role="group" aria-label="{{ __('admin.invoice_design.pane_aria') }}">
        <button type="button" class="theme-editor__pane-btn" x-on:click="showEdit" x-bind:aria-pressed="pane === 'edit'">
            <x-ag.icon name="pencil" :size="15" />
            <span>{{ __('admin.invoice_design.pane_edit') }}</span>
        </button>
        <button type="button" class="theme-editor__pane-btn" x-on:click="showPreview" x-bind:aria-pressed="pane === 'preview'">
            <x-ag.icon name="eye" :size="15" />
            <span>{{ __('admin.invoice_design.pane_preview') }}</span>
        </button>
    </div>

    <div class="theme-editor__body">
        <form id="invoice-design-form" class="theme-editor__panel" wire:submit="save" aria-label="{{ __('admin.invoice_design.settings_aria') }}">
            <div class="theme-editor__tabs" role="tablist" aria-label="{{ __('admin.invoice_design.settings_aria') }}" style="--tab-count: {{ count($panelTabs) }}">
                @foreach ($panelTabs as $panelTab => $panelIcon)
                    <button
                        type="button"
                        id="invoice-design-tab-{{ $panelTab }}"
                        class="theme-editor__tab"
                        role="tab"
                        data-tab="{{ $panelTab }}"
                        aria-controls="invoice-design-section-{{ $panelTab }}"
                        x-on:click="selectTab"
                        x-bind:aria-selected="tab === '{{ $panelTab }}'"
                    >
                        <x-ag.icon :name="$panelIcon" :size="16" />
                        <span>{{ __('admin.invoice_design.panel_tabs.'.$panelTab) }}</span>
                    </button>
                @endforeach
            </div>

            <div class="theme-editor__scroll" x-ref="scroll">
                <section id="invoice-design-section-template" class="invoice-design__section" data-section="template" role="tabpanel" aria-labelledby="invoice-design-template-heading">
                    <header class="theme-editor__list-head">
                        <h2 id="invoice-design-template-heading" class="theme-editor__panel-title">{{ __('admin.invoice_design.template_title') }}</h2>
                        <p class="theme-editor__panel-help">{{ __('admin.invoice_design.template_description') }}</p>
                    </header>
                    <div class="invoice-design__templates" role="radiogroup" aria-labelledby="invoice-design-template-heading">
                        @foreach ($templates as $template)
                            @php
                                $selected = ($design['template'] ?? '') === $template;
                            @endphp
                            <button
                                type="button"
                                role="radio"
                                aria-checked="{{ $selected ? 'true' : 'false' }}"
                                class="invoice-design__template {{ $selected ? 'is-selected' : '' }}"
                                x-on:click="pick"
                                wire:click="selectTemplate('{{ $template }}')"
                                style="--invoice-accent: {{ $currentDesign->color }}; --invoice-accent-soft: {{ $currentDesign->tint(0.16) }};"
                            >
                                <span class="invoice-design__thumb invoice-design__thumb--{{ $template }}" aria-hidden="true">
                                    <span class="invoice-design__thumb-a"></span>
                                    <span class="invoice-design__thumb-b"></span>
                                    <span class="invoice-design__thumb-lines"></span>
                                    <span class="invoice-design__thumb-total"></span>
                                </span>
                                <span class="invoice-design__template-name">{{ __('admin.invoice_design.templates.'.$template.'.name') }}</span>
                                <span class="invoice-design__template-text">{{ __($descriptionKey($template)) }}</span>
                            </button>
                        @endforeach
                    </div>
                    @error('design.template')
                        <p class="ag-field__error" role="alert">{{ $message }}</p>
                    @enderror
                </section>

                <section id="invoice-design-section-color" class="invoice-design__section" data-section="color" role="tabpanel" aria-labelledby="invoice-design-color-heading">
                    <header class="theme-editor__list-head">
                        <h2 id="invoice-design-color-heading" class="theme-editor__panel-title">{{ __('admin.invoice_design.color_title') }}</h2>
                        <p class="theme-editor__panel-help">{{ __('admin.invoice_design.color_description') }}</p>
                    </header>
                    {{-- The same look cards as the theme customizer: a swatch bar and the name. --}}
                    <div class="theme-editor__look-grid invoice-design__swatches" role="radiogroup" aria-labelledby="invoice-design-color-heading">
                        @foreach ($colorLooks as $look)
                            @php
                                $selected = strtoupper((string) ($design['accent_color'] ?? '')) === $look['color'];
                                $lookName = __('admin.invoice_design.presets.'.$look['key']);
                            @endphp
                            <button
                                type="button"
                                role="radio"
                                aria-checked="{{ $selected ? 'true' : 'false' }}"
                                @class(['theme-editor__look invoice-design__swatch', 'is-active' => $selected])
                                title="{{ $lookName }} ({{ $look['color'] }})"
                                x-on:click="pick"
                                wire:click="selectColor('{{ $look['color'] }}')"
                                data-look="{{ $look['key'] }}"
                            >
                                <span class="theme-editor__look-bar" aria-hidden="true">
                                    @foreach ($look['swatches'] as $swatch)
                                        @if (\App\Agovena\Theme\ThemeSettingsSchema::isHexColor($swatch))
                                            <span class="theme-editor__look-swatch" style="--look-swatch: {{ $swatch }}"></span>
                                        @endif
                                    @endforeach
                                </span>
                                <span class="theme-editor__look-name">{{ $lookName }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="invoice-design__custom-color">
                        <div class="ag-field">
                            <label class="ag-field__label" for="invoice-design-color">{{ __('admin.invoice_design.custom_color') }}</label>
                            <div class="invoice-design__color-input">
                                <input type="color" aria-label="{{ __('admin.invoice_design.color_picker') }}" value="{{ $currentDesign->color }}" wire:model.live.debounce.250ms="design.accent_color">
                                <input id="invoice-design-color" class="ag-input" type="text" maxlength="7" spellcheck="false" autocomplete="off" wire:model.live.debounce.400ms="design.accent_color">
                            </div>
                            @error('design.accent_color')
                                <p class="ag-field__error" role="alert">{{ $message }}</p>
                            @else
                                <p class="ag-field__help">{{ __('admin.invoice_design.color_help') }}</p>
                            @enderror
                        </div>
                    </div>
                </section>

                <section id="invoice-design-section-details" class="invoice-design__section" data-section="details" role="tabpanel" aria-labelledby="invoice-design-details-heading">
                    <header class="theme-editor__list-head">
                        <h2 id="invoice-design-details-heading" class="theme-editor__panel-title">{{ __('admin.invoice_design.details_title') }}</h2>
                        <p class="theme-editor__panel-help">{{ __('admin.invoice_design.details_description') }}</p>
                    </header>
                    <ul class="invoice-design__toggles">
                        @foreach ($toggles as $toggle)
                            <li class="invoice-design__toggle">
                                <x-ag.switch id="invoice-design-{{ $toggle }}" wire:model.live="design.{{ $toggle }}">
                                    {{ __('admin.invoice_design.fields.'.$toggle) }}
                                </x-ag.switch>
                                @if ($toggle === 'show_logo' && ! $hasLogo)
                                    <p class="ag-field__help">
                                        {{ __('admin.invoice_design.no_logo') }}
                                        @can('settings.view')
                                            <a href="{{ route('admin.settings.index', ['tab' => 'branding']) }}" wire:navigate>{{ __('admin.invoice_design.no_logo_link') }}</a>
                                        @endcan
                                    </p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <p class="ag-field__help invoice-design__seller-note">
                        {{ __('admin.invoice_design.seller_note', ['name' => $sellerName !== '' ? $sellerName : __('admin.invoice_design.seller_fallback')]) }}
                        @can('settings.view')
                            <a href="{{ route('admin.settings.index', ['tab' => 'store']) }}" wire:navigate>{{ __('admin.invoice_design.seller_link') }}</a>
                        @endcan
                    </p>
                </section>

                <section id="invoice-design-section-content" class="invoice-design__section" data-section="content" role="tabpanel" aria-labelledby="invoice-design-content-heading">
                    <header class="theme-editor__list-head">
                        <h2 id="invoice-design-content-heading" class="theme-editor__panel-title">{{ __('admin.invoice_design.content_title') }}</h2>
                        <p class="theme-editor__panel-help">{{ __('admin.invoice_design.content_description') }}</p>
                    </header>
                    <div class="theme-editor__fields">
                        @foreach (['contact_email' => 'email', 'contact_phone' => 'tel', 'website' => 'url'] as $field => $type)
                            <div class="ag-field">
                                <label class="ag-field__label" for="invoice-design-{{ $field }}">{{ __('admin.invoice_design.fields.'.$field) }}</label>
                                <input id="invoice-design-{{ $field }}" class="ag-input" type="{{ $type === 'url' ? 'text' : $type }}" inputmode="{{ $type === 'url' ? 'url' : ($type === 'tel' ? 'tel' : 'email') }}" wire:model.live.debounce.500ms="design.{{ $field }}">
                                @error('design.'.$field)
                                    <p class="ag-field__error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                        @foreach (['payment_details', 'notes'] as $field)
                            <div class="ag-field">
                                <label class="ag-field__label" for="invoice-design-{{ $field }}">{{ __('admin.invoice_design.fields.'.$field) }}</label>
                                <textarea id="invoice-design-{{ $field }}" class="ag-input ag-input--area" rows="3" wire:model.live.debounce.500ms="design.{{ $field }}"></textarea>
                                @error('design.'.$field)
                                    <p class="ag-field__error" role="alert">{{ $message }}</p>
                                @else
                                    <p class="ag-field__help">{{ __('admin.invoice_design.help.'.$field) }}</p>
                                @enderror
                            </div>
                        @endforeach
                        <div class="ag-field">
                            <label class="ag-field__label" for="invoice-design-footer_text">{{ __('admin.invoice_design.fields.footer_text') }}</label>
                            <input id="invoice-design-footer_text" class="ag-input" type="text" wire:model.live.debounce.500ms="design.footer_text">
                            @error('design.footer_text')
                                <p class="ag-field__error" role="alert">{{ $message }}</p>
                            @else
                                <p class="ag-field__help">{{ __('admin.invoice_design.help.footer_text') }}</p>
                            @enderror
                        </div>
                    </div>
                </section>
            </div>
        </form>

        <section class="theme-editor__stage invoice-design__stage" aria-labelledby="invoice-design-preview-heading">
            <div class="invoice-design__stage-bar">
                <h2 id="invoice-design-preview-heading" class="ag-visually-hidden">{{ __('admin.invoice_design.preview_title') }}</h2>
                <div class="theme-editor__devices invoice-design__documents" role="group" aria-label="{{ __('admin.invoice_design.preview_document') }}">
                    @foreach (['invoice', 'credit-note'] as $documentType)
                        <button
                            type="button"
                            @class(['theme-editor__device-btn', 'invoice-design__document-btn', 'is-active' => $previewDocument === $documentType])
                            aria-pressed="{{ $previewDocument === $documentType ? 'true' : 'false' }}"
                            wire:click="$set('previewDocument', '{{ $documentType }}')"
                        >{{ __('admin.invoice_design.preview_'.str_replace('-', '_', $documentType)) }}</button>
                    @endforeach
                </div>
                <div class="invoice-design__stage-tools">
                    <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm invoice-design__download" wire:click="downloadPreviewPdf" wire:loading.attr="disabled" wire:target="downloadPreviewPdf">
                        <x-ag.icon name="download" :size="16" />
                        <span>{{ __('admin.invoice_design.download_pdf') }}</span>
                    </button>
                    <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm invoice-design__enlarge" x-on:click="enlargePreview" title="{{ __('admin.invoice_design.enlarge') }}" aria-label="{{ __('admin.invoice_design.enlarge') }}">
                        <x-ag.icon name="maximize" :size="16" />
                    </button>
                </div>
            </div>
            {{-- Enlarged: the sheet floats centred over the Admin, scaled to the window, and closes with Escape or a click beside it. --}}
            <div class="invoice-design__canvas" x-data="agInvoicePreview" x-bind:class="enlarged ? 'is-enlarged' : ''" x-on:keydown.escape.window="shrink" x-on:click.self="shrink" x-on:invoice-preview-enlarge.window="enlarge">
                <button type="button" class="ag-icon-btn invoice-design__shrink" x-show="enlarged" x-cloak x-on:click="shrink" title="{{ __('common.close') }}" aria-label="{{ __('common.close') }}">
                    <x-ag.icon name="x" :size="18" />
                </button>
                <div class="invoice-design__paper" x-bind:style="paperStyle">
                    <iframe
                        wire:key="invoice-preview-frame"
                        class="invoice-design__frame"
                        title="{{ __('admin.invoice_design.preview_frame') }}"
                        sandbox="allow-same-origin"
                        srcdoc="{{ $previewHtml }}"
                    ></iframe>
                    <p class="invoice-design__updating" wire:loading.delay>{{ __('admin.invoice_design.updating') }}</p>
                </div>
            </div>
            <p class="theme-editor__hint invoice-design__hint">
                <x-ag.icon name="eye" :size="14" />
                {{ __('admin.invoice_design.preview_note') }}
            </p>
        </section>
    </div>
</div>
