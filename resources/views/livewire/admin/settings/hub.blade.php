<div class="admin-page admin-page--settings">
    <x-ag.page-header
        :heading="__('admin.nav.store_settings')"
        :lede="$groupDefinition?->description ? __($groupDefinition->description) : __('admin.settings.lede')"
    />

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif

    @if ($groups->isEmpty())
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ __('admin.settings.empty_title') }}</p>
            <p class="ag-empty__text">{{ __('admin.settings.empty_text') }}</p>
        </div>
    @else
        <div x-data="agSettingsTabScroller">
            @include('livewire.admin.partials.tabs', [
                'active' => $tab,
                'tabs' => $tabs,
                'ariaLabel' => __('admin.settings.tabs_aria'),
            ])
        </div>

        @if ($externalGroups->isNotEmpty())
            <div class="ag-toolbar ag-settings-links">
                @foreach ($externalGroups as $external)
                    <a class="ag-btn ag-btn--secondary ag-btn--sm" href="{{ $external->resolveHref() }}" wire:key="settings-external-{{ $external->id }}">
                        {{ __($external->label) }}
                    </a>
                @endforeach
            </div>
        @endif

        @if ($groupDefinition !== null && $groupDefinition->href === null)
            @include('livewire.admin.settings.partials.group-form')
        @endif
    @endif
</div>
