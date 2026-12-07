<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\MenuItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MenuItem
 */
final class AdminMenuItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var MenuItem $item */
        $item = $this->resource;
        $translations = [];
        foreach (is_array($item->translations) ? $item->translations : [] as $locale => $fields) {
            $label = $item->translation((string) $locale);
            if ($label !== null) {
                $translations[(string) $locale] = $label;
            }
        }

        return [
            'id' => $item->id,
            'parent_id' => $item->parent_id,
            'label' => $item->label,
            'translations' => (object) $translations,
            'type' => $item->type,
            'url' => $item->url,
            'page_id' => $item->page_id,
            'category_id' => $item->category_id,
            'sort' => $item->sort,
            'resolved_url' => $item->resolvedUrl(),
        ];
    }
}
