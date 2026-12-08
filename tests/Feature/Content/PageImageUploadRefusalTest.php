<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\GenerateSignedUploadUrl;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

it('answers a refused temporary upload with JSON so the image dialog can show the error instead of waiting forever', function (): void {
    Storage::fake('local');
    $staff = $this->createStaff([], ['pages.view', 'pages.manage']);
    // Livewire signs the upload URL itself (relative since 4.4.x), so ask it instead of signing by hand.
    $url = (new GenerateSignedUploadUrl)->forLocal();

    $this->actingAs($staff)
        ->withHeaders(['Accept' => 'application/json'])
        ->post($url, ['files' => [UploadedFile::fake()->image('huge.png')->size(13000)]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files.0']);
});
