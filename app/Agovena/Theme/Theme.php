<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

/**
 * Active Theme runtime boundary. Presentation-only; no business rules.
 */
final class Theme
{
    /**
     * Storefront maintenance page, rendered by name with the error layout.
     */
    public const MAINTENANCE_VIEW = 'errors.maintenance';

    /**
     * @param  list<string>  $capabilities
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $viewsPath,
        public readonly string $cssEntry,
        public readonly string $version = '1.0.0',
        public readonly string $description = '',
        public readonly ?string $previewPath = null,
        public readonly array $capabilities = [],
        public readonly string $basePath = '',
        public readonly ?string $adminCssEntry = null,
        public readonly ?string $previewReference = null,
    ) {}

    /**
     * Namespaced name of a Theme view. ThemeServiceProvider registers the
     * `theme` namespace for the active Theme with the Default Theme as
     * fallback, so the name resolves at runtime; static analysis cannot see
     * that registration, so the return type states it here once.
     *
     * @return view-string
     */
    public function view(string $name): string
    {
        /** @var view-string $view */
        $view = "theme::{$name}";

        return $view;
    }

    /**
     * Namespaced name of a view a Theme may ship as an optional override
     * (for example `invoices.document`), or null when neither the active Theme
     * nor the Default Theme has it.
     *
     * @return view-string|null
     */
    public function optionalView(string $name): ?string
    {
        $view = "theme::{$name}";

        return view()->exists($view) ? $view : null;
    }

    public function errorView(int $status): string
    {
        return 'errors.'.$status;
    }

    public function hasErrorPage(int $status): bool
    {
        return is_file(
            $this->viewsPath.DIRECTORY_SEPARATOR.'errors'.DIRECTORY_SEPARATOR.$status.'.blade.php',
        );
    }

    public function hasMaintenancePage(): bool
    {
        return is_file(
            $this->viewsPath.DIRECTORY_SEPARATOR.'errors'.DIRECTORY_SEPARATOR.'maintenance.blade.php',
        );
    }

    public function provides(ThemeSurface|string $surface): bool
    {
        $value = $surface instanceof ThemeSurface ? $surface->value : $surface;

        return in_array($value, $this->capabilities, true);
    }

    public function settingsGroup(): string
    {
        return 'theme.'.$this->id;
    }
}
