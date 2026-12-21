<div class="admin-page ag-list-page admin-page--categories">
    <x-ag.page-header :heading="__('admin.categories.title')" :lede="__('admin.categories.lede')">
        <x-slot:actions>
            @can('categories.create')
                <button type="button" class="ag-btn ag-btn--primary" wire:click="create">{{ __('admin.categories.add') }}</button>
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    <x-ag.flash />

    <x-ag.table-toolbar filters>
        <div class="ag-toolbar__filters">
            <div class="ag-field ag-field--inline">
                <label class="visually-hidden" for="category-search">{{ __('admin.categories.search_label') }}</label>
                <input id="category-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('admin.categories.search_placeholder') }}">
            </div>
        </div>
    </x-ag.table-toolbar>

    @if ($showForm)
        <form wire:submit="save" class="ag-section ag-form ag-form--constrained ag-catalog-form" novalidate>
            <header class="ag-section__header ag-catalog-form__header">
                <div class="ag-catalog-form__heading">
                    <x-ag.icon-tile name="folders" tone="blue" />
                    <h2 class="ag-section__title">{{ $editingId ? __('admin.categories.edit') : __('admin.categories.new') }}</h2>
                </div>
                @if ($editingId)
                    @if ($previewUrl !== null)
                        <a class="ag-btn ag-btn--secondary ag-btn--sm" href="{{ $previewUrl }}" target="_blank" rel="noopener">
                            <x-ag.icon name="eye" :size="16" />
                            {{ __('admin.categories.preview') }}
                        </a>
                    @else
                        <span class="ag-btn ag-btn--secondary ag-btn--sm is-disabled" title="{{ __('admin.categories.preview_disabled') }}" aria-disabled="true">
                            <x-ag.icon name="eye" :size="16" />
                            {{ __('admin.categories.preview') }}
                        </span>
                    @endif
                @endif
            </header>
            <div class="ag-section__body">
                <div class="ag-grid ag-grid--2">
                    <div class="ag-field">
                        <label class="ag-field__label" for="category-name">{{ __('common.name') }}</label>
                        <input id="category-name" class="ag-input" type="text" wire:model="name" required>
                        @error('name') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="category-slug">{{ __('common.slug') }}</label>
                        <input id="category-slug" class="ag-input" type="text" wire:model="slug"@if ($editingId) aria-describedby="category-slug-hint"@endif>
                        @if ($editingId)
                            <p id="category-slug-hint" class="ag-field__hint">{{ __('admin.categories.slug_hint') }}</p>
                        @endif
                        @error('slug') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field ag-grid__span-2">
                        <label class="ag-field__label" for="category-description">{{ __('common.description') }}</label>
                        <textarea id="category-description" class="ag-input ag-input--area" rows="3" wire:model="description"></textarea>
                        @error('description') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    @if ($translationLocales !== [])
                        <fieldset class="ag-field ag-grid__span-2 ag-category-translations">
                            <legend class="ag-field__label">{{ __('admin.categories.translations') }}</legend>
                            <p class="ag-field__hint">{{ __('admin.categories.translations_hint') }}</p>
                            <div class="ag-grid ag-grid--2">
                                @foreach ($translationLocales as $code => $label)
                                    <div class="ag-field" wire:key="category-translation-{{ $code }}">
                                        <label class="ag-field__label ag-category-translations__label" for="category-name-{{ $code }}">
                                            <x-ag.flag :code="$code" :width="18" />
                                            <span>{{ $label }}</span>
                                        </label>
                                        <input id="category-name-{{ $code }}" class="ag-input" type="text" maxlength="{{ \App\Models\Category::NAME_MAX_LENGTH }}" wire:model="translations.{{ $code }}.name" placeholder="{{ $name }}">
                                        @error('translations.'.$code.'.name') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    <div class="ag-field">
                        <label class="ag-field__label" for="category-parent">{{ __('admin.categories.parent') }}</label>
                        <select id="category-parent" class="ag-select" wire:model="parent_id">
                            <option value="">{{ __('admin.categories.parent_none') }}</option>
                            @foreach ($parentOptions as $parent)
                                <option value="{{ $parent['id'] }}">{{ $parent['label'] }}</option>
                            @endforeach
                        </select>
                        <p class="ag-field__hint">{{ __('admin.categories.parent_hint') }}</p>
                        @error('parent_id') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field ag-catalog-form__switch">
                        <x-ag.switch id="category-active" wire:model="is_active" :label="__('common.active')" />
                    </div>
                    <div class="ag-field ag-grid__span-2">
                        <x-ag.file-upload
                            id="category-image"
                            :label="__('common.image')"
                            :hint="__('admin.categories.image_hint')"
                            :button-label="__('admin.categories.upload_image')"
                            :replace-label="__('admin.categories.replace_image')"
                            :preview-url="(! $removeExistingImage) ? \App\Agovena\Media\PublicMedia::url($existingImagePath) : null"
                            remove-wire-click="clearImage"
                            loading-target="image"
                            wire:model="image"
                        >
                            @error('image') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </x-ag.file-upload>
                    </div>
                </div>
                <div class="ag-form__actions">
                    <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled">{{ __('common.save') }}</button>
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancel">{{ __('common.cancel') }}</button>
                </div>
            </div>
        </form>
    @endif

    <div wire:loading.flex class="ag-loading" wire:target="search,gotoPage,previousPage,nextPage">
        <span class="ag-loading__text">{{ __('admin.categories.loading') }}</span>
    </div>

    @if ($bulkResult !== null)
        <div class="ag-alert {{ $bulkResult['failed'] || $bulkResult['skipped'] ? 'ag-alert--danger' : 'ag-alert--success' }}" role="status" aria-live="polite" tabindex="-1">
            {{ __('admin.categories.bulk_result', $bulkResult) }}
        </div>
    @endif

    @if ($bulkDeleteResult !== null)
        <div class="ag-alert {{ $bulkDeleteResult['failed'] || $bulkDeleteResult['skipped'] || $bulkDeleteResult['in_use'] ? 'ag-alert--danger' : 'ag-alert--success' }}" role="status" aria-live="polite" tabindex="-1">
            {{ __('admin.categories.bulk_delete_result', $bulkDeleteResult) }}
        </div>
    @endif

    @if ($categories->isEmpty())
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ $search ? __('admin.categories.empty.filtered_title') : __('admin.categories.empty.title') }}</p>
            <p class="ag-empty__text">{{ $search ? __('admin.categories.empty.filtered_text') : __('admin.categories.empty.text') }}</p>
        </div>
    @else
        @php
            $canBulk = auth()->user()?->canAny(['categories.update', 'categories.delete']) ?? false;
            $visibleIds = $categories->getCollection()->pluck('id')->map(static fn ($id) => (string) $id)->all();
            $selectedIds = array_map(static fn ($id) => is_int($id) || is_string($id) ? (string) $id : '', $selectedCategoryIds);
            $allSelected = $visibleIds !== [] && array_diff($visibleIds, $selectedIds) === [];
            $toggleLabel = __($allSelected ? 'admin.categories.bulk_deselect_page' : 'admin.categories.bulk_select_page');
        @endphp
        <div
            class="ag-bulk-selection__scope"
            @if ($canBulk)
                x-data="agBulkSelection"
                data-bulk-model="selectedCategoryIds"
                data-bulk-visible="{{ json_encode($visibleIds) }}"
                data-bulk-count-label="{{ __('admin.categories.bulk_selected', ['count' => '__COUNT__']) }}"
                data-bulk-select-label="{{ __('admin.categories.bulk_select_page') }}"
                data-bulk-deselect-label="{{ __('admin.categories.bulk_deselect_page') }}"
            @endif
        >
        @if ($canBulk)
            @error('selectedCategoryIds') <div class="ag-alert ag-alert--danger" role="alert">{{ $message }}</div> @enderror
            <div class="ag-toolbar ag-catalog-bulk-mobile" role="region" aria-label="{{ __('admin.categories.bulk_selected', ['count' => count($selectedCategoryIds)]) }}">
                <button type="button" class="ag-bulk-selection__select" role="checkbox" aria-checked="{{ $allSelected ? 'true' : 'false' }}" @click="toggleAll" :aria-checked="ariaChecked" title="{{ $toggleLabel }}" :title="toggleLabel" aria-label="{{ $toggleLabel }}" :aria-label="toggleLabel"><x-ag.icon name="check" :size="13" /></button>
                <span aria-live="polite" x-text="countLabel">{{ __('admin.categories.bulk_selected', ['count' => count($selectedCategoryIds)]) }}</span>
                @include('livewire.admin.categories.partials.bulk-menu', ['menuId' => 'category-bulk-actions-mobile', 'selectedCount' => count($selectedCategoryIds)])
            </div>
        @endif
        <div class="ag-table-wrap ag-catalog-table-wrap" role="region" aria-label="{{ __('admin.categories.title') }}" tabindex="0" wire:loading.class="is-loading" wire:target="search">
            <table class="ag-table ag-table--categories">
                <thead>
                    <tr>
                        @if ($canBulk)
                            <th scope="col" class="ag-table__select-col"><button type="button" class="ag-bulk-selection__select" role="checkbox" aria-checked="{{ $allSelected ? 'true' : 'false' }}" @click="toggleAll" :aria-checked="ariaChecked" title="{{ $toggleLabel }}" :title="toggleLabel" aria-label="{{ $toggleLabel }}" :aria-label="toggleLabel"><x-ag.icon name="check" :size="13" /></button></th>
                        @endif
                        <th scope="col" class="ag-table__thumb-col"><span class="visually-hidden">{{ __('common.image') }}</span></th>
                        <th scope="col">{{ __('common.name') }} @if ($canBulk)<span class="ag-bulk-selection__count" aria-live="polite" x-text="countLabel">{{ __('admin.categories.bulk_selected', ['count' => count($selectedCategoryIds)]) }}</span>@endif</th>
                        <th scope="col" class="ag-table__col--md">{{ __('admin.categories.parent_column') }}</th>
                        <th scope="col" class="ag-table__col--lg">{{ __('common.slug') }}</th>
                        <th scope="col">{{ __('common.products') }}</th>
                        <th scope="col">{{ __('common.status') }}</th>
                        <th scope="col" class="ag-bulk-selection__header-actions">
                            @if ($canBulk)
                                @include('livewire.admin.categories.partials.bulk-menu', ['menuId' => 'category-bulk-actions', 'selectedCount' => count($selectedCategoryIds)])
                            @else
                                <span class="visually-hidden">{{ __('common.actions') }}</span>
                            @endif
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categories as $category)
                        <tr wire:key="category-{{ $category->id }}" @class(['ag-catalog-row--selectable' => $canBulk])>
                            @if ($canBulk)
                                <td class="ag-table__select-col ag-catalog-cell--select"><x-ag.checkbox id="category-select-{{ $category->id }}" wire:model="selectedCategoryIds" value="{{ $category->id }}" aria-label="{{ __('admin.categories.bulk_select_row', ['name' => $category->name]) }}" /></td>
                            @endif
                            <td class="ag-table__thumb-col">
                                @php $categoryThumbUrl = \App\Agovena\Media\PublicMedia::url($category->image_path); @endphp
                                @if ($categoryThumbUrl)
                                    <x-ag.image class="ag-thumb" :src="$categoryThumbUrl" sizes="2.75rem" alt="" width="40" height="40" />
                                @else
                                    <span class="ag-thumb ag-thumb--empty" aria-hidden="true"></span>
                                @endif
                            </td>
                            <td class="ag-catalog-cell--identity">
                                <div class="ag-table__primary">
                                    <span class="ag-table__name">{{ $category->name }}</span>
                                    <span class="ag-muted ag-catalog-mobile-slug">{{ $category->slug }}</span>
                                </div>
                            </td>
                            <td class="ag-table__col--md ag-catalog-cell--detail" data-label="{{ __('admin.categories.parent_column') }}">{{ $category->parent?->name ?? __('common.em_dash') }}</td>
                            <td class="ag-table__col--lg ag-catalog-cell--slug"><span class="ag-muted">{{ $category->slug }}</span></td>
                            <td class="ag-catalog-cell--detail" data-label="{{ __('common.products') }}">{{ $category->products_count }}</td>
                            <td class="ag-catalog-cell--detail" data-label="{{ __('common.status') }}">
                                <x-ag.badge :variant="$category->is_active ? 'success' : 'muted'">{{ $category->is_active ? __('common.active') : __('common.inactive') }}</x-ag.badge>
                            </td>
                            <td class="ag-table__actions">
                                <x-ag.row-actions>
                                    @can('categories.update')
                                        <button type="button" class="ag-icon-btn" wire:click="edit({{ $category->id }})" title="{{ __('admin.categories.actions.edit') }}" aria-label="{{ __('admin.categories.actions.edit_aria', ['name' => $category->name]) }}">
                                            <x-ag.icon name="pencil" :size="16" />
                                        </button>
                                    @endcan
                                    @can('categories.delete')
                                        <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="confirmDelete({{ $category->id }})" title="{{ __('admin.categories.actions.delete') }}" aria-label="{{ __('admin.categories.actions.delete_aria', ['name' => $category->name]) }}"><x-ag.icon name="trash" :size="16" /></button>
                                    @endcan
                                </x-ag.row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        </div>
        <div class="ag-pagination">{{ $categories->links() }}</div>
    @endif

    @if ($confirmingCategory)
        <div class="ag-modal" role="dialog" aria-modal="true" aria-labelledby="delete-category-title">
            <div class="ag-modal__backdrop" wire:click="cancelDelete"></div>
            <div class="ag-modal__panel">
                <h3 id="delete-category-title" class="ag-modal__title">{{ __('admin.categories.delete.title', ['name' => $confirmingCategory->name]) }}</h3>
                @if ($confirmingCategory->products_count > 0)
                    <p class="ag-modal__text">{{ trans_choice('admin.categories.delete.has_products', $confirmingCategory->products_count, ['count' => $confirmingCategory->products_count]) }}</p>
                    <div class="ag-modal__actions">
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelDelete">{{ __('common.close') }}</button>
                    </div>
                @elseif ($confirmingCategory->children_count > 0)
                    <p class="ag-modal__text">{{ trans_choice('admin.categories.delete.has_children', $confirmingCategory->children_count, ['count' => $confirmingCategory->children_count]) }}</p>
                    <div class="ag-modal__actions">
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelDelete">{{ __('common.close') }}</button>
                    </div>
                @else
                    <p class="ag-modal__text">{{ __('admin.categories.delete.text') }}</p>
                    <div class="ag-modal__actions">
                        <button type="button" class="ag-btn ag-btn--danger" wire:click="deleteCategory">{{ __('admin.categories.delete.confirm') }}</button>
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelDelete">{{ __('common.cancel') }}</button>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
