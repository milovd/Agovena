<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Content;

use App\Agovena\Content\ManageMenuItems;
use App\Agovena\Content\MenuLinkTarget;
use App\Agovena\Storefront\StorefrontPreferences;
use App\Agovena\Theme\ThemeConfig;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Edits the items of one store menu inside the theme customizer. Unlike the theme
 * settings around it, every change here is written to the database at once.
 */
final class MenuEditor extends Component
{
    /** @var array<string, string> The menus every store has, in header-to-footer order. */
    public const MENUS = ManageMenuItems::MENUS;

    #[Locked]
    public string $handle = 'header';

    /** The language the customizer is editing; follows its language menu. */
    #[Locked]
    public string $locale = 'en';

    public bool $showForm = false;

    /** The menu item being edited; null while adding a new one. */
    #[Locked]
    public ?int $editingId = null;

    /** The label in the store language. */
    public string $label = '';

    /** The label in the edited language when that is not the store language; empty falls back to the base label. */
    public string $translation = '';

    public string $type = 'url';

    public string $url = '';

    public ?int $page_id = null;

    public ?int $category_id = null;

    /** Feedback for the last saved change, shown inline until the next action. */
    #[Locked]
    public string $notice = '';

    public function mount(string $handle, ?string $locale = null, ?int $reveal = null): void
    {
        $this->authorize('navigation.view');
        $this->handle = array_key_exists($handle, self::MENUS) ? $handle : 'header';
        $this->locale = $this->knownLocale($locale) ?? $this->baseLocale();
        $this->ensureMenus();
        if ($reveal !== null) {
            $this->revealItem($reveal);
        }
    }

    /** A menu label clicked in the customizer preview: open that item when it belongs to this menu. */
    #[On('customizer-reveal-menu-item')]
    public function revealItem(int $id): void
    {
        if (auth()->user()?->can('navigation.manage') === true && $this->editingId !== $id && $this->menuItem($id) !== null) {
            $this->editItem($id);
        }
    }

    /** The customizer switched language: list and form now show that language's labels. */
    #[On('customizer-locale-changed')]
    public function switchLocale(string $locale): void
    {
        $locale = $this->knownLocale($locale);
        if ($locale === null || $locale === $this->locale) {
            return;
        }
        $this->locale = $locale;
        $item = $this->editingId !== null ? $this->menuItem($this->editingId) : null;
        $this->translation = $item !== null && ! $this->isBaseLocale() ? $item->translatedLabel($locale) : '';
        $this->resetValidation();
    }

    /** A label was typed in the preview: the list re-renders, and an open form for that item follows. */
    #[On('customizer-menu-relabeled')]
    public function refreshLabel(int $id): void
    {
        $item = $this->editingId === $id ? $this->menuItem($id) : null;
        if ($item === null) {
            return;
        }
        $this->label = (string) $item->label;
        $this->translation = $this->isBaseLocale() ? '' : $item->translatedLabel($this->locale);
    }

    public function isBaseLocale(): bool
    {
        return $this->locale === $this->baseLocale();
    }

    /** The store language: the base label is written in it, every other language is a translation. */
    public function baseLocale(): string
    {
        return app(StorefrontPreferences::class)->siteLocale();
    }

    public function focusPreview(): void
    {
        $this->dispatch('navigation-preview-focus', target: $this->focusTarget());
    }

    public function openForm(): void
    {
        $this->authorize('navigation.manage');
        $this->resetItemForm();
        $this->notice = '';
        $this->showForm = true;
        $this->focusPreview();
    }

    public function editItem(int $id): void
    {
        $this->authorize('navigation.manage');
        $item = $this->menuItem($id);
        if ($item === null) {
            return;
        }

        $this->resetValidation();
        $this->editingId = $item->id;
        $this->label = (string) $item->label;
        $this->translation = $this->isBaseLocale() ? '' : $item->translatedLabel($this->locale);
        $this->type = (string) $item->type;
        $this->url = (string) ($item->url ?? '');
        $this->page_id = $item->page_id;
        $this->category_id = $item->category_id;
        $this->notice = '';
        $this->showForm = true;
        $this->focusPreview();
    }

    public function cancelForm(): void
    {
        $this->resetItemForm();
        $this->showForm = false;
        $this->resetValidation();
    }

    public function saveItem(): void
    {
        $this->authorize('navigation.manage');
        $menu = $this->menu();
        // Keep the form open so validation messages stay visible.
        $this->showForm = true;
        $existing = $this->editingId !== null ? $this->menuItem($this->editingId) : null;
        $data = $this->validateItem();

        $attributes = [
            'type' => $data['type'],
            'url' => $data['type'] === 'url' ? $data['url'] : null,
            'page_id' => $data['type'] === 'page' ? $data['page_id'] : null,
            'category_id' => $data['type'] === 'category' ? $data['category_id'] : null,
        ];
        // Validation only keeps the label when editsBaseLabel() is true and excludes it otherwise.
        if (isset($data['label'])) {
            $attributes['label'] = $data['label'];
        }
        if (! $this->isBaseLocale()) {
            $stored = is_array($existing?->translations) ? $existing->translations : null;
            // The field shows the label visitors see; the base label left as is stores no translation.
            $translation = trim((string) ($data['translation'] ?? ''));
            $base = $data['label'] ?? $existing?->label;
            $attributes['translations'] = ManageMenuItems::mergeTranslations($stored, [$this->locale => $translation === $base ? '' : $translation]);
        }

        if ($existing !== null) {
            app(ManageMenuItems::class)->update($existing, $attributes);
            $this->notice = __('admin.content.navigation.item_updated');
        } else {
            app(ManageMenuItems::class)->create($menu, $attributes);
            $this->notice = __('admin.content.navigation.item_added');
        }

        $this->cancelForm();
        $this->dispatch('customizer-preview-refresh');
    }

