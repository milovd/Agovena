<?php

declare(strict_types=1);

use App\Models\Page;
use Illuminate\Support\Str;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('pages list presents real rows with a responsive identity, publication state and existing actions', function (): void {
    $manager = $this->createStaff([], ['pages.view', 'pages.manage']);
    $published = Page::query()->create(['title' => 'Our story', 'slug' => 'our-story', 'status' => 'published']);
    $draft = Page::query()->create(['title' => 'Private notes', 'slug' => 'private-notes', 'status' => 'draft']);

    $this->actingAs($manager)->get(route('admin.appearance.pages'))
        ->assertOk()
        ->assertSee('admin-page--pages', false)
        ->assertSee('ag-page-list__table', false)
        ->assertSee('ag-page-list__identity', false)
        ->assertSee('ag-page-list__row--selectable', false)
        ->assertSee('ag-badge--success', false)
        ->assertSee('ag-badge--muted', false)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->assertSee('wire:model.live="publicationFilter"', false)
        ->assertSee('@click="toggleAll"', false)
        ->assertSee("wire:click=\"bulkSetStatus('published')\"", false)
        ->assertSee('wire:click="deletePage('.$draft->id.')"', false)
        ->assertSee(route('admin.appearance.pages.edit', $draft), false)
        ->assertSee(route('storefront.page', ['slug' => $published->slug]), false)
        ->assertSee('aria-controls="page-actions-'.$published->id.'"', false)
        ->assertDontSee('aria-controls="page-actions-'.$draft->id.'"', false)
        ->assertSee('Private notes')
        ->assertSee('/private-notes');

    $markup = $this->actingAs($manager)->get(route('admin.appearance.pages'))->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($markup);
    $xpath = new DOMXPath($dom);
    foreach ([$published, $draft] as $page) {
        $row = $xpath->query('//tr[@*[name()="wire:key"]="page-'.$page->id.'"]')->item(0);
        expect($row)->not->toBeNull();
        $actions = $xpath->query('.//td[contains(@class, "ag-page-list__actions")]', $row)->item(0);
        expect($xpath->query('.//a[contains(@class, "ag-icon-btn")]', $actions))->toHaveCount(1);
        if ($page->status === 'published') {
            expect($xpath->query('.//div[@id="page-actions-'.$page->id.'"]//button[@*[name()="wire:confirm"]]', $actions))->toHaveCount(1);
        } else {
            expect($xpath->query('.//button[contains(@class, "ag-icon-btn--danger") and @*[name()="wire:confirm"]]', $actions))->toHaveCount(1)
                ->and($xpath->query('.//div[@id="page-actions-'.$page->id.'"]', $actions))->toHaveCount(0);
        }
    }
});

test('page-row action menus are not clipped by their table wrapper', function (): void {
    $css = file_get_contents(resource_path('css/admin/screens/_pages.css'));
    expect($css)->toMatch('/\\.ag-page-list__wrap\\s*\\{[^}]*overflow:\\s*visible;[^}]*contain:\\s*none;/s')
        ->and($css)->toContain('tr:nth-last-child(-n + 2):not(:first-child) .ag-menu__panel');
});

test('view-only staff retain the responsive page list without management controls', function (): void {
    $viewer = $this->createStaff([], ['pages.view']);
    $draft = Page::query()->create(['title' => 'Reader copy', 'slug' => 'reader-copy', 'status' => 'draft']);

    $this->actingAs($viewer)->get(route('admin.appearance.pages'))
        ->assertOk()
        ->assertSee('ag-page-list__identity', false)
        ->assertSee('Reader copy')
        ->assertDontSee('ag-page-list__selection', false)
        ->assertDontSee('ag-page-list__row--selectable', false)
        ->assertDontSee('wire:click="selectCurrentPage"', false)
        ->assertDontSee('wire:click="deletePage('.$draft->id.')"', false)
        ->assertDontSee('page-actions-'.$draft->id, false)
        ->assertDontSee(route('admin.appearance.pages.edit', $draft), false);
});

