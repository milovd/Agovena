<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use App\Agovena\Media\GenerateImageVariants;
use App\Agovena\Media\ImageVariants;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Backfills the WebP variants that uploads create, for images stored before the pipeline existed,
 * while it could not run or with older width steps. Safe to repeat: images with current variants
 * are left alone.
 */
#[Signature('agovena:image-variants
    {--all : Every JPEG, PNG, GIF and WebP image on the public disk, not only catalog photos}
    {--force : Regenerate variants that are already current}
    {--queue : Queue one job per image instead of generating them now}
    {--prune : Only remove the variants of originals that no longer exist}')]
#[Description('Generate the responsive WebP variants of product, gallery, category, logo and favicon images')]
final class ImageVariantsCommand extends Command
{
    private const RASTER_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public function handle(ImageVariants $variants): int
    {
        if ($this->option('prune')) {
            $removed = $this->prune($variants);
            $this->info(sprintf('Removed the variants of %d deleted %s.', $removed, Str::plural('image', $removed)));

            return self::SUCCESS;
        }

        if (! $variants->supported()) {
            $this->warn('GD with WebP support is not available in this PHP build, so no variants were generated. The original images keep working.');

            return self::SUCCESS;
        }

        $disk = Storage::disk('public');
        $queue = (bool) $this->option('queue');
        $force = (bool) $this->option('force');
        $done = $current = $skipped = 0;

        foreach ($this->paths() as $path) {
            if (! $disk->exists($path)) {
                $skipped++;

                continue;
            }

            $set = $force ? null : $variants->find($path);
            if ($set !== null && $variants->isCurrent($set, $path)) {
                $current++;

                continue;
            }

            if ($queue) {
                Bus::dispatch(new GenerateImageVariants($path));
                $done++;
            } elseif ($variants->generate($path) !== null) {
                $done++;
            } else {
                $skipped++;
            }
        }

        $this->info(sprintf(
            '%s variants for %d %s, %d already current, %d skipped.',
            $queue ? 'Queued' : 'Generated',
            $done,
            Str::plural('image', $done),
            $current,
            $skipped,
        ));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function paths(): array
    {
        if ($this->option('all')) {
            $paths = array_filter(
                Storage::disk('public')->allFiles(),
                static fn (string $path): bool => ! str_starts_with($path, ImageVariants::DIRECTORY.'/')
                    && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::RASTER_EXTENSIONS, true),
            );
        } else {
            $paths = array_merge(
                Product::query()->whereNotNull('image_path')->pluck('image_path')->all(),
                ProductImage::query()->pluck('path')->all(),
                Category::query()->whereNotNull('image_path')->pluck('image_path')->all(),
                [app(SettingsRepository::class)->get('branding', 'logo_path'), app(SettingsRepository::class)->get('branding', 'favicon_path')],
            );
        }

        $paths = array_map(static fn (mixed $path): string => is_string($path) ? ltrim(str_replace('\\', '/', $path), '/') : '', $paths);

        return array_values(array_unique(array_filter($paths, static fn (string $path): bool => $path !== '' && ! str_contains($path, '..'))));
    }

    private function prune(ImageVariants $variants): int
    {
        $disk = Storage::disk('public');
        $removed = 0;

        foreach ($disk->allFiles(ImageVariants::DIRECTORY) as $file) {
            if (! str_ends_with($file, '.json')) {
                continue;
            }

            $original = substr($file, strlen(ImageVariants::DIRECTORY) + 1, -strlen('.json'));
            if (! $disk->exists($original)) {
                $variants->forget($original);
                $removed++;
            }
        }

        return $removed;
    }
}
