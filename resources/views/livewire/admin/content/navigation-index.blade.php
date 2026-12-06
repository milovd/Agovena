@php
    use Illuminate\Support\Facades\Lang;

    $menuName = static function ($menu): string {
        $key = 'admin.content.navigation.menu_names.'.$menu->handle;

        return Lang::has($key) ? __($key) : $menu->name;
    };
    $typeIcons = ['url' => 'external-link', 'page' => 'file-text', 'category' => 'folders'];
    $devices = ['desktop' => 'monitor', 'tablet' => 'tablet', 'mobile' => 'smartphone'];
    $canManage = auth()->user()?->can('navigation.manage') ?? false;
@endphp

<div class="admin-page theme-editor c-navigation" x-data="agCustomizer" x-bind:data-pane="pane" data-device="{{ $device }}" data-focus="{{ $focusTarget }}">
    <header class="theme-editor__bar">
        <div class="theme-editor__identity">
            <span class="theme-editor__row-icon" aria-hidden="true"><x-ag.icon name="menu" :size="16" /></span>
            <div class="theme-editor__titles">
                <h1 class="admin-page__heading">{{ __('admin.content.navigation.title') }}</h1>
                <p class="theme-editor__theme">{{ __('admin.content.navigation.lede_short') }}</p>
            </div>
        </div>

        <div class="theme-editor__devices" role="group" aria-label="{{ __('admin.appearance.customize.device_aria') }}">
            @foreach ($devices as $deviceKey => $deviceIcon)
                <button type="button" @class(['theme-editor__device-btn', 'is-active' => $device === $deviceKey]) wire:click="setDevice('{{ $deviceKey }}')" aria-pressed="{{ $device === $deviceKey ? 'true' : 'false' }}" title="{{ __('admin.appearance.customize.devices.'.$deviceKey) }}" aria-label="{{ __('admin.appearance.customize.devices.'.$deviceKey) }}">
                    <x-ag.icon :name="$deviceIcon" :size="17" />
                </button>
            @endforeach
        </div>

        <div class="theme-editor__actions">
            <a class="ag-btn ag-btn--secondary" href="{{ route('storefront.home') }}" target="_blank" rel="noopener">
                <x-ag.icon name="external-link" :size="16" />
                <span>{{ __('admin.appearance.customize.view_store') }}</span>
            </a>
        </div>
    </header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success theme-editor__flash" role="status">{{ session('status') }}</p>
    @endif

    <div class="theme-editor__panes" role="group" aria-label="{{ __('admin.appearance.customize.pane_aria') }}">
        <button type="button" class="theme-editor__pane-btn" x-on:click="showEdit" x-bind:aria-pressed="pane === 'edit'">
            <x-ag.icon name="pencil" :size="15" />
            <span>{{ __('admin.appearance.customize.pane_edit') }}</span>
        </button>
        <button type="button" class="theme-editor__pane-btn" x-on:click="showPreview" x-bind:aria-pressed="pane === 'preview'">
            <x-ag.icon name="eye" :size="15" />
            <span>{{ __('admin.appearance.customize.pane_preview') }}</span>
        </button>
    </div>

    <div class="theme-editor__body">
        <div class="theme-editor__panel">
            <nav class="theme-editor__tabs c-navigation__tabs" aria-label="{{ __('admin.content.navigation.menus_aria') }}" style="--tab-count: {{ max(1, $menus->count()) }}">
                @foreach ($menus as $m)
                    <button
                        type="button"
                        @class(['theme-editor__tab', 'is-active' => $m->handle === $selectedHandle])
                        wire:click="selectMenu('{{ $m->handle }}')"
                        @if ($m->handle === $selectedHandle) aria-current="true" @endif
                    >
                        <x-ag.icon :name="$m->handle === 'header' ? 'panel-top' : 'panel-bottom'" :size="16" />
                        <span>{{ $menuName($m) }}</span>
                    </button>
                @endforeach
            </nav>

            <div class="theme-editor__scroll">
                <div class="theme-editor__list-head">
                    <h2 class="theme-editor__panel-title" id="nav-structure-heading">{{ $menuName($menu) }}</h2>
                    <p class="theme-editor__panel-help">{{ __('admin.content.navigation.menu_help.'.($selectedHandle === 'header' ? 'header' : 'footer')) }}</p>
                </div>

                @if ($menu->allItems->isEmpty())
                    <div class="ag-empty ag-empty--soft" role="status">
                        <p class="ag-empty__title">{{ __('admin.content.navigation.empty_title') }}</p>
                        <p class="ag-empty__text">{{ __('admin.content.navigation.empty_text') }}</p>
                    </div>
                @else
                    <ol class="c-navigation__items" role="list" aria-labelledby="nav-structure-heading">
                        @foreach ($menu->allItems as $item)
                            @php
                                $target = match ($item->type) {
                                    'url' => $item->url,
                                    'page' => $item->page?->title ?? __('common.em_dash'),
                                    default => $item->category?->name ?? __('common.em_dash'),
                                };
                            @endphp
                            <li @class(['c-navigation__item', 'is-editing' => $editingId === $item->id]) wire:key="menu-item-{{ $item->id }}">
                                <span class="theme-editor__row-icon" aria-hidden="true"><x-ag.icon :name="$typeIcons[$item->type] ?? 'external-link'" :size="15" /></span>
                                <span class="theme-editor__row-text">
                                    <span class="theme-editor__row-title">{{ $item->label }}</span>
                                    <span class="theme-editor__row-meta">{{ __('admin.content.navigation.types.'.$item->type) }} · {{ $target }}</span>
                                </span>
                                @if ($canManage)
                                    <span class="c-navigation__item-actions">
                                        <button type="button" class="ag-icon-btn" wire:click="moveItem({{ $item->id }}, 'up')" title="{{ __('common.up') }}" aria-label="{{ __('common.up') }}: {{ $item->label }}" @disabled($loop->first)><x-ag.icon name="chevron-up" :size="15" /></button>
                                        <button type="button" class="ag-icon-btn" wire:click="moveItem({{ $item->id }}, 'down')" title="{{ __('common.down') }}" aria-label="{{ __('common.down') }}: {{ $item->label }}" @disabled($loop->last)><x-ag.icon name="chevron-down" :size="15" /></button>
                                        <button type="button" class="ag-icon-btn" wire:click="editItem({{ $item->id }})" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $item->label }}"><x-ag.icon name="pencil" :size="15" /></button>
                                        <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="deleteItem({{ $item->id }})" wire:confirm="{{ __('admin.content.navigation.remove_confirm') }}" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}: {{ $item->label }}"><x-ag.icon name="trash" :size="15" /></button>
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif

                @if ($canManage)
                    @if (! $showForm)
                        <button type="button" class="theme-editor__add c-navigation__add" wire:click="openForm">
                            <x-ag.icon name="plus" :size="16" />
                            <span>{{ __('admin.content.navigation.add_item') }}</span>
                        </button>
                    @else
                        <form id="navigation-item-form" class="theme-editor__item c-navigation__form" wire:submit="addItem" aria-labelledby="nav-form-heading">
                            <div class="theme-editor__item-head">
                                <h3 id="nav-form-heading" class="c-navigation__form-title">{{ $editingId ? __('admin.content.navigation.edit_item') : __('admin.content.navigation.add_item_to', ['menu' => $menuName($menu)]) }}</h3>
                            </div>
                            <div class="ag-field">
                                <label class="ag-field__label" for="nav-label">{{ __('admin.content.navigation.label') }}</label>
                                <input id="nav-label" class="ag-input" type="text" wire:model="label" required autofocus>
                                @error('label') <p class="ag-field__error">{{ $message }}</p> @enderror
                            </div>
                            <div class="ag-field">
                                <label class="ag-field__label" for="nav-type">{{ __('admin.content.navigation.type') }}</label>
                                <select id="nav-type" class="ag-select" wire:model.live="type">
                                    <option value="url">{{ __('admin.content.navigation.types.url') }}</option>
                                    <option value="page">{{ __('admin.content.navigation.types.page') }}</option>
                                    <option value="category">{{ __('admin.content.navigation.types.category') }}</option>
                                </select>
                            </div>
                            @if ($type === 'url')
                                <div class="ag-field">
                                    <label class="ag-field__label" for="nav-url">{{ __('admin.content.navigation.url') }}</label>
                                    <input id="nav-url" class="ag-input" type="text" wire:model="url" placeholder="{{ __('admin.content.navigation.url_placeholder') }}">
                                    @error('url') <p class="ag-field__error">{{ $message }}</p> @enderror
                                </div>
                            @elseif ($type === 'page')
                                <div class="ag-field">
                                    <label class="ag-field__label" for="nav-page">{{ __('admin.content.navigation.types.page') }}</label>
                                    <select id="nav-page" class="ag-select" wire:model="page_id">
                                        <option value="">{{ __('common.select_placeholder') }}</option>
                                        @foreach ($pages as $page)
                                            <option value="{{ $page->id }}">{{ $page->title }}</option>
                                        @endforeach
                                    </select>
                                    @error('page_id') <p class="ag-field__error">{{ $message }}</p> @enderror
                                </div>
                            @else
                                <div class="ag-field">
                                    <label class="ag-field__label" for="nav-cat">{{ __('admin.content.navigation.types.category') }}</label>
                                    <select id="nav-cat" class="ag-select" wire:model="category_id">
                                        <option value="">{{ __('common.select_placeholder') }}</option>
                                        @foreach ($categories as $category)
                                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('category_id') <p class="ag-field__error">{{ $message }}</p> @enderror
                                </div>
                            @endif
                            <div class="c-navigation__form-actions">
                                <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelForm">{{ __('common.cancel') }}</button>
                                <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="addItem">
                                    <x-ag.icon name="check" :size="16" />
                                    {{ $editingId ? __('common.save') : __('admin.content.navigation.add_item') }}
                                </button>
                            </div>
                        </form>
                    @endif
                @endif
            </div>
        </div>

        <section class="theme-editor__stage" aria-label="{{ __('admin.appearance.customize.preview_aria') }}">
            <div class="theme-editor__device" data-mode="{{ $device }}" x-ref="device" wire:ignore>
                <span class="theme-editor__camera" aria-hidden="true"></span>
                <span class="theme-editor__statusbar" aria-hidden="true"></span>
                <div class="theme-editor__chrome" aria-hidden="true">
                    <span class="theme-editor__dots"><i></i><i></i><i></i></span>
                    <span class="theme-editor__url">
                        <x-ag.icon name="lock" :size="12" />
                        {{ parse_url(url('/'), PHP_URL_HOST) }}
                    </span>
                    <span class="theme-editor__spinner" x-show="loading"></span>
                </div>
                <div class="theme-editor__frame">
                    <iframe x-ref="frame" src="{{ $previewUrl }}" title="{{ __('admin.appearance.customize.preview_title') }}"></iframe>
                </div>
            </div>
        </section>
    </div>
</div>
