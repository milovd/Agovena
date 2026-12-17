<?php

declare(strict_types=1);

namespace App\Console\Demo;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Copies a bundled demo image to the public disk under a content-hashed name and returns its path.
 */
final class DemoAssets
{
    public function store(string $slug): string
    {
        $source = resource_path('images/demo/'.$slug.'.jpg');
        if (! File::isFile($source)) {
            throw new \RuntimeException('Demo asset is missing: '.$source);
        }

        $hash = hash_file('sha256', $source);
        if (! is_string($hash)) {
            throw new \RuntimeException('Demo asset could not be read: '.$source);
        }

        $relative = 'demo/'.$slug.'-'.substr($hash, 0, 12).'.jpg';
        $disk = Storage::disk('public');
        if (! $disk->exists($relative) && ! $disk->put($relative, File::get($source))) {
            throw new \RuntimeException('Demo asset could not be stored: '.$relative);
        }

        return $relative;
    }
}
