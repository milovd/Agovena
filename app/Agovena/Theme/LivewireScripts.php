<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

use Illuminate\Foundation\Vite;
use Livewire\Component;
use Livewire\Features\SupportAutoInjectedAssets\SupportAutoInjectedAssets;
use Livewire\Livewire;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;
use Throwable;

/**
 * Decides per page whether a layout prints the Livewire script, which carries Alpine, or only the
 * Alpine bundle. Livewire costs about 100 KB gzip on every page, also where its components never
 * talk to the server. Layouts print the result with @livewireScriptsWhenNeeded.
 *
 * Livewire loads when any of these holds, so when in doubt it loads:
 * - the active Theme does not declare the `livewire-on-demand` capability: Themes written before
 *   this existed keep Livewire on every page;
 * - a view asked for it with @requireLivewireScripts, or code called Livewire::forceAssetInjection();
 * - a Livewire component rendered whose view did not declare @withoutLivewireScripts;
 * - a component that did declare it still renders markup or effects that need the script (wire:
 *   directives beyond the passive ones, $wire, listeners, scripts), for example pagination links;
 * - Livewire's render bookkeeping is not where this class expects it (after a Livewire upgrade).
 *
 * Scoped: one decision per request.
 */
final class LivewireScripts
{
    public const CAPABILITY = 'livewire-on-demand';

    /** The Alpine bundle for pages without Livewire: the same Alpine build and plugins Livewire ships. */
    public const ALPINE_ENTRY = 'resources/js/alpine.js';

    /** Attributes Livewire puts on every component root; they need no script on the page. */
    private const PASSIVE_WIRE_ATTRIBUTES = ['id', 'name', 'snapshot', 'effects', 'key'];

    /** @var array<string, true> ids of rendered components whose view declared it works without the script */
    private array $static = [];

    private int $staticRendered = 0;

    private int $liveRendered = 0;

    private bool $required = false;

    public function __construct(private readonly ThemeManager $themes) {}

    /**
     * Called by @withoutLivewireScripts inside a component view.
     */
    public function markStatic(mixed $component): void
    {
        if ($component instanceof Component) {
            $this->static[$component->getId()] = true;
        }
    }

    /**
     * Called by @requireLivewireScripts: this page loads Livewire whatever else it renders.
     */
    public function require(): void
    {
        $this->required = true;
        Livewire::forceAssetInjection();
    }

    /**
     * Called for every component that rendered, after its view.
     *
     * @param  array<array-key, mixed>  $effects
     * @param  array<array-key, mixed>  $memo
     */
    public function rendered(Component $component, ?string $html, array $effects, array $memo): void
    {
        if (isset($this->static[$component->getId()]) && $html !== null && ! self::needsScript($html, $effects, $memo)) {
            $this->staticRendered++;

            return;
        }

        $this->liveRendered++;
    }

    public function needed(): bool
    {
        try {
            if (! $this->themes->active()->provides(self::CAPABILITY)) {
                return true;
            }

            if ($this->required || self::forcedByLivewire()) {
                return true;
            }

            if (! Livewire::componentHasBeenRendered()) {
                return false;
            }
        } catch (Throwable) {
            return true;
        }

        // Livewire rendered components this class never heard of: the hook is missing, so load.
        return $this->liveRendered > 0 || $this->staticRendered === 0;
    }

    public function render(): string
    {
        if ($this->needed()) {
            return FrontendAssets::scripts();
        }

        // Livewire would otherwise add its script to the response itself (config livewire.inject_assets).
        // LivewireOnDemandTest pins this property, so a Livewire upgrade that moves it fails CI.
        app(FrontendAssets::class)->hasRenderedScripts = true;

        return app(Vite::class)(self::ALPINE_ENTRY)->toHtml();
    }

    /**
     * @param  array<array-key, mixed>  $effects
     * @param  array<array-key, mixed>  $memo
     */
    public static function needsScript(string $html, array $effects, array $memo): bool
    {
        if (array_filter($effects, static fn (mixed $effect): bool => $effect !== [] && $effect !== null) !== []) {
            return true;
        }

        if (! empty($memo['scripts'])) {
            return true;
        }

        if (preg_match('/\$wire\b|Livewire\./', $html) === 1) {
            return true;
        }

        preg_match_all('/\swire:([a-z][a-z0-9_.-]*)/i', $html, $matches);
        foreach ($matches[1] as $attribute) {
            if (! in_array(strtolower(explode('.', $attribute)[0]), self::PASSIVE_WIRE_ATTRIBUTES, true)) {
                return true;
            }
        }

        return false;
    }

    private static function forcedByLivewire(): bool
    {
        if (! property_exists(SupportAutoInjectedAssets::class, 'forceAssetInjection')) {
            return true;
        }

        return SupportAutoInjectedAssets::$forceAssetInjection === true;
    }
}
