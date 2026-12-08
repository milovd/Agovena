<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as ViewInstance;

/**
 * Wires the theme:: view namespace. A view the active Theme does not ship resolves from the
 * Default Theme, so a Theme made before a Core or Module page existed keeps working.
 */
final class ThemeViews
{
    private ?Theme $active = null;

    private ?string $fallbackPath = null;

    private bool $listening = false;

    /** @var array<string, true> */
    private array $reported = [];

    public function __construct(private readonly ThemeManager $themes) {}

    public function register(Theme $active): void
    {
        $paths = $this->paths($active);

        View::replaceNamespace('theme', $paths);
        View::flushFinderCache();

        $this->active = $active;
        $this->fallbackPath = $paths[1] ?? null;
        $this->reported = [];

        if ($this->fallbackPath !== null && ! $this->listening) {
            $this->listening = true;
            View::composer('theme::*', function (ViewInstance $view): void {
                $this->noticeFallback($view);
            });
        }
    }

    /**
     * Where theme:: views are looked up, in order: the active Theme, then the Default Theme.
     *
     * @return list<string>
     */
    public function paths(Theme $active): array
    {
        $paths = [$active->viewsPath];

        $default = $this->themes->find('default');
        if ($default !== null && $default->id !== $active->id && is_dir($default->viewsPath)) {
            $paths[] = $default->viewsPath;
        }

        return $paths;
    }

    /**
     * Logs once per Theme version and view that a view came from the Default Theme.
     */
    private function noticeFallback(ViewInstance $view): void
    {
        if ($this->active === null || $this->fallbackPath === null
            || ! str_starts_with($view->getPath(), $this->fallbackPath.DIRECTORY_SEPARATOR)) {
            return;
        }

        $name = str_replace('.', '/', substr($view->name(), strlen('theme::')));
        if (isset($this->reported[$name])) {
            return;
        }
        $this->reported[$name] = true;

        $key = 'agovena.theme_view_fallback.'.sha1($this->active->id.'|'.$this->active->version.'|'.$name);

        try {
            if (! Cache::add($key, true)) {
                return;
            }
        } catch (\Throwable) {
            // Without a working cache the in-process guard above still limits this to once per process.
        }

        Log::notice('Theme view missing; rendered from the Default Theme.', [
            'theme' => $this->active->id,
            'theme_version' => $this->active->version,
            'view' => $name,
        ]);
    }
}