test('the page editor shows a document sheet with title, URL, editor and visibility without changing editor hooks', function (): void {
    $manager = $this->createStaff([], ['pages.view', 'pages.manage']);
    $page = Page::query()->create(['title' => 'Existing page', 'slug' => 'existing-page', 'body' => 'Safe copy', 'status' => 'draft']);

    foreach ([route('admin.appearance.pages.create'), route('admin.appearance.pages.edit', $page)] as $url) {
        $this->actingAs($manager)->get($url)
            ->assertOk()
            ->assertSee('class="ag-card ag-page-form__metadata page-doc__sheet"', false)
            ->assertSee('class="ag-page-form__content" aria-labelledby="page-editor-label"', false)
            ->assertSee('id="page-title" class="page-doc__title"', false)
            ->assertSee('class="page-doc__slug-prefix"', false)
            ->assertDontSee('ag-page-form__publication', false)
            ->assertDontSee('ag-page-form__side', false)
            ->assertDontSee('admin-panel ag-page-form', false)
            ->assertSee('ag-page-editor__toolbar', false)
            ->assertSee('id="page-editor"', false)
            ->assertSee('x-ref="code"', false)
            ->assertSee('x-data="agPageEditor"', false)
            ->assertSee('x-on:click="setMode(\'visual\')"', false)
            ->assertSee('x-on:click="setMode(\'html\')"', false)
            ->assertSee('id="page-image" class="visually-hidden" type="file"', false)
            ->assertSee('wire:model="image"', false)
            ->assertSee('x-on:livewire-upload-finish="imageUploaded()"', false)
            ->assertDontSee('data-image-alt-prompt', false)
            ->assertSee('x-on:livewire-upload-start="imageUploadStarted()"', false)
            ->assertSee('x-on:livewire-upload-error="imageUploadFailed()"', false)
            ->assertSee('role="dialog" aria-modal="true" aria-labelledby="page-image-dialog-title"', false)
            ->assertSee('id="page-image-dialog-title"', false)
            ->assertSee('x-on:click="confirmImage()"', false)
            ->assertSee('x-on:click="cancelImage()"', false)
            ->assertSee('x-on:keydown.escape.prevent.stop="cancelImage()"', false)
            ->assertDontSee('wire:model="imageAlt"', false)
            ->assertDontSee('wire:click="uploadImage"', false)
            ->assertSee('wire:model.live="status"', false)
            ->assertSee('form="page-form"', false)
            ->assertSee('wire:submit="save"', false);
    }
});

test('the page editor offers one Save action, a compact status select in the bar and a full formatting toolbar', function (): void {
    $manager = $this->createStaff([], ['pages.view', 'pages.manage']);
    $page = Page::query()->create(['title' => 'Toolbar page', 'slug' => 'toolbar-page', 'body' => 'Copy', 'status' => 'draft']);

    $html = $this->actingAs($manager)->get(route('admin.appearance.pages.edit', $page))->assertOk()->getContent();

    $actions = (string) Str::of($html)->after('class="theme-editor__actions"')->before('</header>');

    // The image dialog is hidden until a file is chosen; its Insert button is the only other primary action.
    $page = (string) Str::of($html)->before('class="ag-modal ag-image-dialog"');

    expect(substr_count($page, 'ag-btn--primary'))->toBe(1)
        ->and(substr_count($html, 'ag-btn--primary'))->toBe(2)
        ->and($actions)->toContain('<label class="page-status"')
        ->and($actions)->toContain('<select class="page-status__select" wire:model.live="status"')
        ->and(substr_count($actions, '<option value="'))->toBe(2)
        ->and($actions)->toContain('>'.e(__('admin.content.pages.draft')).'</option>')
        ->and($actions)->toContain('>'.e(__('admin.content.pages.published')).'</option>')
        ->and($actions)->toContain(e(__('admin.content.pages.visibility')))
        ->and(substr_count($html, '<header class="ag-card__header">'))->toBe(0)
        ->and($html)->not->toContain('page-doc__segment')
        ->and($html)->not->toContain('page-image-heading')
        ->and($html)->toContain('id="page-block-format"')
        ->and($html)->toContain('role="group" aria-label="'.e(__('admin.content.pages.editor.mode')).'"')
        ->and($html)->not->toContain('toggleHeading(')
        ->and($html)->not->toContain('page-doc__status-option');

    foreach (['bold', 'italic', 'underline', 'link', 'bullets', 'numbers', 'quote', 'code', 'insert_image', 'align_left', 'align_center', 'align_right'] as $tool) {
        expect($html)->toContain('aria-label="'.e(__('admin.content.pages.editor.'.$tool)).'"');
    }
});

