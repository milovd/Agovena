<section class="ag-card" aria-labelledby="package-zip-heading">
    <header class="ag-card__header">
        <x-ag.icon-tile name="upload" tone="violet" :size="16" />
        <h2 id="package-zip-heading" class="ag-card__title">{{ __('admin.packages.zip_title') }}</h2>
        <p class="ag-card__description">{{ __('admin.packages.zip_lede') }}</p>
    </header>

    <div class="ag-card__content">
        <form wire:submit="installFromZip" class="ag-stack">
            <x-ag.file-upload
                id="package-zip-{{ $kind }}"
                :label="__('admin.packages.zip_file')"
                :hint="__('admin.packages.zip_help')"
                accept=".zip,application/zip"
                placeholder-icon="package"
                :button-label="__('admin.packages.actions.choose_zip')"
                wire:model="packageZip"
                loading-target="installFromZip,packageZip"
            >
                @error('packageZip')
                    <p class="ag-field__error" role="alert">{{ $message }}</p>
                @enderror
            </x-ag.file-upload>

            <p class="ag-muted ag-package-zip__note">{{ __('admin.packages.zip_unverified') }}</p>

            @if ($zipOfficialConflict !== '')
                <div class="ag-alert ag-alert--warning" role="alert" wire:key="zip-official-{{ $kind }}">
                    <div class="ag-alert__body ag-stack ag-package-zip__conflict">
                        <p class="ag-package-zip__conflict-title">{{ __('admin.packages.integrity.zip_official_title') }}</p>
                        <p>{{ $zipOfficialConflict }}</p>
                        <label class="ag-check">
                            <input type="checkbox" wire:model="acceptOfficialZip">
                            <span>{{ __('admin.packages.integrity.zip_official_accept') }}</span>
                        </label>
                        @error('acceptOfficialZip')
                            <p class="ag-field__error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            @endif

            <div class="ag-form__actions">
                <button class="ag-btn ag-btn--primary" type="submit" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="installFromZip,packageZip">{{ $zipOfficialConflict !== '' ? __('admin.packages.integrity.zip_official_install') : __('admin.packages.actions.upload_install') }}</span>
                    <span wire:loading wire:target="installFromZip,packageZip">{{ __('common.loading') }}</span>
                </button>
            </div>
        </form>
    </div>
</section>
