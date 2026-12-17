<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

use Closure;
use Livewire\ComponentHook;
use Livewire\Mechanisms\HandleComponents\ComponentContext;

/**
 * Reports every rendered Livewire component, with its final markup and effects, to
 * LivewireScripts so the layout can tell whether the page needs the Livewire script.
 */
final class LivewireScriptsHook extends ComponentHook
{
    private ?string $html = null;

    public function render(mixed $view, mixed $data): Closure
    {
        return function (mixed $html): void {
            $this->html = is_string($html) ? $html : null;
        };
    }

    public function dehydrate(ComponentContext $context): void
    {
        $effects = is_array($context->effects) ? $context->effects : [];
        $memo = is_array($context->memo) ? $context->memo : [];
        // The update path adds the markup as an effect; it is not a reason to load the script.
        unset($effects['html']);

        app(LivewireScripts::class)->rendered($this->component, $this->html, $effects, $memo);
    }
}