test('the pages list shows plain row icons without tinted tiles', function (): void {
    $manager = $this->createStaff([], ['pages.view', 'pages.manage']);
    Page::query()->create(['title' => 'Plain icon', 'slug' => 'plain-icon', 'status' => 'published']);

    $this->actingAs($manager)->get(route('admin.appearance.pages'))
        ->assertOk()
        ->assertSee('class="ag-page-list__icon"', false)
        ->assertDontSee('<span class="ag-icon-tile" data-tone="blue" aria-hidden="true"><svg', false);

    expect(file_get_contents(resource_path('css/admin/screens/_pages.css')))->not->toContain('.ag-page-list__table .ag-icon-btn');
});

test('the HTML mode mounts a CodeMirror host that Livewire leaves alone, themed for light and dark', function (): void {
    $manager = $this->createStaff([], ['pages.view', 'pages.manage']);
    $page = Page::query()->create(['title' => 'Source page', 'slug' => 'source-page', 'body' => 'Copy', 'status' => 'draft']);

    $html = $this->actingAs($manager)->get(route('admin.appearance.pages.edit', $page))->assertOk()->getContent();

    expect($html)->toContain('<div class="ag-code-editor" wire:ignore x-show="mode === \'html\'" x-cloak x-ref="code"></div>')
        ->not->toContain('x-html=')
        ->not->toContain('ag-code-editor__input')
        ->toContain('data-fold-line="'.e(__('admin.content.pages.editor.fold_line')).'"');

    $css = (string) file_get_contents(resource_path('css/admin/screens/_page-editor.css'));
    expect($css)->toContain('[data-theme="dark"] .ag-code-editor {')
        ->toContain('.ag-code-fold {')
        ->toContain('.ag-code__tag {')
        ->toContain('.ag-code__attr {')
        ->toContain('.ag-code__value {')
        ->toContain('.ag-code__comment {');

    $script = (string) file_get_contents(resource_path('js/admin/page-editor.js'));
    expect($script)->toContain("import('./page-code-editor.js')")
        ->and(file_get_contents(resource_path('js/admin.js')))->not->toContain('page-code-editor');
});

test('new page editor translation keys exist in English and Dutch', function (): void {
    $keys = ['mode', 'block_format', 'paragraph', 'heading_2', 'heading_3', 'underline', 'quote', 'code', 'align_left', 'align_center', 'align_right', 'fold_line', 'unfold_line', 'folded_code'];

    foreach (['en', 'nl'] as $locale) {
        foreach ($keys as $key) {
            $full = 'admin.content.pages.editor.'.$key;
            expect(__($full, [], $locale))->not->toBe($full);
        }
        foreach (['title', 'lede', 'alt_label', 'alt_hint', 'uploading', 'ready', 'inserting', 'failed', 'insert', 'cancel', 'alt_required', 'alt_max', 'file_type', 'file_size'] as $key) {
            $full = 'admin.content.pages.editor.image_dialog.'.$key;
            expect(__($full, [], $locale))->not->toBe($full);
        }
        expect(__('admin.content.pages.visibility', [], $locale))->not->toBe('admin.content.pages.visibility');
    }
});
