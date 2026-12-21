<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Categories;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Catalog\CategoryHierarchy;
use App\Agovena\Catalog\DeleteCategory;
use App\Agovena\Catalog\DeleteSelectedCategories;
use App\Agovena\Catalog\SetSelectedCategoryStatus;
use App\Agovena\Media\ImageVariants;
use App\Agovena\Media\PublicMedia;
use App\Agovena\Storefront\StorefrontPreferences;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

final class Index extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;
    use WithPagination;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    /** @var array<string, array{name?: string|null}> Name per extra store language. */
    public array $translations = [];

    public ?int $parent_id = null;

    public bool $is_active = true;

    public string $search = '';

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    public ?string $existingImagePath = null;

    public bool $removeExistingImage = false;

    public ?int $confirmingDeleteId = null;

    /** @var array<int, mixed> */
    public array $selectedCategoryIds = [];

    /** @var array{updated: int, unchanged: int, skipped: int, failed: int}|null */
    #[Locked]
    public ?array $bulkResult = null;

    /** @var array{deleted: int, in_use: int, skipped: int, failed: int}|null */
    #[Locked]
    public ?array $bulkDeleteResult = null;

    private const MAX_BULK_SELECTION = 500;

    public function mount(): void
    {
        $this->authorize('categories.view');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->selectedCategoryIds = [];
    }

    public function updatedPaginators(): void
    {
        $this->selectedCategoryIds = [];
    }

    public function bulkSetActive(bool $active, SetSelectedCategoryStatus $setStatus): void
    {
        $this->authorize('categories.update');
        [$requested, $ids] = $this->selectionOnCurrentPage();
        $result = $setStatus->handle($ids, $active);
        $result['skipped'] += count($requested) - count($ids);
        $this->selectedCategoryIds = [];
        $this->bulkDeleteResult = null;
        $this->bulkResult = $result;
    }

    public function bulkDeleteCategories(DeleteSelectedCategories $deleteSelected): void
    {
        $this->authorize('categories.delete');
        [$requested, $ids] = $this->selectionOnCurrentPage();
        $result = $deleteSelected->handle($ids);
        $result['skipped'] += count($requested) - count($ids);
        $this->selectedCategoryIds = [];
        $this->bulkResult = null;
        $this->bulkDeleteResult = $result;
    }

    public function create(): void
    {
        $this->authorize('categories.create');
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $categoryId): void
    {
        $this->authorize('categories.update');
        $category = Category::query()->findOrFail($categoryId);
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->slug = $category->slug;
        $this->description = (string) $category->description;
        $this->translations = is_array($category->translations) ? $category->translations : [];
        $this->parent_id = $category->parent_id;
        $this->is_active = $category->is_active;
        $this->existingImagePath = $category->image_path;
        $this->removeExistingImage = false;
        $this->image = null;
        $this->showForm = true;
    }

    public function save(CategoryHierarchy $hierarchy): void
    {
        if ($this->editingId === null) {
            $this->authorize('categories.create');
        } else {
            $this->authorize('categories.update');
        }

        $editing = $this->editingId === null ? null : Category::query()->findOrFail($this->editingId);
        if ($this->slug === '' && $this->name !== '') {
            $this->slug = Str::slug($this->name);
        } elseif ($this->slug !== $editing?->slug) {
            // A slug is one segment of the category's address: no slashes, spaces or capitals.
            $this->slug = Str::slug($this->slug);
        }

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'slug')->ignore($this->editingId),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id'),
                Rule::notIn(array_filter([$this->editingId])),
            ],
            'is_active' => ['boolean'],
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:4096'],
            'translations' => ['array'],
            'translations.*.name' => ['nullable', 'string', 'max:'.Category::NAME_MAX_LENGTH],
        ]);

        $parentId = $data['parent_id'] === null ? null : (int) $data['parent_id'];
        // Older data deeper than the limit stays editable as long as its parent does not change.
        if ($editing === null || $parentId !== $editing->parent_id) {
            $parentError = $hierarchy->parentError($editing, $parentId);
            if ($parentError !== null) {
                $this->addError('parent_id', $parentError);

                return;
            }
        }

        $imagePath = $this->existingImagePath;
        if ($this->removeExistingImage) {
            if (filled($imagePath)) {
                PublicMedia::delete($imagePath);
            }
            $imagePath = null;
        }

        if ($this->image instanceof TemporaryUploadedFile) {
            if (filled($imagePath)) {
                PublicMedia::delete($imagePath);
            }
            $imagePath = $this->image->store('categories', 'public');
            if (is_string($imagePath)) {
                app(ImageVariants::class)->queue($imagePath);
            }
        }

        $payload = [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?: null,
            // Only the store's other languages are kept; an empty name falls back to the base name.
            'translations' => Category::normalizeTranslations(array_intersect_key($data['translations'] ?? [], $this->translationLocales())),
            'parent_id' => $data['parent_id'],
            'is_active' => (bool) $data['is_active'],
            'image_path' => $imagePath,
        ];

        if ($editing === null) {
            Category::query()->create($payload);
            session()->flash('status', __('admin.categories.flash.created'));
        } else {
            // Through the model, so the address of the category and its subcategories follows.
            $editing->fill($payload)->save();
            session()->flash('status', __('admin.categories.flash.updated'));
        }

        $this->resetForm();
        $this->resetPage();
    }

    public function clearImage(): void
    {
        $this->removeExistingImage = true;
        $this->image = null;
        $this->existingImagePath = null;
    }

    public function confirmDelete(int $categoryId): void
    {
        $this->authorize('categories.delete');
        $this->confirmingDeleteId = $categoryId;
    }

    public function cancelDelete(): void
    {
        $this->confirmingDeleteId = null;
    }

    public function deleteCategory(DeleteCategory $delete): void
    {
        $this->authorize('categories.delete');

        if ($this->confirmingDeleteId === null) {
            return;
        }

        $category = Category::query()->findOrFail($this->confirmingDeleteId);

        try {
            $delete->handle($category);
            session()->flash('status', __('admin.categories.flash.deleted'));
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['category'][0] ?? $e->getMessage());
        }

        $this->confirmingDeleteId = null;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function render(AdminRegistrar $admin, CategoryHierarchy $hierarchy): View
    {
        $this->authorize('categories.view');
        $editing = $this->showForm && $this->editingId !== null ? Category::query()->find($this->editingId) : null;

        return view('livewire.admin.categories.index', [
            'categories' => $this->visibleCategories(),
            'parentOptions' => $this->showForm ? $this->parentOptions($hierarchy, $editing) : [],
            'previewUrl' => $editing?->is_active ? $editing->url() : null,
            'translationLocales' => $this->translationLocales(),
            'confirmingCategory' => $this->confirmingDeleteId
                ? Category::query()->withCount(['products', 'children'])->find($this->confirmingDeleteId)
                : null,
        ])->layout('layouts.admin', [
            'title' => __('admin.categories.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /**
     * The requested ids (deduplicated strings) and the ones that are really on the current,
     * filtered page; anything else in the browser state is ignored and counted as skipped.
     *
     * @return array{0: list<string>, 1: list<int>}
     */
    private function selectionOnCurrentPage(): array
    {
        // Check the raw count before deduplicating hostile Livewire state.
        if (count($this->selectedCategoryIds) > self::MAX_BULK_SELECTION) {
            throw ValidationException::withMessages(['selectedCategoryIds' => __('admin.categories.bulk_limit')]);
        }
        $requested = array_values(array_unique(array_map(
            static fn (mixed $id): string => is_int($id) || is_string($id) ? (string) $id : '',
            $this->selectedCategoryIds,
        )));
        if ($requested === [] || $requested === ['']) {
            throw ValidationException::withMessages(['selectedCategoryIds' => __('admin.categories.bulk_empty')]);
        }
        $visibleIds = $this->visibleCategories()->getCollection()->pluck('id')->all();
        $ids = array_values(array_filter($visibleIds, static fn (int $id): bool => in_array((string) $id, $requested, true)));

        return [$requested, $ids];
    }

    /** @return LengthAwarePaginator<int, Category> */
    private function visibleCategories(): LengthAwarePaginator
    {
        $query = Category::query()->with('parent')->withCount('products');

        if ($this->search !== '') {
            $term = '%'.$this->search.'%';
            $query->where(function ($q) use ($term): void {
                $q->where('name', 'like', $term)->orWhere('slug', 'like', $term);
            });
        }

        return $query->orderBy('name')->paginate(20);
    }

    /**
     * Allowed parents, plus the current parent of older, deeper data so the form keeps showing it.
     *
     * @return list<array{id: int, label: string}>
     */
    private function parentOptions(CategoryHierarchy $hierarchy, ?Category $editing): array
    {
        $options = $hierarchy->parentOptions($editing);
        $currentParent = $editing?->parent_id;
        if ($currentParent !== null && ! in_array($currentParent, array_column($options, 'id'), true)) {
            $parent = Category::query()->find($currentParent, ['id', 'name']);
            if ($parent !== null) {
                $options[] = ['id' => (int) $parent->id, 'label' => (string) $parent->name];
            }
        }

        return $options;
    }

    /** @return array<string, string> Code => label of every store language except the base one. */
    private function translationLocales(): array
    {
        $preferences = app(StorefrontPreferences::class);

        return array_diff_key($preferences->availableLocales(), [$preferences->siteLocale() => true]);
    }

    private function resetForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->name = '';
        $this->slug = '';
        $this->description = '';
        $this->translations = [];
        $this->parent_id = null;
        $this->is_active = true;
        $this->image = null;
        $this->existingImagePath = null;
        $this->removeExistingImage = false;
        $this->resetValidation();
    }
}
