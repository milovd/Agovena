<?php

declare(strict_types=1);

namespace App\Agovena\Content;

use App\Agovena\Audit\AuditLogger;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes the items of the fixed store menus. Shared by the Admin menu editor and
 * the management API so both keep the same sort order, link targets and audit trail.
 */
final class ManageMenuItems
{
    /** @var array<string, string> The menus every store has, in header-to-footer order. */
    public const MENUS = [
        'header' => 'Header',
        'footer' => 'Footer',
        'footer_legal' => 'Footer legal',
    ];

    private const AUDITED = ['label', 'translations', 'type', 'url', 'page_id', 'category_id', 'sort'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function ensureMenus(): void
    {
        foreach (self::MENUS as $handle => $name) {
            Menu::query()->firstOrCreate(['handle' => $handle], ['name' => $name]);
        }
    }

    /** The menu for a known handle, created on first use; null for any other handle. */
    public function menu(string $handle): ?Menu
    {
        if (! array_key_exists($handle, self::MENUS)) {
            return null;
        }

        return Menu::query()->firstOrCreate(['handle' => $handle], ['name' => self::MENUS[$handle]]);
    }

    /** Only items of the given menu are reachable through it. */
    public function item(Menu $menu, int $id): ?MenuItem
    {
        return MenuItem::query()->whereKey($id)->where('menu_id', $menu->id)->first();
    }

    /** @param array<string, mixed> $attributes Validated label, translations, type and target. */
    public function create(Menu $menu, array $attributes): MenuItem
    {
        return DB::transaction(function () use ($menu, $attributes): MenuItem {
            $item = MenuItem::query()->create($attributes + [
                'menu_id' => $menu->id,
                'sort' => (int) $menu->allItems()->max('sort') + 1,
            ]);
            $this->audit->log('menu_item.created', $item, ['menu' => $menu->handle], after: $item->only(self::AUDITED));

            return $item;
        });
    }

    /** @param array<string, mixed> $attributes */
    public function update(MenuItem $item, array $attributes): MenuItem
    {
        $before = $item->only(self::AUDITED);
        $item->fill($attributes);
        if ($item->isDirty()) {
            $item->save();
            $this->audit->logChange('menu_item.updated', $item, $before, $item->only(self::AUDITED));
        }

        return $item;
    }

    public function delete(MenuItem $item): void
    {
        $before = $item->only(self::AUDITED);
        $item->delete();
        $this->audit->log('menu_item.deleted', $item, before: $before);
    }

    /**
     * Puts the top-level items in the given order. The list must name every top-level
     * item of the menu exactly once, so a stale client cannot silently drop items.
     *
     * @param  list<int>  $orderedIds
     */
    public function reorder(Menu $menu, array $orderedIds): void
    {
        $items = $menu->allItems()->whereNull('parent_id')->get()->keyBy('id');
        $current = $items->keys()->map(static fn (mixed $id): int => (int) $id)->sort()->values()->all();
        $requested = $orderedIds;
        sort($requested);
        if ($requested !== $current) {
            throw ValidationException::withMessages(['items' => __('api.admin.menu_reorder_mismatch')]);
        }

        $before = $items->keys()->all();
        DB::transaction(function () use ($items, $orderedIds): void {
            foreach ($orderedIds as $position => $id) {
                // The id set was compared with $items above, so every id has a row.
                /** @var MenuItem $item */
                $item = $items[$id];
                $item->update(['sort' => $position + 1]);
            }
        });
        if ($before !== $orderedIds) {
            $this->audit->log('menu.reordered', $menu, ['menu' => $menu->handle], ['order' => $before], ['order' => $orderedIds]);
        }
    }

    /** Swaps a top-level item with its neighbour, as the Admin up and down buttons do. */
    public function move(Menu $menu, int $id, string $direction): void
    {
        $ids = $menu->allItems()->whereNull('parent_id')->pluck('id')->map(static fn (mixed $value): int => (int) $value)->values()->all();
        $index = array_search($id, $ids, true);
        if ($index === false) {
            return;
        }
        $swap = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($ids[$swap])) {
            return;
        }

        [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];
        $this->reorder($menu, array_values($ids));
    }

    /**
     * Changes the label shown in one language: the base label in the store language, a translation
     * in any other. An empty translation falls back to the base label; the base label is required.
     *
     * @throws ValidationException
     */
    public function relabel(MenuItem $item, string $locale, string $label, string $baseLocale): MenuItem
    {
        $label = trim($label);
        if ($locale === $baseLocale && $label === '') {
            throw ValidationException::withMessages(['label' => __('validation.required', ['attribute' => 'label'])]);
        }
        if (mb_strlen($label) > MenuItem::LABEL_MAX_LENGTH) {
            throw ValidationException::withMessages(['label' => __('validation.max.string', ['attribute' => 'label', 'max' => MenuItem::LABEL_MAX_LENGTH])]);
        }
        $attributes = $locale === $baseLocale
            ? ['label' => $label]
            : ['translations' => self::mergeTranslations(is_array($item->translations) ? $item->translations : null, [$locale => $label])];

        return $this->update($item, $attributes);
    }

    /**
     * Applies per-language label changes to the stored translations. A null or empty
     * label removes that language, so the item falls back to its base label.
     *
     * @param  array<string, mixed>|null  $stored
     * @param  array<string, string|null>  $changes
     * @return array<string, array{label: string}>|null
     */
    public static function mergeTranslations(?array $stored, array $changes): ?array
    {
        $translations = is_array($stored) ? $stored : [];
        foreach ($changes as $locale => $label) {
            $translations[$locale] = ['label' => (string) ($label ?? '')];
        }

        return MenuItem::normalizeTranslations($translations);
    }
}
