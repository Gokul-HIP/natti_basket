<?php

namespace App\Livewire\Storefront;

use App\Models\Category;
use App\Services\StorefrontCatalogueService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Home extends Component
{
    #[Url(as: 'filter', except: 'all')]
    public string $filter = 'all';

    #[Url(as: 'category', except: '')]
    public string $category = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'sort', except: 'featured')]
    public string $sort = 'featured';

    public function setFilter(string $filter): void
    {
        $allowed = ['all', 'naati', 'under50', 'leafy'];

        if (str_starts_with($filter, 'category:')) {
            $this->selectMainCategory(substr($filter, strlen('category:')));

            return;
        }

        if ($filter === 'all') {
            $this->clearCatalogueFilters();

            return;
        }

        $this->filter = in_array($filter, $allowed, true) ? $filter : 'all';
    }

    public function selectMainCategory(string $slug): void
    {
        $slug = trim($slug);

        if ($slug === '') {
            return;
        }

        $main = Category::query()->active()->whereNull('parent_id')->where('slug', $slug)->first()
            ?? Category::query()->active()->where('slug', $slug)->first();

        if ($main === null) {
            return;
        }

        $isOpenForThis = $this->category === $main->slug
            || $this->categoryBelongsToParent($this->category, $main);

        if ($isOpenForThis) {
            $this->category = '';

            return;
        }

        $this->category = $main->slug;
    }

    public function selectSubCategory(string $parentSlug, string $childSlug): void
    {
        $parentSlug = trim($parentSlug);
        $childSlug = trim($childSlug);

        if ($parentSlug === '' || $childSlug === '') {
            return;
        }

        if ($this->category === $childSlug) {
            $this->category = $parentSlug;

            return;
        }

        $child = Category::query()->active()->where('slug', $childSlug)->first();

        if ($child === null) {
            return;
        }

        $this->category = $child->slug;
    }

    public function clearCatalogueFilters(): void
    {
        $this->filter = 'all';
        $this->category = '';
        $this->search = '';
    }

    public function clearCategoryFilter(): void
    {
        $this->category = '';
    }

    public function updatedSearch(string $value): void
    {
        $this->search = mb_substr(trim($value), 0, 80);
    }

    public function updatedSort(string $value): void
    {
        $this->sort = in_array($value, StorefrontCatalogueService::ALLOWED_SORTS, true)
            ? $value
            : 'featured';
    }

    public function render(StorefrontCatalogueService $catalogue): View
    {
        $products = $catalogue->listProducts(
            filter: $this->filter,
            categorySlug: $this->category !== '' ? $this->category : null,
            search: $this->search,
            sort: $this->sort,
        );

        $categories = $catalogue->categoryCards();
        $initialOpenCategoryId = null;

        if ($this->category !== '') {
            foreach ($categories as $categoryCard) {
                if (($categoryCard['slug'] ?? '') === $this->category) {
                    $initialOpenCategoryId = $categoryCard['id'];
                    break;
                }

                foreach ($categoryCard['children'] ?? [] as $child) {
                    if (($child['slug'] ?? '') === $this->category) {
                        $initialOpenCategoryId = $categoryCard['id'];
                        break 2;
                    }
                }
            }
        }

        $allActive = $this->filter === 'all' && $this->category === '' && $this->search === '';

        return view('storefrontend.pages.home', [
            'catalogueProducts' => $products,
            'catalogueCategories' => $categories,
            'initialOpenCategoryId' => $initialOpenCategoryId,
            'allFiltersCleared' => $allActive,
            'catalogueMeta' => [
                'filter' => $this->filter,
                'category' => $this->category,
                'search' => $this->search,
                'sort' => $this->sort,
                'count' => $products->count(),
                'variantsSupported' => false,
            ],
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Naati Basket — Farm-fresh vegetables in Bengaluru',
            'description' => 'Fresh, naati vegetables sourced from local farmers and delivered to your doorstep in Bengaluru.',
            'bodyClass' => '',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
            ],
            'pageScript' => 'home',
            'robots' => null,
        ]);
    }

    private function categoryBelongsToParent(string $categorySlug, Category $parent): bool
    {
        if ($categorySlug === '') {
            return false;
        }

        $child = Category::query()->active()->where('slug', $categorySlug)->first();

        if ($child === null) {
            return false;
        }

        return in_array((int) $child->id, $parent->descendantIdsIncludingSelf(), true)
            && (int) $child->id !== (int) $parent->id;
    }
}
