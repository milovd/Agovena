<?php

declare(strict_types=1);

namespace App\Livewire\Storefront;

use App\Agovena\Catalog\CategoryPaths;
use App\Agovena\Catalog\ListStorefrontProducts;
use App\Agovena\Storefront\StorefrontPreferences;
use App\Agovena\Theme\ThemeManager;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class CategoryShow extends Component
{
    /** The requested category path (`parent/child`), as in the URL. */
    public string $slug;

    #[Locked]
    public int $categoryId;

    public string $search = '';

    public string $sort = 'name';

    /** The category the path resolved to on the first request; later requests load it by id. */
    private ?Category $resolved = null;

    public function mount(string $slug, CategoryPaths $paths): void
    {
        $resolution = $paths->resolve($slug);
        if ($resolution->category === null) {
            abort(404);
        }
        if ($resolution->redirect) {
            // A flat v0.1.0 URL or a path from before a rename or a move: one permanent hop.
            $query = request()->getQueryString();
            throw new HttpResponseException(redirect()->to($resolution->category->url().($query !== null ? '?'.$query : ''), 301));
        }

        $this->slug = $slug;
        $this->categoryId = (int) $resolution->category->id;
        $this->resolved = $resolution->category;
        $this->search = (string) request()->query('q', '');
        $this->sort = (string) request()->query('sort', 'name');
    }

    public function render(ListStorefrontProducts $list, ThemeManager $themes, StorefrontPreferences $preferences): View
    {
        $theme = $themes->active();
        $config = $themes->config($theme);
        $category = $this->resolved
            ?? Category::query()->whereKey($this->categoryId)->where('is_active', true)->firstOrFail();
        $category->load(['children' => fn ($q) => $q->where('is_active', true)->orderBy('name')]);
        if ($category->parent_id !== null) {
            // The breadcrumb trail walks the parents.
            $category->loadMissing('parent');
        }

        $categoryIds = array_values(collect([$category->id])
            ->merge($category->children->pluck('id'))
            ->map(fn ($id): int => (int) $id)
            ->all());

        $products = $list->paginate(
            categoryIds: $categoryIds,
            search: trim($this->search) !== '' ? trim($this->search) : null,
            sort: $this->sort,
            perPage: 24,
            currency: $preferences->catalogCurrencyFilter(),
        );

        $query = trim($this->search);

        return view($theme->view('catalog.category'), [
            'category' => $category,
            'products' => $products,
            'theme' => $theme,
            'themeConfig' => $config,
            'sort' => $this->sort,
            'searchQuery' => $query,
        ])->layout($theme->view('layouts.storefront'), [
            'title' => $category->name,
            'theme' => $theme,
            'themeConfig' => $config,
            'canonicalPath' => route('storefront.category', $category->canonicalPath(), false),
        ]);
    }
}
