<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use Illuminate\Support\Facades\Blade;

/**
 * Registers the Blade directives theme views use for in-place customizer editing.
 */
final class ThemePreviewDirectives
{
    public function register(): void
    {
        // Theme views mark text the customizer may edit in place; the attribute only renders in the draft preview.
        Blade::directive('previewEdit', static fn (string $expression): string => '<?php echo app(\App\Agovena\Theme\ThemePreview::class)->editAttribute('.$expression.'); ?>');
        Blade::directive('previewText', static fn (string $expression): string => '<?php echo app(\App\Agovena\Theme\ThemePreview::class)->textAttribute('.$expression.'); ?>');
        Blade::directive('previewMenu', static fn (string $expression): string => '<?php echo app(\App\Agovena\Theme\ThemePreview::class)->menuAttribute('.$expression.'); ?>');
        Blade::directive('previewKey', static fn (string $expression): string => '<?php echo app(\App\Agovena\Theme\ThemePreview::class)->keyAttribute('.$expression.'); ?>');
        Blade::directive('previewPlaceholder', static fn (string $expression): string => '<?php echo app(\App\Agovena\Theme\ThemePreview::class)->placeholderAttribute('.$expression.'); ?>');
    }
}
