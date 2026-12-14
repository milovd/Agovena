<div class="admin-page ag-list-page">
    <x-ag.page-header :heading="__('admin.products.title')" :lede="__('admin.products.lede')">
        <x-slot:actions>
            @can('products.create')
                <a class="ag-btn ag-btn--primary" href="{{ route('admin.products.create') }}">{{ __('admin.products.add') }}</a>
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    <x-ag.flash />

    <x-ag.table-toolbar filters>
        <div class="ag-toolbar__filters">
            <div class="ag-field ag-field--inline">
                <label class="visually-hidden" for="product-search">{{ __('admin.products.search_label') }}</label>
                <input
                    id="product-search"
                    class="ag-input ag-input--search"
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('admin.products.search_placeholder') }}"
                >
            </div>
            <div class="ag-field ag-field--inline">
                <label class="visually-hidden" for="product-status">{{ __('common.status') }}</label>
                <select id="product-status" class="ag-select" wire:model.live="status">
                    <option value="">{{ __('admin.products.status_all') }}</option>
                    <option value="active">{{ __('common.active') }}</option>
                    <option value="draft">{{ __('common.draft') }}</option>
                </select>
            </div>
            <div class="ag-field ag-field--inline">
                <label class="visually-hidden" for="product-category">{{ __('common.category') }}</label>
                <select id="product-category" class="ag-select" wire:model.live="category">
                    <option value="">{{ __('admin.products.category_all') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ag-field ag-field--inline">
                <label class="visually-hidden" for="product-sort">{{ __('admin.products.sort_label') }}</label>
                <select id="product-sort" class="ag-select" wire:model.live="sort">
                    <option value="newest">{{ __('admin.products.sort.newest') }}</option>
                    <option value="updated">{{ __('admin.products.sort.updated') }}</option>
                    <option value="name">{{ __('admin.products.sort.name') }}</option>
                    <option value="price_asc">{{ __('admin.products.sort.price_asc') }}</option>
                    <option value="price_desc">{{ __('admin.products.sort.price_desc') }}</option>
                </select>
            </div>
        </div>
    </x-ag.table-toolbar>

    <div wire:loading.flex class="ag-loading" wire:target="search,status,category,sort,gotoPage,previousPage,nextPage">
        <span class="ag-loading__text">{{ __('admin.products.loading') }}</span>
    </div>

    @if ($bulkResult !== null)
        <div class="ag-alert {{ $bulkResult['failed'] || $bulkResult['skipped'] ? 'ag-alert--danger' : 'ag-alert--success' }}" role="status" aria-live="polite" tabindex="-1">
            {{ __('admin.products.bulk_result', $bulkResult) }}
        </div>
    @endif

    @if ($bulkDeleteResult !== null)
        <div class="ag-alert {{ $bulkDeleteResult['failed'] || $bulkDeleteResult['skipped'] || $bulkDeleteResult['in_orders'] ? 'ag-alert--danger' : 'ag-alert--success' }}" role="status" aria-live="polite" tabindex="-1">
            {{ __('admin.products.bulk_delete_result', $bulkDeleteResult) }}
        </div>
    @endif

    @if ($products->isEmpty())
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ $search || $status || $category ? __('admin.products.empty.filtered_title') : __('admin.products.empty.title') }}</p>
            <p class="ag-empty__text">
                @if ($search || $status || $category)
                    {{ __('admin.products.empty.filtered_text') }}
                @else
                    {{ __('admin.products.empty.text') }}
                @endif
            </p>
            @can('products.create')
                @if (! $search && ! $status && ! $category)
                    <p class="ag-empty__actions">
                        <a class="ag-btn ag-btn--primary" href="{{ route('admin.products.create') }}">{{ __('admin.products.add') }}</a>
                    </p>
                @endif
            @endcan
        </div>
    @else
        @php
            $visibleIds = $products->getCollection()->pluck('id')->map(static fn ($id) => (string) $id)->all();
            $selectedIds = array_map(static fn ($id) => is_int($id) || is_string($id) ? (string) $id : '', $selectedProductIds);
            $allSelected = $visibleIds !== [] && array_diff($visibleIds, $selectedIds) === [];
        @endphp
        @can('products.update')
            @error('selectedProductIds') <div class="ag-alert ag-alert--danger" role="alert">{{ $message }}</div> @enderror
            @error('bulkStatus') <div class="ag-alert ag-alert--danger" role="alert">{{ $message }}</div> @enderror
        @endcan
        <div
            class="ag-bulk-selection__surface"
            @can('products.update')
                x-data="agBulkSelection"
                data-bulk-model="selectedProductIds"
                data-bulk-visible="{{ json_encode($visibleIds) }}"
                data-bulk-count-label="{{ __('admin.products.bulk_selected', ['count' => '__COUNT__']) }}"
                data-bulk-select-label="{{ __('admin.products.bulk_select_page') }}"
                data-bulk-deselect-label="{{ __('admin.products.bulk_deselect_page') }}"
            @endcan
        >
        <div class="ag-table-wrap" role="region" aria-label="{{ __('admin.products.title') }}" tabindex="0" wire:loading.class="is-loading" wire:target="search,status,category,sort">
            <table class="ag-table ag-table--products">
                <thead>
                    <tr>
                        @can('products.update')<th scope="col" class="ag-table__select-col"><button type="button" class="ag-bulk-selection__select" role="checkbox" aria-checked="{{ $allSelected ? 'true' : 'false' }}" @click="toggleAll" :aria-checked="ariaChecked" title="{{ __($allSelected ? 'admin.products.bulk_deselect_page' : 'admin.products.bulk_select_page') }}" :title="toggleLabel" aria-label="{{ __($allSelected ? 'admin.products.bulk_deselect_page' : 'admin.products.bulk_select_page') }}" :aria-label="toggleLabel"><x-ag.icon name="check" :size="13" /></button></th>@endcan
                        <th scope="col" class="ag-table__thumb-col"><span class="visually-hidden">{{ __('common.image') }}</span></th>
                        <th scope="col">{{ __('common.product') }} @can('products.update')<span class="ag-bulk-selection__count" aria-live="polite" x-text="countLabel">{{ __('admin.products.bulk_selected', ['count' => count($selectedProductIds)]) }}</span>@endcan</th>
                        <th scope="col" class="ag-table__col--md">{{ __('common.category') }}</th>
                        <th scope="col" class="ag-table__price-col">{{ __('common.price') }}</th>
                        <th scope="col" class="ag-table__status-col">{{ __('common.status') }}</th>
                        <th scope="col" class="ag-table__col--lg">{{ __('common.updated') }}</th>
                        <th scope="col" class="ag-bulk-selection__header-actions"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr wire:key="product-{{ $product->id }}">
                            @can('products.update')
                                <td class="ag-table__select-col"><x-ag.checkbox id="product-select-{{ $product->id }}" wire:model="selectedProductIds" value="{{ $product->id }}" aria-label="{{ __('admin.products.bulk_select_row', ['name' => $product->name]) }}" /></td>
                            @endcan
                            <td class="ag-table__thumb-col">
                                @php $thumbUrl = \App\Agovena\Media\PublicMedia::url($product->image_path); @endphp
                                @if ($thumbUrl)
                                    <x-ag.image class="ag-thumb" :src="$thumbUrl" sizes="2.75rem" alt="" width="40" height="40" />
                                @else
                                    <span class="ag-thumb ag-thumb--empty" aria-hidden="true"></span>
                                @endif
                            </td>
                            <td>
                                <div class="ag-table__primary">
                                    <span class="ag-table__name">{{ $product->name }}</span>
                                    <span class="ag-muted">
                                        @if ($product->sku)
                                            {{ $product->sku }}
                                        @else
                                            {{ $product->slug }}
                                        @endif
                                    </span>
                                    @if ($product->hasUnreadableCapabilityConfig())
                                        <span class="ag-table__flag"><x-ag.badge variant="warning" title="{{ __('admin.products.unreadable_config.body') }}">{{ __('admin.products.unreadable_config.badge') }}</x-ag.badge></span>
                                    @endif
                                    <span class="ag-table__mobile-meta">
                                        {{ \App\Support\MoneyFormatter::formatProduct($product) ?? \App\Support\MoneyFormatter::format($product->price_amount, $product->currency) }}
                                        <x-ag.badge :variant="$product->status->value === 'active' ? 'success' : 'muted'">{{ $product->status->value === 'active' ? __('common.active') : __('common.draft') }}</x-ag.badge>
                                        @if ($product->category)<span>{{ $product->category->name }}</span>@endif
                                    </span>
                                </div>
                            </td>
                            <td class="ag-table__col--md">
                                <span class="ag-table__category">
                                    @if ($product->category)
                                        <x-ag.icon-tile name="package" :tone="['blue', 'cyan', 'amber', 'emerald', 'violet', 'indigo'][$product->category->id % 6]" :size="16" />
                                        {{ $product->category->name }}
                                    @else
                                        {{ __('common.em_dash') }}
                                    @endif
                                </span>
                            </td>
                            <td class="ag-table__price-col">{{ \App\Support\MoneyFormatter::formatProduct($product) ?? \App\Support\MoneyFormatter::format($product->price_amount, $product->currency) }}</td>
                            <td class="ag-table__status-col">
                                <x-ag.badge :variant="$product->status->value === 'active' ? 'success' : 'muted'">{{ $product->status->value === 'active' ? __('common.active') : __('common.draft') }}</x-ag.badge>
                            </td>
                            <td class="ag-table__col--lg">
                                <span class="ag-muted" title="{{ $product->updated_at?->toDateTimeString() }}">
                                    {{ $product->updated_at?->diffForHumans() }}
                                </span>
                            </td>
                            <td class="ag-table__actions">
                                <x-ag.row-actions>
                                    @can('products.update')
                                        <a
                                            class="ag-icon-btn"
                                            href="{{ route('admin.products.edit', $product) }}"
                                            title="{{ __('admin.products.actions.edit') }}"
                                            aria-label="{{ __('admin.products.actions.edit_aria', ['name' => $product->name]) }}"
                                        >
                                            <x-ag.icon name="pencil" :size="16" />
                                        </a>
                                    @endcan

                                    <div
                                        class="ag-menu"
                                        x-data="agDisclosure"
                                        @keydown.escape.window="close(true)"
                                        @click.outside="close()"
                                    >
                                        <button
                                            type="button"
                                            class="ag-icon-btn"
                                            @click="toggle()"
                                            :aria-expanded="open.toString()"
                                            aria-haspopup="menu"
                                            title="{{ __('admin.products.actions.more') }}"
                                            aria-label="{{ __('admin.products.actions.more_aria', ['name' => $product->name]) }}"
                                        >
                                            <x-ag.icon name="more-horizontal" :size="16" />
                                        </button>
                                        <div class="ag-menu__panel" x-show="open" x-cloak role="menu">
                                            @can('products.update')
                                                <a class="ag-menu__item" role="menuitem" href="{{ route('admin.products.edit', $product) }}">{{ __('common.edit') }}</a>
                                                @if ($product->status->value === 'active')
                                                    <button type="button" class="ag-menu__item" role="menuitem" wire:click="setStatus({{ $product->id }}, 'draft')">{{ __('admin.products.actions.set_draft') }}</button>
                                                    <a class="ag-menu__item" role="menuitem" href="{{ route('storefront.product', $product->slug) }}" target="_blank" rel="noopener">{{ __('admin.products.actions.preview') }}</a>
                                                @else
                                                    <button type="button" class="ag-menu__item" role="menuitem" wire:click="setStatus({{ $product->id }}, 'active')">{{ __('admin.products.actions.set_active') }}</button>
                                                @endif
                                            @endcan
                                            @can('products.delete')
                                                <button type="button" class="ag-menu__item ag-menu__item--danger" role="menuitem" wire:click="confirmDelete({{ $product->id }})">{{ __('admin.products.actions.delete_prompt') }}</button>
                                            @endcan
                                        </div>
                                    </div>
                                </x-ag.row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @can('products.update')
            <div class="ag-menu ag-bulk-selection__actions ag-bulk-selection__floating-actions" x-data="agDisclosure" @keydown.escape.window="close(true)" @click.outside="close()">
                <button type="button" class="ag-icon-btn" @click="toggle()" :aria-expanded="open.toString()" aria-controls="product-bulk-actions" title="{{ __('common.actions') }}" aria-label="{{ __('common.actions') }}" @disabled(count($selectedProductIds) === 0) :disabled="isEmpty"><x-ag.icon name="more-horizontal" :size="16" /></button>
                <div id="product-bulk-actions" class="ag-menu__panel" x-show="open" x-cloak role="group" aria-label="{{ __('common.actions') }}">
                    <button type="button" class="ag-menu__item" wire:click="bulkSetStatus('active')" wire:confirm="{{ __('admin.products.bulk_confirm_publish') }}" :disabled="isEmpty">{{ __('admin.products.bulk_publish') }}</button>
                    <button type="button" class="ag-menu__item" wire:click="bulkSetStatus('draft')" wire:confirm="{{ __('admin.products.bulk_confirm_draft') }}" :disabled="isEmpty">{{ __('admin.products.bulk_draft') }}</button>
                    @can('products.delete')
                        <button type="button" class="ag-menu__item ag-menu__item--danger" wire:click="bulkDeleteProducts" wire:confirm="{{ __('admin.products.bulk_confirm_delete') }}" :disabled="isEmpty">{{ __('admin.products.bulk_delete') }}</button>
                    @endcan
                </div>
            </div>
        @endcan
        </div>
        <div class="ag-pagination">{{ $products->links() }}</div>
    @endif

    @if ($confirmingProduct)
        <div class="ag-modal" role="dialog" aria-modal="true" aria-labelledby="delete-product-title">
            <div class="ag-modal__backdrop" wire:click="cancelDelete"></div>
            <div class="ag-modal__panel">
                <h3 id="delete-product-title" class="ag-modal__title">{{ __('admin.products.delete.title', ['name' => $confirmingProduct->name]) }}</h3>
                @if ($confirmingReferenced)
                    <p class="ag-modal__text">
                        {!! __('admin.products.delete.referenced_text_html') !!}
                    </p>
                    <div class="ag-modal__actions">
                        @can('products.update')
                            <button type="button" class="ag-btn ag-btn--primary" wire:click="draftAndClose({{ $confirmingProduct->id }})">{{ __('admin.products.actions.set_draft') }}</button>
                        @endcan
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelDelete">{{ __('common.close') }}</button>
                    </div>
                @else
                    <p class="ag-modal__text">
                        {{ __('admin.products.delete.text') }}
                    </p>
                    <div class="ag-modal__actions">
                        <button type="button" class="ag-btn ag-btn--danger" wire:click="deleteProduct">{{ __('admin.products.actions.delete') }}</button>
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelDelete">{{ __('common.cancel') }}</button>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
