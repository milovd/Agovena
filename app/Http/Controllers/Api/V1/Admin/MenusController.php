<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Content\ManageMenuItems;
use App\Agovena\Content\MenuLinkTarget;
use App\Agovena\Storefront\StorefrontPreferences;
use App\Agovena\Theme\ThemeConfig;
use App\Http\Resources\Api\V1\Admin\AdminMenuItemResource;
use App\Models\Menu;
use App\Models\MenuItem;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The fixed store menus (header, footer, footer legal) and their items, with the
 * menu editor rules: safe link targets, a base label in the store language and
 * optional labels per extra store language.
 */
final class MenusController
{
    public function __construct(
        private readonly ManageMenuItems $menus,
        private readonly StorefrontPreferences $preferences,
    ) {}

    public function index(): JsonResponse
    {
        $this->menus->ensureMenus();
        $menus = Menu::query()
            ->whereIn('handle', array_keys(ManageMenuItems::MENUS))
            ->with(['allItems.page', 'allItems.category'])
            ->get()
            ->sortBy(static fn (Menu $menu): int|false => array_search($menu->handle, array_keys(ManageMenuItems::MENUS), true))
            ->values();

        return response()->json(['data' => $menus->map(fn (Menu $menu): array => $this->menuPayload($menu))->all()]);
    }

    public function show(string $handle): JsonResponse
    {
        return $this->menuResponse($this->menu($handle));
    }

    public function storeItem(Request $request, string $handle): JsonResponse
    {
        $menu = $this->menu($handle);
        $data = $this->validatedItem($request->only(['label', 'type', 'url', 'page_id', 'category_id', 'translations']));
        $item = $this->menus->create($menu, $this->attributes($data, null));

        return (new AdminMenuItemResource($item->load(['page', 'category'])))->response()->setStatusCode(201);
    }

    public function updateItem(Request $request, string $handle, int $item): AdminMenuItemResource
    {
        $menu = $this->menu($handle);
        $menuItem = $this->menus->item($menu, $item);
        abort_if($menuItem === null, 404);

        $input = array_merge([
            'label' => $menuItem->label,
            'type' => $menuItem->type,
            'url' => $menuItem->url,
            'page_id' => $menuItem->page_id,
            'category_id' => $menuItem->category_id,
        ], $request->only(['label', 'type', 'url', 'page_id', 'category_id', 'translations']));
        $data = $this->validatedItem($input);
        $this->menus->update($menuItem, $this->attributes($data, $menuItem));

        return new AdminMenuItemResource($menuItem->refresh()->load(['page', 'category']));
    }

    public function destroyItem(string $handle, int $item): JsonResponse
    {
        $menuItem = $this->menus->item($this->menu($handle), $item);
        abort_if($menuItem === null, 404);
        $this->menus->delete($menuItem);

        return response()->json(['ok' => true]);
    }

    public function reorder(Request $request, string $handle): JsonResponse
    {
        $menu = $this->menu($handle);
        $data = $request->validate([
            'items' => ['required', 'array', 'max:500'],
            'items.*' => ['integer', 'distinct'],
        ]);
        $this->menus->reorder($menu, array_values(array_map('intval', $data['items'])));

        return $this->menuResponse($menu);
    }

    private function menu(string $handle): Menu
    {
        $menu = $this->menus->menu($handle);
        abort_if($menu === null, 404);

        return $menu;
    }

    private function menuResponse(Menu $menu): JsonResponse
    {
        return response()->json(['data' => $this->menuPayload($menu->load(['allItems.page', 'allItems.category']))]);
    }

    /** @return array<string, mixed> */
    private function menuPayload(Menu $menu): array
    {
        return [
            'handle' => $menu->handle,
            'name' => $menu->name,
            'base_locale' => $this->preferences->siteLocale(),
            'translation_locales' => $this->translationLocales(),
            'items' => AdminMenuItemResource::collection($menu->allItems)->resolve(),
        ];
    }

    /** @return list<string> */
    private function translationLocales(): array
    {
        return array_values(array_diff(ThemeConfig::locales(), [$this->preferences->siteLocale()]));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{label: string, type: string, url: ?string, page_id: ?int, category_id: ?int, translations?: array<string, string|null>}
     */
    private function validatedItem(array $input): array
    {
        $locales = $this->translationLocales();
        $type = $input['type'] ?? null;

        $data = validator($input, [
            'label' => ['required', 'string', 'max:'.MenuItem::LABEL_MAX_LENGTH],
            'type' => ['required', Rule::in(['url', 'page', 'category'])],
            'url' => [
                'nullable',
                'required_if:type,url',
                'string',
                'max:500',
                static function (string $attribute, mixed $value, Closure $fail) use ($type): void {
                    if ($type === 'url' && is_string($value) && $value !== '' && ! MenuLinkTarget::isAllowed($value)) {
                        $fail(__('admin.content.navigation.url_unsafe'));
                    }
                },
            ],
            'page_id' => ['nullable', 'required_if:type,page', 'integer', 'exists:pages,id'],
            'category_id' => ['nullable', 'required_if:type,category', 'integer', 'exists:categories,id'],
            'translations' => ['sometimes', 'array', 'max:50'],
            'translations.*' => [
                'nullable',
                'string',
                'max:'.MenuItem::LABEL_MAX_LENGTH,
                static function (string $attribute, mixed $value, Closure $fail) use ($locales): void {
                    if (! in_array(substr($attribute, strlen('translations.')), $locales, true)) {
                        $fail(__('api.admin.menu_translation_locale'));
                    }
                },
            ],
        ])->validate();

        $validated = [
            'label' => (string) $data['label'],
            'type' => (string) $data['type'],
            'url' => isset($data['url']) ? (string) $data['url'] : null,
            'page_id' => isset($data['page_id']) ? (int) $data['page_id'] : null,
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
        ];
        if (array_key_exists('translations', $data) && is_array($data['translations'])) {
            $validated['translations'] = array_map(
                static fn (mixed $label): ?string => is_string($label) ? $label : null,
                $data['translations'],
            );
        }

        return $validated;
    }

    /**
     * Same column rules as the menu editor: only the target of the chosen type is kept.
     *
     * @param  array{label: string, type: string, url: ?string, page_id: ?int, category_id: ?int, translations?: array<string, string|null>}  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?MenuItem $existing): array
    {
        $attributes = [
            'label' => $data['label'],
            'type' => $data['type'],
            'url' => $data['type'] === 'url' ? $data['url'] : null,
            'page_id' => $data['type'] === 'page' ? $data['page_id'] : null,
            'category_id' => $data['type'] === 'category' ? $data['category_id'] : null,
        ];
        if (array_key_exists('translations', $data)) {
            $stored = is_array($existing?->translations) ? $existing->translations : null;
            $attributes['translations'] = ManageMenuItems::mergeTranslations($stored, $data['translations']);
        }

        return $attributes;
    }
}
