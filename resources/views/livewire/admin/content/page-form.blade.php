@php
    $isNew = $pageId === null;
    $publicUrl = (! $isNew && $status === 'published' && $slug !== '') ? route('storefront.page', ['slug' => $slug]) : null;
    $markTools = [
        ['bold', 'bold', 'format(\'bold\')', 'active.bold'],
        ['italic', 'italic', 'format(\'italic\')', 'active.italic'],
        ['underline', 'underline', 'format(\'underline\')', 'active.underline'],
        ['link', 'link', 'setLink()', 'active.link'],
    ];
    $blockTools = [
        ['bullets', 'list', 'format(\'bulletList\')', 'active.bulletList'],
        ['numbers', 'list-ordered', 'format(\'orderedList\')', 'active.orderedList'],
        ['quote', 'quote', 'format(\'blockquote\')', 'active.blockquote'],
        ['code', 'code', 'format(\'code\')', 'active.code'],
    ];
    $alignTools = [
        ['align_left', 'align-left', 'setAlign(\'left\')', 'align === \'left\''],
        ['align_center', 'align-center', 'setAlign(\'center\')', 'align === \'center\''],
        ['align_right', 'align-right', 'setAlign(\'right\')', 'align === \'right\''],
    ];
@endphp
<div class="admin-page admin-page--page-form page-doc">
    <header class="theme-editor__bar page-doc__bar">
        <div class="theme-editor__identity">
            <div class="theme-editor__titles">
                <div class="admin-page__back">
                    <x-ag.back :href="route('admin.appearance.pages')" :label="__('admin.content.pages.title')" />
                </div>
                <div class="theme-editor__title-row">
                    <h1 class="admin-page__heading">{{ __('admin.content.pages.'.($isNew ? 'new' : 'edit')) }}</h1>
                </div>
            </div>
        </div>
        <span aria-hidden="true"></span>
        <div class="theme-editor__actions">
            {{-- Compact status next to View page; the dot follows the selected option before the round trip ends. --}}
            <label class="page-status" title="{{ __('admin.content.pages.status_help.'.$status) }}">
                <span class="visually-hidden">{{ __('admin.content.pages.visibility') }}</span>
                <span class="page-status__dot" aria-hidden="true"></span>
                <select class="page-status__select" wire:model.live="status" aria-describedby="page-status-hint">
                    @foreach (['draft', 'published'] as $statusOption)
                        <option value="{{ $statusOption }}">{{ __('admin.content.pages.'.$statusOption) }}</option>
                    @endforeach
                </select>
                <x-ag.icon name="chevron-down" :size="14" class="page-status__chevron" />
                <span id="page-status-hint" class="visually-hidden">{{ __('admin.content.pages.status_help.'.$status) }}</span>
            </label>
            @if ($publicUrl)
                <a class="ag-btn ag-btn--secondary" href="{{ $publicUrl }}" target="_blank" rel="noopener">
                    <x-ag.icon name="external-link" :size="16" />
                    <span>{{ __('admin.content.pages.view_page') }}</span>
                </a>
            @endif
            <button type="submit" form="page-form" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="save">
                <x-ag.icon name="check" :size="16" />
                <span wire:loading.remove wire:target="save">{{ __('common.save') }}</span>
                <span wire:loading wire:target="save">{{ __('common.saving') }}</span>
            </button>
        </div>
    </header>

    <form id="page-form" class="ag-form ag-page-form" wire:submit="save">
        <div class="ag-page-form__main">
            <section class="ag-card ag-page-form__metadata page-doc__sheet" aria-label="{{ __('admin.content.pages.'.($isNew ? 'new' : 'edit')) }}">
                <div class="page-doc__heading">
                    <label class="visually-hidden" for="page-title">{{ __('common.title') }}</label>
                    <input id="page-title" class="page-doc__title" type="text" wire:model.live.debounce.400ms="title" placeholder="{{ __('admin.content.pages.title_placeholder') }}" required>
                    @error('title') <p class="ag-field__error">{{ $message }}</p> @enderror
                    <div class="page-doc__slug">
                        <label class="page-doc__slug-prefix" for="page-slug">{{ parse_url(url('/'), PHP_URL_HOST) }}/pages/</label>
                        <input id="page-slug" class="page-doc__slug-input" type="text" wire:model="slug" placeholder="{{ __('admin.content.pages.slug_placeholder') }}">
                    </div>
                    @error('slug') <p class="ag-field__error">{{ $message }}</p> @enderror
                </div>

                <div class="ag-page-form__content" aria-labelledby="page-editor-label" x-data="agPageEditor" data-initial-body="{{ $body }}" data-image-input="page-image" data-image-max-bytes="{{ \App\Livewire\Admin\Content\PageForm::MAX_IMAGE_KB * 1024 }}" x-on:change.capture="imageChosen($event)" x-on:page-image-uploaded.window="insertImage($event.detail.url, $event.detail.alt)" x-on:page-image-rejected.window="rejectImage()" data-link-prompt="{{ __('admin.content.pages.editor.link_prompt') }}" data-link-new-tab-prompt="{{ __('admin.content.pages.editor.link_new_tab_prompt') }}" data-code-label="{{ __('admin.content.pages.editor.html') }}" data-fold-line="{{ __('admin.content.pages.editor.fold_line') }}" data-unfold-line="{{ __('admin.content.pages.editor.unfold_line') }}" data-folded-code="{{ __('admin.content.pages.editor.folded_code') }}">
                    <span class="visually-hidden" id="page-editor-label">{{ __('admin.content.pages.body') }}</span>
                    {{-- The toolbar image button opens this picker; Livewire uploads on change while the image dialog below collects the alt text. --}}
                    <input id="page-image" class="visually-hidden" type="file" accept="image/jpeg,image/png,image/webp,image/gif" wire:model="image" x-on:livewire-upload-start="imageUploadStarted()" x-on:livewire-upload-progress="imageUploadProgress($event)" x-on:livewire-upload-finish="imageUploaded()" x-on:livewire-upload-error="imageUploadFailed()" aria-label="{{ __('admin.content.pages.editor.image') }}" tabindex="-1">
                    <div class="ag-page-editor">
                        <div class="ag-page-editor__toolbar" x-show="editor" x-cloak role="toolbar" aria-label="{{ __('admin.content.pages.editor.toolbar') }}">
                            <div class="ag-page-editor__tools">
                                <label class="visually-hidden" for="page-block-format">{{ __('admin.content.pages.editor.block_format') }}</label>
                                <select id="page-block-format" class="ag-select ag-page-editor__format" x-bind:value="block" x-on:change="setBlock($event.target.value)">
                                    <option value="p">{{ __('admin.content.pages.editor.paragraph') }}</option>
                                    <option value="h2">{{ __('admin.content.pages.editor.heading_2') }}</option>
                                    <option value="h3">{{ __('admin.content.pages.editor.heading_3') }}</option>
                                </select>
                                @foreach ([$markTools, $blockTools, [['insert_image', 'image', 'pickImage()', null]], $alignTools] as $group)
                                    <span class="ag-page-editor__divider" aria-hidden="true"></span>
                                    <div class="ag-page-editor__group">
                                        @foreach ($group as [$labelKey, $iconName, $action, $pressed])
                                            <button type="button" class="ag-page-editor__tool" x-on:click="{{ $action }}" @if ($pressed) aria-pressed="false" x-bind:aria-pressed="{{ $pressed }} ? 'true' : 'false'" @endif @if ($labelKey === 'insert_image') wire:loading.attr="disabled" wire:target="image,uploadImage" @endif aria-label="{{ __('admin.content.pages.editor.'.$labelKey) }}" title="{{ __('admin.content.pages.editor.'.$labelKey) }}">
                                                <x-ag.icon :name="$iconName" :size="16" />
                                            </button>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                            <div class="ag-page-editor__modes" role="group" aria-label="{{ __('admin.content.pages.editor.mode') }}">
                                <button type="button" class="ag-page-editor__mode" aria-pressed="true" x-bind:aria-pressed="mode === 'visual' ? 'true' : 'false'" x-on:click="setMode('visual')">{{ __('admin.content.pages.editor.visual') }}</button>
                                <button type="button" class="ag-page-editor__mode" aria-pressed="false" x-bind:aria-pressed="mode === 'html' ? 'true' : 'false'" x-on:click="setMode('html')">{{ __('admin.content.pages.editor.html') }}</button>
                            </div>
                        </div>
                        <div wire:ignore x-show="mode === 'visual'">
                            <div id="page-editor" x-ref="canvas" class="ag-page-editor__canvas" aria-label="{{ __('admin.content.pages.body') }}"></div>
                        </div>
                        {{-- CodeMirror mounts here on first use; wire:ignore keeps Livewire morphs away from its DOM. --}}
                        <div class="ag-code-editor" wire:ignore x-show="mode === 'html'" x-cloak x-ref="code"></div>
                    </div>
                    @error('body') <p class="ag-field__error">{{ $message }}</p> @enderror

                    {{-- Alt text dialog: opens as soon as a file is chosen, shows the local preview and the upload progress, and keeps the server errors next to the field. --}}
                    <div class="ag-modal ag-image-dialog" role="dialog" aria-modal="true" aria-labelledby="page-image-dialog-title" aria-describedby="page-image-dialog-lede" x-ref="imageDialog" x-show="imageDialog" x-cloak x-on:keydown.escape.prevent.stop="cancelImage()" x-on:keydown.tab="trapImageFocus($event)">
                        <div class="ag-modal__backdrop"></div>
                        <div class="ag-modal__panel ag-image-dialog__panel">
                            <h2 id="page-image-dialog-title" class="ag-modal__title">{{ __('admin.content.pages.editor.image_dialog.title') }}</h2>
                            <p id="page-image-dialog-lede" class="ag-image-dialog__lede">{{ __('admin.content.pages.editor.image_dialog.lede') }}</p>
                            <div class="ag-image-dialog__preview">
                                <template x-if="imagePreview">
                                    <img x-bind:src="imagePreview" alt="">
                                </template>
                            </div>
                            <div class="ag-image-dialog__status" role="status" aria-live="polite" x-show="!imageFailed && !imageRejected">
                                <div class="ag-image-dialog__progress" x-show="imageUploading" x-cloak>
                                    <progress max="100" x-bind:value="imageProgress" aria-label="{{ __('admin.content.pages.editor.image_dialog.uploading') }}"></progress>
                                    <span>{{ __('admin.content.pages.editor.image_dialog.uploading') }} <span x-text="imageProgress"></span>%</span>
                                </div>
                                <span class="ag-image-dialog__ready" x-show="!imageUploading" x-cloak>{{ __('admin.content.pages.editor.image_dialog.ready') }}</span>
                            </div>
                            @unless ($errors->has('image'))
                                <p class="ag-field__error" role="alert" x-show="imageFailed" x-cloak>{{ __('admin.content.pages.editor.image_dialog.failed') }}</p>
                            @endunless
                            <p class="ag-field__error" role="alert" x-show="imageTooLarge" x-cloak>{{ __('admin.content.pages.editor.image_dialog.file_size') }}</p>
                            @error('image') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            <div class="ag-field ag-image-dialog__field">
                                <label class="ag-field__label" for="page-image-alt">{{ __('admin.content.pages.editor.image_dialog.alt_label') }} <span class="ag-field__required" aria-hidden="true">*</span></label>
                                <input id="page-image-alt" class="ag-input" type="text" maxlength="160" autocomplete="off" x-ref="imageAlt" x-model="imageAlt" x-on:input="altInput()" x-on:keydown.enter.prevent="confirmImage()" aria-required="true" aria-invalid="false" x-bind:aria-invalid="imageAltInvalid ? 'true' : 'false'" aria-describedby="page-image-alt-hint page-image-alt-error" placeholder="{{ __('admin.content.pages.editor.image_dialog.alt_placeholder') }}">
                                <p id="page-image-alt-hint" class="ag-field__hint">{{ __('admin.content.pages.editor.image_dialog.alt_hint') }}</p>
                                <p id="page-image-alt-error" class="ag-field__error" role="alert" x-show="imageAltInvalid" x-cloak>{{ __('admin.content.pages.editor.image_dialog.alt_required') }}</p>
                                @error('imageAlt') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="ag-modal__actions">
                                <button type="button" class="ag-btn ag-btn--secondary" x-on:click="cancelImage()">{{ __('admin.content.pages.editor.image_dialog.cancel') }}</button>
                                <button type="button" class="ag-btn ag-btn--primary" x-on:click="confirmImage()" x-bind:disabled="imageUploading || imageFailed || imageRejected" wire:loading.attr="disabled" wire:target="uploadImage">
                                    <x-ag.icon name="image" :size="16" />
                                    <span wire:loading.remove wire:target="uploadImage">{{ __('admin.content.pages.editor.image_dialog.insert') }}</span>
                                    <span wire:loading wire:target="uploadImage">{{ __('admin.content.pages.editor.image_dialog.inserting') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </form>
</div>
