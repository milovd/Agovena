<?php

declare(strict_types=1);

namespace App\Agovena\Content;

use App\Models\Menu;
use App\Models\MenuItem;

final class MenuResolver
{
    /**
     * @return list<array{id: int, label: string, url: string|null, children: list<array{id: int, label: string, url: string|null}>}>
     */
    public function handle(string $handle): array
    {
        $menu = Menu::query()
            ->where('handle', $handle)
            ->with(['items.children.page', 'items.children.category', 'items.page', 'items.category'])
            ->first();

        if ($menu === null) {
            return [];
        }

        return array_values($menu->items->map(fn (MenuItem $item): array => $this->mapItem($item))->all());
    }

    /**
     * @return array{id: int, label: string, url: string|null, children: list<array{id: int, label: string, url: string|null}>}
     */
    private function mapItem(MenuItem $item): array
    {
        $children = array_values($item->children->map(fn (MenuItem $child): array => [
            'id' => $child->id,
            'label' => $child->translatedLabel(),
            'url' => $child->resolvedUrl(),
        ])->all());

        return [
            'id' => $item->id,
            'label' => $item->translatedLabel(),
            'url' => $item->resolvedUrl(),
            'children' => $children,
        ];
    }
}
