<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Content;

use App\Agovena\Content\MenuLinkTarget;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemePreview;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class NavigationIndex extends Component
{
    public string $selectedHandle = 'header';

    public bool $showForm = false;

    /** The menu item being edited; null while adding a new one. */
    #[Locked]
    public ?int $editingId = null;

    public string $label = '';

    public string $type = 'url';

    public string $url = '';

    public ?int $page_id = null;

    public ?int $category_id = null;

    public string $device = 'desktop';

    #[Locked]
    public string $previewToken = '';

    public function mount(ThemeManager $themes): void
    {
        $this->authorize('navigation.view');
        $this->ensureMenus();

        // The preview shows the saved store; the token only lets this editor frame it.
        $this->previewToken = ThemePreview::newToken();
        $user = auth()->user();
        if ($user !== null) {
            app(ThemePreview::class)->store((int) $user->getAuthIdentifier(), $this->previewToken, $themes->active()->id, $themes->config()->all());
        }
    }

    public function selectMenu(string $handle): void
    {
        $this->selectedHandle = $handle;
        $this->cancelForm();
        $this->dispatch('navigation-preview-focus', target: $this->focusTarget());
    }

    public function setDevice(string $device): void
    {
        $this->device = in_array($device, ['desktop', 'tablet', 'mobile'], true) ? $device : 'desktop';
    }

    public function openForm(): void
    {
        $this->authorize('navigation.manage');
        $this->resetItemForm();
        $this->showForm = true;
    }

    public function editItem(int $id): void
    {
        $this->authorize('navigation.manage');
        $item = $this->menuItem($id);
        if ($item === null) {
            return;
        }

        $this->editingId = $item->id;
        $this->label = (string) $item->label;
        $this->type = (string) $item->type;
        $this->url = (string) ($item->url ?? '');
        $this->page_id = $item->page_id;
        $this->category_id = $item->category_id;
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->resetItemForm();
        $this->showForm = false;
        $this->resetValidation();
    }

    public function addItem(): void
    {
        $this->authorize('navigation.manage');
        $menu = Menu::query()->where('handle', $this->selectedHandle)->firstOrFail();
        // Keep the form open so validation messages stay visible.
        $this->showForm = true;
        $data = $this->validateItem();

        $attributes = [
            'label' => $data['label'],
            'type' => $data['type'],
            'url' => $data['type'] === 'url' ? $data['url'] : null,
            'page_id' => $data['type'] === 'page' ? $data['page_id'] : null,
            'category_id' => $data['type'] === 'category' ? $data['category_id'] : null,
        ];

        $existing = $this->editingId !== null ? $this->menuItem($this->editingId) : null;
        if ($existing !== null) {
            $existing->update($attributes);
            $message = __('admin.content.navigation.item_updated');
        } else {
            MenuItem::query()->create($attributes + [
                'menu_id' => $menu->id,
                'sort' => (int) $menu->allItems()->max('sort') + 1,
            ]);
            $message = __('admin.content.navigation.item_added');
        }

        $this->cancelForm();
        session()->flash('status', $message);
        $this->dispatch('customizer-preview-refresh');
    }

    public function moveItem(int $id, string $direction): void
    {
        $this->authorize('navigation.manage');
        $menu = Menu::query()->where('handle', $this->selectedHandle)->firstOrFail();
        $items = $menu->allItems()->whereNull('parent_id')->get()->values();
        $index = $items->search(fn (MenuItem $item): bool => $item->id === $id);
        if ($index === false) {
            return;
        }
        $swap = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($items[$swap])) {
            return;
        }

        $ordered = $items->all();
        [$ordered[$index], $ordered[$swap]] = [$ordered[$swap], $ordered[$index]];
        DB::transaction(function () use ($ordered): void {
            foreach (array_values($ordered) as $position => $item) {
                $item->update(['sort' => $position + 1]);
            }
        });
        $this->dispatch('customizer-preview-refresh');
    }

    public function deleteItem(int $id): void
    {
        $this->authorize('navigation.manage');
        $item = $this->menuItem($id);
        if ($item === null) {
            return;
        }
        $item->delete();
        if ($this->editingId === $id) {
            $this->cancelForm();
        }
        session()->flash('status', __('admin.content.navigation.item_removed'));
        $this->dispatch('customizer-preview-refresh');
    }

    public function render()
    {
        $this->authorize('navigation.view');
        $this->ensureMenus();

        $menu = Menu::query()
            ->where('handle', $this->selectedHandle)
            ->with(['allItems.page', 'allItems.category'])
            ->firstOrFail();

        return view('livewire.admin.content.navigation-index', [
            'menu' => $menu,
            'menus' => Menu::query()
                ->orderByRaw("CASE handle WHEN 'header' THEN 0 WHEN 'footer' THEN 1 WHEN 'footer_legal' THEN 2 ELSE 3 END")
                ->orderBy('name')
                ->get(),
            'pages' => Page::query()->orderBy('title')->get(),
            'categories' => Category::query()->orderBy('name')->get(),
            'previewUrl' => route('storefront.home', [ThemePreview::QUERY_KEY => $this->previewToken]),
            'focusTarget' => $this->focusTarget(),
        ])->layout('layouts.admin', [
            'title' => __('admin.content.navigation.title'),
        ]);
    }

    /** @return array{label: string, type: string, url: ?string, page_id: ?int, category_id: ?int} */
    private function validateItem(): array
    {
        /** @var array{label: string, type: string, url: ?string, page_id: ?int, category_id: ?int} */
        return $this->validate([
            'label' => ['required', 'string', 'max:120'],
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

    /** Only items of the open menu can be changed from this screen. */
    private function menuItem(int $id): ?MenuItem
    {
        return MenuItem::query()
            ->whereKey($id)
            ->whereHas('menu', fn ($query) => $query->where('handle', $this->selectedHandle))
            ->first();
    }

    private function focusTarget(): string
    {
        return $this->selectedHandle === 'header' ? 'header' : 'footer';
    }

    private function ensureMenus(): void
    {
        foreach ([
            'header' => 'Header',
            'footer' => 'Footer',
            'footer_legal' => 'Footer legal',
        ] as $handle => $name) {
            Menu::query()->firstOrCreate(['handle' => $handle], ['name' => $name]);
        }
    }

    private function resetItemForm(): void
    {
        $this->editingId = null;
        $this->label = '';
        $this->type = 'url';
        $this->url = '';
        $this->page_id = null;
        $this->category_id = null;
    }
}
