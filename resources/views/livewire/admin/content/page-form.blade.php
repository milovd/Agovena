@php
    $isNew = $pageId === null;
    $publicUrl = (! $isNew && $status === 'published' && $slug !== '') ? route('storefront.page', ['slug' => $slug]) : null;
@endphp
<div class="admin-page admin-page--page-form page-doc">
    <header class="theme-editor__bar page-doc__bar">
        <div class="theme-editor__identity">
            <a class="ag-icon-btn" href="{{ route('admin.appearance.pages') }}" title="{{ __('admin.content.pages.title') }}" aria-label="{{ __('admin.content.pages.title') }}">
                <x-ag.icon name="arrow-left" :size="18" />
            </a>
            <div class="theme-editor__titles">
                <h1 class="admin-page__heading">{{ __('admin.content.pages.'.($isNew ? 'new' : 'edit')) }}</h1>
                <p class="theme-editor__theme">{{ $title !== '' ? $title : __('admin.content.pages.untitled') }}</p>
            </div>
            <span class="theme-editor__status">
                <span @class(['theme-editor__status-dot', 'theme-editor__status-dot--dirty' => $status !== 'published']) aria-hidden="true"></span>
                {{ $status === 'published' ? __('admin.content.pages.published') : __('admin.content.pages.draft') }}
            </span>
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
                <span>{{ __('common.save') }}</span>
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

                <div class="ag-page-form__content" aria-labelledby="page-editor-label" x-data="agPageEditor" data-initial-body="{{ $body }}" x-on:page-image-uploaded.window="insertImage($event.detail.url, $event.detail.alt)" data-link-prompt="{{ __('admin.content.pages.editor.link_prompt') }}" data-link-new-tab-prompt="{{ __('admin.content.pages.editor.link_new_tab_prompt') }}">
                    <span class="visually-hidden" id="page-editor-label">{{ __('admin.content.pages.body') }}</span>
                    <div class="ag-page-editor">
                        <div class="ag-page-editor__toolbar" x-show="editor" x-cloak role="toolbar" aria-label="{{ __('admin.content.pages.editor.toolbar') }}">
                            <div class="ag-page-editor__tools">
                                <button type="button" class="ag-btn ag-btn--ghost" x-show="mode === 'visual'" x-on:click="toggleHeading(2)" aria-label="{{ __('admin.content.pages.editor.h2') }}" title="{{ __('admin.content.pages.editor.h2') }}">H2</button>
                                <button type="button" class="ag-btn ag-btn--ghost" x-show="mode === 'visual'" x-on:click="toggleHeading(3)" aria-label="{{ __('admin.content.pages.editor.h3') }}" title="{{ __('admin.content.pages.editor.h3') }}">H3</button>
                                <button type="button" class="ag-btn ag-btn--ghost" x-show="mode === 'visual'" x-on:click="toggleHeading(4)" aria-label="{{ __('admin.content.pages.editor.h4') }}" title="{{ __('admin.content.pages.editor.h4') }}">H4</button>
                                <span class="ag-page-editor__divider" x-show="mode === 'visual'" aria-hidden="true"></span>
                                <button type="button" class="ag-btn ag-btn--ghost" x-show="mode === 'visual'" x-on:click="toggleBold()" aria-label="{{ __('admin.content.pages.editor.bold') }}" title="{{ __('admin.content.pages.editor.bold') }}"><strong>B</strong></button>
                                <button type="button" class="ag-btn ag-btn--ghost" x-show="mode === 'visual'" x-on:click="toggleItalic()" aria-label="{{ __('admin.content.pages.editor.italic') }}" title="{{ __('admin.content.pages.editor.italic') }}"><em>I</em></button>
                                <span class="ag-page-editor__divider" x-show="mode === 'visual'" aria-hidden="true"></span>
                                <button type="button" class="ag-btn ag-btn--ghost" x-show="mode === 'visual'" x-on:click="toggleList('bullet')" aria-label="{{ __('admin.content.pages.editor.bullets') }}" title="{{ __('admin.content.pages.editor.bullets') }}">&bull; {{ __('admin.content.pages.editor.list') }}</button>
                                <button type="button" class="ag-btn ag-btn--ghost" x-show="mode === 'visual'" x-on:click="toggleList('ordered')" aria-label="{{ __('admin.content.pages.editor.numbers') }}" title="{{ __('admin.content.pages.editor.numbers') }}">1. {{ __('admin.content.pages.editor.list') }}</button>
                                <button type="button" class="ag-btn ag-btn--ghost" x-show="mode === 'visual'" x-on:click="setLink()">{{ __('admin.content.pages.editor.link') }}</button>
                            </div>
                            <button type="button" class="ag-btn ag-btn--secondary ag-page-editor__mode" x-on:click="toggleSource()" x-text="mode === 'visual' ? @js(__('admin.content.pages.editor.html')) : @js(__('admin.content.pages.editor.visual'))"></button>
                        </div>
                        <div wire:ignore x-show="mode === 'visual'">
                            <div id="page-editor" x-ref="canvas" class="ag-page-editor__canvas" aria-label="{{ __('admin.content.pages.body') }}"></div>
                        </div>
                        <textarea class="ag-input ag-page-editor__source" x-show="mode === 'html'" x-cloak x-model="content" x-on:input="updateSource()" aria-label="{{ __('admin.content.pages.editor.html') }}" rows="14"></textarea>
                    </div>
                    @error('body') <p class="ag-field__error">{{ $message }}</p> @enderror
                </div>
            </section>
        </div>

        <aside class="ag-page-form__side">
            <section class="ag-card ag-page-form__publication" aria-labelledby="page-status-heading">
                <header class="ag-card__header">
                    <x-ag.icon name="eye" :size="16" />
                    <h2 id="page-status-heading" class="ag-card__title">{{ __('admin.content.pages.visibility') }}</h2>
                </header>
                <div class="ag-card__content">
                    <div class="page-doc__status" role="radiogroup" aria-labelledby="page-status-heading">
                        @foreach (['published', 'draft'] as $option)
                            <label @class(['page-doc__status-option', 'is-active' => $status === $option])>
                                <input type="radio" name="page-status" value="{{ $option }}" wire:model.live="status" class="visually-hidden">
                                <span class="page-doc__radio" aria-hidden="true"></span>
                                <span class="page-doc__status-text">
                                    <strong>{{ __('admin.content.pages.'.$option) }}</strong>
                                    <span>{{ __('admin.content.pages.status_help.'.$option) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('status') <p class="ag-field__error">{{ $message }}</p> @enderror
                </div>
            </section>

            <section class="ag-card ag-page-editor__upload" aria-labelledby="page-image-heading">
                <header class="ag-card__header">
                    <x-ag.icon name="image" :size="16" />
                    <h2 id="page-image-heading" class="ag-card__title">{{ __('admin.content.pages.editor.insert_image') }}</h2>
                </header>
                <div class="ag-card__content page-doc__image">
                    <div class="ag-field">
                        <label class="ag-field__label" for="page-image">{{ __('admin.content.pages.editor.image') }}</label>
                        <input id="page-image" class="ag-input page-doc__file" type="file" accept="image/jpeg,image/png,image/webp,image/gif" wire:model="image">
                        @error('image') <p class="ag-field__error">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="page-image-alt">{{ __('admin.content.pages.editor.image_alt') }}</label>
                        <input id="page-image-alt" class="ag-input" type="text" maxlength="160" wire:model="imageAlt">
                        @error('imageAlt') <p class="ag-field__error">{{ $message }}</p> @enderror
                    </div>
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="uploadImage" wire:loading.attr="disabled" wire:target="image,uploadImage">
                        <x-ag.icon name="image" :size="16" />
                        {{ __('admin.content.pages.editor.insert_image') }}
                    </button>
                </div>
            </section>
        </aside>
    </form>
</div>
