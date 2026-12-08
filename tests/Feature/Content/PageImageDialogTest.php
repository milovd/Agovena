<?php

declare(strict_types=1);

use App\Livewire\Admin\Content\PageForm;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

it('explains a missing description in the admin language and keeps the staged file out of storage', function (string $locale): void {
    Storage::fake('public');
    app()->setLocale($locale);

    $form = Livewire::actingAs($this->createStaff([], ['pages.view', 'pages.manage']))->test(PageForm::class)
        ->set('image', UploadedFile::fake()->image('chart.png'))
        ->set('imageAlt', '   ')
        ->call('uploadImage')
        ->assertHasErrors(['imageAlt' => 'required'])
        ->assertNotDispatched('page-image-uploaded');

    expect($form->errors()->first('imageAlt'))
        ->toBe(__('admin.content.pages.editor.image_dialog.alt_required', [], $locale))
        ->not->toContain('imageAlt');
    expect(Storage::disk('public')->files('pages'))->toBe([]);
})->with(['en', 'nl']);

it('limits the description length with a readable message', function (): void {
    Storage::fake('public');

    $form = Livewire::actingAs($this->createStaff([], ['pages.view', 'pages.manage']))->test(PageForm::class)
        ->set('image', UploadedFile::fake()->image('chart.png'))
        ->set('imageAlt', str_repeat('a', 161))
        ->call('uploadImage')
        ->assertHasErrors(['imageAlt' => 'max']);

    expect($form->errors()->first('imageAlt'))->toBe(__('admin.content.pages.editor.image_dialog.alt_max'));
});

it('refuses SVG, other non-image files and oversized images right after the upload, before any description is typed', function (string $name, callable $file, string $rule, string $messageKey): void {
    Storage::fake('public');

    $form = Livewire::actingAs($this->createStaff([], ['pages.view', 'pages.manage']))->test(PageForm::class)
        ->set('image', $file($name))
        ->assertHasErrors(['image' => $rule])
        ->assertDispatched('page-image-rejected');

    expect($form->errors()->first('image'))->toBe(__('admin.content.pages.editor.image_dialog.'.$messageKey));
    expect(Storage::disk('public')->files('pages'))->toBe([]);
})->with([
    'svg' => ['vector.svg', fn (string $name) => UploadedFile::fake()->create($name, 2, 'image/svg+xml'), 'mimes', 'file_type'],
    'text file' => ['notes.txt', fn (string $name) => UploadedFile::fake()->create($name, 2, 'text/plain'), 'image', 'file_type'],
    'over 4 MB' => ['huge.png', fn (string $name) => UploadedFile::fake()->image($name)->size(5000), 'max', 'file_size'],
]);

it('does not announce a rejection for a valid image', function (): void {
    Storage::fake('public');

    Livewire::actingAs($this->createStaff([], ['pages.view', 'pages.manage']))->test(PageForm::class)
        ->set('image', UploadedFile::fake()->image('chart.png'))
        ->assertHasNoErrors()
        ->assertNotDispatched('page-image-rejected');
});

it('still refuses an invalid image when the upload is staged', function (): void {
    Storage::fake('public');

    Livewire::actingAs($this->createStaff([], ['pages.view', 'pages.manage']))->test(PageForm::class)
        ->set('image', UploadedFile::fake()->create('vector.svg', 2, 'image/svg+xml'))
        ->set('imageAlt', 'Vector')
        ->call('uploadImage')
        ->assertHasErrors(['image'])
        ->assertNotDispatched('page-image-uploaded')
        ->assertSet('stagedImages', []);
});

it('discards a staged file and its errors when the dialog is cancelled', function (): void {
    Storage::fake('public');

    Livewire::actingAs($this->createStaff([], ['pages.view', 'pages.manage']))->test(PageForm::class)
        ->set('image', UploadedFile::fake()->create('vector.svg', 2, 'image/svg+xml'))
        ->call('uploadImage')
        ->assertHasErrors(['image', 'imageAlt'])
        ->call('discardImage')
        ->assertHasNoErrors()
        ->assertSet('image', null)
        ->assertSet('imageAlt', '')
        ->assertSet('stagedImages', []);
});

it('renders the image dialog with upload progress and the server errors next to the description field', function (): void {
    $html = $this->actingAs($this->createStaff([], ['pages.view', 'pages.manage']))
        ->get(route('admin.appearance.pages.create'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('class="ag-modal ag-image-dialog"')
        ->toContain('x-ref="imageAlt"')
        ->toContain('x-model="imageAlt"')
        ->toContain('aria-describedby="page-image-alt-hint page-image-alt-error"')
        ->toContain('data-image-max-bytes="'.(PageForm::MAX_IMAGE_KB * 1024).'"')
        ->toContain('x-on:change.capture="imageChosen($event)"')
        ->toContain('x-on:page-image-rejected.window="rejectImage()"')
        ->toContain('x-bind:disabled="imageUploading || imageFailed || imageRejected"')
        ->toContain('x-on:livewire-upload-progress="imageUploadProgress($event)"')
        ->toContain(e(__('admin.content.pages.editor.image_dialog.insert')))
        ->toContain(e(__('admin.content.pages.editor.image_dialog.cancel')));
});
