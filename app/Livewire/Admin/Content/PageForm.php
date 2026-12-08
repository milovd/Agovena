<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Content;

use App\Agovena\Content\PageBodySanitizer;
use App\Agovena\Content\PageSlug;
use App\Agovena\Content\SavePageWithImages;
use App\Models\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

final class PageForm extends Component
{
    use WithFileUploads;

    /** Largest accepted page image in kilobytes; the editor mirrors it so an oversized file is refused before it uploads. */
    public const MAX_IMAGE_KB = 4096;

    private const IMAGE_RULES = ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.self::MAX_IMAGE_KB];

    public string $title = '';

    public string $slug = '';

    public string $body = '';

    public string $status = 'draft';

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    public string $imageAlt = '';

    #[Locked]
    public ?int $pageId = null;

    /** @var array<string, string> Signed preview URL to Livewire temporary filename. */
    #[Locked]
    public array $stagedImages = [];

    public function mount(?Page $page = null): void
    {
        $this->authorize('pages.manage');

        if ($page !== null) {
            $this->pageId = $page->id;
            $this->title = $page->title;
            $this->slug = $page->slug;
            $this->body = ($page->body_format ?? 'plain') === 'html'
                ? (string) $page->body
                : app(PageBodySanitizer::class)->fromPlainText((string) $page->body);
            $this->status = $page->status;
        }
    }

    public function save(): void
    {
        $this->authorize('pages.manage');

        if ($this->slug === '' && $this->title !== '') {
            $this->slug = Str::slug($this->title);
        }

        $data = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:'.PageSlug::VALIDATION_PATTERN, Rule::unique('pages', 'slug')->ignore($this->pageId)],
            'body' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);

        $data['body_format'] = 'html';
        app(SavePageWithImages::class)->handle($this->pageId, $data, $this->stagedImages);
        session()->flash('status', __('admin.content.pages.saved'));
        $this->redirectRoute('admin.appearance.pages');
    }

    /** Checks the file as soon as Livewire holds it, so the image dialog can explain a refusal before a description is typed. */
    public function updatedImage(): void
    {
        $this->authorize('pages.manage');

        if (! $this->image instanceof TemporaryUploadedFile) {
            return;
        }

        try {
            $this->validate(['image' => self::IMAGE_RULES]);
        } catch (ValidationException $exception) {
            $this->dispatch('page-image-rejected');

            throw $exception;
        }
    }

    public function uploadImage(): void
    {
        $this->authorize('pages.manage');
        $this->imageAlt = trim($this->imageAlt);

        $this->validate([
            'image' => ['required', ...self::IMAGE_RULES],
            'imageAlt' => ['required', 'string', 'max:160'],
        ]);

        if (! $this->image instanceof TemporaryUploadedFile) {
            return;
        }

        $preview = $this->image->temporaryUrl();
        $this->stagedImages[$preview] = $this->image->getFilename();
        $this->dispatch('page-image-uploaded', url: $preview, alt: $this->imageAlt);
        $this->reset('image', 'imageAlt');
    }

    /** Drops the staged file, its description and their errors when the image dialog is cancelled. */
    public function discardImage(): void
    {
        $this->authorize('pages.manage');
        $this->reset('image', 'imageAlt');
        $this->resetErrorBag(['image', 'imageAlt']);
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        $prefix = 'admin.content.pages.editor.image_dialog.';

        return [
            'image.required' => __($prefix.'file_type'),
            'image.image' => __($prefix.'file_type'),
            'image.mimes' => __($prefix.'file_type'),
            'image.max' => __($prefix.'file_size'),
            'imageAlt.required' => __($prefix.'alt_required'),
            'imageAlt.max' => __($prefix.'alt_max'),
        ];
    }

    public function render(): View
    {
        $this->authorize('pages.manage');

        return view('livewire.admin.content.page-form')->layout('layouts.admin', [
            'title' => __('admin.content.pages.'.($this->pageId === null ? 'new' : 'edit')),
        ]);
    }
}
