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
    $statusOptions = ['draft' => 'pencil', 'published' => 'globe'];
@endphp
<div class="admin-page admin-page--page-form page-doc">
    <header class="theme-editor__bar page-doc__bar">
        <div class="theme-editor__identity">
            <div class="theme-editor__titles">
                {{-- Same breadcrumb as other sub pages: Overview, parent, current. --}}
                <x-ag.breadcrumbs :items="[
                    ['label' => __('admin.nav_groups.overview'), 'url' => route('admin.dashboard')],
                    ['label' => __('admin.content.pages.title'), 'url' => route('admin.appearance.pages')],
                    ['label' => $title !== '' ? $title : __('admin.content.pages.untitled')],
                ]" />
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

                <div class="ag-page-form__content" aria-labelledby="page-editor-label" x-data="agPageEditor" data-initial-body="{{ $body }}" data-image-input="page-image" x-on:page-image-uploaded.window="insertImage($event.detail.url, $event.detail.alt)" data-link-prompt="{{ __('admin.content.pages.editor.link_prompt') }}" data-link-new-tab-prompt="{{ __('admin.content.pages.editor.link_new_tab_prompt') }}" data-image-alt-prompt="{{ __('admin.content.pages.editor.image_alt_prompt') }}">
                    <span class="visually-hidden" id="page-editor-label">{{ __('admin.content.pages.body') }}</span>
                    {{-- The toolbar image button opens this picker; Livewire uploads on change and the component asks for the alt text afterwards. --}}
                    <input id="page-image" class="visually-hidden" type="file" accept="image/jpeg,image/png,image/webp,image/gif" wire:model="image" x-on:livewire-upload-finish="imageUploaded()" aria-label="{{ __('admin.content.pages.editor.image') }}" tabindex="-1">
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
                        <div class="ag-code-editor" x-show="mode === 'html'" x-cloak>
                            <pre class="ag-code-editor__highlight" aria-hidden="true"><code x-ref="highlight"></code></pre>
                            <textarea x-ref="source" class="ag-code-editor__input" x-model="content" x-on:input="updateSource()" x-on:scroll="syncScroll()" x-on:keydown.tab="insertTab($event)" x-on:click="trackSource()" x-on:keyup="trackSource()" x-on:select="trackSource()" aria-label="{{ __('admin.content.pages.editor.html') }}" spellcheck="false" autocapitalize="off" autocomplete="off" autocorrect="off"></textarea>
                        </div>
                    </div>
                    @error('body') <p class="ag-field__error">{{ $message }}</p> @enderror
                    @error('image') <p class="ag-field__error">{{ $message }}</p> @enderror
                    @error('imageAlt') <p class="ag-field__error">{{ $message }}</p> @enderror
                </div>
            </section>
        </div>

        <aside class="ag-page-form__side">
            <section class="ag-card ag-page-form__publication" aria-labelledby="page-status-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="send" tone="emerald" />
                    <h2 id="page-status-heading" class="ag-card__title">{{ __('admin.content.pages.publish') }}</h2>
                </header>
                <div class="ag-card__content">
                    <div class="page-doc__segmented" role="radiogroup" aria-labelledby="page-status-heading" aria-describedby="page-status-hint">
                        @foreach ($statusOptions as $statusOption => $statusIcon)
                            <label @class(['page-doc__segment', 'is-active' => $status === $statusOption])>
                                <input type="radio" name="page-status" value="{{ $statusOption }}" wire:model.live="status" class="visually-hidden">
                                <x-ag.icon :name="$statusIcon" :size="15" />
                                <span>{{ __('admin.content.pages.'.$statusOption) }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p id="page-status-hint" class="ag-field__hint page-doc__status-hint">{{ __('admin.content.pages.status_help.'.$status) }}</p>
                    @error('status') <p class="ag-field__error">{{ $message }}</p> @enderror
                </div>
            </section>
        </aside>
    </form>
</div>
