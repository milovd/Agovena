<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Appearance;

use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemeViews;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Lang;
use Livewire\Component;

final class ThemesIndex extends Component
{
    public function activate(string $id, ThemeManager $themes): void
    {
        $this->authorize('theme.manage');
        $themes->activate($id);
        session()->flash('status', __('admin.appearance.themes.activated'));
    }

    public function render(ThemeManager $themes, ThemeViews $views): View
    {
        $this->authorize('theme.view');

        $palettes = [];
        foreach ($themes->all() as $theme) {
            $schema = $themes->schemaFor($theme);
            $values = $themes->config($theme)->all();
            $look = $schema->activeLook($values);
            $label = $look === null ? null : collect($schema->looks())->firstWhere('key', $look)['label'] ?? null;
            $palettes[$theme->id] = [
                'colors' => $schema->palette($values),
                'look' => is_string($label) ? (Lang::has($label) ? __($label) : $label) : null,
            ];
        }

        return view('livewire.admin.appearance.themes-index', [
            'themes' => $themes->all(),
            'palettes' => $palettes,
            'activeId' => $themes->active()->id,
            'fallbackViews' => $views->missing($themes->active()),
        ])->layout('layouts.admin', [
            'title' => __('admin.appearance.themes.title'),
        ]);
    }
}