    public function moveItem(int $id, string $direction): void
    {
        $this->authorize('navigation.manage');
        app(ManageMenuItems::class)->move($this->menu(), $id, $direction);
        $this->notice = '';
        $this->dispatch('customizer-preview-refresh');
    }

    /** Drag and drop (or the arrow keys on the handle): positions as the list shows them. */
    public function moveItemTo(int $from, int $to): void
    {
        $this->authorize('navigation.manage');
        $menu = $this->menu();
        $items = $menu->allItems()->get(['id', 'parent_id']);
        $ids = $items->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        if ($from === $to || ! isset($ids[$from], $ids[$to])) {
            return;
        }
        $moved = array_splice($ids, $from, 1);
        array_splice($ids, $to, 0, $moved);
        $roots = $items->whereNull('parent_id')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        app(ManageMenuItems::class)->reorder($menu, array_values(array_filter($ids, static fn (int $id): bool => in_array($id, $roots, true))));
        $this->notice = '';
        $this->dispatch('customizer-preview-refresh');
    }

    public function deleteItem(int $id): void
    {
        $this->authorize('navigation.manage');
        $item = $this->menuItem($id);
        if ($item === null) {
            return;
        }
        app(ManageMenuItems::class)->delete($item);
        if ($this->editingId === $id) {
            $this->cancelForm();
        }
        $this->notice = __('admin.content.navigation.item_removed');
        $this->dispatch('customizer-preview-refresh');
    }

    public function render(): View
    {
        $this->authorize('navigation.view');
        $this->ensureMenus();

        $menu = Menu::query()
            ->where('handle', $this->handle)
            ->with(['allItems.page', 'allItems.category'])
            ->firstOrFail();

        return view('livewire.admin.content.menu-editor', [
            'menu' => $menu,
            'isBaseLocale' => $this->isBaseLocale(),
            'languageNames' => (array) config('agovena.locales', []),
            'baseLocale' => $this->baseLocale(),
            'pages' => $this->showForm ? Page::query()->orderBy('title')->get() : collect(),
            'categories' => $this->showForm ? Category::query()->orderBy('name')->get() : collect(),
            'canManage' => auth()->user()?->can('navigation.manage') ?? false,
        ]);
    }

    /** @return array{label?: string, translation?: ?string, type: string, url: ?string, page_id: ?int, category_id: ?int} */
    private function validateItem(): array
    {
        /** @var array{label?: string, translation?: ?string, type: string, url: ?string, page_id: ?int, category_id: ?int} */
        return $this->validate([
            'label' => $this->editsBaseLabel() ? ['required', 'string', 'max:'.MenuItem::LABEL_MAX_LENGTH] : ['exclude'],
            'translation' => $this->isBaseLocale() ? ['exclude'] : ['nullable', 'string', 'max:'.MenuItem::LABEL_MAX_LENGTH],
            'type' => ['required', Rule::in(['url', 'page', 'category'])],
            'url' => [
                'nullable',
                'required_if:type,url',
                'string',
                'max:500',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->type === 'url' && is_string($value) && $value !== '' && ! MenuLinkTarget::isAllowed($value)) {
                        $fail(__('admin.content.navigation.url_unsafe'));
                    }
                },
            ],
            'page_id' => ['nullable', 'required_if:type,page', 'exists:pages,id'],
            'category_id' => ['nullable', 'required_if:type,category', 'exists:categories,id'],
        ]);
    }

    /** A new item always needs its base label; an existing one keeps it while another language is edited. */
    private function editsBaseLabel(): bool
    {
        return $this->isBaseLocale() || $this->editingId === null;
    }

    private function knownLocale(?string $locale): ?string
    {
        return $locale !== null && in_array($locale, ThemeConfig::locales(), true) ? $locale : null;
    }

    private function menu(): Menu
    {
        return Menu::query()->where('handle', $this->handle)->firstOrFail();
    }

    /** Only items of this editor's menu can be changed from it. */
    private function menuItem(int $id): ?MenuItem
    {
        return MenuItem::query()
            ->whereKey($id)
            ->whereHas('menu', fn ($query) => $query->where('handle', $this->handle))
            ->first();
    }

    private function focusTarget(): string
    {
        return $this->handle === 'header' ? 'header' : 'footer';
    }

    private function ensureMenus(): void
    {
        app(ManageMenuItems::class)->ensureMenus();
    }

    private function resetItemForm(): void
    {
        $this->editingId = null;
        $this->label = '';
        $this->translation = '';
        $this->type = 'url';
        $this->url = '';
        $this->page_id = null;
        $this->category_id = null;
    }
}
