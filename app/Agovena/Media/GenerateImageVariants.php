<?php

declare(strict_types=1);

namespace App\Agovena\Media;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes the WebP variants of one public-disk image. On the sync queue this runs inline.
 * A failure is logged and never retried: the original keeps working as the fallback,
 * and agovena:image-variants can generate the variants later.
 */
final class GenerateImageVariants implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $path)
    {
        $this->afterCommit();
    }

    public function handle(ImageVariants $variants): void
    {
        try {
            $variants->generate($this->path);
        } catch (Throwable $exception) {
            Log::warning('Image variants could not be generated; the original image is used instead.', [
                'path' => $this->path,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
