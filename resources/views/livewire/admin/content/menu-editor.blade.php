@php
    $typeIcons = ['url' => 'external-link', 'page' => 'file-text', 'category' => 'folders'];
    $groupName = __('admin.content.navigation.group_names.'.$handle);
    $formHeadingId = 'menu-'.$handle.'-form-heading';
@endphp

{{-- While an item is open, the customizer shows only this editor's detail view (CSS :has on .is-drilled). --}}
<div @class(['theme-editor__group c-menu-editor', 'is-drilled' => $canManage && $showForm]) data-menu="{{ $handle }}">
    @if ($canManage && $showForm)
        <section class="theme-editor__detail c-menu-editor__detail" aria-labelledby="{{ $formHeadingId }}" data-menu-form x-data="agMenuItemForm" wire:key="menu-{{ $handle }}-form-{{ $editingId ?? 'new' }}">
            <header class="theme-editor__detail-head">
                <button type="button" class="theme-editor__back" wire:click="cancelForm">
                    <x-ag.icon name="arrow-left" :size="15" />
                    <span>{{ $groupName }}</span>
                </button>
                <div class="theme-editor__detail-title">
                    <span class="theme-editor__row-icon" aria-hidden="true"><x-ag.icon :name="$typeIcons[$type] ?? 'external-link'" :size="16" /></span>
                    <h2 id="{{ $formHeadingId }}">{{ $editingId ? __('admin.content.navigation.edit_item') : __('admin.content.navigation.add_item_to', ['menu' => __('admin.content.navigation.menu_names.'.$handle)]) }}</h2>
                </div>
            </header>
            {{-- Not a <form>: it saves through Livewire calls, and Enter in a field saves the item. --}}
            <div class="theme-editor__fields">
                @if ($isBaseLocale || $editingId === null)
                    {{-- The base label is written in the store language; a new item always needs one. --}}
                    <div class="ag-field">
                        <label class="ag-field__label" for="menu-{{ $handle }}-label">{{ $isBaseLocale ? __('admin.content.navigation.label') : __('admin.content.navigation.label_in', ['language' => $languageNames[$baseLocale] ?? strtoupper($baseLocale)]) }}</label>
                        <input id="menu-{{ $handle }}-label" class="ag-input" type="text" wire:model="label" wire:keydown.enter.prevent="saveItem" maxlength="{{ \App\Models\MenuItem::LABEL_MAX_LENGTH }}" data-menu-focus @if ($editingId !== null && $isBaseLocale) data-preview="menu.{{ $editingId }}.label.{{ $locale }}" @endif>
                        @error('label') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                @endif
                @unless ($isBaseLocale)
                    {{-- Translation for the edited language; empty falls back to the base label, shown as placeholder. --}}
                    <div class="ag-field">
                        <label class="ag-field__label" for="menu-{{ $handle }}-translation">{{ __('admin.content.navigation.label_in', ['language' => $languageNames[$locale] ?? strtoupper($locale)]) }}</label>
                        <input id="menu-{{ $handle }}-translation" class="ag-input" type="text" wire:model="translation" wire:keydown.enter.prevent="saveItem" maxlength="{{ \App\Models\MenuItem::LABEL_MAX_LENGTH }}" placeholder="{{ $label }}" @if ($editingId !== null) data-menu-focus data-preview="menu.{{ $editingId }}.label.{{ $locale }}" @endif>
                        @error('translation') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                @endunless
                <div class="ag-field">
                    <label class="ag-field__label" for="menu-{{ $handle }}-type">{{ __('admin.content.navigation.type') }}</label>
                    <select id="menu-{{ $handle }}-type" class="ag-select" wire:model.live="type">
                        <option value="url">{{ __('admin.content.navigation.types.url') }}</option>
                        <option value="page">{{ __('admin.content.navigation.types.page') }}</option>
                        <option value="category">{{ __('admin.content.navigation.types.category') }}</option>
                    </select>
                </div>
                @if ($type === 'url')
                    <div class="ag-field">
                        <label class="ag-field__label" for="menu-{{ $handle }}-url">{{ __('admin.content.navigation.url') }}</label>
                        <input id="menu-{{ $handle }}-url" class="ag-input" type="text" wire:model="url" wire:keydown.enter.prevent="saveItem" placeholder="{{ __('admin.content.navigation.url_placeholder') }}">
                        @error('url') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                @elseif ($type === 'page')
                    <div class="ag-field">
                        <label class="ag-field__label" for="menu-{{ $handle }}-page">{{ __('admin.content.navigation.types.page') }}</label>
                        <select id="menu-{{ $handle }}-page" class="ag-select" wire:model="page_id">
                            <option value="">{{ __('common.select_placeholder') }}</option>
                            @foreach ($pages as $page)
                                <option value="{{ $page->id }}">{{ $page->title }}</option>
                            @endforeach
                        </select>
                        @error('page_id') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                @else
                    <div class="ag-field">
                        <label class="ag-field__label" for="menu-{{ $handle }}-category">{{ __('admin.content.navigation.types.category') }}</label>
                        <select id="menu-{{ $handle }}-category" class="ag-select" wire:model="category_id">
                            <option value="">{{ __('common.select_placeholder') }}</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->localizedName($locale) }}</option>
                            @endforeach
                        </select>
                        @error('category_id') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div class="c-menu-editor__form-actions">
                    <span class="c-menu-editor__form-note">{{ __('admin.content.navigation.saves_immediately') }}</span>
                    <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="cancelForm">{{ __('common.cancel') }}</button>
                    <button type="button" class="ag-btn ag-btn--primary ag-btn--sm" wire:click="saveItem" wire:loading.attr="disabled" wire:target="saveItem">
                        <x-ag.icon name="check" :size="15" />
                        {{ $editingId ? __('common.save') : __('admin.content.navigation.add_item') }}
                    </button>
                </div>
            </div>
        </section>
    @else
        <div class="theme-editor__group-head">
            <h3 id="menu-{{ $handle }}-heading">{{ $groupName }}</h3>
            <button type="button" class="ag-icon-btn" wire:click="focusPreview" title="{{ __('admin.content.navigation.show_in_preview') }}" aria-label="{{ __('admin.content.navigation.show_in_preview') }}: {{ $groupName }}"><x-ag.icon name="eye" :size="15" /></button>
        </div>
        <p class="ag-field__hint">{{ __('admin.content.navigation.menu_help.'.$handle) }}</p>

        @if ($notice !== '')
            <p class="ag-alert ag-alert--success c-menu-editor__notice" role="status">{{ $notice }}</p>
        @endif

        @if ($menu->allItems->isEmpty())
            <div class="theme-customizer__empty" role="status">{{ __('admin.content.navigation.empty_text') }}</div>
        @else
            <x-ag.sort-list action="moveItemTo" :label="$groupName">
                @foreach ($menu->allItems as $item)
                    @php
                        $target = match ($item->type) {
                            'url' => $item->url,
                            'page' => $item->page?->title ?? __('common.em_dash'),
                            default => $item->category?->localizedName($locale) ?? __('common.em_dash'),
                        };
                        $shownLabel = $item->translatedLabel($locale);
                        $isUntranslated = ! $isBaseLocale && $item->translation($locale) === null;
                    @endphp
                    <x-ag.sort-row
                        wire:key="menu-{{ $handle }}-item-{{ $item->id }}"
                        :label="$shownLabel"
                        :meta="__('admin.content.navigation.types.'.$item->type).' · '.$target"
                        :icon="$typeIcons[$item->type] ?? 'external-link'"
                        :sortable="$canManage"
                        :edit="$canManage ? 'editItem('.$item->id.')' : null"
                        :delete="$canManage ? 'deleteItem('.$item->id.')' : null"
                        :delete-confirm="__('admin.content.navigation.remove_confirm')"
                    >
                        @if ($isUntranslated)
                            <x-slot:badge><x-ag.badge variant="muted" class="c-menu-editor__untranslated">{{ __('admin.content.navigation.not_translated') }}</x-ag.badge></x-slot:badge>
                        @endif
                    </x-ag.sort-row>
                @endforeach
            </x-ag.sort-list>
        @endif

        @if ($canManage)
            <button type="button" class="theme-editor__add-item" wire:click="openForm"><x-ag.icon name="plus" :size="15" />{{ __('admin.content.navigation.add_item') }}</button>
        @endif
    @endif
</div>
